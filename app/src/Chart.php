<?php
declare(strict_types=1);

namespace Batons;

/** Histogramme SVG généré côté serveur : aucune dépendance JS. */
final class Chart
{
    /**
     * Histogramme (v0.38) : axe des ordonnées gradué + lignes de repère, moyenne en tirets (périodes terminées),
     * période en cours plus claire, repères de mois (30 jours), numéros de semaine ISO (S49), année (12 mois).
     * Rendu en deux largeurs (téléphone / grand écran) pour garder des textes lisibles : voir barsBoth().
     *
     * @param array  $series  sortie de Events::series()
     * @param string $metric  'count' ou 'sum'
     * @param string $scale   'day' | 'week' | 'month'
     */
    public static function bars(array $series, string $metric, string $color, ?string $unit = null, string $scale = 'day', int $w = 640): string
    {
        $n = max(1, count($series));
        $vals = array_map(static fn($p) => (float) $p[$metric], $series);
        $max = $vals ? max($vals) : 0.0;
        [$tick, $top] = self::niceScale($max);
        $tickLabels = [];
        for ($v = 0.0; $v <= $top + 1e-9; $v += $tick) {
            $tickLabels[] = self::num($v);
        }
        $padL = 10 + 7 * max(array_map('mb_strlen', $tickLabels));
        $padR = 6; $padT = 24; $padB = $scale === 'week' ? 40 : 26; $h = $w < 500 ? 210 : 230;
        $plotW = $w - $padL - $padR;
        $plotH = $h - $padT - $padB;
        $base = $padT + $plotH;
        $slot = $plotW / $n;
        $barW = max(2.0, $slot * 0.7);
        $y = static fn(float $v): float => $base - ($top > 0 ? $v / $top * $plotH : 0);

        $svg = sprintf('<svg class="chart" viewBox="0 0 %d %d" role="img" aria-label="Histogramme">', $w, $h);
        // Graduations et lignes de repère.
        foreach ($tickLabels as $k => $lbl) {
            $yy = $y($k * $tick);
            $svg .= sprintf('<line x1="%d" y1="%.1f" x2="%d" y2="%.1f" class="%s"/>', $padL, $yy, $w - $padR, $yy, $k === 0 ? 'chart-axis' : 'chart-grid');
            $svg .= sprintf('<text x="%d" y="%.1f" class="chart-tick">%s</text>', $padL - 5, $yy + 4, e($lbl));
        }

        $months = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
        $bars = ''; $hits = ''; $marks = '';
        foreach ($series as $i => $p) {
            /** @var \DateTimeImmutable $d */
            $d = $p['date'];
            $v = $vals[$i];
            $x = $padL + $i * $slot + ($slot - $barW) / 2;
            $cx = $x + $barW / 2;
            $current = $i === $n - 1;
            $tip = self::tip($scale, $d) . ' : ' . self::amount($v, $metric, $unit) . ($current ? ' (en cours)' : '');
            if ($v > 0) {
                $bh = max(1.5, $base - $y($v));
                $bars .= sprintf('<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" rx="%.1f" fill="%s"%s/>',
                    $x, $base - $bh, $barW, $bh, min(3.0, $barW / 3), e($color), $current ? ' class="chart-current"' : '');
                if ($n <= 16) {
                    $bars .= sprintf('<text x="%.1f" y="%.1f" class="chart-value">%s</text>', $cx, $base - $bh - 5, e(self::num($v)));
                }
            }
            // Zone d'appui sur toute la hauteur (survol = title ; appui = ligne d'info sous le graphique, app.js).
            $hits .= sprintf('<rect x="%.1f" y="%d" width="%.1f" height="%d" class="chart-hit" data-tip="%s"><title>%s</title></rect>',
                $padL + $i * $slot, $padT, $slot, $plotH, e($tip), e($tip));

            // Libellés de l'axe des abscisses et repères.
            $label = match ($scale) {
                'week'  => 'S' . (int) $d->format('W'),
                // Sur téléphone, un mois sur deux (le mois en cours toujours nommé) pour ne pas se chevaucher.
                'month' => $w >= 500 || ($n - 1 - $i) % 2 === 0 ? $months[(int) $d->format('n') - 1] : '',
                default => in_array((int) $d->format('j'), [1, 5, 10, 15, 20, 25], true) ? $d->format('j') : '',
            };
            if ($label !== '') {
                $marks .= sprintf('<text x="%.1f" y="%.1f" class="chart-label">%s</text>', $cx, $base + 16, e($label));
            }
            $sepLabel = null;
            if ($scale === 'day' && (int) $d->format('j') === 1 && $i > 0) {
                $sepLabel = $months[(int) $d->format('n') - 1];
            } elseif ($scale === 'month' && ((int) $d->format('n') === 1 && $i > 0)) {
                $sepLabel = $d->format('Y');
            }
            if ($sepLabel !== null) {
                $sx = $padL + $i * $slot;
                $marks .= sprintf('<line x1="%.1f" y1="%d" x2="%.1f" y2="%.1f" class="chart-sep"/>', $sx, $padT - 14, $sx, $base + 4);
                $marks .= sprintf('<text x="%.1f" y="%d" class="chart-sep-label">%s</text>', $sx + 4, $padT - 6, e($sepLabel));
            }
            if ($scale === 'week' && (int) $d->format('j') <= 7) {
                $marks .= sprintf('<text x="%.1f" y="%.1f" class="chart-sub">%s</text>', $cx, $base + 31, e($months[(int) $d->format('n') - 1]));
            }
        }

        // Moyenne des périodes terminées (la période en cours fausserait la comparaison) ; libellé sous le graphique.
        $avg = self::average($series, $metric);
        $avgSvg = $avg > 0 ? sprintf('<line x1="%d" y1="%.1f" x2="%d" y2="%.1f" class="chart-avg"/>', $padL, $y($avg), $w - $padR, $y($avg)) : '';
        return $svg . $bars . $avgSvg . $marks . $hits . '</svg>';
    }

    /** Moyenne par période, sur les périodes terminées (toutes sauf la dernière, en cours). */
    public static function average(array $series, string $metric): float
    {
        $done = array_slice(array_map(static fn($p) => (float) $p[$metric], $series), 0, -1);
        return $done ? array_sum($done) / count($done) : 0.0;
    }

    /** « 2,1 / mois » (ou « 450 L / mois ») ; '' sans moyenne. */
    public static function averageLabel(array $series, string $metric, ?string $unit, string $scale): string
    {
        $avg = self::average($series, $metric);
        if ($avg <= 0) {
            return '';
        }
        $per = ['day' => 'jour', 'week' => 'semaine', 'month' => 'mois'][$scale] ?? 'période';
        return self::num(round($avg, $avg < 10 ? 1 : 0)) . ($metric === 'sum' && $unit ? ' ' . $unit : '') . ' / ' . $per;
    }

    /**
     * Courbe des scores d'un jeu d'arcade (v0.42) : une partie = un point, dans l'ordre chronologique ;
     * record en tirets. $points = [['at' => UTC, 'value' => float]…] (du plus ancien au plus récent).
     */
    public static function scores(array $points, string $color, ?float $best, int $w = 640): string
    {
        $n = count($points);
        if ($n < 2) {
            return '';
        }
        $vals = array_map(static fn($p) => (float) $p['value'], $points);
        [$tick, $top] = self::niceScale(max($vals));
        $labels = [];
        for ($v = 0.0; $v <= $top + 1e-9; $v += $tick) {
            $labels[] = self::short($v);
        }
        $padL = 10 + 7 * max(array_map('mb_strlen', $labels)); $padR = 8; $padT = 18; $padB = 24;
        $h = $w < 500 ? 190 : 210;
        $plotW = $w - $padL - $padR; $plotH = $h - $padT - $padB; $base = $padT + $plotH;
        $y = static fn(float $v): float => $base - ($top > 0 ? $v / $top * $plotH : 0);
        $x = static fn(int $i): float => $padL + ($n === 1 ? $plotW / 2 : $i * $plotW / ($n - 1));
        $svg = sprintf('<svg class="chart" viewBox="0 0 %d %d" role="img" aria-label="Courbe des scores">', $w, $h);
        foreach ($labels as $k => $lbl) {
            $yy = $y($k * $tick);
            $svg .= sprintf('<line x1="%d" y1="%.1f" x2="%d" y2="%.1f" class="%s"/>', $padL, $yy, $w - $padR, $yy, $k === 0 ? 'chart-axis' : 'chart-grid');
            $svg .= sprintf('<text x="%d" y="%.1f" class="chart-tick">%s</text>', $padL - 5, $yy + 4, e($lbl));
        }
        if ($best !== null) {
            $svg .= sprintf('<line x1="%d" y1="%.1f" x2="%d" y2="%.1f" class="chart-avg"/>', $padL, $y($best), $w - $padR, $y($best));
        }
        $pts = [];
        foreach ($vals as $i => $v) {
            $pts[] = sprintf('%.1f,%.1f', $x($i), $y($v));
        }
        $svg .= sprintf('<polyline points="%s" fill="none" stroke="%s" stroke-width="2" stroke-linejoin="round"/>', implode(' ', $pts), e($color));
        foreach ($points as $i => $p) {
            $isBest = $best !== null && abs((float) $p['value'] - $best) < 1e-9;
            $tip = ucfirst(Time::longDate(Time::local($p['at']))) . ' : ' . self::num($p['value']) . ($isBest ? ' (record)' : '');
            $svg .= sprintf('<circle cx="%.1f" cy="%.1f" r="%s" fill="%s" class="chart-hit-dot" data-tip="%s"><title>%s</title></circle>',
                $x($i), $y((float) $p['value']), $isBest ? '5' : '3', e($color), e($tip), e($tip));
        }
        // Premier et dernier jour sous l'axe.
        $first = Time::local($points[0]['at']); $last = Time::local($points[$n - 1]['at']);
        $fmt = static fn(\DateTimeImmutable $d) => Time::shortDate($d) . ($d->format('Y') !== date('Y') ? ' ' . $d->format('Y') : '');
        $svg .= sprintf('<text x="%d" y="%d" class="chart-label" text-anchor="start" style="text-anchor:start">%s</text>', $padL, $h - 6, e($fmt($first)));
        $svg .= sprintf('<text x="%d" y="%d" class="chart-label" style="text-anchor:end">%s</text>', $w - $padR, $h - 6, e($fmt($last)));
        return $svg . '</svg>';
    }

    /** Graduation courte : 85 000 -> « 85k », 1 200 000 -> « 1,2M ». */
    public static function short(float $v): string
    {
        return match (true) {
            $v >= 1_000_000 => rtrim(rtrim(number_format($v / 1_000_000, 1, ',', ''), '0'), ',') . 'M',
            $v >= 10_000    => rtrim(rtrim(number_format($v / 1000, 1, ',', ''), '0'), ',') . 'k',
            default         => self::num($v),
        };
    }

    /** Les deux rendus (téléphone, grand écran) ; le CSS n'en montre qu'un. */
    public static function barsBoth(array $series, string $metric, string $color, ?string $unit, string $scale): string
    {
        return '<div class="chart-narrow">' . self::bars($series, $metric, $color, $unit, $scale, 360) . '</div>'
             . '<div class="chart-wide">' . self::bars($series, $metric, $color, $unit, $scale, 640) . '</div>';
    }

    /** Pas des graduations « rond » (1, 2, 2,5, 5 × 10^k) pour 3 à 5 lignes ; renvoie [pas, haut de l'axe]. */
    public static function niceScale(float $max): array
    {
        if ($max <= 0) {
            return [1.0, 1.0];
        }
        $raw = $max / 4;
        $mag = 10 ** floor(log10($raw));
        foreach ([1, 2, 2.5, 5, 10] as $m) {
            $step = $m * $mag;
            if ($step >= $raw) {
                break;
            }
        }
        if ($max <= 4) {
            $step = 1.0; // petits nombres : une ligne par unité
        }
        return [(float) $step, (float) (ceil($max / $step - 1e-9) * $step)];
    }

    /** Libellé d'une période pour l'info-bulle : « jeu. 4 déc. », « S49 · du 30/11 au 06/12 », « novembre 2026 ». */
    public static function tip(string $scale, \DateTimeImmutable $d): string
    {
        if ($scale === 'week') {
            $end = $d->modify('+6 days');
            $thisYear = (new \DateTimeImmutable('now', $d->getTimezone()))->format('Y');
            $fmt = $d->format('Y') === $thisYear && $end->format('Y') === $thisYear ? 'd/m' : 'd/m/Y';
            return 'S' . (int) $d->format('W') . ' · du ' . $d->format($fmt) . ' au ' . $end->format($fmt);
        }
        if ($scale === 'month') {
            return ucfirst(Time::MONTHS[(int) $d->format('n') - 1]) . ' ' . $d->format('Y');
        }
        $days = ['lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.', 'dim.'];
        return $days[(int) $d->format('N') - 1] . ' ' . Time::shortDate($d);
    }

    private static function amount(float $v, string $metric, ?string $unit): string
    {
        if ($metric === 'sum') {
            return self::num($v) . ($unit ? ' ' . $unit : '');
        }
        return $v == 0.0 ? 'aucun bâton' : self::num($v) . ' bâton' . ($v > 1 ? 's' : '');
    }

    public static function num(float|int|string|null $v): string
    {
        $v = (float) $v;
        if (abs($v - round($v)) < 0.005) {
            return number_format($v, 0, ',', ' ');
        }
        return rtrim(rtrim(number_format($v, 2, ',', ' '), '0'), ',');
    }

    /**
     * Calendrier façon « grille de contributions » : une colonne par semaine, une ligne par jour
     * (lundi en haut). Intensité selon le nombre de bâtons du jour (1, 2, 3, 4 et plus).
     *
     * @param \DateTimeImmutable $start  lundi de la première semaine (fuseau local)
     * @param array<string,int>  $counts 'Y-m-d' => nombre de bâtons
     */
    /**
     * Échelle du calendrier, propre à la catégorie : la référence est une valeur « haute mais habituelle »
     * (90e centile des jours non vides), pas le record, pour qu'une journée exceptionnelle n'éteigne pas les autres.
     * Une catégorie à un bâton par jour a donc ses jours cochés en couleur pleine.
     * Renvoie ['ref' => int, 'legend' => [niveau => libellé]].
     */
    public static function calendarScale(array $counts): array
    {
        $vals = array_values(array_filter(array_map('intval', $counts)));
        if (!$vals) {
            return ['ref' => 1, 'legend' => [4 => '1 bâton']];
        }
        sort($vals);
        $ref = max(1, $vals[(int) floor(0.9 * (count($vals) - 1))]);
        $max = end($vals);
        $ranges = [];
        for ($n = 1; $n <= $max; $n++) {
            $l = self::calendarLevel($n, $ref);
            $ranges[$l][0] ??= $n;
            $ranges[$l][1] = $n;
        }
        $legend = [];
        foreach ($ranges as $l => [$a, $b]) {
            $legend[$l] = $l === 4 && $b > $a && $b > $ref ? $a . '+' : ($a === $b ? (string) $a : $a . '–' . $b);
        }
        if (count($legend) === 1) {
            [$a, $b] = reset($ranges);
            $legend = [array_key_first($legend) => $max === 1 ? '1 bâton' : ($a === $b ? $a . ' bâtons' : $a . ' et plus')];
        }
        ksort($legend);
        return ['ref' => $ref, 'legend' => $legend];
    }

    public static function calendarLevel(int $n, int $ref): int
    {
        return $n <= 0 ? 0 : ($ref <= 1 ? 4 : min(4, max(1, (int) ceil($n * 4 / $ref))));
    }

    public static function calendar(\DateTimeImmutable $start, array $counts, int $weeks = 52): string
    {
        $ref = self::calendarScale($counts)['ref'];
        $cell = 11; $gap = 3; $step = $cell + $gap; // 52 semaines × 14 px = 728 px : tient dans la colonne sur ordinateur
        $left = 0; $top = 18;
        $w = $left + $weeks * $step; $h = $top + 7 * $step;
        $today = (new \DateTimeImmutable('now', $start->getTimezone()))->format('Y-m-d');
        $months = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];

        $svg = sprintf('<svg class="cal" viewBox="0 0 %d %d" width="%d" height="%d" aria-hidden="true" focusable="false">', $w, $h, $w, $h);
        // Noms des mois (v0.38) : au-dessus de la colonne du 1er, y compris le mois en cours (aligné à droite s'il
        // déborde) ; le mois du début de la grille est nommé en colonne 0 s'il reste de la place avant le suivant.
        $labels = [];
        $first = $start;
        if ((int) $first->format('j') !== 1) {
            $labels[] = [0, (int) $first->format('n')];
        }
        $seps = '';
        for ($col = 0; $col < $weeks; $col++) {
            $monday = $start->modify("+$col weeks");
            for ($row = 0; $row < 7; $row++) {
                $day = $monday->modify("+$row days");
                $key = $day->format('Y-m-d');
                if ($key > $today) {
                    continue; // pas de jours futurs
                }
                if ((int) $day->format('j') === 1) {
                    $labels[] = [$col + ($row > 0 ? 1 : 0), (int) $day->format('n')];
                    // Filet en escalier entre deux mois : la nouvelle colonne commence au 1er.
                    if ($col > 0 || $row > 0) {
                        $xl = $left + $col * $step - $gap / 2;
                        $xr = $xl + $step;
                        $yt = $top - $gap / 2; $yb = $top + 7 * $step - $gap / 2; $yr = $top + $row * $step - $gap / 2;
                        $seps .= $row === 0
                            ? sprintf('<path d="M%.1f %.1f V%.1f" class="cal-sep"/>', $xl, $yt, $yb)
                            : sprintf('<path d="M%.1f %.1f V%.1f H%.1f V%.1f" class="cal-sep"/>', $xr, $yt, $yr, $xl, $yb);
                    }
                }
                $n = $counts[$key] ?? 0;
                $level = self::calendarLevel($n, $ref);
                $title = Time::longDate($day) . ' : ' . ($n === 0 ? 'aucun bâton' : $n . ' bâton' . ($n > 1 ? 's' : ''));
                $svg .= sprintf('<rect x="%d" y="%d" width="%d" height="%d" rx="2.5" class="cal-%d%s"><title>%s</title></rect>',
                    $left + $col * $step, $top + $row * $step, $cell, $cell, $level, $key === $today ? ' cal-today' : '', e(ucfirst($title)));
            }
        }
        $svg .= $seps;
        $labelW = 30; $lastEnd = -INF;
        foreach ($labels as $k => [$col, $m]) {
            $x = $left + $col * $step;
            $next = $labels[$k + 1][0] ?? null;
            if ($k === 0 && (int) $first->format('j') !== 1 && $next !== null && $next < 3) {
                continue; // mois de début trop court pour être nommé
            }
            if ($x + $labelW > $w) {
                $svg .= sprintf('<text x="%d" y="11" class="cal-label" text-anchor="end">%s</text>', $w, $months[$m - 1]);
                break;
            }
            if ($x < $lastEnd) {
                continue;
            }
            $svg .= sprintf('<text x="%d" y="11" class="cal-label">%s</text>', $x, $months[$m - 1]);
            $lastEnd = $x + $labelW;
        }
        return $svg . '</svg>';
    }

    /** Colonne fixe des initiales des jours, alignée sur calendar(). */
    public static function calendarDays(): string
    {
        $svg = '<svg class="cal-days" viewBox="0 0 14 116" width="14" height="116" aria-hidden="true" focusable="false">';
        foreach (['L', 'M', 'M', 'J', 'V', 'S', 'D'] as $row => $label) {
            $svg .= sprintf('<text x="0" y="%d" class="cal-label">%s</text>', 18 + $row * 14 + 9, $label);
        }
        return $svg . '</svg>';
    }
}

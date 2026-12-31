<?php
declare(strict_types=1);

namespace Batons;

use DateTimeImmutable;
use DateTimeZone;

/** Dépôt des bâtons (événements). Toutes les requêtes vérifient l'appartenance via la catégorie. */
final class Events
{
    public static function add(int $categoryId, ?string $occurredAtUtc = null, ?float $value = null, ?string $note = null,
                               ?string $milestone = null): int
    {
        Db::run(
            'INSERT INTO events (category_id, occurred_at, value, note, milestone, created_at) VALUES (?, ?, ?, ?, ?, ?)',
            [$categoryId, $occurredAtUtc ?? Time::nowUtc(), $value, $note === '' ? null : $note,
             in_array($milestone, ['start', 'finish'], true) ? $milestone : null, Time::nowUtc()]
        );
        return Db::lastId();
    }

    /** Bâton d'une catégorie « œuvre ». */
    public static function addWork(int $categoryId, string $atUtc, int $workId, ?int $season, ?int $episode,
                                   ?int $volume, ?int $rating, ?string $note, ?string $milestone = null,
                                   ?float $value = null, ?string $platform = null): int
    {
        $platform = $platform !== null ? mb_substr(trim($platform), 0, 60) : null;
        Db::run(
            'INSERT INTO events (category_id, occurred_at, work_id, season, episode, volume, rating, note, milestone, value, platform, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$categoryId, $atUtc, $workId, $season, $episode, $volume, $rating, $note === '' ? null : $note,
             in_array($milestone, ['start', 'finish'], true) ? $milestone : null, $value, $platform ?: null, Time::nowUtc()]
        );
        $id = Db::lastId();
        // Un nouveau bâton sur l'œuvre annule « J'arrête là ».
        Db::run('UPDATE works SET stopped_at = NULL WHERE id = ? AND stopped_at IS NOT NULL', [$workId]);
        return $id;
    }

    public static function updateWork(int $id, ?int $season, ?int $episode, ?int $volume, ?int $rating, ?string $milestone = null): void
    {
        Db::run('UPDATE events SET season = ?, episode = ?, volume = ?, rating = ?, milestone = ? WHERE id = ?',
            [$season, $episode, $volume, $rating, in_array($milestone, ['start', 'finish'], true) ? $milestone : null, $id]);
    }

    public static function find(int $userId, int $id): ?array
    {
        return Db::one(
            'SELECT e.*, c.name AS category_name, c.icon, c.color, c.unit, c.kind, c.periods,
                    w.title AS work_title, w.kind AS work_kind
               FROM events e JOIN categories c ON c.id = e.category_id
               LEFT JOIN works w ON w.id = e.work_id
               LEFT JOIN groups g ON g.id = c.group_id
              WHERE e.id = ? AND c.user_id = ?' . Privacy::visibleSql(),
            [$id, $userId]
        );
    }

    public static function update(int $id, string $occurredAtUtc, ?float $value, ?string $note): void
    {
        Db::run('UPDATE events SET occurred_at = ?, value = ?, note = ? WHERE id = ?',
            [$occurredAtUtc, $value, $note === '' ? null : $note, $id]);
    }

    public static function delete(int $id): void
    {
        Db::run('DELETE FROM events WHERE id = ?', [$id]);
    }

    public static function forCategory(int $categoryId, int $limit = 50, int $offset = 0): array
    {
        return Db::all(
            'SELECT e.*, w.title AS work_title, w.id AS work_ref FROM events e LEFT JOIN works w ON w.id = e.work_id
              WHERE e.category_id = ? ORDER BY e.occurred_at DESC, e.id DESC LIMIT ? OFFSET ?',
            [$categoryId, $limit, $offset]
        );
    }

    /** Bâtons d'une œuvre dans une catégorie, du plus récent au plus ancien. */
    public static function forWork(int $workId, int $categoryId): array
    {
        return Db::all(
            'SELECT e.*, w.title AS work_title FROM events e JOIN works w ON w.id = e.work_id
              WHERE e.work_id = ? AND e.category_id = ? ORDER BY e.occurred_at DESC, e.id DESC',
            [$workId, $categoryId]
        );
    }

    /** Derniers bâtons toutes catégories confondues. */
    /**
     * Chronologie. $opts : 'cats' (ids, null = toutes), 'q' (texte cherché dans la note et le titre de l'œuvre,
     * sans tenir compte des majuscules ni des accents), 'from' / 'to' (bornes UTC [from, to[).
     */
    public static function timeline(int $userId, int $limit = 100, int $offset = 0, ?array $categoryIds = null, array $opts = []): array
    {
        [$where, $params] = self::timelineWhere($userId, $categoryIds, $opts);
        return Db::all(
            'SELECT e.*, c.name AS category_name, c.icon, c.color, c.unit, c.kind, w.title AS work_title,
                    CASE WHEN c.hidden = 1 OR g.hidden = 1 THEN 1 ELSE 0 END AS is_hidden
               FROM events e JOIN categories c ON c.id = e.category_id
               LEFT JOIN groups g ON g.id = c.group_id
               LEFT JOIN works w ON w.id = e.work_id
              WHERE ' . $where . '
              ORDER BY e.occurred_at DESC, e.id DESC LIMIT ? OFFSET ?',
            [...$params, $limit, $offset]
        );
    }

    /** Nombre de bâtons de la chronologie pour les mêmes critères. */
    public static function timelineCount(int $userId, ?array $categoryIds = null, array $opts = []): int
    {
        [$where, $params] = self::timelineWhere($userId, $categoryIds, $opts);
        return (int) Db::value(
            'SELECT COUNT(*) FROM events e JOIN categories c ON c.id = e.category_id
               LEFT JOIN groups g ON g.id = c.group_id LEFT JOIN works w ON w.id = e.work_id WHERE ' . $where,
            $params
        );
    }

    private static function timelineWhere(int $userId, ?array $categoryIds, array $opts): array
    {
        $where = 'c.user_id = ?' . Privacy::visibleSql();
        $params = [$userId];
        if ($categoryIds !== null) {
            $where .= ' AND e.category_id IN (' . (implode(',', array_map('intval', $categoryIds)) ?: '0') . ')';
        }
        $q = trim((string) ($opts['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . strtr(Db::fold($q), ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']) . '%';
            $where .= " AND (fold(e.note) LIKE ? ESCAPE '\\' OR fold(w.title) LIKE ? ESCAPE '\\')";
            array_push($params, $like, $like);
        }
        if (!empty($opts['from'])) {
            $where .= ' AND e.occurred_at >= ?';
            $params[] = $opts['from'];
        }
        if (!empty($opts['to'])) {
            $where .= ' AND e.occurred_at < ?';
            $params[] = $opts['to'];
        }
        return [$where, $params];
    }

    /** Nombre de bâtons par catégorie visible (filtre de la chronologie) : [id => n]. */
    public static function countsByCategory(int $userId): array
    {
        $out = [];
        foreach (Db::all('SELECT c.id, COUNT(e.id) AS n FROM categories c LEFT JOIN groups g ON g.id = c.group_id
                           LEFT JOIN events e ON e.category_id = c.id
                          WHERE c.user_id = ?' . Privacy::visibleSql() . ' GROUP BY c.id', [$userId]) as $r) {
            $out[(int) $r['id']] = (int) $r['n'];
        }
        return $out;
    }

    /** Tous les bâtons d'un utilisateur, pour l'export CSV. */
    public static function allForExport(int $userId, ?int $categoryId = null): \PDOStatement
    {
        $only = $categoryId ? ' AND c.id = ' . (int) $categoryId : '';
        return Db::run(
            'SELECT e.occurred_at, c.name AS category, g.name AS grp, e.value, c.unit, e.note, c.kind,
                    w.title AS work, w.subtitle AS work_subtitle, w.year AS work_year, w.source AS work_source,
                    w.source_id AS work_source_id, e.season, e.episode, e.volume, e.rating, e.milestone, e.platform,
                    e.work_id, w.notes AS work_notes, w.rating AS work_rating
               FROM events e JOIN categories c ON c.id = e.category_id
               LEFT JOIN groups g ON g.id = c.group_id
               LEFT JOIN works w ON w.id = e.work_id
              WHERE c.user_id = ?' . Privacy::visibleSql() . $only . ' ORDER BY e.occurred_at',
            [$userId]
        );
    }

    /** Filtre SQL « jusqu'à maintenant » quand une catégorie ne compte pas les bâtons à venir. */
    private static function futureCut(bool $countFuture): array
    {
        return $countFuture ? ['', []] : [' AND occurred_at <= ?', [Time::nowUtc()]];
    }

    /** Résumé d'une ligne pour l'onglet Statistiques (v0.37). */
    public static function summary(array $c): string
    {
        $last = $c['periods'] ? (Periods::list((int) $c['id'])[0] ?? null) : null;
        return self::summaryLine($c, self::stats((int) $c['id'], (bool) $c['count_future']), $last);
    }

    /**
     * Le chiffre le plus parlant selon la catégorie : période en cours / durée de la dernière ; œuvres ce mois ;
     * total de l'année avec unité ; sinon bâtons de la semaine et rythme moyen ; à défaut, le dernier bâton.
     */
    public static function summaryLine(array $c, array $st, ?array $lastPeriod = null): string
    {
        if ((int) $st['total'] === 0) {
            return 'aucun bâton';
        }
        $pl = static fn(int $n, string $one, string $many): string => $n . ' ' . ($n > 1 ? $many : $one);
        if (!empty($c['periods'])) {
            if ($lastPeriod && $lastPeriod['finish'] === null) {
                return 'en cours depuis ' . Periods::shortDuration($lastPeriod['start']);
            }
            if ($lastPeriod) {
                return 'dernière : ' . Periods::shortDuration($lastPeriod['start'], $lastPeriod['finish']);
            }
        }
        $month = (int) $st['periods']['month']['n'];
        $words = ['serie' => ['épisode', 'épisodes'], 'film' => ['film', 'films'], 'jeu' => ['partie', 'parties'], 'arcade' => ['partie', 'parties']];
        if (($c['kind'] ?? 'simple') !== 'simple') {
            [$one, $many] = $words[$c['kind']] ?? ['bâton', 'bâtons'];
            return $month > 0 ? $pl($month, $one, $many) . ' ce mois' : 'dernier ' . Time::ago($st['last_at']);
        }
        $yearV = $st['periods']['year']['v'];
        if ((string) ($c['unit'] ?? '') !== '' && $yearV !== null && (float) $yearV != 0.0) {
            return Chart::num($yearV) . ' ' . $c['unit'] . ' en ' . date('Y');
        }
        $week = (int) $st['periods']['week']['n'];
        $rhythm = $st['avg_interval'] !== null && (int) $st['total'] > 2 ? 'tous les ' . self::span((float) $st['avg_interval']) : null;
        $head = $week > 0 ? $week . ' cette semaine' : 'dernier ' . Time::ago($st['last_at']);
        return $rhythm ? $head . ' · ' . $rhythm : $head;
    }

    /** Durée arrondie courte (« 40 min », « 5 h », « 3 j », « 2 mois »). */
    public static function span(float $seconds): string
    {
        $m = (int) round($seconds / 60);
        return match (true) {
            $m < 60         => max(1, $m) . ' min',
            $m < 36 * 60    => (int) round($m / 60) . ' h',
            $m < 60 * 24 * 60 => (int) round($m / 1440) . ' j',
            default         => (int) round($m / (1440 * 30.44)) . ' mois',
        };
    }

    /** Chiffres clés d'une catégorie. */
    public static function stats(int $categoryId, bool $countFuture = true): array
    {
        // Sans « compter les bâtons à venir », tout s'arrête à maintenant.
        [$cut, $cutArgs] = self::futureCut($countFuture);
        $row = Db::one(
            'SELECT COUNT(*) AS total, SUM(value) AS total_value, COUNT(value) AS with_value, COUNT(DISTINCT work_id) AS total_works,
                    MIN(occurred_at) AS first_at, MAX(occurred_at) AS last_at
               FROM events WHERE category_id = ?' . $cut,
            [$categoryId, ...$cutArgs]
        );
        $periods = [];
        foreach (['today', 'week', 'month', 'year'] as $p) {
            [$from, $to] = Time::periodUtc($p);
            $periods[$p] = Db::one(
                'SELECT COUNT(*) AS n, SUM(value) AS v, COUNT(DISTINCT work_id) AS w FROM events
                  WHERE category_id = ? AND occurred_at >= ? AND occurred_at < ?' . $cut,
                [$categoryId, $from, $to, ...$cutArgs]
            );
            // Période précédente, pour comparer (« hier : 1 », « nov. : 7 »).
            [$pf, $pt] = Time::periodUtc($p, 1);
            $periods[$p]['prev'] = Db::one(
                'SELECT COUNT(*) AS n, SUM(value) AS v, COUNT(DISTINCT work_id) AS w FROM events
                  WHERE category_id = ? AND occurred_at >= ? AND occurred_at < ?' . $cut,
                [$categoryId, $pf, $pt, ...$cutArgs]
            );
        }
        $row['next_at'] = $countFuture ? null
            : Db::value('SELECT MIN(occurred_at) FROM events WHERE category_id = ? AND occurred_at > ?', [$categoryId, Time::nowUtc()]);
        $avgInterval = null;
        if ((int) $row['total'] > 1) {
            $span = strtotime($row['last_at'] . ' UTC') - strtotime($row['first_at'] . ' UTC');
            $avgInterval = $span / ((int) $row['total'] - 1);
        }
        return $row + ['periods' => $periods, 'avg_interval' => $avgInterval];
    }

    /**
     * Nombre de bâtons par jour local ('Y-m-d' => n) depuis le lundi d'il y a $weeks semaines,
     * et ce lundi de départ. Sert à la vue calendrier.
     */
    public static function daily(int $categoryId, int $weeks = 52, bool $countFuture = true): array
    {
        [$cut, $cutArgs] = self::futureCut($countFuture);
        $tz = Time::tz();
        $start = (new DateTimeImmutable('now', $tz))->modify('monday this week')->setTime(0, 0)->modify('-' . ($weeks - 1) . ' weeks');
        $fromUtc = $start->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $counts = [];
        foreach (Db::all('SELECT occurred_at FROM events WHERE category_id = ? AND occurred_at >= ?' . $cut, [$categoryId, $fromUtc, ...$cutArgs]) as $r) {
            $d = Time::local($r['occurred_at'])->format('Y-m-d');
            $counts[$d] = ($counts[$d] ?? 0) + 1;
        }
        return [$start, $counts];
    }

    /**
     * Série pour le graphique, regroupée dans le fuseau local.
     * $scale : 'day' (30 derniers jours), 'week' (12 semaines), 'month' (12 mois).
     * Renvoie une liste de ['label' => …, 'count' => int, 'sum' => float].
     */
    /** $valueOf(row) : valeur additionnée à la place de events.value (ex. heures d'un épisode, v0.46). */
    public static function series(int $categoryId, string $scale = 'day', bool $countFuture = true, ?callable $valueOf = null): array
    {
        [$cut, $cutArgs] = self::futureCut($countFuture);
        $tz = Time::tz();
        $now = new DateTimeImmutable('now', $tz);
        [$n, $start, $step, $keyFmt] = match ($scale) {
            'week'  => [12, $now->modify('monday this week')->setTime(0, 0)->modify('-11 weeks'), '+1 week', 'o-W'],
            'month' => [12, $now->modify('first day of this month')->setTime(0, 0)->modify('-11 months'), '+1 month', 'Y-m'],
            default => [30, $now->setTime(0, 0)->modify('-29 days'), '+1 day', 'Y-m-d'],
        };

        $buckets = [];
        $d = $start;
        for ($i = 0; $i < $n; $i++) {
            $label = match ($scale) {
                'week'  => Time::shortDate($d),
                'month' => mb_substr(['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'][(int) $d->format('n') - 1], 0, 5),
                default => $d->format('j'),
            };
            $buckets[$d->format($keyFmt)] = ['label' => $label, 'date' => $d, 'count' => 0, 'sum' => 0.0];
            $d = $d->modify($step);
        }

        $fromUtc = $start->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $rows = Db::all('SELECT occurred_at, value, work_id, season, episode FROM events WHERE category_id = ? AND occurred_at >= ?' . $cut, [$categoryId, $fromUtc, ...$cutArgs]);
        foreach ($rows as $r) {
            $key = Time::local($r['occurred_at'])->format($keyFmt);
            if (isset($buckets[$key])) {
                $buckets[$key]['count']++;
                $buckets[$key]['sum'] += $valueOf ? (float) $valueOf($r) : (float) ($r['value'] ?? 0);
            }
        }
        return array_values($buckets);
    }
}

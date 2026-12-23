<?php
use Batons\Chart;
use Batons\Time;

$id = (int) $c['id'];
$hasValues = (int) $stats['with_value'] > 0 && $c['kind'] !== 'arcade'; // arcade : scores jamais additionnés
$fmt = static fn($p) => $metric === 'sum' && $hasValues
    ? Chart::num($p['v'] ?? 0) . ($c['unit'] ? ' ' . $c['unit'] : '')
    : (string) (int) $p['n'];
?>
<div class="page-head cat-head" style="<?= cvars($c['color']) ?>">
    <div class="cat-title">
        <span class="icon big" aria-hidden="true"><?= icon($c['icon']) ?></span>
        <div>
            <div class="title-line">
                <h1><?= e($c['name']) ?></h1>
                <a class="icon-btn edit-btn" href="<?= url('category_edit', from_here(['id' => $id])) ?>" aria-label="Modifier la catégorie <?= e($c['name']) ?>" title="Modifier la catégorie (nom, icône, couleur, groupe…)"><?= ui_icon('pencil') ?></a>
            </div>
            <?php if ($c['group_name']): ?><p class="muted"><?= e($c['group_name']) ?></p><?php endif; ?>
            <?php if ($c['archived']): ?><p class="badge">Archivée</p><?php endif; ?>
            <?php if ($c['hidden'] || $c['group_hidden']): ?><p class="badge"><?= ui_icon('eye-off') ?> Masquée<?= !$c['hidden'] ? ' (via son groupe)' : '' ?></p><?php endif; ?>
        </div>
    </div>
    <div class="head-tools">
        <?= close_link(from_url($c['kind'] !== 'simple' ? url('work_add', ['id' => $id]) : url('stats')), 'Fermer') ?>
    </div>
</div>

<?php if ($c['kind'] !== 'simple'): ?>
    <?php
    $works = Batons\Works::inCategory($uid, $id);
    $statuses = [];
    if (in_array($c['kind'], Batons\Works::TRACKED, true)) {
        $mlC = Batons\Works::milestoneLabels($c['kind']);
        foreach ($works as $w) {
            $statuses[$w['id']] = Batons\Works::status((int) $w['id'], $id);
        }
        $doneDays = array_column(array_filter($statuses, static fn($s) => $s['state'] === 'done'), 'days');
    }
    ?>
    <?php
    // Livres et jeux : « En cours » (avec actions), puis « Lus / Terminés » et « Arrêtés », repliés.
    // Films et séries : une seule liste (derniers vus), sans notion de fin.
    $tracked = in_array($c['kind'], Batons\Works::TRACKED, true);
    $groupsW = ['open' => [], 'done' => [], 'stopped' => []];
    $seriesCount = ['complete' => 0, 'open' => 0, 'stopped' => 0];
    foreach ($works as $w) {
        $w['_last'] = Batons\Works::lastEvent((int) $w['id'], $id);
        $w['_next'] = Batons\Works::next($uid, $w, $w['_last']);
        $w['_state'] = $c['kind'] === 'serie' ? Batons\Works::seriesState($w, $w['_next']) : null;
        if ($c['kind'] === 'serie') {
            $seriesCount[$w['stopped_at'] ? 'stopped' : (($w['_state']['state'] ?? '') === 'complete' ? 'complete' : 'open')]++;
        }
        $st = $statuses[$w['id']] ?? null;
        $finished = $tracked && $st && $st['state'] === 'done';
        if ($tracked && $w['stopped_at'] && !$finished) {
            $groupsW['stopped'][] = $w;   // arrêté en cours de route
        } elseif ($finished && ($w['stopped_at'] || !($c['kind'] === 'livre' && isset($w['_next']['volume'])))) {
            $groupsW['done'][] = $w;      // fini ; un livre en tomes dont le suivant reste à commencer reste « En cours »,
                                          // sauf « Ne pas lire la suite » (stopped_at après un tome fini)
        } else {
            $groupsW['open'][] = $w;
        }
    }
    $isBook = $c['kind'] === 'livre';
    $doneDays = array_map(static fn($w) => (int) $statuses[$w['id']]['days'], $groupsW['done']);
    $doneWord = $isBook ? 'lu' : 'terminé';
    $inDays = static fn(int $d, string $verb): string => $d === 0 ? $verb . ' le jour même' : $verb . ' en ' . Batons\Works::daysLabel($d);
    $dateShort = static function (string $utc): string {
        $d = Time::local($utc);
        return Time::shortDate($d) . ($d->format('Y') !== date('Y') ? ' ' . $d->format('Y') : '');
    };
    $plural = static fn(int $n, string $one, string $many): string => $n . ' ' . ($n > 1 ? $many : $one);
    // Ligne d'une œuvre. $mode : 'open' (état + actions), 'done' (durée, date, note), 'stopped' (date d'arrêt).
    $workRow = function (array $w, string $mode) use ($c, $id, $uid, $statuses, $inDays, $dateShort, $isBook, $doneWord): void {
        $lastW = $w['_last'];
        $stW = $statuses[$w['id']] ?? null;
        $vW = $isBook && $stW ? Batons\Works::currentVolume((int) $w['id'], $id) : null;
        if ($mode === 'done') {
            $bits = [($vW ? 'Tome ' . $vW . ' ' : '') . $inDays((int) $stW['days'], $doneWord), $dateShort($stW['finish'])];
        } elseif ($mode === 'stopped') {
            $bits = ['arrêté le ' . $dateShort($w['stopped_at']), Batons\Works::progress($lastW['season'] ?? null, $lastW['episode'] ?? null, $lastW['volume'] ?? null)];
        } elseif ($stW) {
            // Livre / jeu : l'essentiel, sans répétition (« Tome 1 · commencé il y a 12 jours »).
            $since = static fn(int $d): string => $d === 0 ? 'commencé aujourd\'hui' : 'commencé il y a ' . Batons\Works::daysLabel($d);
            $bits = $stW['state'] === 'done'
                ? [($vW ? 'Tome ' . $vW . ' ' : '') . 'lu le ' . $dateShort($stW['finish']), trim($inDays((int) $stW['days'], ''))]
                : [$vW ? 'Tome ' . $vW : null, $vW ? $since((int) $stW['days']) : ucfirst($since((int) $stW['days']))];
        } else {
            $bits = [
                Batons\Works::progress($lastW['season'] ?? null, $lastW['episode'] ?? null, $lastW['volume'] ?? null),
                $w['_state'] ? explode(' · ', $w['_state']['label'])[0] : null,
                $c['kind'] === 'arcade' && ($bR = Batons\Works::best($w, $id)) ? 'record ' . Batons\Chart::num($bR['value']) : null,
                Time::ago($w['last_at']),
                (int) $w['n'] > 1 ? $w['n'] . ' bâtons' : null,
            ];
        } ?>
        <li>
            <span class="poster sm" aria-hidden="true"><?php if (poster_url($w)): ?><img src="<?= e(poster_url($w)) ?>" alt="" loading="lazy" width="46" height="69"><?php else: ?><?= icon($c['icon']) ?><?php endif; ?></span>
            <span class="work-text">
                <a class="work-title" href="<?= url('work', from_here(['id' => $id, 'work' => $w['id']])) ?>"><?= e($w['title']) ?></a>
                <span class="muted small"><?= e(implode(' · ', array_filter($bits))) ?></span>
                <?php if ($w['avg_rating'] !== null): ?><?= rating_badge((int) round((float) $w['avg_rating'])) ?><?php endif; ?>
            </span>
            <?php if ($mode === 'open') { $n = $w['_next']; $back = here(); require __DIR__ . '/_work_actions.php'; } ?>
        </li>
    <?php };
    ?>
    <section class="card" style="<?= cvars($c['color']) ?>" aria-labelledby="works-title">
        <div class="card-head">
            <h2 id="works-title" class="card-title"><?= $tracked ? 'En cours' : e(Batons\Catalog::KINDS[$c['kind']]) ?> <span class="muted small"><?= count($tracked ? $groupsW['open'] : $works) ?></span></h2>
            <a class="btn ghost" href="<?= url('work_add', ['id' => $id]) ?>"><?= ui_icon('plus') ?> Ajouter <?= ['film' => 'un film', 'serie' => 'une série', 'livre' => 'un livre', 'jeu' => 'un jeu', 'arcade' => 'un jeu'][$c['kind']] ?></a>
        </div>
        <?php if (!$works): ?>
            <p class="muted">Rien pour l'instant : « + Ajouter » pour chercher <?= ['film' => 'un film', 'serie' => 'une série', 'livre' => 'un livre', 'jeu' => 'un jeu', 'arcade' => 'un jeu'][$c['kind']] ?>.</p>
        <?php elseif (!$groupsW['open']): ?>
            <p class="muted"><?= $isBook ? 'Aucun livre en cours.' : 'Aucun jeu en cours.' ?></p>
        <?php else: ?>
            <ul class="work-list">
                <?php foreach (array_slice($groupsW['open'], 0, 30) as $w) { $workRow($w, 'open'); } ?>
            </ul>
        <?php endif; ?>
        <?php if ($groupsW['done']): ?>
            <details class="works-more">
                <summary><?= ui_icon('chevron') ?><span><strong><?= $isBook ? 'Lus' : 'Terminés' ?></strong>
                    <?php $avgD = $doneDays ? array_sum($doneDays) / count($doneDays) : null; ?>
                    <span class="muted"> · <?= e($plural(count($groupsW['done']), $isBook ? 'livre' : 'jeu', $isBook ? 'livres' : 'jeux')) ?><?php if ($avgD !== null): ?>
                        · <?= e($avgD < 1 ? 'moins d\'un jour' : Batons\Works::daysLabel((int) round($avgD))) ?> en moyenne<?php endif; ?></span></span></summary>
                <ul class="work-list">
                    <?php foreach (array_slice($groupsW['done'], 0, 200) as $w) { $workRow($w, 'done'); } ?>
                </ul>
            </details>
        <?php endif; ?>
        <?php if ($groupsW['stopped']): ?>
            <details class="works-more">
                <summary><?= ui_icon('chevron') ?><span><strong>Arrêtés</strong> <span class="muted"> · <?= count($groupsW['stopped']) ?></span></span></summary>
                <ul class="work-list">
                    <?php foreach (array_slice($groupsW['stopped'], 0, 200) as $w) { $workRow($w, 'stopped'); } ?>
                </ul>
            </details>
        <?php endif; ?>
        <?php if ($c['kind'] === 'arcade' && $works && array_filter($works, static fn($x) => $x['source'] === 'gh')): ?><p class="muted small">Données de jeux : <a href="https://www.arcade-history.com" target="_blank" rel="noopener">Gaming History<span class="sr"> (nouvel onglet)</span></a>.</p><?php endif; ?>
        <?php if ($c['kind'] === 'jeu' && $works): ?><p class="muted small">Données de jeux : <a href="https://rawg.io" target="_blank" rel="noopener">RAWG<span class="sr"> (nouvel onglet)</span></a>.</p><?php endif; ?>
    </section>
<?php else: ?>
<?php if ($c['periods']):
    $periods = Batons\Periods::list($id);
    $openP = ($periods && $periods[0]['finish'] === null) ? $periods[0] : null;
    $pStats = Batons\Periods::stats($periods); ?>
    <section class="card game-status" style="<?= cvars($c['color']) ?>" aria-labelledby="per-title">
        <div class="card-head">
            <h2 id="per-title" class="card-title">Périodes</h2>
            <?= help_box('Les périodes', [
                '<strong>Commencer</strong> : appuie sur la tuile. Elle affiche « En cours · depuis 2 j ».',
                '<strong>Terminer</strong> : appuie de nouveau sur la tuile.',
                '<strong>Une période déjà passée</strong> : choisis le crayon + de la tuile, puis « Autre date… », la date de début et « Le début ». Recommence ensuite avec la date de fin et « La fin ».',
                '<strong>Une erreur ?</strong> Choisis « Annuler » dans le message qui s\'affiche juste après, ou le crayon d\'un bâton dans « Derniers bâtons ».',
            ], 'Une période a un début et une fin : un rhume, des vacances, un traitement…', 'Une seule période peut être en cours à la fois.') ?>
        </div>
        <?php if ($openP): ?>
            <p><strong>En cours</strong> depuis le <?= e(Time::longDate(Time::local($openP['start']))) ?>
                (<?= e(Batons\Works::daysLabel((int) $openP['days'])) ?>).</p>
        <?php endif; ?>
        <?php if ($pStats['count']): ?>
            <dl class="dates">
                <div><dt>Périodes terminées</dt><dd class="big"><?= $pStats['count'] ?></dd></div>
                <div><dt>Durée moyenne</dt><dd class="big"><?= e(Batons\Works::daysLabel($pStats['avg'])) ?></dd></div>
                <div><dt>La plus longue</dt><dd class="big"><?= e(Batons\Works::daysLabel($pStats['max'])) ?></dd></div>
            </dl>
        <?php endif; ?>
        <?php if ($periods): ?>
            <ul class="period-list">
                <?php foreach (array_slice($periods, 0, 20) as $p): ?>
                    <li>
                        <span><?= e(Time::shortDate(Time::local($p['start']))) ?> <?= Time::local($p['start'])->format('Y') ?>
                            → <?= $p['finish'] ? e(Time::shortDate(Time::local($p['finish']))) . ' ' . Time::local($p['finish'])->format('Y') : '<em>en cours</em>' ?></span>
                        <strong><?= e(Batons\Works::daysLabel((int) $p['days'])) ?></strong>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="muted">Aucune période pour l'instant. Un appui sur la tuile en ouvre une.</p>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php endif; ?>

<h2 class="sr">Statistiques</h2>
<?php
$tz = Time::tz();
$nowL = new DateTimeImmutable('now', $tz);
$prevLabel = [
    'today' => 'hier',
    'week'  => 'sem. dern.',
    'month' => ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'][(int) $nowL->modify('first day of last month')->format('n') - 1],
    'year'  => (string) ((int) $nowL->format('Y') - 1),
];
$periodName = ['today' => "aujourd'hui", 'week' => 'cette semaine', 'month' => 'ce mois', 'year' => 'en ' . $nowL->format('Y')];
// Catégories d'œuvres : nombre de bâtons ET nombre d'œuvres différentes (« 14 épisodes · 3 séries »).
$isWorks = $c['kind'] !== 'simple';
$evNoun = ['serie' => ['épisode', 'épisodes'], 'film' => ['visionnage', 'visionnages'], 'arcade' => ['partie', 'parties']][$c['kind']] ?? ['bâton', 'bâtons'];
$wNoun = ['serie' => ['série', 'séries'], 'film' => ['film', 'films'], 'livre' => ['livre', 'livres'], 'jeu' => ['jeu', 'jeux'], 'arcade' => ['jeu', 'jeux']][$c['kind']] ?? ['', ''];
$pl = static fn(int $n, array $w): string => $n . ' ' . ($n > 1 ? $w[1] : $w[0]);
?>
<section class="key-figures">
    <?php if ($stats['last_at'] || !empty($stats['next_at'])): ?>
        <div class="kf-last">
            <?php if ($stats['last_at']): ?>
                <p><span class="kf-n"><?= e(Time::ago($stats['last_at'])) ?></span>
                   <span class="kf-l">dernier bâton, <?= e(Time::longDate(Time::local($stats['last_at']))) ?> à <?= Time::local($stats['last_at'])->format('H:i') ?></span></p>
            <?php endif; ?>
            <?php if (!empty($stats['next_at'])): ?>
                <p><span class="kf-n"><?= e(Time::ago($stats['next_at'])) ?></span>
                   <span class="kf-l">prochain bâton (pas encore compté), <?= e(Time::longDate(Time::local($stats['next_at']))) ?> à <?= Time::local($stats['next_at'])->format('H:i') ?></span></p>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <dl class="kf-periods">
        <?php foreach (['today', 'week', 'month', 'year'] as $p): $pp = $stats['periods'][$p]; ?>
            <div>
                <dt class="kf-l"><?= e($periodName[$p]) ?></dt>
                <dd class="kf-n"><?= e($fmt($pp)) ?></dd>
                <?php if ($isWorks && (int) $pp['n'] > 0): ?>
                    <dd class="kf-w"><?= e('dans ' . $pl((int) $pp['w'], $wNoun)) ?></dd>
                <?php endif; ?>
                <dd class="kf-d"><?= e($prevLabel[$p]) ?> : <?= e($fmt($pp['prev'])) ?><?= $isWorks && (int) $pp['prev']['n'] > 0 ? ' · ' . e($pl((int) $pp['prev']['w'], $wNoun)) : '' ?></dd>
            </div>
        <?php endforeach; ?>
    </dl>
    <div class="kf-sum<?= $isWorks ? ' kf-sum3' : '' ?>">
        <p><span class="kf-n"><?= e($fmt(['n' => $stats['total'], 'v' => $stats['total_value']])) ?></span>
           <span class="kf-l"><?php
                $n = (int) $stats['total'];
                $isSum = $metric === 'sum' && $hasValues;
                $since = $stats['first_at'] ? Time::local($stats['first_at']) : null;
                $sinceTxt = $since ? ', depuis le ' . Time::shortDate($since) . ($since->format('Y') !== $nowL->format('Y') ? ' ' . $since->format('Y') : '') : '';
                $noun = $isWorks ? ($n > 1 ? $evNoun[1] : $evNoun[0]) : 'bâton' . ($n > 1 ? 's' : '');
                echo e(($isSum ? 'au total (' . $n . ' bâton' . ($n > 1 ? 's' : '') . ')' : $noun . ' au total') . $sinceTxt);
           ?></span></p>
        <?php if ($isWorks):
            $nw = (int) $stats['total_works'];
            if ($c['kind'] === 'serie') {
                $bk = ['vue' . ($seriesCount['complete'] > 1 ? 's' : '') . ' en entier' => $seriesCount['complete'], 'en cours' => $seriesCount['open'], 'arrêtée' . ($seriesCount['stopped'] > 1 ? 's' : '') => $seriesCount['stopped']];
            } elseif ($c['kind'] === 'arcade') {
                [$mFromA] = Time::periodUtc('month');
                $recM = Batons\Works::recordsSince($id, $mFromA);
                $bk = $recM > 0 ? [$recM === 1 ? 'record battu ce mois' : 'records battus ce mois' => $recM] : [];
            } elseif ($c['kind'] === 'film') {
                $bk = $n > $nw ? ['visionnage' . ($n - $nw > 1 ? 's' : '') . ' en plus (films revus)' => $n - $nw] : [];
            } else {
                $bk = [($c['kind'] === 'livre' ? 'lu' : 'terminé') . (count($groupsW['done']) > 1 ? 's' : '') => count($groupsW['done']),
                       'en cours' => count($groupsW['open']), 'arrêté' . (count($groupsW['stopped']) > 1 ? 's' : '') => count($groupsW['stopped'])];
            }
            $parts = [];
            foreach ($bk as $lbl => $cnt) {
                if ($cnt > 0) {
                    $parts[] = $cnt . ' ' . $lbl;
                }
            } ?>
            <p><span class="kf-n"><?= $nw ?></span>
               <span class="kf-l"><?= e(($nw > 1 ? $wNoun[1] : $wNoun[0]) . ($parts ? ' : ' . implode(', ', $parts) : '')) ?></span></p>
        <?php endif; ?>
        <p><?php if ($stats['avg_interval'] !== null): ?>
            <span class="kf-n"><?= e(Time::duration($stats['avg_interval'])) ?></span><span class="kf-l">en moyenne entre deux</span>
        <?php else: ?>
            <span class="kf-n">—</span><span class="kf-l">rythme moyen dès 2 bâtons</span>
        <?php endif; ?></p>
    </div>
</section>

<?php if (!empty($stime)): $W = Batons\Works::class;
    // Temps passé devant les séries (v0.46) : périodes en heures, « à voir » des séries en cours, détail par série.
    $tp = $stime['periods'];
    $tCard = static fn(array $a): string => $W::duration($a['min'], $a['approx']);
    $delta = $tp['week']['min'] - $tp['prev_week']['min'];
    $unknown = $tp['year']['unknown']; ?>
<section class="card time-card" aria-labelledby="time-title" style="<?= cvars($c['color']) ?>">
    <h2 id="time-title" class="card-title">Temps passé</h2>
    <dl class="time-figs">
        <div><dt>cette semaine</dt><dd class="tf-n"><?= e($tCard($tp['week'])) ?></dd>
            <?php if ($tp['week']['n'] || $tp['prev_week']['n']): ?><dd class="tf-d<?= $delta > 0 ? ' up' : '' ?>"><?= e(($delta >= 0 ? '+' : '−') . $W::duration(abs($delta))) ?><span class="sr"> par rapport à la semaine dernière</span></dd><?php endif; ?></div>
        <div><dt>ce mois</dt><dd class="tf-n"><?= e($tCard($tp['month'])) ?></dd></div>
        <div><dt>cette année</dt><dd class="tf-n"><?= e($tCard($tp['year'])) ?></dd></div>
        <div><dt>à voir</dt><dd class="tf-n"><?= e($stime['todo']['n'] ? $tCard($stime['todo']) : '—') ?></dd>
            <dd class="tf-d"><?= e(count($stime['open']) ? count($stime['open']) . ' série' . (count($stime['open']) > 1 ? 's' : '') . ' en cours' : 'aucune série en cours') ?></dd></div>
    </dl>
    <?php if ($stime['open']): ?>
        <table class="time-table">
            <caption class="sr">Temps vu et reste à voir par série en cours</caption>
            <thead class="sr"><tr><th scope="col">Série</th><th scope="col">Vu</th><th scope="col">Reste à voir</th></tr></thead>
            <tbody>
            <?php foreach ($stime['open'] as $o): $t = $o['time']; ?>
                <tr><th scope="row"><a href="<?= url('work', from_here(['id' => $id, 'work' => $o['work']['id']])) ?>"><?= e($o['work']['title']) ?></a></th>
                    <td class="muted">vu <?= e($tCard($t['seen'])) ?></td>
                    <td>reste <?= e($tCard($t['left'])) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
    <p class="muted small">Durées des épisodes données par le catalogue ; « ≈ » quand seule une durée type est connue.
        Les séries vues en entier ou arrêtées comptent dans le temps passé, jamais dans « à voir ».<?= $unknown ? ' ' . e($unknown . ' épisode' . ($unknown > 1 ? 's' : '') . ' de cette année sans durée connue.') : '' ?></p>
</section>
<?php endif; ?>

<?php
[$calStart, $calCounts] = Batons\Events::daily($id, 52, (bool) $c['count_future']);
if ($c['periods']) {
    // Jours couverts par une période : au moins le premier niveau de couleur.
    foreach (Batons\Periods::coveredDays(Batons\Periods::list($id)) as $d => $_) {
        $calCounts[$d] = max(1, $calCounts[$d] ?? 0);
    }
}
$calDays = count($calCounts);
$byMonth = [];
foreach ($calCounts as $d => $n) {
    $k = substr($d, 0, 7);
    $byMonth[$k] = ['days' => ($byMonth[$k]['days'] ?? 0) + 1, 'n' => ($byMonth[$k]['n'] ?? 0) + $n];
}
krsort($byMonth);
?>
<section class="card" aria-labelledby="cal-title" style="<?= cvars($c['color']) ?>">
    <h2 id="cal-title" class="card-title">Calendrier <span class="muted small"><?= $calDays ?> jour<?= $calDays > 1 ? 's' : '' ?> <?= $c['periods'] ? 'avec bâton ou en période' : 'avec bâton' ?> sur 12 mois</span></h2>
    <div class="cal-wrap">
        <?= Chart::calendarDays() ?>
        <div class="cal-scroll" data-scroll-end tabindex="0" role="group" aria-label="Calendrier des 12 derniers mois (défilement horizontal)">
            <?= Chart::calendar($calStart, $calCounts) ?>
        </div>
    </div>
    <div class="cal-legend" aria-hidden="true">
        <i class="cal-0"></i><span>aucun</span>
        <?php foreach (Chart::calendarScale($calCounts)['legend'] as $lvl => $lbl): ?><i class="cal-<?= (int) $lvl ?>"></i><span><?= e($lbl) ?></span><?php endforeach; ?>
    </div>
    <div class="sr"><table>
        <caption>Jours avec au moins un bâton, par mois, sur les 12 derniers mois</caption>
        <thead><tr><th scope="col">Mois</th><th scope="col">Jours</th><th scope="col">Bâtons</th></tr></thead>
        <tbody>
        <?php foreach ($byMonth as $ym => $v): ?>
            <tr><th scope="row"><?= e(['janvier','février','mars','avril','mai','juin','juillet','août','septembre','octobre','novembre','décembre'][(int) substr($ym, 5, 2) - 1] . ' ' . substr($ym, 0, 4)) ?></th>
                <td><?= $v['days'] ?></td><td><?= $v['n'] ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$byMonth): ?><tr><td colspan="3">Aucun bâton sur la période.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</section>

<section class="card chart-card" id="graph" aria-labelledby="chart-title" data-chart-card>
    <h2 class="sr" id="chart-title">Graphique</h2>
    <div class="chart-head">
        <nav class="seg" aria-label="Échelle">
            <?php foreach (['day' => '30 jours', 'week' => '12 semaines', 'month' => '12 mois'] as $k => $label): ?>
                <a href="<?= url('category', keep_from(['id' => $id, 'scale' => $k, 'metric' => $metric])) ?>#graph" <?= $scale === $k ? 'aria-current="true"' : '' ?>><?= $label ?></a>
            <?php endforeach; ?>
        </nav>
        <?php if ($c['kind'] === 'serie'): ?>
            <nav class="seg" aria-label="Mesure">
                <a href="<?= url('category', keep_from(['id' => $id, 'scale' => $scale, 'metric' => 'count'])) ?>#graph" <?= $metric !== 'hours' ? 'aria-current="true"' : '' ?>>Épisodes</a>
                <a href="<?= url('category', keep_from(['id' => $id, 'scale' => $scale, 'metric' => 'hours'])) ?>#graph" <?= $metric === 'hours' ? 'aria-current="true"' : '' ?>>Heures</a>
            </nav>
        <?php elseif ($hasValues): ?>
            <nav class="seg" aria-label="Mesure">
                <a href="<?= url('category', keep_from(['id' => $id, 'scale' => $scale, 'metric' => 'count'])) ?>#graph" <?= $metric === 'count' ? 'aria-current="true"' : '' ?>>Nombre</a>
                <a href="<?= url('category', keep_from(['id' => $id, 'scale' => $scale, 'metric' => 'sum'])) ?>#graph" <?= $metric === 'sum' ? 'aria-current="true"' : '' ?>>Somme<?= $c['unit'] ? ' (' . e($c['unit']) . ')' : '' ?></a>
            </nav>
        <?php endif; ?>
    </div>
    <?php $scaleLabel = ['day' => '30 derniers jours', 'week' => '12 dernières semaines', 'month' => '12 derniers mois'][$scale];
    // « Heures » (séries) = une somme en h ; sinon la mesure choisie.
    [$cm, $cu] = $metric === 'hours' ? ['sum', 'h'] : [$metric, $c['unit']]; ?>
    <div aria-hidden="true" data-chart-svg><?= Chart::barsBoth($series, $cm, $c['color'], $cu, $scale) ?></div>
    <?php $avgLabel = Chart::averageLabel($series, $cm, $cu, $scale); ?>
    <p class="chart-legend muted small">
        <?php if ($avgLabel !== ''): ?><span class="avg-key" aria-hidden="true"></span>Moyenne : <?= e($avgLabel) ?> (hors période en cours)<?php endif; ?>
    </p>
    <p class="chart-tip muted small" aria-hidden="true" data-chart-tip>Appuie sur une barre pour voir le détail.</p>
    <div class="sr"><table>
        <caption><?= $metric === 'hours' ? 'Heures regardées' : ($cm === 'sum' ? 'Somme' : 'Nombre de bâtons') ?> sur les <?= $scaleLabel ?></caption>
        <thead><tr><th scope="col">Période</th><th scope="col"><?= $metric === 'hours' ? 'Heures' : ($cm === 'sum' ? 'Somme' . ($c['unit'] ? ' (' . e($c['unit']) . ')' : '') : 'Nombre') ?></th></tr></thead>
        <tbody>
        <?php foreach ($series as $p): ?>
            <tr><th scope="row"><?= e($scale === 'day' ? Time::shortDate($p['date']) : ($scale === 'week' ? Chart::tip('week', $p['date']) : $p['label'] . ' ' . $p['date']->format('Y'))) ?></th>
                <td><?= e(Chart::num($p[$cm])) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</section>

<section aria-labelledby="last-title">
    <h2 id="last-title">Derniers bâtons</h2>
    <?php if (!$events): ?>
        <p class="muted">Aucun bâton pour l'instant.</p>
    <?php else: ?>
        <?php require __DIR__ . '/_event_list.php'; ?>
        <a class="stats-link all-history" href="<?= url('timeline', ['c' => $id]) ?>">
            <?= ui_icon('clock') ?>
            <span class="grow"><span class="stats-main">Tout l'historique dans la Chronologie</span>
                <span class="stats-sub"><?= (int) $stats['total'] ?> bâton<?= (int) $stats['total'] > 1 ? 's' : '' ?>, avec recherche et filtre par dates</span></span>
            <?= ui_icon('chevron') ?>
        </a>
    <?php endif; ?>
</section>

<?php if ($c['kind'] === 'simple'): ?>
    <a class="stats-link" href="<?= url('add', from_here(['id' => $id])) ?>">
        <?= ui_icon('pencil-plus') ?>
        <span class="grow"><span class="stats-main">Ajouter un bâton</span>
            <span class="stats-sub">avec une date, <?= $c['unit'] ? 'une valeur, ' : '' ?>une note</span></span>
        <?= ui_icon('chevron') ?>
    </a>
<?php endif; ?>

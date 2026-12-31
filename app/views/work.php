<?php
use Batons\Time;
use Batons\Works;

$verb = ['serie' => 'un épisode', 'film' => 'un visionnage', 'livre' => 'une lecture', 'jeu' => 'une partie', 'arcade' => 'une partie'][$c['kind']] ?? 'un bâton';
$ratings = array_filter(array_column($events, 'rating'), static fn($r) => $r !== null);
$avg = $ratings ? (int) round(array_sum($ratings) / count($ratings)) : null;
$art = $c['kind'] === 'arcade' ? Works::art($w) : [];
$artImg = static function (string $k, string $alt, string $cls = '') use ($w): string {
    $sz = @getimagesize(Works::artFile((int) $w['id'], $k));
    return '<img' . ($cls ? ' class="' . $cls . '"' : '') . ' src="' . e(art_url($w, $k)) . '" alt="' . e($alt) . '"'
        . ($sz ? ' width="' . $sz[0] . '" height="' . $sz[1] . '"' : '') . ' loading="lazy">';
};
?>
<?php if (in_array('marquee', $art, true)): ?>
    <div class="marquee" aria-hidden="true"><?= $artImg('marquee', '') ?></div>
<?php endif; ?>
<div class="page-head work-head" style="<?= cvars($c['color']) ?>">
    <div class="cat-title">
        <span class="poster md" aria-hidden="true"><?php if (poster_url($w)): ?><img src="<?= e(poster_url($w)) ?>" alt="" width="80" height="120"><?php else: ?><?= icon($c['icon']) ?><?php endif; ?></span>
        <div>
            <h1><?= e($w['title']) ?></h1>
            <p class="muted"><?= e(implode(' · ', array_filter([$w['year'], $w['subtitle']]))) ?></p>
            <p class="small">
                <a href="<?= url('category', from_here(['id' => $c['id']])) ?>"><?= e($c['name']) ?></a>
                · <?= count($events) ?> <?= $c['kind'] === 'arcade' ? 'partie' : 'bâton' ?><?= count($events) > 1 ? 's' : '' ?>
                <?php if ($w['rating'] !== null): ?> · Ma note <?= rating_badge((int) $w['rating']) ?><?php endif; ?>
                <?php if ($avg): ?> · <?= $w['rating'] !== null ? e(Works::SESSION_NOUN[$c['kind']] ?? 'séances') . ' : ' . e(Batons\Chart::num(round(array_sum($ratings) / count($ratings), 1))) . ' en moyenne' : rating_badge($avg) ?><?php endif; ?>
            </p>
        </div>
    </div>
    <div class="head-tools">
        <?= help_box('Comment ça marche', array_filter([
            $c['kind'] === 'serie' ? '<strong>▶ S02E05 vu</strong> : ajoute l\'épisode suivant, vu maintenant.' : null,
            $c['kind'] === 'livre' ? '<strong>J\'ai fini ce livre</strong> (ou <strong>J\'ai fini le tome 1</strong>) : le marque comme lu aujourd\'hui. Ensuite, <strong>Commencer le tome 2</strong>.' : null,
            $c['kind'] === 'jeu' ? '<strong>Partie jouée</strong> : ajoute une partie maintenant.' : null,
            $c['kind'] === 'jeu' ? '<strong>J\'ai fini ce jeu</strong> : le jeu est terminé aujourd\'hui.' : null,
            '<strong>+ Ajouter ' . e($verb) . '…</strong> : pour choisir la date' . ($c['kind'] === 'serie' ? ', l\'épisode' : ($c['kind'] === 'livre' ? ', le tome' : '')) . (in_array($c['kind'], Works::TRACKED, true) ? ', le début ou la fin' : '') . ' et une note sur 10.',
            $c['kind'] !== 'film' ? '<strong>J\'arrête là</strong>' . ($c['kind'] === 'livre' ? ' (ou <strong>Ne pas lire la suite</strong> après un tome fini)' : '') . ' : le titre n\'est plus proposé dans « Continuer ». Un nouveau bâton le fait revenir.' : null,
            '<strong>Ma note</strong> : appuie sur une note de 1 à 10 pour noter l\'œuvre entière ; appuie de nouveau dessus pour la retirer. Elle est distincte des notes données à chaque ' . (Works::SESSION_NOUN[$c['kind']] === 'épisodes' ? 'épisode' : 'séance') . '.',
            '<strong>Carnet</strong> : <strong>Écrire</strong> (ou <strong>Modifier</strong>) ouvre tes notes sur ce titre, avec des chapitres déjà prêts. Une case à cocher se coche directement sur la fiche.',
            '<strong>Corriger</strong> : dans l\'historique, le crayon modifie un bâton, la corbeille le supprime.',
            '<strong>Sur d\'autres sites</strong> : les pastilles sous le titre ouvrent sa page (la loupe indique une recherche du titre).',
        ])) ?>
        <?= close_link(from_url(url('work_add', ['id' => $c['id']])), 'Fermer la fiche') ?>
    </div>
</div>

<?php $wl = Batons\Links::forWork($w, Batons\Auth::id()); ?>
<?php if ($wl['links']): ?>
    <ul class="ext-links" aria-label="Sur d'autres sites">
        <?php foreach ($wl['links'] as $l): ?>
            <li><a class="ext-link" href="<?= e($l['url']) ?>" target="_blank" rel="noopener noreferrer" title="<?= e($l['title']) ?>"><?= e($l['label']) ?><span class="sr"><?= $l['search'] ? ' (recherche du titre, nouvel onglet)' : ' (nouvel onglet)' ?></span><?= ui_icon($l['search'] ? 'search' : 'open') ?></a></li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
<?php if ($wl['watch'] !== null): ?>
    <section class="card watch" aria-labelledby="watch-title">
        <h2 id="watch-title">Où le regarder</h2>
        <?php if ($wl['watch']['names']): ?>
            <p><span class="muted">En abonnement :</span> <?= e(implode(', ', $wl['watch']['names'])) ?></p>
        <?php else: ?>
            <p class="muted">Pas disponible en abonnement en France pour le moment.</p>
        <?php endif; ?>
        <p class="muted small">En France · données JustWatch<?php if ($wl['watch']['link']): ?> · <a href="<?= e($wl['watch']['link']) ?>" target="_blank" rel="noopener noreferrer">détails<span class="sr"> (nouvel onglet)</span></a><?php endif; ?></p>
    </section>
<?php endif; ?>

<?php if ($shots = array_values(array_intersect(['title', 'ingame'], $art))): ?>
    <div class="arcade-shots">
        <?php foreach ($shots as $k): ?><?= $artImg($k, ($k === 'title' ? 'Écran-titre de ' : 'Écran de jeu de ') . $w['title']) ?><?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($w['stopped_at']): ?>
    <section class="card notice" style="<?= cvars($c['color']) ?>">
        <p>Tu as arrêté ce titre le <?= e(Time::longDate(Time::local($w['stopped_at']))) ?> : il n'est plus proposé dans « Continuer ».</p>
        <form method="post" action="<?= url('work_resume', ['id' => $c['id'], 'work' => $w['id']]) ?>">
            <?= csrf() ?>
            <input type="hidden" name="back" value="<?= e(here()) ?>">
            <button class="btn ghost" title="Proposer de nouveau ce titre dans « Continuer »">Reprendre</button>
        </form>
    </section>
<?php endif; ?>

<?php if (in_array($c['kind'], Works::TRACKED, true)): $st = Works::status((int) $w['id'], (int) $c['id']); $ml = Works::milestoneLabels($c['kind']); ?>
    <section class="card game-status" style="<?= cvars($c['color']) ?>" aria-labelledby="st-title">
        <?php $curVol = $c['kind'] === 'livre' ? Works::currentVolume((int) $w['id'], (int) $c['id']) : null; ?>
        <h2 id="st-title" class="card-title">Progression<?= $curVol ? ' · tome ' . $curVol : '' ?></h2>
        <?php if ($st['state'] === 'none'): ?>
            <p class="muted">Pas encore commencé.</p>
        <?php else: ?>
            <dl class="dates">
                <div><dt>Commencé</dt><dd><?= e(Time::longDate(Time::local($st['start']))) ?></dd></div>
                <div><dt><?= $ml['done'] ?></dt><dd><?= $st['finish'] ? e(Time::longDate(Time::local($st['finish']))) : '<span class="muted">en cours</span>' ?></dd></div>
                <div><dt><?= $st['state'] === 'done' ? 'Durée' : 'Depuis' ?></dt><dd class="big"><?= e(Works::daysLabel((int) $st['days'])) ?></dd></div>
            </dl>
        <?php endif; ?>
        <form method="post" action="<?= url('work_mark', ['id' => $c['id'], 'work' => $w['id']]) ?>">
            <?= csrf() ?>
            <input type="hidden" name="back" value="<?= e(here()) ?>">
            <?php if ($st['state'] === 'playing'): ?>
                <input type="hidden" name="milestone" value="finish">
                <?php $finTxt = $curVol ? 'J\'ai fini le tome ' . $curVol : ($c['kind'] === 'livre' ? 'J\'ai fini ce livre' : 'J\'ai fini ce jeu'); ?>
                <button class="btn accent work-act" title="<?= e($curVol ? 'Marque le tome ' . $curVol . ' comme lu aujourd\'hui' : 'Marque ' . ($c['kind'] === 'livre' ? 'le livre comme lu' : 'le jeu comme terminé') . ' aujourd\'hui') ?>"><?= ui_icon('check') ?><span><?= e($finTxt) ?></span></button>
            <?php else: ?>
                <input type="hidden" name="milestone" value="start">
                <button class="btn <?= $st['state'] === 'done' ? 'ghost' : 'accent' ?>" title="<?= $st['state'] === 'done' ? 'Recommence ce titre depuis le début, aujourd\'hui' : 'Marque le début aujourd\'hui' ?>"><?= $st['state'] === 'done' ? 'Recommencer aujourd\'hui' : 'Commencé aujourd\'hui' ?></button>
            <?php endif; ?>
        </form>
        <p class="muted small">Autre date ? « + Ajouter <?= $verb ?>… » puis « <?= e($ml['start']) ?> » ou « <?= e($ml['finish']) ?> », ou modifie le bâton dans l'historique.</p>
    </section>
<?php endif; ?>

<?php if ($c['kind'] === 'livre' && ($vols = Works::volumes((int) $w['id'], (int) $c['id']))): ?>
    <section class="card" aria-labelledby="vol-title">
        <h2 id="vol-title" class="card-title">Tome par tome</h2>
        <ul class="period-list">
            <?php foreach ($vols as $v): ?>
                <li>
                    <span>Tome <?= $v['volume'] ?> · <?= e(Time::shortDate(Time::local($v['start']))) ?>
                        → <?= $v['finish'] ? e(Time::shortDate(Time::local($v['finish']))) : '<em>en cours</em>' ?></span>
                    <strong><?= e(Works::daysLabel((int) $v['days'])) ?></strong>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>

<?php if ($c['kind'] === 'arcade'):
    // Jeu d'arcade : record, moyenne récente, parties, progression ; courbe des scores ; sens du meilleur score.
    $scored = array_values(array_filter($events, static fn($e) => $e['value'] !== null));
    $bestF = Works::best($w, (int) $c['id']);
    $recent = array_slice($scored, 0, 10);
    $avgRecent = $recent ? array_sum(array_column($recent, 'value')) / count($recent) : null;
    [$mFrom] = Time::periodUtc('month');
    $thisMonth = count(array_filter($events, static fn($e) => $e['occurred_at'] >= $mFrom));
    $old = array_values(array_filter($scored, static fn($e) => strtotime($e['occurred_at'] . ' UTC') < time() - 90 * 86400));
    $oldAvg = $old ? array_sum(array_column(array_slice($old, 0, 10), 'value')) / count(array_slice($old, 0, 10)) : null;
    $trend = ($oldAvg && $avgRecent !== null) ? (int) round(($avgRecent - $oldAvg) / $oldAvg * 100) * (!empty($w['score_low']) ? -1 : 1) : null;
    $recordId = $bestF['id'] ?? null; ?>
    <section class="card arcade-figures" style="<?= cvars($c['color']) ?>" aria-labelledby="arc-title">
        <h2 id="arc-title" class="sr">Scores</h2>
        <dl class="kf-periods">
            <div><dt class="kf-l">record<?= $bestF ? ', ' . e(Time::shortDate(Time::local($bestF['at']))) : '' ?></dt><dd class="kf-n"><?= $bestF ? e(Batons\Chart::num($bestF['value'])) : '—' ?></dd></div>
            <div><dt class="kf-l">moyenne des <?= count($recent) ?: 10 ?> dernières</dt><dd class="kf-n"><?= $avgRecent !== null ? e(Batons\Chart::num(round($avgRecent))) : '—' ?></dd></div>
            <div><dt class="kf-l">partie<?= count($events) > 1 ? 's' : '' ?> · <?= $thisMonth ?> ce mois</dt><dd class="kf-n"><?= count($events) ?></dd></div>
            <div><dt class="kf-l">par rapport à il y a 3 mois</dt><dd class="kf-n"><?= $trend !== null ? ($trend > 0 ? '+' : '') . $trend . ' %' : '—' ?></dd></div>
        </dl>
        <?php if (count($scored) >= 2):
            $pts = array_reverse(array_map(static fn($e) => ['at' => $e['occurred_at'], 'value' => $e['value']], $scored)); ?>
            <div aria-hidden="true" data-chart-card>
                <div class="chart-narrow"><?= Batons\Chart::scores($pts, $c['color'], $bestF ? (float) $bestF['value'] : null, 360) ?></div>
                <div class="chart-wide"><?= Batons\Chart::scores($pts, $c['color'], $bestF ? (float) $bestF['value'] : null, 640) ?></div>
                <p class="chart-tip muted small" data-chart-tip>Appuie sur un point pour voir la partie.</p>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php if ($last) { $rateDue = Works::rateDue($w, $c); require __DIR__ . '/_work_rate.php'; } ?>

<div class="actions work-actions" style="<?= cvars($c['color']) ?>">
    <?php if ($last): $n = $next; $back = here(); $hideFinish = true; require __DIR__ . '/_work_actions.php'; endif; ?>
    <?php if ($last && ($sl = Batons\Works::seriesLeft($w, $next))): ?><p class="work-state-line"><?php require __DIR__ . '/_series_left.php'; ?></p><?php endif; ?>
    <?php if ($last && $next === null && ($ssF = Batons\Works::seriesState($w, null))): ?>
        <p class="work-state-line"><?= ui_icon($ssF['state'] === 'complete' ? 'check' : 'clock') ?> <?= e($ssF['label']) ?></p>
    <?php endif; ?>
    <a class="btn <?= $next && $last ? 'ghost' : 'accent' ?>" href="<?= url('work_log', ['id' => $c['id'], 'work' => $w['id']]) ?>"
       title="Ajouter <?= e($verb) ?> en choisissant la date<?= $c['kind'] === 'serie' ? ', l\'épisode' : ($c['kind'] === 'livre' ? ', le tome' : '') ?> ou une note">+ Ajouter <?= $verb ?>…</a>
    <?php if ($last && $c['kind'] !== 'film' && !$w['stopped_at']):
        // Livre en tomes dont le dernier tome est fini : « Ne pas lire la suite » (rangé dans « Lus »), sinon « J'arrête là ».
        $afterTome = $c['kind'] === 'livre' && isset($next['volume']) && isset($st) && $st['state'] === 'done'; ?>
        <form method="post" action="<?= url('work_stop', ['id' => $c['id'], 'work' => $w['id']]) ?>">
            <?= csrf() ?>
            <input type="hidden" name="back" value="<?= e(here()) ?>">
            <button class="btn ghost" title="<?= $afterTome ? 'La suite ne sera plus proposée ; le livre est rangé dans « Lus ». Tu pourras reprendre.' : 'Ne plus proposer ce titre dans « Continuer ». Tu pourras reprendre.' ?>"><?= $afterTome ? 'Ne pas lire la suite' : 'J\'arrête là' ?></button>
        </form>
    <?php endif; ?>
</div>

<?php if ($c['kind'] === 'serie' && $last):
    // Temps (v0.46) : vu, reste à voir (épisodes diffusés), durée d'un épisode, fin estimée à ton rythme.
    $tm = Works::seriesTime($w, (int) $c['id'], $w['stopped_at'] ? null : $next);
    $tot = $tm['seen']['min'] + $tm['left']['min'];
    $pct = $tot > 0 ? (int) round($tm['seen']['min'] / $tot * 100) : 0;
    if ($tm['seen']['n'] > 0 && ($tm['seen']['min'] > 0 || $tm['left']['min'] > 0)): ?>
<section class="card time-card" aria-labelledby="wtime-title" style="<?= cvars($c['color']) ?>">
    <h2 id="wtime-title" class="card-title">Temps</h2>
    <dl class="time-figs">
        <div><dt>vu</dt><dd class="tf-n"><?= e(Works::duration($tm['seen']['min'], $tm['seen']['approx'])) ?></dd>
            <dd class="tf-d"><?= e($tm['seen']['n'] . ' épisode' . ($tm['seen']['n'] > 1 ? 's' : '')) ?></dd></div>
        <div><dt>reste</dt><dd class="tf-n"><?= e($tm['left']['n'] ? Works::duration($tm['left']['min'], $tm['left']['approx']) : '—') ?></dd>
            <dd class="tf-d"><?= e($tm['left']['n'] ? $tm['left']['n'] . ' épisode' . ($tm['left']['n'] > 1 ? 's' : '') . ' diffusé' . ($tm['left']['n'] > 1 ? 's' : '') : ($w['stopped_at'] ? 'arrêtée' : 'à jour')) ?></dd></div>
        <?php if ($tm['avg']): ?><div><dt>par épisode</dt><dd class="tf-n"><?= e(Works::duration($tm['avg'], empty(Works::info($w)['rt']))) ?></dd></div><?php endif; ?>
    </dl>
    <?php if ($tm['left']['n'] > 0 && $tot > 0): ?>
        <div class="time-bar" role="img" aria-label="<?= $pct ?> % de ce qui est diffusé déjà vu"><i style="width: <?= $pct ?>%"></i></div>
        <p class="muted small"><?= $pct ?> % de ce qui est diffusé<?php if ($tm['days']): ?> · fini dans ≈ <?= e(Works::etaLabel($tm['days'])) ?> à ton rythme (<?= e(Batons\Chart::num(round($tm['pace'], 1))) ?> ép./sem.)<?php endif; ?></p>
    <?php endif; ?>
    <?php if ($tm['seen']['unknown']): ?><p class="muted small"><?= e($tm['seen']['unknown'] . ' épisode' . ($tm['seen']['unknown'] > 1 ? 's' : '') . ' sans durée connue (non compté' . ($tm['seen']['unknown'] > 1 ? 's' : '') . ' dans les heures).') ?></p><?php endif; ?>
</section>
<?php endif; endif; ?>

<?php
// Carnet (v0.44) : Markdown rendu ; les cases se cochent ici (envoi doux), le texte se modifie sur sa page.
$nHash = Works::notesHash($w);
$nTodo = Batons\Markdown::todo($w['notes']);
$nUrl = url('work_notes', ['id' => $c['id'], 'work' => $w['id'], 'from' => here()]);
$nHtml = $w['notes'] ? Batons\Markdown::render((string) $w['notes'], static function (int $line, bool $done, string $html) use ($c, $w, $nHash): string {
    return '<form method="post" action="' . url('work_note_toggle', ['id' => $c['id'], 'work' => $w['id']]) . '" data-soft class="md-check-form">'
        . csrf() . '<input type="hidden" name="back" value="' . e(here()) . '"><input type="hidden" name="line" value="' . $line . '">'
        . '<input type="hidden" name="h" value="' . e($nHash) . '">'
        . '<button class="md-check" role="checkbox" aria-checked="' . ($done ? 'true' : 'false') . '" aria-label="' . e(($done ? 'Fait : ' : 'À faire : ') . html_entity_decode(strip_tags($html))) . '">'
        . '<span class="md-box">' . ($done ? ui_icon('check') : '') . '</span></button></form>';
}) : ''; ?>
<section class="card notes-card" aria-labelledby="notes-title" style="<?= cvars($c['color']) ?>">
    <div class="notes-head">
        <h2 id="notes-title">Carnet</h2>
        <?php if ($nTodo): ?><span class="muted small"><?= $nTodo ?> à faire</span><?php endif; ?>
        <a class="btn ghost notes-edit-btn" href="<?= e($nUrl) ?>"><?= ui_icon('pencil') ?> <?= $w['notes'] ? 'Modifier' : 'Écrire' ?><span class="sr"> le carnet</span></a>
    </div>
    <?php if ($nHtml !== ''): ?>
        <div class="md-body"><?= $nHtml ?></div>
        <?php if ($w['notes_at']): ?><p class="muted small notes-date">Modifié le <?= e(Time::longDate(Time::local($w['notes_at']))) ?></p><?php endif; ?>
    <?php else: ?>
        <p class="muted">Ce qu'il reste à faire, tes découvertes, des astuces : note-les ici.</p>
    <?php endif; ?>
</section>

<section>
    <h2>Historique</h2>
    <?php if (!$events): ?>
        <p class="muted">Aucun bâton pour cette œuvre.</p>
    <?php else: ?>
        <?php $events = array_map(static fn($e) => $e + ['color' => $c['color']], $events); $hideWork = true; require __DIR__ . '/_event_list.php'; ?>
    <?php endif; ?>
</section>
<?php if ($c['kind'] === 'arcade'): ?>
    <form class="score-dir" method="post" action="<?= url('work_score_dir', ['id' => $c['id'], 'work' => $w['id']]) ?>">
        <?= csrf() ?>
        <label for="sdir">Meilleur score</label>
        <select id="sdir" name="low">
            <option value="0"<?= empty($w['score_low']) ? ' selected' : '' ?>>le plus haut</option>
            <option value="1"<?= !empty($w['score_low']) ? ' selected' : '' ?>>le plus bas (jeu au temps)</option>
        </select>
        <button class="btn ghost">Enregistrer</button>
    </form>
<?php endif; ?>
<?php if ($art): ?><p class="muted small">Images : <a href="https://adb.arcadeitalia.net" target="_blank" rel="noopener">Arcade Database<span class="sr"> (nouvel onglet)</span></a>.</p><?php endif; ?>
<?php if ($w['source'] === 'rawg'): ?><p class="muted small">Données de jeux : <a href="https://rawg.io" target="_blank" rel="noopener">RAWG<span class="sr"> (nouvel onglet)</span></a>.</p><?php endif; ?>

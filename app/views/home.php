<?php
use Batons\Chart;
use Batons\Time;

$currentGroup = false;
?>
<h1 class="tab-title">Catégories</h1>

<?php if (!$categories): ?>
    <div class="empty">
        <svg class="tally-big" aria-hidden="true" focusable="false" viewBox="0 0 32 32"><g stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M7 7v18M12 7v18M17 7v18M22 7v18"/><path d="M4 21 26 11"/></g></svg>
        <p><strong>Rien à compter pour l'instant.</strong></p>
        <p>Crée une catégorie (« Café », « Arrosage », « Migraine »…), puis appuie sur sa tuile à chaque fois que ça arrive.</p>
        <a class="btn" href="<?= url('category_new') ?>">Créer ma première catégorie</a>
    </div>
<?php endif; ?>

<?php foreach ($categories as $c): ?>
    <?php if ($c['group_name'] !== $currentGroup): ?>
        <?php if ($currentGroup !== false): ?></div><?php endif; ?>
        <?php $currentGroup = $c['group_name']; ?>
        <?php if ($currentGroup !== null || $categories[0]['group_name'] !== null):
            $gLabel = $currentGroup ?? 'Sans groupe'; $gId = (int) ($c['group_id'] ?? 0); ?>
            <div class="group-head">
                <h2 class="group"><?= e($gLabel) ?><?php if ($currentGroup !== null && $c['group_hidden']): ?> <span class="hidden-mark" title="Groupe masqué"><?= ui_icon('eye-off') ?><span class="sr">(masqué)</span></span><?php endif; ?></h2>
                <a class="group-stats" href="<?= url('stats', ['g' => $gId]) ?>#g-<?= $gId ?>"><?= ui_icon('chart') ?>Statistiques<span class="sr"> du groupe <?= e($gLabel) ?></span></a>
            </div>
        <?php endif; ?>
        <div class="grid">
    <?php endif; ?>

    <div class="tile" id="t-<?= (int) $c['id'] ?>" style="<?= cvars($c['color']) ?>; <?= e(Batons\Theme::tileVars($c['color'])) ?>">
        <?php if ($c['kind'] !== 'simple'):
            $lastEv = $c['last_event_id'] ? Batons\Events::find($uid, (int) $c['last_event_id']) : null; ?>
        <a class="tap" href="<?= url('work_add', ['id' => $c['id']]) ?>">
            <span class="icon" aria-hidden="true"><?= icon($c['icon']) ?></span>
            <span class="name"><span class="sr">Ajouter à </span><?= e($c['name']) ?><?php if ($c['hidden']): ?> <span class="hidden-mark" title="Catégorie masquée"><?= ui_icon('eye-off') ?><span class="sr">(masquée)</span></span><?php endif; ?></span>
            <span class="meta">
                <?php if ($lastEv && $lastEv['work_title']): ?>
                    <span class="sr">dernier : </span><span class="meta-work"><?= e(trim($lastEv['work_title'] . ' ' . Batons\Works::progress($lastEv['season'], $lastEv['episode'], $lastEv['volume']))) ?></span>
                    <?= e(Time::ago($lastEv['occurred_at'])) ?>
                <?php else: ?>
                    <?= e(Time::ago($c['last_at'])) ?>
                <?php endif; ?>
            </span>
        </a>
        <?php else: ?>
        <form method="post" action="<?= url('tap') ?>" data-soft>
            <?= csrf() ?>
            <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
            <button class="tap">
                <span class="icon" aria-hidden="true"><?= icon($c['icon']) ?></span>
                <span class="name"><span class="sr">Ajouter un bâton : </span><?= e($c['name']) ?><?php if ($c['hidden']): ?> <span class="hidden-mark" title="Catégorie masquée"><?= ui_icon('eye-off') ?><span class="sr">(masquée)</span></span><?php endif; ?></span>
                <span class="meta">
                    <?php
                    // Catégorie « périodes » : l'état (en cours / fini) et la durée, pas le nombre de bâtons du jour.
                    $lastP = $c['periods'] ? (Batons\Periods::list((int) $c['id'])[0] ?? null) : null; ?>
                    <?php if ($lastP && $lastP['finish'] === null): ?>
                        <span class="p-dot" aria-hidden="true"></span><b>En cours</b> · depuis <?= e(Batons\Periods::shortDuration($lastP['start'])) ?><span class="sr"> ; activer pour terminer</span>
                    <?php elseif ($lastP): ?>
                        Fini <?= e(Time::ago($lastP['finish'])) ?><br>a duré <b><?= e(Batons\Periods::shortDuration($lastP['start'], $lastP['finish'])) ?></b><span class="sr"> ; activer pour commencer une nouvelle période</span>
                    <?php elseif ($c['periods']): ?>
                        <?php if ($c['last_at']): ?><span class="sr">dernier bâton </span><?php endif; ?><?= e(Time::ago($c['last_at'])) ?><span class="sr"> ; activer pour commencer</span>
                    <?php elseif ((int) $c['today_count'] > 0): ?>
                        <b><?= (int) $c['today_count'] ?></b> aujourd'hui<?php if ($c['unit'] && $c['today_sum'] !== null): ?> · <?= e(Chart::num($c['today_sum']) . ' ' . $c['unit']) ?><?php endif; ?>
                    <?php else: ?>
                        <?php if ($c['last_at']): ?><span class="sr">dernier bâton </span><?php endif; ?><?= e(Time::ago($c['last_at'])) ?>
                    <?php endif; ?>
                </span>
            </button>
        </form>
        <?php endif; ?>
        <?php if ($c['kind'] === 'simple'): ?>
        <a class="more" href="<?= url('add', ['id' => $c['id'], 'from' => url() . '#t-' . (int) $c['id']]) ?>" title="Saisir avec une date, une valeur ou une note">
            <?= ui_icon('pencil-plus') ?><span class="sr">Saisie détaillée : <?= e($c['name']) ?></span>
        </a>
        <?php else: ?>
        <a class="more" href="<?= url('work_add', ['id' => $c['id']]) ?>" title="Ajouter (recherche ou saisie à la main)">
            <?= ui_icon('pencil-plus') ?><span class="sr">Saisie détaillée : <?= e($c['name']) ?></span>
        </a>
        <?php endif; ?>
    </div>
<?php endforeach; ?>
<?php if ($currentGroup !== false): ?></div><?php endif; ?>

<?php if ($categories): ?>
    <div class="home-actions">
        <a class="act-btn" href="<?= url('category_new') ?>"><?= ui_icon('plus') ?>Nouvelle catégorie</a>
        <?php if (count($categories) > 1): ?>
            <a class="act-btn" href="<?= url('category_order') ?>"><?= ui_icon('reorder') ?>Réorganiser</a>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($archivedCount): ?>
    <p class="muted center"><a href="<?= url('archives') ?>"><?= $archivedCount ?> catégorie<?= $archivedCount > 1 ? 's' : '' ?> archivée<?= $archivedCount > 1 ? 's' : '' ?></a></p>
<?php endif; ?>

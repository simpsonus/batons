<?php
// Onglet Statistiques : consultation. Une ligne par catégorie (résumé), rangées par groupe comme l'accueil.
// ?g=ID (0 = sans groupe) : ce groupe déplié, les autres repliés (lien « Statistiques » d'un groupe de l'accueil).
$byGroup = [];
foreach ($categories as $c) {
    $gid = (int) ($c['group_id'] ?? 0);
    $byGroup[$gid] ??= ['name' => $c['group_name'] ?? 'Sans groupe', 'hidden' => (bool) $c['group_hidden'], 'cats' => []];
    $byGroup[$gid]['cats'][] = $c;
}
$single = count($byGroup) === 1;
?>
<h1 class="tab-title">Statistiques</h1>

<?php if (!$categories): ?>
    <p class="muted">Pas encore de catégorie : crée-en une depuis l'onglet Catégories.</p>
<?php endif; ?>

<?php foreach ($byGroup as $gid => $g): ?>
    <details class="stats-group" id="g-<?= $gid ?>" <?= $focus === null || $focus === $gid || $single ? 'open' : '' ?>>
        <summary><?= ui_icon('chevron') ?><span class="sg-name"><?= e($g['name']) ?></span>
            <span class="muted small"><?= count($g['cats']) ?> catégorie<?= count($g['cats']) > 1 ? 's' : '' ?></span></summary>
        <ul class="stats-list">
            <?php foreach ($g['cats'] as $c): ?>
                <li style="<?= cvars($c['color']) ?>">
                    <a href="<?= url('category', from_here(['id' => $c['id']])) ?>">
                        <span class="icon sm" aria-hidden="true"><?= icon($c['icon']) ?></span>
                        <span class="sl-name"><?= e($c['name']) ?><?php if ($c['hidden']): ?> <span class="hidden-mark" title="Catégorie masquée"><?= ui_icon('eye-off') ?><span class="sr">(masquée)</span></span><?php endif; ?></span>
                        <span class="sl-sum"><span class="sr"> : </span><?= e($c['summary']) ?></span>
                        <?= ui_icon('chevron') ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    </details>
<?php endforeach; ?>

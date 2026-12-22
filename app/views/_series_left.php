<?php
// Épisodes restants d'une série (v0.45) : « Saison 2 · 6 restants · 16 en tout » + barre de la saison
// (un trait par épisode : vus, prochain, restants ; jauge continue au-delà de 24 épisodes). $sl = Works::seriesLeft().
if (empty($sl)) {
    return;
}
$slText = 'Saison ' . $sl['season'] . ' · ' . ($sl['left'] === 1 ? 'dernier épisode' : $sl['left'] . ' restants');
$slMore = $sl['total'] > $sl['left'] ? $sl['total'] . ' en tout' : '';
?>
<span class="series-left">
    <span class="muted small"><?= e($slText) ?><?php if ($slMore): ?> <span class="series-total">· <?= e($slMore) ?></span><?php endif; ?></span>
    <span class="season-bar<?= $sl['count'] > 24 ? ' gauge' : '' ?>" role="img"
          aria-label="<?= e($sl['seen'] . ' épisode' . ($sl['seen'] > 1 ? 's' : '') . ' vu' . ($sl['seen'] > 1 ? 's' : '') . ' sur ' . $sl['count'] . ' dans la saison ' . $sl['season'] . ($slMore ? ', ' . $sl['total'] . ' épisodes restants dans la série' : '')) ?>">
        <?php if ($sl['count'] > 24): ?>
            <i class="seen" style="width: <?= round($sl['seen'] / $sl['count'] * 100, 1) ?>%"></i>
        <?php else: for ($i = 1; $i <= $sl['count']; $i++): ?><i class="<?= $i <= $sl['seen'] ? 'seen' : ($i === $sl['seen'] + 1 ? 'next' : '') ?>"></i><?php endfor; endif; ?>
    </span>
</span>

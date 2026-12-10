<?php
// Saisie détaillée d'un bâton (catégorie simple) : quand, valeur, début/fin de période, note. Pas de statistiques ici :
// elles sont dans l'onglet Statistiques (lien en bas).
use Batons\Time;

$id = (int) $c['id'];
$closeTo = from_url(url() . '#t-' . $id);
$showValue = (string) $c['unit'] !== '' || $lastValue !== null;
?>
<div class="page-head cat-head" style="<?= cvars($c['color']) ?>">
    <div class="cat-title">
        <span class="icon big" aria-hidden="true"><?= icon($c['icon']) ?></span>
        <div><h1><?= e($c['name']) ?></h1><p class="muted">Ajouter un bâton</p></div>
    </div>
    <div class="head-tools"><?= close_link($closeTo, 'Fermer sans ajouter') ?></div>
</div>

<form class="card add-form" method="post" action="<?= url('event_add') ?>" style="<?= cvars($c['color']) ?>">
    <?= csrf() ?>
    <input type="hidden" name="category_id" value="<?= $id ?>">
    <input type="hidden" name="back" value="<?= e($closeTo) ?>">

    <fieldset class="when">
        <legend>Quand</legend>
        <div class="kind-choice">
            <?php foreach (['now' => 'Maintenant', 'yesterday' => 'Hier', 'other' => 'Autre date…'] as $k => $label): ?>
                <label class="chip wide"><input type="radio" name="when" value="<?= $k ?>"<?= $k === 'now' ? ' checked' : '' ?>><span><?= $label ?></span></label>
            <?php endforeach; ?>
        </div>
        <label class="when-other">Date et heure
            <input type="datetime-local" name="occurred_at" value="<?= e(Time::toLocalInput()) ?>">
        </label>
    </fieldset>

    <?php if ($c['periods']): ?>
        <fieldset>
            <legend>Ce bâton marque</legend>
            <div class="kind-choice">
                <?php $def = $openPeriod ? 'finish' : 'start';
                foreach (['start' => 'Le début', 'finish' => 'La fin', '' => 'Un bâton simple'] as $k => $label): ?>
                    <label class="chip wide"><input type="radio" name="milestone" value="<?= $k ?>" <?= $k === $def ? 'checked' : '' ?>><span><?= $label ?></span></label>
                <?php endforeach; ?>
            </div>
            <?php if ($openPeriod): ?><p class="muted small">Une période est en cours depuis <?= e(Batons\Periods::shortDuration($openPeriod['start'])) ?>.</p><?php endif; ?>
        </fieldset>
    <?php endif; ?>

    <?php if ($showValue): ?>
        <label class="value-field">Valeur<?= $c['unit'] ? ' (' . e($c['unit']) . ')' : '' ?> <span class="muted">facultatif</span>
            <input type="text" name="value" inputmode="decimal" autocomplete="off" placeholder="ex. 2,5"
                   value="<?= $lastValue !== null ? e(str_replace('.', ',', rtrim(rtrim(sprintf('%.2f', $lastValue), '0'), '.'))) : '' ?>"<?= $lastValue !== null ? ' aria-describedby="v-help"' : '' ?>>
        </label>
        <?php if ($lastValue !== null): ?><p class="muted small field-help" id="v-help">Dernière valeur proposée : modifie-la si besoin.</p><?php endif; ?>
    <?php endif; ?>

    <label>Note <span class="muted">facultatif</span>
        <input type="text" name="note" maxlength="500" autocomplete="off">
    </label>
    <button class="btn accent big-btn">Ajouter le bâton</button>
</form>

<a class="stats-link" href="<?= url('category', from_here(['id' => $id])) ?>">
    <?= ui_icon('chart') ?>
    <span class="grow"><span class="stats-main">Statistiques et historique</span>
        <span class="stats-sub">chiffres, calendrier, graphique, bâtons passés</span></span>
    <?= ui_icon('chevron') ?>
</a>

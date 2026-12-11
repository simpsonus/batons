<?php
// Liens des fiches : sites ajoutés aux fiches d'œuvres, par type, + site de solutions (jeux) + « Où le regarder ».
use Batons\Links;

$kinds = ['film' => ['Films', 'film'], 'serie' => ['Séries', 'tv'], 'livre' => ['Livres', 'book'], 'arcade' => ['Arcade', 'gamepad']];
$closeTo = from_url(url());
?>
<div class="page-head">
    <h1>Liens des fiches</h1>
    <div class="head-tools"><?= close_link($closeTo, 'Fermer') ?></div>
</div>

<p class="muted">Le lien vers le catalogue d'où vient l'œuvre est toujours affiché. Choisis les liens à ajouter.
    <?= ui_icon('open') ?> = page de l'œuvre, <?= ui_icon('search') ?> = recherche du titre sur le site.</p>

<form method="post" action="<?= url('links') ?>" class="links-form">
    <?= csrf() ?>
    <input type="hidden" name="back" value="<?= e(here()) ?>">

    <?php foreach (Links::OPTIONS as $kind => $sites): ?>
        <fieldset class="card">
            <legend><?= e($kinds[$kind][0]) ?></legend>
            <div class="kind-choice">
                <?php foreach ($sites as $k => $label): ?>
                    <label class="chip wide"><input type="checkbox" name="links[<?= $kind ?>][]" value="<?= e($k) ?>"<?= in_array($k, $chosen[$kind], true) ? ' checked' : '' ?>><span><?= e($label) ?></span></label>
                <?php endforeach; ?>
            </div>
        </fieldset>
    <?php endforeach; ?>

    <fieldset class="card">
        <legend>Jeux vidéo</legend>
        <label for="l-sol">Solutions</label>
        <select id="l-sol" name="solutions">
            <?php foreach (Links::SOLUTIONS as $k => $label): ?>
                <option value="<?= e($k) ?>"<?= $k === $solutions ? ' selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
    </fieldset>

    <fieldset class="card">
        <legend>Où le regarder</legend>
        <div class="check">
            <input type="checkbox" name="watch" value="1" id="l-watch"<?= $watch ? ' checked' : '' ?> aria-describedby="l-watch-help">
            <label for="l-watch">Afficher les plateformes en abonnement sur les fiches de films et de séries</label>
        </div>
        <p class="muted small" id="l-watch-help">Pour la France, d'après JustWatch (via TMDB).
            <?= $hasKey ? '' : '<strong>Nécessite une clé TMDB</strong> (Menu › Compte).' ?></p>
    </fieldset>

    <div class="form-actions">
        <button class="btn accent">Enregistrer</button>
        <a class="btn ghost" href="<?= e($closeTo) ?>">Annuler</a>
    </div>
</form>

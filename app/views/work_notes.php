<?php
// Carnet d'une œuvre (v0.44) : Markdown, barre de mise en forme et aperçu en direct (app.js) ; sans JS :
// zone de texte simple et bouton « Aperçu » qui renvoie la page avec le rendu.
$fiche = from_url(url('work', ['id' => $c['id'], 'work' => $w['id']]));
?>
<div class="page-head" style="<?= cvars($c['color']) ?>">
    <div>
        <h1>Carnet</h1>
        <p class="muted"><?= e($w['title']) ?></p>
    </div>
    <div class="head-tools">
        <?= help_box('Mise en forme', [
            '<strong>Titre</strong> : <code>## Astuces</code> en début de ligne.',
            '<strong>Case à cocher</strong> : <code>- [ ] Battre le boss</code> ; tu la coches ensuite directement sur la fiche.',
            '<strong>Liste</strong> : <code>- </code> en début de ligne.',
            '<strong>Gras</strong> : <code>**mot**</code>, <strong>italique</strong> : <code>*mot*</code>.',
            '<strong>Lien</strong> : colle l\'adresse, ou <code>[texte](https://…)</code>.',
        ], 'Les boutons au-dessus du texte écrivent ces signes à ta place.', 'Un chapitre sans texte n\'apparaît pas sur la fiche.') ?>
        <?= close_link($fiche, 'Fermer sans enregistrer') ?>
    </div>
</div>

<form class="card notes-form" method="post" action="<?= url('work_notes', keep_from(['id' => $c['id'], 'work' => $w['id']])) ?>" data-notes style="<?= cvars($c['color']) ?>">
    <?= csrf() ?>
    <input type="hidden" name="back" value="<?= e($fiche) ?>">
    <div class="notes-tools">
        <div class="seg notes-seg" role="group" aria-label="Affichage" data-notes-seg hidden>
            <button type="button" aria-pressed="true" data-notes-tab="text">Texte</button>
            <button type="button" aria-pressed="false" data-notes-tab="preview">Aperçu</button>
        </div>
        <div class="md-toolbar" role="toolbar" aria-label="Mise en forme" data-md-toolbar hidden>
            <button type="button" data-md="h" aria-label="Titre de chapitre" title="Titre de chapitre">Titre</button>
            <button type="button" data-md="b" aria-label="Gras" title="Gras"><strong>G</strong></button>
            <button type="button" data-md="i" aria-label="Italique" title="Italique"><em>I</em></button>
            <button type="button" data-md="ul" aria-label="Liste" title="Liste">• Liste</button>
            <button type="button" data-md="task" aria-label="Case à cocher" title="Case à cocher"><?= ui_icon('checkbox') ?> Case</button>
            <button type="button" data-md="link" aria-label="Lien" title="Lien">Lien</button>
        </div>
    </div>
    <div class="notes-panes">
        <div class="notes-edit">
            <label for="notes" class="sr">Texte du carnet</label>
            <textarea id="notes" name="notes" rows="18" spellcheck="true" autocapitalize="sentences" data-notes-text><?= e($text) ?></textarea>
        </div>
        <div class="notes-preview md-body" data-notes-preview aria-live="polite"<?= $preview ? '' : ' hidden' ?>>
            <p class="sr">Aperçu :</p>
            <?= $preview ? (Batons\Markdown::render($text, null, 2) ?: '<p class="muted">Rien à afficher pour l\'instant.</p>') : '' ?>
        </div>
    </div>
    <div class="actions">
        <button class="btn accent">Enregistrer</button>
        <button class="btn ghost" name="do" value="preview" data-nojs-only>Aperçu</button>
        <a class="btn ghost" href="<?= e($fiche) ?>">Annuler</a>
    </div>
</form>

<?php
// Note de l'œuvre (v0.49) : 10 pastilles, envoi doux ; la note choisie est pressée (aria-pressed), la rechoisir la retire.
// $w, $c ; $rateDue = note finale proposée (titre + « Plus tard »).
$cur = $w['rating'] !== null ? (int) $w['rating'] : null;
$finalQ = [
    'serie' => $w['stopped_at'] ? 'Tu t\'es arrêté là. Quelle note pour la série ?' : 'Tu as vu toute la série. Quelle note lui donnes-tu ?',
    'livre' => $w['stopped_at'] ? 'Tu t\'es arrêté là. Quelle note pour ce livre ?' : 'Livre terminé. Quelle note lui donnes-tu ?',
    'jeu'   => $w['stopped_at'] ? 'Tu t\'es arrêté là. Quelle note pour ce jeu ?' : 'Jeu terminé. Quelle note lui donnes-tu ?',
][$c['kind']] ?? 'Quelle note lui donnes-tu ?';
?>
<section class="<?= $rateDue ? 'card rate-ask' : 'rate-row' ?>" aria-labelledby="rate-title" style="<?= cvars($c['color']) ?>">
    <h2 id="rate-title" class="<?= $rateDue ? 'card-title' : 'rate-label' ?>"><?= $rateDue ? e($finalQ) : 'Ma note' ?></h2>
    <form method="post" action="<?= url('work_rate', ['id' => $c['id'], 'work' => $w['id']]) ?>" data-soft class="rate-form">
        <?= csrf() ?>
        <input type="hidden" name="back" value="<?= e(here()) ?>">
        <div class="rate-chips" role="group" aria-label="Note sur 10">
            <?php for ($i = 1; $i <= 10; $i++): ?>
                <button class="rate-chip" name="rating" value="<?= $i ?>" aria-pressed="<?= $cur === $i ? 'true' : 'false' ?>"
                        title="<?= $cur === $i ? 'Retirer la note' : 'Noter ' . $i . ' sur 10' ?>"><?= $i ?><span class="sr"> sur 10</span></button>
            <?php endfor; ?>
        </div>
        <?php if ($rateDue): ?><button class="btn ghost rate-later" name="do" value="later">Plus tard</button><?php endif; ?>
    </form>
</section>

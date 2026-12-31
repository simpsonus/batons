<?php
use Batons\Catalog;
use Batons\Works;

$kindLabel = ['film' => 'un film', 'serie' => 'une série', 'livre' => 'un livre', 'jeu' => 'un jeu', 'arcade' => 'un jeu'][$c['kind']];
?>
<div class="page-head cat-head" style="<?= cvars($c['color']) ?>">
    <div class="cat-title">
        <span class="icon big" aria-hidden="true"><?= icon($c['icon']) ?></span>
        <h1><?= e($c['name']) ?></h1>
        <?= help_box('Comment ça marche', [
    'serie' => [
        '<strong>Une nouvelle série</strong> : cherche son titre, choisis-la dans les résultats, indique la saison et l\'épisode (par exemple S3 E7 si tu en es là), puis « J\'ai vu cet épisode ».',
        '<strong>L\'épisode suivant</strong> : dans « Continuer », choisis « ▶ S02E05 vu ».',
    ],
    'film' => [
        '<strong>Un film vu</strong> : cherche son titre, choisis-le dans les résultats, puis « J\'ai vu ce film ». La note sur 10 est facultative.',
        '<strong>Vu un autre jour</strong> : change la date sur ce même écran avant « J\'ai vu ce film ».',
        '<strong>Un film déjà vu</strong> : choisis « Statistiques et historique » en bas de cet écran, puis son titre.',
    ],
    'livre' => [
        '<strong>Un nouveau livre</strong> : cherche son titre, choisis-le dans les résultats, puis « J\'ai commencé ce livre ».',
        '<strong>Livre terminé</strong> : dans « Continuer », choisis « J\'ai fini ce livre » (ou « J\'ai fini le tome 1 »).',
        '<strong>Le tome suivant</strong> : « Commencer le tome 2 » apparaît dès que le tome 1 est fini. Le message qui s\'affiche le propose aussi.',
        '<strong>Pas envie de la suite</strong> : ouvre la fiche du livre (son titre), puis « Ne pas lire la suite ».',
    ],
    'jeu' => [
        '<strong>Un nouveau jeu</strong> : cherche son titre, choisis-le dans les résultats, puis « J\'ai commencé ce jeu ».',
        '<strong>Une partie</strong> : dans « Continuer », choisis « Partie jouée ».',
        '<strong>Jeu terminé</strong> : choisis « J\'ai fini ce jeu ». La durée depuis le début est calculée.',
        '<strong>Tu abandonnes</strong> : ouvre la fiche du jeu (son titre), puis « J\'arrête là ».',
    ],
    'arcade' => [
        '<strong>Un nouveau jeu</strong> : cherche son titre, choisis-le dans les résultats, puis indique ton score et « Ajouter la partie ».',
        '<strong>Une partie</strong> : dans « Continuer », tape le score à côté du jeu, puis « Ajouter la partie ». Le score est facultatif.',
        '<strong>Un record</strong> : le message l\'annonce dès qu\'un score dépasse le meilleur. Pour un jeu au temps, choisis « le plus bas » en bas de sa fiche.',
        '<strong>La plateforme</strong> (borne, MiSTer…) : sur la fiche, « + Ajouter une partie… ». Elle est reprise pour les parties suivantes.',
    ],
][$c['kind']] + ['x' => $c['kind'] === 'film' ? null : '<strong>Un autre jour</strong> : ouvre la fiche du titre, puis « + Ajouter… » et choisis la date.',
                 'y' => '<strong>Une erreur ?</strong> Choisis « Annuler » dans le message qui s\'affiche juste après.']) ?>
    </div>
    <div class="head-tools"><?= close_link(url(), 'Fermer (retour aux catégories)') ?></div>
</div>

<?php if ($continue): ?>
    <section class="card" style="<?= cvars($c['color']) ?>" aria-labelledby="cont-title">
        <h2 id="cont-title" class="card-title">Continuer</h2>
        <ul class="work-list">
            <?php foreach ($continue as $item): $w = $item['work']; $n = $item['next']; ?>
                <li>
                    <span class="poster sm" aria-hidden="true"><?php if (poster_url($w)): ?><img src="<?= e(poster_url($w)) ?>" alt="" width="46" height="69"><?php else: ?><?= icon($c['icon']) ?><?php endif; ?></span>
                    <span class="work-text">
                        <a class="work-title" href="<?= url('work', from_here(['id' => $c['id'], 'work' => $w['id']])) ?>"><?= e($w['title']) ?></a>
                        <?php
                        $stC = in_array($c['kind'], Works::TRACKED, true) ? Works::status((int) $w['id'], (int) $c['id']) : null;
                        $volC = $c['kind'] === 'livre' ? Works::currentVolume((int) $w['id'], (int) $c['id']) : null;
                        ?>
                        <?php $dC = (int) ($stC['days'] ?? 0); $sinceC = $dC === 0 ? 'commencé aujourd\'hui' : 'commencé il y a ' . Works::daysLabel($dC); ?>
                        <span class="muted small"><?php if ($stC && $stC['state'] === 'playing'): ?><?= e($volC ? 'Tome ' . $volC . ' · ' . $sinceC : ucfirst($sinceC)) ?><?php elseif (isset($n['uptodate'])): ?><?= e($n['uptodate']) ?><?php elseif ($c['kind'] === 'arcade'): $bA = Works::best($w, (int) $c['id']); ?><?= e(($bA ? 'record ' . Batons\Chart::num($bA['value']) . ' · ' : '') . 'dernière partie ' . Batons\Time::ago($w['last_at'])) ?><?php elseif ($c['kind'] === 'serie' && ($sl = Works::seriesLeft($w, $n))): ?><?php elseif ($stC && $stC['state'] === 'done'): ?><?= e(($volC ? 'Tome ' . $volC . ' lu' : ($c['kind'] === 'livre' ? 'Lu' : 'Terminé')) . ' le ' . Batons\Time::shortDate(Batons\Time::local($stC['finish']))) ?><?php else: ?>dernier : <?= e(Batons\Time::ago($w['last_at'])) ?><?php endif; ?></span>
                        <?php if (!empty($sl)) { require __DIR__ . '/_series_left.php'; } $sl = null; ?>
                        <?php if ($tdC = Batons\Markdown::todo($w['notes'] ?? null)): ?><span class="muted small work-todo"><?= ui_icon('checkbox') ?> <?= $tdC ?> à faire</span><?php endif; ?>
                    </span>
                    <?php $back = here(); require __DIR__ . '/_work_actions.php'; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>
<?php if (!empty($toRate)): ?>
    <p class="to-rate muted small" style="<?= cvars($c['color']) ?>"><?= ui_icon('star') ?> À noter :
        <?php foreach ($toRate as $i => $tr): ?><?= $i ? ', ' : '' ?><a href="<?= url('work', from_here(['id' => $c['id'], 'work' => $tr['id']])) ?>#rate-title"><?= e($tr['title']) ?></a><?php endforeach; ?>
    </p>
<?php endif; ?>

<section class="card" aria-labelledby="search-title">
    <h2 id="search-title" class="card-title">Ajouter <?= $kindLabel ?></h2>
    <?php if (!$sources): ?>
        <p class="muted">La recherche <?= ['jeu' => 'de jeux demande une clé RAWG', 'arcade' => 'de jeux d\'arcade demande une clé Gaming History'][$c['kind']] ?? 'de films demande une clé TMDB' ?> gratuite :
            <a href="<?= url('account') ?>">Menu › Compte › Catalogues</a>. En attendant, saisis le titre à la main.</p>
    <?php else: ?>
        <form method="get" action="./" role="search" data-work-search>
            <input type="hidden" name="r" value="work_add">
            <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
            <?php $phW = ['livre' => 'Titre ou auteur', 'film' => 'Titre du film', 'serie' => 'Titre de la série', 'jeu' => 'Titre du jeu', 'arcade' => 'Titre du jeu'][$c['kind']]; ?>
            <label for="work-q" class="sr">Rechercher <?= $kindLabel ?> : <?= e(mb_strtolower($phW)) ?></label>
            <div class="search-row">
                <span class="work-q">
                    <?= ui_icon('search') ?>
                    <input type="search" id="work-q" name="q" value="<?= e($q) ?>" autocomplete="off" autocorrect="off" spellcheck="false"
                           enterkeyhint="search" placeholder="<?= e($phW) ?>" <?= $continue ? '' : 'autofocus' ?>>
                    <button type="button" class="work-q-clear" data-work-clear aria-label="Effacer la recherche" hidden><?= ui_icon('close') ?></button>
                </span>
                <button class="btn" data-work-submit>Chercher</button>
            </div>
        </form>
        <div data-work-results aria-live="polite">
            <?php require __DIR__ . '/_work_results.php'; ?>
        </div>
        <p class="muted small work-src"><?php if ($c['kind'] === 'arcade'): ?>Recherche dans la liste des jeux MAME, sur ton serveur (titre ou nom de ROM). Images : Arcade Database.<?php else: ?>Recherche envoyée à <?= e(preg_replace('/, ([^,]+)$/', ' et $1', implode(', ', $sources))) ?>.<?php endif; ?>
            <?php if (in_array('TMDB', $sources, true)): ?>Ce produit utilise l'API TMDB mais n'est ni approuvé ni certifié par TMDB.<?php endif; ?>
            <?php if (in_array('RAWG', $sources, true)): ?>Données de jeux : <a href="https://rawg.io" target="_blank" rel="noopener">RAWG<span class="sr"> (nouvel onglet)</span></a>.<?php endif; ?></p>
    <?php endif; ?>

    <details class="manual" <?= !$sources || ($q !== '' && !$results) ? 'open' : '' ?>>
        <summary class="btn ghost manual-btn"><?= ui_icon('down') ?><span>Pas trouvé ? Saisir à la main</span></summary>
        <form method="post" action="<?= url('work_manual', ['id' => $c['id']]) ?>">
            <?= csrf() ?>
            <div class="row">
                <label>Titre
                    <input type="text" name="title" value="<?= e($q) ?>" maxlength="200" required>
                </label>
                <label><?= $c['kind'] === 'livre' ? 'Auteur' : (in_array($c['kind'], ['jeu', 'arcade'], true) ? ($c['kind'] === 'arcade' ? 'Éditeur' : 'Plateforme') : 'Précision') ?> <span class="muted">facultatif</span>
                    <input type="text" name="subtitle" maxlength="200">
                </label>
            </div>
            <button class="btn ghost">Continuer</button>
        </form>
    </details>
</section>

<a class="stats-link" href="<?= url('category', from_here(['id' => $c['id']])) ?>">
    <?= ui_icon('chart') ?>
    <span class="grow"><span class="stats-main">Statistiques et historique</span>
        <span class="stats-sub"><?= ['film' => 'tous les films', 'serie' => 'toutes les séries', 'livre' => 'tous les livres', 'jeu' => 'tous les jeux', 'arcade' => 'tous les jeux'][$c['kind']] ?>, calendrier</span></span>
    <?= ui_icon('chevron') ?>
</a>

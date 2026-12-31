# CLAUDE.md — contexte du projet Bâtons

Ce fichier donne le cadre du projet à toute session de Claude (ou à tout contributeur).
Le tenir à jour quand une décision change.

## L'idée

**Bâtons** est une application web auto-hébergée dans l'esprit de *Chronicling* (iOS) :
« compter et dater tout ce qui compte ». Des **catégories** (Café, Arrosage, Migraine…) et des
**bâtons** (événements datés, avec valeur numérique et note facultatives). Un tap sur une tuile = un bâton
maintenant. Chaque catégorie a ses statistiques, un graphique et son historique.

Le nom vient des bâtons qu'on trace pour compter (IIII barrés). Slug technique : `batons` (sans accent).

## Décisions d'architecture (à respecter)

- **PHP 8.3 sans framework**, sans Composer obligatoire. Autoloader maison dans `app/src/bootstrap.php`.
  Style « vieille garde » assumé : lisible, peu de magie.
- **PDO + SQLite** par défaut (mode WAL). SQL aussi standard que possible pour pouvoir passer à
  PostgreSQL plus tard (le multi-utilisateur ne l'exige pas : SQLite suffit pour une famille).
- **L'application est indépendante de Home Assistant.** HA n'est qu'une cible de déploiement parmi d'autres.
  Aucun code applicatif ne doit mentionner HA ou en dépendre.
- **Configuration par variables d'environnement `BATONS_*`** (ou `app/config.php`), voir `app/src/Config.php`.
- **URLs toujours relatives.** Un seul point d'entrée `app/public/index.php`, routes via le paramètre `r`
  (`./?r=category&id=3`). Pas de réécriture d'URL. Ça fonctionne à la racine, en sous-dossier, derrière un
  proxy et sous HA Ingress. Ne jamais écrire d'URL absolue commençant par `/`.
- **Authentification enfichable** (`BATONS_AUTH`, un ou plusieurs modes séparés par des virgules, `Auth.php`) :
  - `none` : un seul utilisateur local (`default_user`) ;
  - `header` : identité transmise par un reverse proxy (HA Ingress, Authelia, Authentik…). L'en-tête n'est
    cru que des IP de `BATONS_TRUSTED_PROXIES` ; ailleurs il est **ignoré** ;
  - `builtin` : comptes + mots de passe (page de connexion, `password_hash`, 5 échecs -> blocage 15 min par
    compte, 20 échecs/15 min par IP ; sessions de 30 jours stockées dans `data_dir/sessions` ; changer le
    mot de passe invalide les autres sessions). En `builtin` seul : le premier compte (route `setup`) est admin
    et gère les autres (page Compte).
  - `header,builtin` (add-on HA) : Ingress = identité HA ; accès direct par un port = connexion, avec le
    **même identifiant** (nom d'utilisateur HA) et un mot de passe défini dans « Compte » -> mêmes données.
  Toutes les données sont rattachées à un `user_id`.
- **Dates stockées en UTC** (`'Y-m-d H:i:s'`), converties dans le fuseau `BATONS_TIMEZONE`/`TZ`
  pour l'affichage et la saisie (`app/src/Time.php`).
- **Front : HTML + CSS + un peu de JS vanilla**, mobile d'abord, clair/sombre automatique. CSS rangé par composant dans
  `public/assets/css/NN-nom.css` (ajouter une règle dans la feuille du composant ; nouvelle feuille = nouveau numéro).
  Tout doit marcher sans JS (formulaires POST + redirection 303). Formulaire qui revient sur la même page (bâton
  éclair, Annuler, actions des œuvres) : ajouter `data-soft` pour ne pas remonter en haut (app.js). Graphiques en **SVG générés en PHP**.
- Sécurité : échapper toute sortie avec `e()`, jeton CSRF sur tout POST (`csrf()` dans les formulaires),
  requêtes toujours filtrées par `user_id`.
- **Icônes** : émoji libre, ou `mdi:nom` (Material Design Icons, comme Home Assistant), rendues en SVG inline
  par `Icons::html()` / `icon()` dans les vues. La table `app/icons/mdi.php` n'est **pas versionnée** : elle est
  générée par `php app/bin/fetch-icons.php` (téléchargement jsDelivr, version épinglée), automatiquement au
  build Docker. Sans elle, l'app marche avec les émojis seuls.
- Tactile : pas de sélection de texte ni de menu contextuel sur un appui long (CSS `user-select`/`touch-callout`).
  Tout `:hover` s'écrit dans `@media (hover: hover) { … }` : sur iOS, le survol « colle » au dernier élément touché.
- **Responsive et accessible (exigence, WCAG 2.2 AA visé)** : vérifier de 320 px à grand écran sans défilement
  horizontal ; cibles tactiles ≥ 44 px (`--tap`) ; contrastes AA (couleur de catégorie en texte via `--c-ink`,
  éclaircie en sombre) ; focus visible ; lien d'évitement ; boutons-icônes avec `aria-label` explicite
  (`ui_icon()` pour les pictos d'interface) ; icônes décoratives `aria-hidden` ; erreurs de formulaire liées par
  `aria-describedby` + `aria-invalid` ; graphique doublé d'un tableau pour lecteurs d'écran ; message flash qui
  disparaît seul seulement avec pause au doigt/souris/focus et réglage pour le garder (WCAG 2.2.1, v0.33) ; `prefers-reduced-motion` respecté ; un seul `h1` et pas de saut de niveau de titre
  (sur Catégories, Chronologie et Statistiques, le `h1` a la classe `.tab-title` : visuellement masqué partout car l'onglet actif
  le montre déjà). Texte jamais sous 13 px (11 px dans les SVG).
- **Navigation** : en haut sur grand écran (logo = menu ; barre claire au même style que celle du bas : icône + texte,
  pastille sur l'onglet actif) ; sur téléphone (≤ 640 px) barre d'onglets en bas
  (Catégories, Chronologie, Statistiques, Menu), délimitée par deux filets dans le navigateur, un seul en mode écran d'accueil
  (`display-mode: standalone`). Le menu est un seul partiel `views/_menu.php` (panneau du logo, `<dialog>` sur
  téléphone, route `menu` sans JS). Ajouter une entrée de menu = l'ajouter là ; le menu ne contient que des entrées valables
  depuis n'importe quel écran (Réorganiser est sur l'accueil, ligne `.home-actions` sous les groupes).
- **Saisir ≠ consulter** (v0.37) : une tuile a DEUX zones, jamais plus — appui = bâton maintenant (`tap`), crayon +
  (`.more`, `ui_icon('pencil-plus')`) = saisie détaillée (route `add` : Quand = Maintenant | Hier | Autre date…
  (`when`, champ date visible en CSS `:has()`), valeur pré-remplie avec la dernière, début/fin de période, note ;
  retour à la tuile `#t-ID`) ; pour une œuvre, le crayon + mène à `work_add`. La consultation passe par l'onglet
  **Statistiques** (route `stats`, groupes en `<details>`, `?g=ID` = ce groupe seul déplié ; une ligne par catégorie,
  résumé `Events::summaryLine()`) et la pastille `.group-stats` de chaque en-tête de groupe de l'accueil. La page
  `category` = consultation seule (plus de formulaire d'ajout ; lien « Ajouter un bâton » en bas) ; historique limité aux
  5 derniers bâtons + lien « Tout l'historique » vers `timeline&c=ID` (v0.40 ; la fiche d'une œuvre garde le sien).
- **Pages secondaires** (fiche catégorie, fiche œuvre, formulaires) : ✕ en haut à droite via `close_link()` dans
  `.head-tools`, vers la page d'origine transmise par `?from=` (liens construits avec `from_here()`, conservé sur la
  même page par `keep_from()`, lu par `from_url($défaut)`, validé par `safe_from()` : URL relative seulement) ; sans `from`,
  un écran fixe par défaut — jamais `history.back()`. Les formulaires renvoient `back` = cette origine (`Http::back()`).
  Modifier la catégorie = ✎ (`.edit-btn`) collé au nom. Vocabulaire : « fiche » = page d'une œuvre uniquement ; la page
  d'une catégorie s'appelle « Statistiques et historique » (lien `.stats-link` en bas de `work_add`).
- **Réorganiser** : glisser-déposer maison en Pointer Events (poignée `[data-handle]`, `touch-action: none` sur la
  poignée seule), enregistrement immédiat (route `reorder`, JSON, ordre complet ; `Categories::reorder()` laisse en
  place les éléments non affichés : masqués verrouillés). Alternative sans glisser (WCAG 2.5.7) : appui = menu
  `<dialog>`, flèches au clavier. Sans JS : flèches `.nojs-move`. Plier/déplier en `localStorage`. Renommer un groupe
  (`group_rename`, fusion confirmée si le nom existe ; nom d'un groupe masqué verrouillé = « pas disponible »).
- **Apparence** (page `appearance`, entrée du Menu) : réglages `theme` (auto | clair | sombre -> `html[data-theme]`),
  `tile_style`, `tile_grad`, `tile_shape` (user_settings). Le mode sombre CSS s'écrit TOUJOURS en double :
  `@media (prefers-color-scheme: dark) { html:not([data-theme=light]) … }` + `html[data-theme=dark] …`.
  Toute zone colorée par une catégorie reçoit `style="<?= cvars($couleur) ?>"` (--c, --c-ink-l, --c-solid, --c-on) :
  texte coloré = `var(--c-ink)`, bouton coloré = `--c-solid` + `--c-on`, jamais la couleur brute ni du blanc en dur.
  Tuiles : `Theme::tileVars()` en plus. Palette : `Theme::hues()` (16 teintes × 4 nuances `Theme::TONES`) / `Theme::palette()` à plat ; choix en deux étapes
  (`[data-color-pick]` : teinte puis nuance, `<noscript>` = 16 rangées) ; couleurs vives et pâles permises grâce à ces variantes.
  Le calendrier colore avec `--c-cal` (éclairci en sombre).
- **Graphique** (`Chart::bars()`, v0.38) : rendu deux fois (`barsBoth()` : 360 de large sur téléphone, 640 ailleurs,
  CSS `.chart-narrow/.chart-wide`) pour des textes lisibles ; graduations `niceScale()`, moyenne des périodes terminées
  (tirets + légende HTML), dernière période `.chart-current` (plus claire), semaines `S` + numéro ISO, info-bulle
  `Chart::tip()` (année seulement hors année en cours), zones `.chart-hit[data-tip]` (appui = ligne `[data-chart-tip]`).
  Calendrier : nom de chaque mois (le dernier aligné à droite), filet `.cal-sep` en escalier entre les mois.
- **Chiffres clés** (page catégorie, v0.39) : `.key-figures` = carte `.kf-periods` (4 périodes, chiffre d'abord, libellé
  court en minuscules, période précédente `Events::stats()['periods'][p]['prev']` via `Time::periodUtc($p, 1)`) +
  synthèse `.kf-sum` (total depuis le 1er bâton, intervalle moyen). 2 × 2 sur téléphone. Œuvres : « dans N séries » sous
  chaque période (`COUNT(DISTINCT work_id)`) et case du nombre d'œuvres par état (`.kf-sum3`).
- **Bâtons à venir** : `categories.count_future` (1 = comptés). Toute nouvelle statistique / série passe le drapeau
  (`Events::stats/series/daily(…, $countFuture)`, `Categories::listWithSummary()` filtre déjà). `Time::periodUtc()`
  couvre la période entière.
- **Import** : provenance -> fichiers -> vérification (`Importer::importFiles($files, dryRun: true)` = transaction
  annulée) -> import ; fichiers gardés dans `data_dir/import/<user>-<jeton>` (ménage après 24 h). **Export** : page de
  choix, fichier seulement avec `download=1`. Toutes les pages du Menu ont la ✕ (`from`).
- **Filtre de la Chronologie** : paramètres `g` (groupes entiers, 0 = sans groupe) et `c` (catégories isolées),
  listes « 1,2 » ; `q` (recherche), `p` (7 | 30 | 365 | dates) avec `du`/`au` ; forme canonique calculée dans la route
  (groupes complets -> g), redirection depuis l'envoi du panneau (`f=1`). `Events::timeline(…, $opts)` / `timelineCount()`.
  Bouton « Filtrer » + résumé (pas de pastilles, v0.25.1), panneau `views/_timeline_filter.php` (`<dialog>`, ou inline
  avec `filter=1` sans JS) : case de groupe et chevron dans deux zones séparées (jamais une case dans un `<summary>`).
  Effacer le filtre = croix DANS la pastille coupée (`.fsplit`), jamais une croix isolée (réservée à « fermer la page »).
- **Sécurité HTTP** : CSP posée dans `index.php` (pas de script inline, pas d'attribut `on…`, pas de ressource
  externe dans le navigateur ; pas de `frame-ancestors` à cause de l'iframe Ingress). Sauvegarde quotidienne
  `Backup::maybeRun()` (`VACUUM INTO`, après l'envoi de la page, `BATONS_BACKUP_DAYS`).
- **Champs de saisie libre** (intitulés) : jamais `name="name"` ni d'id/libellé « name » — Safari y propose une
  fiche Contact malgré `autocomplete="off"`. Utiliser `name="label"` + autocomplete/autocorrect/spellcheck désactivés.
  Le **libellé visible** compte aussi : jamais « Nom » (dire « Intitulé », « Nouveau groupe », « Désignation »).
  Ça ne suffit pas sur iOS 26 : ces champs sont en `type="search" data-plain enterkeyhint="done"` (Safari ne propose
  pas de contact sur un champ de recherche ; `data-plain` lui retire l'allure et la croix de recherche).
- **Formulaire de catégorie** en sections `.form-sec` + `h2` : (sans titre : Intitulé, Type), Apparence, Rangement, Comptage, Confidentialité.
  Réglage propre au type Simple = dans `.simple-only` (masqué en CSS `:has()` pour les autres types, serveur qui l'ignore).
- L'interface ne mentionne pas Home Assistant (l'app doit rester neutre).
- **Éléments masqués** (`Privacy.php`, `WebAuthn.php`, `Cbor.php`) : `categories.hidden` / `groups.hidden`.
  Verrouillé = invisibles PARTOUT (accueil, chronologie, archives, export, réorganiser, liste des groupes,
  compte rendu d'import, URL directes -> 404). Toute nouvelle requête qui liste des catégories ou des bâtons
  doit ajouter `Privacy::visibleSql()` (avec `LEFT JOIN groups g`). Déverrouillage : code à 6 chiffres haché
  (`password_hash`, 5 essais puis blocage 15 min) ou passkey WebAuthn (Face ID / Touch ID…), implémentée sans
  bibliothèque (ES256/RS256, attestation « none », vérification utilisateur requise, rpId enregistré avec la clé).
  État en session, expiration après `BATONS_HIDDEN_TIMEOUT` s d'inactivité (300). Masquer exige un code défini.
  Ce n'est pas du chiffrement (le dire dans l'interface).
- **Actions des œuvres** : une seule action par livre, écrite comme ce qui va se passer (« J'ai fini le tome 1 »,
  « Commencer le tome 2 »), icône à gauche du texte, jamais deux boutons qui se recouvrent ; ▶ réservé aux séries.
  À l'ouverture d'un `<dialog>`, le focus va sur son titre (`tabindex="-1"`), pas sur le premier bouton.
  Cadre de focus réservé au clavier : `html[data-input=pointer|key]` (app.js) + règles en tête de `01-base.css` ;
  un nouveau style `:focus-visible` « maison » (sur un voisin, `:has()`…) doit être ajouté à ces deux listes.
- **Catégories « œuvre »** (`categories.kind` = `serie` | `film` | `livre` | `jeu` | `arcade`, sinon `simple`) : chaque bâton
  pointe vers une œuvre (`works`) avec saison/épisode (séries), tome (livres) et note 1–10 facultative.
  La tuile ouvre `work_add` (« Continuer » = épisode/tome suivant en un tap, puis recherche). Catalogues
  interrogés **côté serveur** (`Catalog.php`, `Net.php` avec cache `http_cache`) : TMDB (clé, réglage par
  utilisateur dans Compte ou `BATONS_TMDB_KEY`), TVmaze (séries sans clé), Google Books puis Open Library,
  RAWG pour les jeux (clé, `BATONS_RAWG_KEY` ; lien actif vers rawg.io obligatoire là où ses données s'affichent).
  Chaque œuvre a sa fiche (route `work` : historique, ▶ suivant, « + Ajouter … ») ; dans les listes, le titre
  mène à la fiche (pas de crayon : un crayon = modifier un bâton existant, bouton « Mettre à jour »).
  Affiches copiées dans `data_dir/posters`, vignettes de recherche relayées via `thumb` (liste blanche
  d'hôtes) : le navigateur ne contacte jamais les catalogues. Saisie manuelle toujours possible.
  Liens de la fiche = pastilles `.ext-links` (`Links::forWork()`) : catalogue d'origine (`Works::externalLink()`, RAWG
  par `works.slug`) + sites cochés dans Menu › Liens des fiches (`Links::OPTIONS`, réglages `links_*`, rien par défaut).
  Lien direct si l'identifiant est connu (IMDb, ISBN, id TMDB via `Catalog::extras()`, en cache), sinon recherche du
  titre (loupe ; DuckDuckGo `site:` quand le site n'a pas d'adresse de recherche sûre). « Où le regarder » = abonnement
  en France seulement (pas de location ni d'achat), données JustWatch via TMDB, option `links_watch`. Pas de Kavita.
  Séries (v0.41) : saisons = épisodes DIFFUSÉS seulement (`Catalog::tmdbAired()` via last_episode_to_air,
  `Catalog::tvmazeAired()` via airstamp) + `works.info` (status running|ended|canceled, next, announced, migration 010) ;
  relu une fois pour les anciennes fiches puis chaque jour quand on est à jour. `Works::seriesState()` : 'uptodate'
  (reste dans Continuer avec « À jour · … ») ou 'complete' (« Vue en entier », sort de Continuer). Rien d'enregistré.
  Épisodes restants (v0.45) : `Works::seriesLeft($work, $next)` (saison, diffusés, vus, restants dans la saison et
  dans la série) -> partiel `views/_series_left.php` (« Saison 2 · 6 restants · 16 en tout » + `.season-bar`, un trait
  par épisode, jauge continue au-delà de 24) dans Continuer (à la place de « dernier : … ») et sur la fiche.
  Durées (v0.46) : `works.info.avg` (durée type, min) + `info.rt` ({saison: [min par épisode, 0 = inconnue]}, TVmaze ;
  TMDB = avg seul) ; anciennes fiches relues une fois (3 par affichage, `Works::$runtimeBudget`). `Works::runtimeOf()`
  ([min, exacte]), `seriesTime()` (vu = chaque bâton, revus compris ; reste = diffusés depuis le suivant, rien si
  arrêtée/à jour ; rythme sur 30 j), `categoryTime()` (semaine/précédente/mois/année + séries en cours, `nextLocal()`
  sans réseau), `duration()` (« ≈ » si durée type). Carte `.time-card` sur la fiche et la page catégorie ; graphique
  `metric=hours` (somme en h via `Events::series(…, $valueOf)`).
  Arcade (v0.42) : bâton = partie, score = `events.value`, `events.platform` (dernière reprise, `Works::lastPlatform()`),
  `works.score_low` (meilleur = le plus bas) ; `Works::best()/beats()/recordsSince()`, message de record (`$arcadeFlash`
  dans index.php) ; saisie en ligne `.score-form` (work_next + `score`) ; courbe `Chart::scores()`. Les scores ne sont
  JAMAIS additionnés au niveau de la catégorie (métrique « Nombre » forcée). Catalogue Gaming History (arcade-history.com,
  `Catalog::gh*`, clé `Settings::ghKey()` / `BATONS_GH_KEY`, en-tête X-API-Key ; doublons de modèles regroupés ; ROM MAME
  gardée dans `works.slug` -> lien direct Arcade Database) ; mention « Données : Gaming History ». IGDB retiré (v0.42.1).
  Diagnostic (v0.47) : `Net::probe()` (sans cache, statut + corps même en erreur), `Catalog::ghExplain()` (message clair),
  `Catalog::$lastError` affiché dans `_work_results.php`, « Tester la clé » (`gh_test`, `Catalog::ghCheck()`), clé
  montrée masquée (4 derniers caractères). Réponse 4xx en HTML = protection du site (Cloudflare, anti-robot) reconnue
  par `ghExplain()` (en-têtes de réponse via `Net::probe()`), jamais contournée (pas de faux navigateur). `Net::json(…, $valid)` ne met en cache que les réponses valides ; la clé de
  cache inclut l'empreinte des en-têtes (clé d'API en en-tête).
  Index MAME (v0.48) : `app/catalog/mame.php` (versionné, ~6 200 jeux [titre, année, fabricant, ROM]), généré par
  `php app/bin/build-mame-index.php` depuis `metadat/mame/MAME.dat` de libretro-database (un titre = la version
  d'origine : ni bootleg ni hack, ROM la plus courte ; machines à sous écartées). `Catalog::mameSearch()` (ROM exacte ou
  8 premiers caractères, titre sans ponctuation ni espaces, début, mots, contenu ; pirates après), source `mame`
  (source_id = slug = ROM, `mameItem()` sans réseau, lien Arcade Database). Recherche arcade = index d'abord, Gaming
  History seulement si rien (Cloudflare bloque souvent son API depuis un serveur).
  Images d'arcade (v0.43) : Arcade Database par la ROM (`Catalog::ADB_MEDIA` + rom/flyer|marquee|title|ingame, sans clé) ;
  vignette = flyer, à défaut copie d'écran Gaming History (`images/game/ID_1.png`) : URL candidates séparées par `|`
  (`Works::fetchImage` essaie dans l'ordre). `Works::fetchArt()` une fois par jeu (`works.info.art`, nouvel essai après
  7 j si rien), fichiers `posters/ID-clé.img`, route `poster&k=…`, `art_url()` ; mention « Images : Arcade Database ».
  Toute image stockée est réduite à sa taille d'affichage ×2 (`Works::shrink()`, GD : `POSTER_BOX` 160×240 couvert,
  `ART` contenu) ; jamais agrandie.
  Carnet (v0.44) : `works.notes` (Markdown, migration 012, `notes_at`), rendu serveur `Markdown::render()` (maison,
  tout échappé, liens http(s) seulement, chapitres vides masqués, `## ` -> h3 sur la fiche / h2 sur la page d'édition),
  chapitres préremplis `Markdown::template($kind)` (carnet resté au modèle = vide), cases cochées depuis la fiche
  (`work_note_toggle` : n° de ligne + empreinte `Works::notesHash()`, `data-soft`), « N à faire » (`Markdown::todo()`)
  dans Continuer. Page `work_notes` : barre `[data-md]` + onglets Texte/Aperçu (téléphone) ou côte à côte (≥ 900 px),
  aperçu en direct `?partial=preview` (POST) ; sans JS, bouton « Aperçu » (`do=preview`). Export : colonne `carnet`
  sur la 1re ligne de chaque œuvre ; import : repris si l'œuvre n'a pas de carnet. Pas de photos (pour l'instant).
  Mention TMDB obligatoire (« utilise l'API TMDB mais n'est ni approuvé ni certifié par TMDB »).
  Tests hors ligne : `BATONS_HTTP_FIXTURES=fichier.php` (tableau regex => JSON) remplace le réseau.
- Interface en français pour l'instant (i18n prévue plus tard). Verbes valables au doigt comme à la souris
  (« choisis », « ouvre », « appuie sur », jamais « touche » ni « tap ») ; les aides citent les libellés exacts des boutons.
  Aides `help_box($titre, $lignes, $intro, $conclusion)` : une action par ligne (« <strong>Action</strong> : comment »),
  un exemple si utile, jamais de position à l'écran qui dépend de l'appareil (« le message qui s'affiche », pas « en haut »).

## Arborescence

```
app/                    l'application, autonome
  public/               racine web : index.php (amorce : en-têtes, session, connexion, aides), assets/
    assets/css/         une feuille par composant, chargées dans l'ordre du numéro (01-base … 09-pages)
  routes/               les routes par domaine (categories, events, works, account, privacy, data) :
                        un `switch ($route)` par fichier, inclus par index.php ; 404 si aucun ne répond
  catalog/              mame.php : index des jeux d'arcade MAME (généré par bin/build-mame-index.php, versionné)
  src/                  Config, Db (+ migrations), Auth, Http, Time, Categories, Events, Chart, Icons, Importer,
                        Privacy, WebAuthn, Cbor, Catalog, Net, Works, Links, Settings, Periods, Theme, Backup
  views/                templates PHP natifs (layout.php + une vue par page)
  migrations/           NNN_nom.sql, appliqués automatiquement au démarrage
tests/                  unit.php (sans dépendance), e2e.py (Playwright), fixtures.php (catalogues figés),
                        webauthn-vectors.php (jeux d'essai W3C)
docker/                 image générique nginx + php-fpm (Alpine), port 8080, données dans /data
ha-addon/               add-on Home Assistant = enveloppe autour de l'image (config.yaml seulement)
repository.yaml         pour ajouter le dépôt comme source d'add-ons dans HA
.github/workflows/      build multi-arch -> ghcr.io/simpsonus/batons
```

## Modèle de données

`users` → `groups` (facultatifs) → `categories` (nom, icône, couleur, unité, position, archivée, masquée, kind)
→ `events` (occurred_at UTC, value, note, + work_id, season, episode, volume, rating, milestone, platform pour les œuvres).
`works` (par utilisateur : kind, source, source_id, slug, info, score_low, titre, sous-titre, année, affiche, saisons en JSON, stopped_at).
Autres : `passkeys`, `user_settings`, `login_failures`, `http_cache`.
Nouvelle évolution de schéma = nouveau fichier `app/migrations/00N_xxx.sql`, jamais modifier un ancien.

## Lancer en local

```
php app/bin/fetch-icons.php                     # une fois : génère app/icons/mdi.php
cd app && php -S 127.0.0.1:8080 -t public      # données dans app/data/
BATONS_AUTH=header BATONS_AUTH_HEADER=X-User php -S …   # tester le mode header
docker build -f docker/Dockerfile -t batons . && docker run -p 8080:8080 -v $PWD/data:/data batons
```

## Tests

- `php tests/unit.php` : tests unitaires sans dépendance (fonctions `test_*`, base neuve). Ajouter un test pour tout
  calcul ou règle métier nouvelle (périodes, couleurs, réorganisation, import…).
- `python3 tests/e2e.py` : parcours dans Chromium (Playwright) + absence de débordement de 320 px à 1280 px,
  clair/sombre, sans erreur JS ni violation CSP. Ajouter le parcours de toute nouvelle fonction visible.
- La CI lance les deux avant de construire l'image : un échec bloque la publication.

## Publier une version (pour l'add-on HA)

1. Mettre à jour `VERSION` dans `app/src/bootstrap.php` et `version` dans `ha-addon/config.yaml` (les deux identiques).
   **Ajouter aussi une entrée en tête de `ha-addon/CHANGELOG.md`** (en français, orientée utilisateur) :
   c'est ce que Home Assistant affiche lors de la mise à jour.
2. Pousser sur `main`. La CI voit qu'il n'existe pas encore de tag `vX.Y.Z` : elle publie
   `ghcr.io/simpsonus/batons:X.Y.Z` (+ `latest`), puis crée elle-même le tag et la release GitHub.
   Sans changement de version, elle ne publie que l'image `edge`. Pas besoin de créer de release à la main.
3. Le paquet ghcr est public (réglage fait une fois) : HA propose alors la mise à jour de l'add-on.

## Feuille de route

- [x] v0.1 : catégories, groupes, bâtons (tap éclair + saisie détaillée), stats, graphique, chronologie,
      archives, réorganisation, export CSV, Docker, add-on HA.
- [x] v0.2 : icônes Material Design (sélecteur avec recherche, mots-clés français), correctif appui long iOS.
- [x] v0.3 : import (exports CSV Chronicling events/categories/groups, et export CSV de Bâtons), sans doublons
      (`app/src/Importer.php` : SF Symbols -> MDI, couleurs iOS -> palette).
- [x] v0.4 : boutons-icônes Modifier/Supprimer, passe responsive (320 px → desktop) et accessibilité ;
      la CI crée elle-même les releases.
- [x] v0.5 : menu sur le logo (Archives, Importer, Exporter ; `<details>` sans JS requis),
      réorganisation des groupes entre eux et des catégories dans leur groupe.
- [x] v0.6 : catégories et groupes **masqués** (à la « Photos masquées » d'Apple), voir ci-dessus.
- [x] v0.7 : mode `builtin` (connexion, comptes) et combinaison `header,builtin` ; port direct facultatif dans
      l'add-on (doc Nginx Proxy Manager dans `ha-addon/DOCS.md`).
- [x] v0.8 : vue calendrier par catégorie (grille 52 semaines × 7 jours, lundi en haut, intensité 1→4+,
      `Chart::calendar()` + tableau mensuel pour lecteurs d'écran).
- [x] v0.9 : catégories « œuvre » (séries, films, livres) : recherche catalogue, épisode/tome suivant,
      note sur 10, affiches, export/réimport.
- [x] v0.10 : jeux vidéo (RAWG, « ▶ Partie »), fiche œuvre, libellés Ajouter / Mettre à jour clarifiés.
- [x] v0.11 : jeux : bâtons-étapes `events.milestone` (start / finish), durée pour finir (`Works::status()`),
      moyenne des jeux terminés.
- [x] v0.12 : idem pour les livres (`Works::TRACKED` = jeu, livre ; libellés via `Works::milestoneLabels()`).
- [x] v0.13 : option `categories.periods` sur les catégories simples (`Periods.php`) : bâtons début/fin anonymes,
      **une seule période ouverte à la fois** (choix assumé : périodes sans nom), tap = début puis fin ;
      🏁 dans « Continuer » pour jeux/livres.
- [x] v0.14 : livres en tomes : « ▶ Tome N+1 » = fin du tome N (1 s avant) + début du tome N+1 ; étapes avec
      `volume` ; `Works::currentVolume()`, `Works::volumes()` ; flash « Annuler » multi-bâtons.
- [x] v0.15 : boutons d'action **avec libellé + sous-titre** (`views/_work_actions.php`), jamais d'icône seule
      pour une action qui enregistre ; infobulles `title` explicites ; aide contextuelle `help_box()`
      (details/summary) ; `works.stopped_at` (« J'arrête là », effacé par tout nouveau bâton de l'œuvre).
- [x] v0.16 : barre d'onglets en bas sur téléphone, menu unique (`_menu.php`), tuile « + Nouvelle catégorie »,
      corrections de lisibilité iPhone (aide « ? » pleine largeur, boutons d'action, tailles de texte).
- [x] v0.17 : ligne d'actions de l'accueil (Nouvelle catégorie, Réorganiser) sous les groupes, barre du haut
      alignée sur celle du bas, titres d'onglet masqués sur téléphone.
- [x] v0.18 : ✎ à côté du nom de la catégorie, ✕ « fermer » en haut à droite des pages secondaires.
- [x] v0.19 : ✕ sur l'écran d'une catégorie œuvre, « Fiche » -> ligne « Statistiques et historique » en bas.
- [x] v0.20 : aides réécrites (ajouter un titre d'abord), vocabulaire neutre doigt/souris, insécables dans `help_box()`.
- [x] v0.20.1 : ✕ / Annuler / Enregistrer ramènent à la page d'origine (`from`).
- [x] v0.21 : Réorganiser par glisser-déposer (catégories entre groupes), plier/déplier, renommer/fusionner les groupes.
- [x] v0.21.1 : groupe sous le doigt pendant le glisser (écart mesuré avant repli), pas de remplissage Contact Safari.
- [x] v0.22 : apparence des tuiles (`Theme.php` : 6 styles, 6 dégradés, 5 formes, couleurs dérivées AA calculées en PHP,
      classes `tiles-*/grad-*/shape-*` sur `<body>`) ; calendrier à échelle relative (`Chart::calendarScale()`, 90e centile).
- [x] v0.22.1 : dégradés réellement appliqués (fond uni en `background-color`, dégradé en `background-image`).
- [x] v0.23 : page Apparence (Menu) avec thème clair/sombre forcé, palette de 64 couleurs, textes colorés toujours
      contrastés (`cvars()`), focus du menu sur son titre.
- [x] v0.23.1 : `Time::periodUtc()` va jusqu'à la fin de la période (bâtons datés plus tard aujourd'hui comptés).
- [x] v0.24 : option « bâtons à venir », import en 3 étapes avec vérification, page Exporter, ✕ sur les pages du Menu.
- [ ] Type de catégorie « Éléments » générique (éléments nommés sans catalogue, plusieurs en parallèle,
      début/fin/durée — mécanique des œuvres) : à faire si un cas concret apparaît (ex. « Traitements »).
- [ ] Plus tard éventuellement : synchro BetaSeries / Trakt (pas SensCritique ni SerieBox : pas d'API
      publique). Jamais de synchro pour une catégorie masquée.
- [x] v0.25 : filtre de la chronologie par groupes et catégories.
- [x] v0.25.1 : filtre réduit au bouton + panneau, case de groupe réparée.
- [x] v0.25.2 : pastille de filtre coupée (Filtrer · n | ✕), « Tout afficher » dans le panneau, titres focalisés sans cadre.
- [x] v0.26 : tests unitaires + parcours navigateur en CI (bloquants), sauvegarde quotidienne, en-têtes de sécurité.
- [x] v0.27 : rangement : `app.css` découpé en 9 feuilles par composant (code mort retiré, rendu identique au pixel
      près vérifié par captures avant/après), `index.php` découpé en `routes/*.php` ; tests WebAuthn avec les jeux
      d'essai officiels du W3C (`tests/webauthn-vectors.php`) et CBOR avec l'annexe A de la RFC 8949 ; parcours
      « série » en e2e avec réponses de catalogue figées (`tests/fixtures.php`).
- [x] v0.28 : Réorganiser : commutateur « Tout | Groupes seuls » (`[data-fold-view]`, boutons `aria-pressed` dans `.seg`)
      au-dessus de la liste, nombre de catégories sur un groupe plié (`.order-count`).
- [x] v0.29 : Chronologie : recherche (`q`, notes + titres d'œuvres, fonction SQLite `fold()` = minuscules sans accents,
      `Db::fold()`, surlignage `highlight()`) et période (`p` = 7 | 30 | 365 jours glissants, ou `dates` + `du`/`au`
      jours locaux, `Time::lastDaysUtc()` / `Time::daysUtc()`) dans le panneau Filtrer ; pastille = nombre de critères.
- [x] v0.30 : livres/jeux : carte « En cours » + sections repliées « Lus/Terminés » et « Arrêtés » (`views/category.php`,
      `$workRow`) ; graphique sans rechargement (`[data-chart-card]`, fetch, `#graph` sans JS) ; tuiles « coin » (triangle
      64 px, zone cliquable = triangle via `clip-path`) ; « pastille » sur téléphone : rond au-dessus du nom.
- [x] v0.31 : actions des œuvres (`views/_work_actions.php`) : UNE action par livre, libellée comme ce qui va se passer,
      icône à gauche (`.work-act`) ; pas de ▶ hors séries ; `Http::flash(…, $action, $undoLabel)` (bouton d'enchaînement
      dans le message, « Annuler « lu » ») ; `stopped_at` après un tome/livre fini = rangé dans « Lus » (« Ne pas lire
      la suite ») ; `Works::next()` livre = tome commencé + 1. Dialogues : focus sur le titre (`tabindex="-1"`).
- [x] v0.32 : écran d'ajout d'une œuvre allégé (`.work-q` : loupe + ✕, libellé visuellement masqué, « Chercher » masqué
      avec JS car résultats en direct ; « Pas trouvé ? Saisir à la main » en bouton `.manual-btn`) ; « + Ajouter un … »
      (le + = l'action, la loupe = le champ de recherche).
- [x] v0.32.1 : envoi « doux » (`form[data-soft]`, app.js) : POST en arrière-plan, remplacement de `<main>` et du message
      si la réponse est la même page (pas de retour en haut) ; sinon navigation normale. Sans JS : tap -> `./#t-ID`.
- [x] v0.32.2 : message flash sur téléphone en bas (fixe, au-dessus de la barre d'onglets) : avec `viewport-fit=cover`,
      `top: 0` passait sous la barre d'état iOS ; ailleurs `top: env(safe-area-inset-top)`.
- [x] v0.33 : messages flash à disparition automatique (8 s avec action, 4 s sinon ; `data-timeout`, `armFlash()` dans
      app.js : minuteur en pause sur pointerenter/focusin ; barre `.flash-bar` qui se vide) ; réglage `flash_auto`
      (Apparence › Messages : « Disparaissent seuls » / « Restent affichés »).
- [x] v0.33.2 : plus de `viewport-fit=cover` (Safari iOS 26 floute ce qui passe sous la barre d'état) ; bouton de
      `work_log` libellé selon le type et « Ce bâton marque » (`[data-log-submit]` / `.log-label`).
- [x] v0.33.3 : cadre de focus seulement au clavier (`html[data-input]`, coarse pointer sans clavier = pas de cadre) ;
      renommer un groupe : sélecteur `input[name=label]` corrigé dans app.js.
- [x] v0.34 : tuile « périodes » = état + durée (`Periods::shortDuration()`) ; choix de couleur teinte -> nuance.
- [x] v0.34.1 : groupe d'une catégorie = `<select name="group_pick">` (groupes existants + « Nouveau groupe… » = `__new`
      -> champ `group`) ; `Categories::groupId()` retrouve un groupe à la casse et aux accents près (`fold()`).
- [x] v0.34.2 : formulaire de catégorie en sections, Unité/Périodes réservées au type Simple, « Nom » -> « Intitulé » (Safari).
- [x] v0.34.3 : intitulés en `type=search` (fiche Contact Safari iOS 26), première section sans titre.
- [x] v0.35 : fiche d'une œuvre : lien vers sa page sur le catalogue (`Works::externalLink()`, migration 009 `works.slug`).
- [x] v0.36 : page « Liens des fiches » (IMDb, Letterboxd, AlloCiné, SensCritique, JustWatch, SerieBox, bande-annonce,
      Babelio, Goodreads, Livraddict, solutions de jeux) ; « Où le regarder » (abonnement, France).
- [x] v0.37 : saisie séparée de la consultation : crayon + -> `add` (saisie courte), onglet Statistiques (`stats`),
      pastille « Statistiques » par groupe sur l'accueil, page catégorie sans formulaire.
- [x] v0.38 : calendrier (tous les mois nommés, filets entre mois) ; graphique gradué (repères de mois, S49, moyenne,
      période en cours, détail à l'appui).
- [x] v0.39 : chiffres clés redessinés (périodes comparées à la précédente, total et rythme à part).
- [x] v0.40 : page catégorie : 5 derniers bâtons + lien vers la Chronologie filtrée.
- [x] v0.40.1 : espace avant « Tout l'historique ».
- [x] v0.40.2 : aides « ? » réécrites (une action par ligne, exemples, références à jour).
- [x] v0.41 : séries : épisodes diffusés seulement, « À jour · prochain épisode », « Vue en entier » ; nombre d'œuvres
      dans les chiffres clés ; saisie « maintenant » à la seconde.
- [x] v0.42 : type Arcade (scores, record, plateforme, courbe), recherche IGDB.
- [x] v0.42.1 : Arcade : Gaming History au lieu d'IGDB, scores jamais additionnés entre jeux.
- [x] v0.43 : Arcade : flyer en vignette, marquee + écrans sur la fiche (Arcade Database) ; images réduites (GD).
- [x] v0.44 : carnet Markdown par œuvre (chapitres par type, cases cochables sur la fiche, « N à faire »).
- [x] v0.45 : séries : épisodes restants (saison + série) et barre de la saison à côté de l'épisode suivant.
- [x] v0.46 : séries : temps vu / à voir (fiche, catégorie, graphique en heures).
- [x] v0.47 : arcade : « Tester la clé » Gaming History, raison affichée quand la recherche échoue.
- [x] v0.48 : arcade : index MAME local (titre ou ROM, sans réseau), Gaming History en complément.
- [ ] Arcade : bouton « Retrouver dans le catalogue » pour les jeux saisis à la main (maquette à faire).
- [ ] **À la prochaine évolution** (demandé, ne pas oublier) : retirer Gaming History et sa clé — section Compte,
      « Tester la clé », `Settings::ghKey()` / `BATONS_GH_KEY`, `Catalog::gh*`, `ghExplain`, réglage `gh_key` en base
      (migration de ménage), fixtures et tests associés, mention « Données : Gaming History ». Garder l'affichage des
      œuvres déjà enregistrées avec `source = 'gh'` (lien vers leur page, ROM dans `slug`, images Arcade Database).
- [ ] Séries : durée restante dans « Continuer » (maquette zone 3, mise de côté).
- [ ] Carnet : photos (réduites, sans EXIF/GPS ; sauvegarde et export .zip à prévoir).
- [ ] Rappels / objectifs (« au moins 3 par semaine »).
- [ ] i18n (anglais).
- [ ] Intégration HA facultative : capteurs (« temps depuis », « total du jour »), webhook/API pour ajouter
      un bâton depuis une automatisation. Toujours via une API générique, pas de code spécifique HA dans l'app.
- [ ] PWA hors ligne.
- [ ] (mis de côté) Widgets iOS : impossibles pour une app web. Pistes étudiées : API à clé personnelle +
      publication MQTT (découverte HA) pour les widgets personnalisés de l'app Home Assistant, et/ou
      Raccourcis iOS appelant l'API. Catégories masquées jamais exposées. App native Swift écartée.

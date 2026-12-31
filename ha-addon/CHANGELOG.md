# Journal des modifications

## 0.49.0
- **Note de l'œuvre.** Sur la fiche d'une série, d'un film, d'un livre ou d'un jeu, « Ma note » : appuie sur une note
  de 1 à 10 (de nouveau pour la retirer). Elle s'affiche à part de la moyenne des épisodes ou des séances, et passe en
  premier dans les listes.
- **Note finale proposée** une seule fois quand une série est vue en entier, qu'un livre est lu, qu'un jeu est
  terminé ou que tu t'arrêtes là (« Plus tard » pour ne plus la voir). L'écran de la tuile rappelle les œuvres à noter.
- La note de l'œuvre est comprise dans l'export CSV et reprise à l'import.
- Arcade : la section Gaming History et sa clé disparaissent de Menu › Compte (la recherche se fait dans la liste des
  jeux MAME) ; la clé enregistrée est effacée. Les jeux déjà ajoutés depuis Gaming History ne changent pas.

## 0.48.0
- **Arcade : recherche sans clé ni réseau.** Bâtons contient la liste des jeux d'arcade MAME (plus de 6 000 titres) :
  on cherche par titre (« dig dug », « rolling thun ») ou par nom de ROM (« digdug », « slapfight »), directement sur
  ton serveur. Flyer, marquee et écrans viennent ensuite d'Arcade Database.
- Gaming History n'est plus interrogé qu'en complément, quand la liste MAME ne trouve rien (son site bloque souvent
  les demandes des serveurs).

## 0.47.1
- « Tester la clé » distingue une clé refusée par l'API d'un blocage par la protection du site Gaming History
  (page web au lieu d'une réponse de l'API), et montre le début de la page reçue.

## 0.47.0
- **Arcade : vérifier la clé Gaming History.** Menu › Compte montre les 4 derniers caractères de la clé et un bouton
  « Tester la clé », qui affiche la réponse du site (acceptée, refusée, quota, site injoignable…).
- Quand une recherche d'arcade échoue, la raison s'affiche au lieu de « Aucun résultat ».
- Une réponse d'erreur n'est plus gardée en mémoire, et changer de clé n'affiche plus les réponses obtenues avec
  l'ancienne.

## 0.46.0
- **Séries : temps passé.** Sur la fiche d'une série, une carte « Temps » : durée déjà vue, durée qui reste à voir
  (épisodes diffusés), durée d'un épisode, part de ce qui est diffusé et fin estimée à ton rythme.
- Page « Statistiques et historique » des séries : heures regardées cette semaine (comparées à la semaine dernière),
  ce mois et cette année, temps « à voir » des séries en cours avec le détail par série, et graphique en
  « Épisodes » ou en « Heures ».
- Durées fournies par TVmaze (épisode par épisode) ou TMDB (durée type, marquée « ≈ ») ; les séries déjà suivies
  récupèrent leurs durées d'elles-mêmes, quelques-unes à chaque ouverture de la catégorie.

## 0.45.0
- **Séries : épisodes restants.** Dans « Continuer » et sur la fiche, à côté du bouton de l'épisode suivant :
  « Saison 2 · 6 restants · 16 en tout » et une barre de la saison (un trait par épisode : vus, prochain, à voir).
  Seuls les épisodes déjà diffusés sont comptés.

## 0.44.0
- **Carnet** sur la fiche de chaque œuvre (jeu, borne d'arcade, livre, série, film) : tes notes en texte mis en
  forme (Markdown), avec des chapitres déjà prêts selon le type (À faire, Découvertes, Astuces… pour un jeu).
- Barre de mise en forme (Titre, Gras, Italique, Liste, Case, Lien) et aperçu : à côté du texte sur ordinateur,
  avec les onglets « Texte » / « Aperçu » sur téléphone.
- Les cases à cocher se cochent directement sur la fiche ; « Continuer » rappelle ce qu'il reste (« 2 à faire »).
- Le carnet est compris dans l'export CSV et repris à l'import.

## 0.43.0
- **Arcade : images des bornes** (Arcade Database, sans clé) : le flyer d'époque sert de vignette, et la fiche
  du jeu affiche le marquee en bandeau (quand il existe), l'écran-titre et un écran de jeu.
- Les jeux déjà enregistrés récupèrent leurs images d'eux-mêmes, une fois.
- Les images sont copiées sur ton serveur, réduites à la taille où elles s'affichent : rien n'est demandé au site
  à l'affichage. Vignettes de recherche et affiches des films, séries, livres et jeux sont réduites de la même façon.

## 0.42.1
- **Arcade : recherche dans Gaming History** (arcade-history.com, la base de référence de MAME) au lieu d'IGDB :
  une simple clé gratuite à coller dans Menu › Compte. Les versions arcade sortent en premier, les doublons
  (modèles de borne) sont regroupés, et le lien « Arcade Database » mène directement à la fiche MAME du jeu.
- IGDB est retiré.
- Catégorie Arcade : les scores ne sont plus jamais additionnés entre jeux (graphique et chiffres = nombre de
  parties) ; les records restent sur la fiche de chaque jeu.

## 0.42.0
- **Nouveau type de catégorie « Arcade (scores) »** : chaque bâton est une partie, avec un score et une plateforme
  facultatifs (borne, MiSTer, émulateur… : la dernière est reprise).
  - « Continuer » : tape le score à côté du jeu, puis « Ajouter la partie ».
  - « Nouveau record ! » quand un score bat le meilleur (l'ancien record est rappelé).
  - Fiche d'un jeu : record, moyenne des 10 dernières parties, nombre de parties, progression sur 3 mois, courbe des
    scores, trophée sur la partie record ; réglage « Meilleur score : le plus haut / le plus bas » (jeux au temps).
  - Recherche des jeux dans **IGDB** (versions arcade en premier) : identifiant et secret d'une application Twitch à
    saisir dans Menu › Compte. Sans accès, saisie à la main.
  - Liens des fiches : Arcade Database, Arcade Museum.
- L'export CSV contient la plateforme ; l'import reprend désormais aussi la valeur (score) des bâtons d'œuvres.

## 0.41.0
- **Séries : seuls les épisodes déjà diffusés sont proposés.** Une saison annoncée mais pas encore sortie n'est
  plus proposée comme « épisode suivant ».
- Quand tu as vu le dernier épisode diffusé, la série reste dans « Continuer » avec son état :
  « À jour · S05E01 prévu le 12 mars », « À jour · saison 5 annoncée » ou « À jour ». Le bouton revient tout seul
  quand l'épisode sort.
- Série **terminée ou annulée** et vue jusqu'au bout : « Vue en entier », elle sort de « Continuer » (elle y
  revient si de nouveaux épisodes paraissent).
- **Chiffres clés des catégories d'œuvres** : sous chaque période, le nombre d'œuvres différentes (« dans 3 séries »),
  et une case de synthèse (« 18 séries : 9 vues en entier, 4 en cours, 5 arrêtées » ; films revus ; livres lus,
  en cours, arrêtés ; jeux terminés…).
- Un bâton saisi « maintenant » dans un formulaire garde ses secondes : il se range bien après celui ajouté juste avant.

## 0.40.2
- **Aides « ? » réécrites** (périodes, ajout d'une œuvre, fiche d'une œuvre) : une action par ligne, le libellé exact
  du bouton en gras, des exemples, et plus de références périmées (« message en haut », « historique »).

## 0.40.1
- Espace ajouté avant « Tout l'historique dans la Chronologie ».

## 0.40.0
- Page « Statistiques et historique » d'une catégorie : l'historique complet est remplacé par les **5 derniers
  bâtons** (toujours modifiables) et un lien **« Tout l'historique dans la Chronologie »**, qui ouvre la Chronologie
  filtrée sur la catégorie (avec la recherche et le filtre par dates). Les fiches d'œuvres gardent leur historique.

## 0.39.0
- **Chiffres clés d'une catégorie** redessinés : une carte avec aujourd'hui, cette semaine, ce mois et l'année,
  chacun comparé à la période précédente (« hier : 2 », « nov. : 10 », « 2025 : 0 ») ; en dessous, le total
  (depuis le premier bâton) et l'intervalle moyen. Chiffre d'abord, libellés courts : plus de texte sur deux lignes
  sur ordinateur, chiffres alignés.

## 0.38.0
- **Calendrier** : chaque mois est nommé, y compris le mois en cours (décembre manquait), et un filet sépare
  les mois en suivant leur vraie frontière.
- **Graphique** redessiné :
  - axe gradué et lignes de repère ; chiffres au-dessus des barres sur 12 semaines et 12 mois ;
  - 30 jours : repère du changement de mois ; 12 semaines : « S49 » sous chaque barre, avec le mois sous sa
    première semaine ; 12 mois : repère de l'année au passage en janvier ;
  - moyenne des périodes terminées en tirets ; période en cours plus claire ;
  - détail d'une barre au survol, ou en appuyant dessus sur téléphone (« S49 · du 30/11 au 06/12 : 4 bâtons ») ;
  - textes lisibles sur téléphone (graphique dessiné à la taille de l'écran).

## 0.37.0
- **Saisir et consulter sont séparés.**
  - Sur une tuile : un appui ajoute un bâton maintenant (comme avant) ; le **crayon +** (à la place de ›) ouvre
    une saisie détaillée courte : Quand (Maintenant, Hier, Autre date…), valeur (la dernière est proposée), note.
  - **Nouvel onglet « Statistiques »** : tes catégories par groupe, avec un résumé sur chaque ligne
    (cette semaine, total de l'année, épisodes du mois, période en cours…). Une catégorie ouvre ses chiffres,
    son calendrier, son graphique et son historique.
  - Sur l'accueil, une pastille **« Statistiques »** à côté de chaque groupe ouvre l'onglet sur ce groupe.
- La page « Statistiques et historique » d'une catégorie ne contient plus de formulaire d'ajout
  (lien « Ajouter un bâton » en bas).

## 0.36.0
- **Nouvelle page « Liens des fiches »** (Menu) : choisis les sites ajoutés aux fiches de tes œuvres.
  Films et séries : IMDb, Letterboxd, AlloCiné, SensCritique, JustWatch, SerieBox, bande-annonce.
  Livres : Babelio, Goodreads, Livraddict. Jeux vidéo : un site de solutions (GameFAQs, Supersoluce,
  jeuxvideo.com ou recherche web). Rien n'est coché au départ.
- Sur la fiche, les liens sont des pastilles : icône « nouvel onglet » = la page de l'œuvre, loupe = une
  recherche du titre sur le site.
- **Où le regarder** (option, clé TMDB nécessaire) : les plateformes en abonnement en France, d'après JustWatch.

## 0.35.0
- **Fiche d'une œuvre : lien « Voir sur TMDB / TVmaze / Google Books / Open Library / RAWG »** sous le titre,
  qui ouvre la page de l'œuvre sur le site du catalogue dans un nouvel onglet (rien n'est chargé tant que
  tu ne l'ouvres pas). Pas de lien pour une œuvre saisie à la main.

## 0.34.3
- Sur iPhone, « Préremplir le contact » ne devrait plus apparaître sur l'intitulé d'une catégorie,
  le nouveau groupe ni le renommage d'un groupe.
- Créer une catégorie : le titre « Catégorie » en haut de page est retiré (l'intitulé suit directement).

## 0.34.2
- **Créer ou modifier une catégorie** : la page est rangée en sections (Catégorie, Apparence, Rangement,
  Comptage, Confidentialité) au lieu d'alterner réglages techniques et visuels.
- « Unité » et « Suivre des périodes » n'apparaissent plus que pour le type Simple (les séries, films,
  livres et jeux ne les utilisent pas).
- Sur iPhone, Safari ne propose plus de remplir le champ avec une fiche Contact (libellé « Intitulé » au lieu de « Nom »).

## 0.34.1
- **Groupe d'une catégorie : une liste** des groupes existants (« Aucun groupe », Santé, Loisirs…), avec
  « Nouveau groupe… » en dernier choix, qui fait apparaître le champ pour taper son nom.
- Taper le nom d'un groupe qui existe déjà, même avec d'autres majuscules ou sans accents (« sante »),
  le rejoint au lieu de créer un doublon.

## 0.34.0
- **Catégories « périodes » (ex. Rhume)** : la tuile montre l'état au lieu de « 1 aujourd'hui » :
  « ● En cours · depuis 2 j » pendant la période, puis « Fini il y a 2 h · a duré 4 j ».
  Une période de moins d'un jour s'affiche en heures (« depuis 3 h »).
- **Nouveau choix de couleur** : une teinte parmi 16, puis sa nuance (Pâle, Vive, Moyenne, Profonde).
  Fini les 64 pastilles sur cinq lignes. « Autre couleur » reste disponible pour un choix libre ;
  les couleurs actuelles de tes catégories ne changent pas.

## 0.33.3
- **Plus de cadre bleu inattendu sur iPhone** : le champ de recherche à l'ouverture d'« Ajouter un film »
  (ou un livre…), le bouton « Filtrer » après avoir fermé le panneau, la tuile après un bâton, la poignée après
  un déplacement dans Réorganiser, le code de déverrouillage… Le cadre de focus n'apparaît plus qu'au clavier
  (où il reste indispensable pour savoir où l'on est).
- Correctif : renommer un groupe (crayon, dans Réorganiser) place de nouveau le curseur dans le champ.

## 0.33.2
- **iPhone : plus de flou en haut de l'écran.** La page ne passe plus sous la barre d'état (heure, batterie),
  que Safari floute.
- **Saisie d'un film, d'un épisode, d'un livre ou d'un jeu** : le bouton dit ce que tu fais au lieu de
  « + Ajouter le bâton » : « J'ai vu ce film », « J'ai vu cet épisode », « J'ai commencé ce livre »,
  « J'ai fini ce jeu », « Ajouter la séance de lecture »… Il suit le choix « Ce bâton marque ».

## 0.33.1
- Sur téléphone, un bouton touché (« Nouvelle catégorie », « Réorganiser », une tuile, une ✕…) ne reste
  plus « allumé » en blanc après coup : l'effet de survol est réservé à la souris.

## 0.33.0
- **Les messages disparaissent tout seuls** : au bout de 8 secondes quand ils proposent « Annuler » (ou
  « Commencer le tome 2 »), de 4 secondes sinon (« Bâton annulé »). Une barre en bas du message montre le
  temps restant. Le compte à rebours s'arrête tant que le doigt, la souris ou le clavier est sur le message.
- Nouveau réglage dans **Menu › Apparence › Messages** : « Disparaissent seuls » (par défaut) ou
  « Restent affichés » (fermeture avec ✕, comme avant).

## 0.32.2
- **Sur téléphone, le message (« Bâton ajouté… », « Annuler ») s'affiche en bas**, juste au-dessus de la
  barre d'onglets, à portée du pouce. En haut, il passait sous la barre d'état floutée de l'iPhone quand
  la page était descendue, et on ne pouvait plus appuyer sur « Annuler ».

## 0.32.1
- **Ajouter un bâton depuis l'accueil ne fait plus remonter la page en haut** : la tuile est mise à jour
  sur place et le message apparaît en haut de l'écran. Même chose pour « Annuler » et pour les boutons
  des livres, jeux et séries (« J'ai fini… », « Commencer le tome 2 », « ▶ S02E05 vu »).

## 0.32.0
- **Ajouter un livre (ou un film, une série, un jeu) plus léger** : un seul champ avec une loupe
  (« Titre ou auteur » pour les livres), les résultats s'affichent pendant la frappe, ✕ pour effacer.
  Plus de libellé « Titre » ni de bouton « Chercher » (la touche Rechercher du clavier suffit).
  La mention des catalogues tient en une ligne.
- **« Pas trouvé ? Saisir à la main »** est maintenant un vrai bouton ; il reprend le texte déjà tapé
  comme titre.
- Le bouton de la page d'une catégorie redevient « + Ajouter un livre » (le + dit ce qu'on fait ;
  la loupe est réservée au champ de recherche).

## 0.31.0
- **Livres : une seule action à la fois, écrite en clair.** « J'ai fini ce livre » ou « J'ai fini le tome 1 »,
  puis, une fois le tome fini, « Commencer le tome 2 ». Fini les deux boutons qui faisaient presque la même
  chose et le ▶ qui faisait penser à une vidéo. Le message qui suit « J'ai fini le tome 1 » propose aussi
  « Commencer le tome 2 » tout de suite ; « Annuler « lu » » défait le marquage, ✕ ferme sans rien faire.
- **« Ne pas lire la suite »** (dans la fiche d'un livre dont le tome est fini) : la série est rangée dans
  « Lus », et non plus dans « Arrêtés » (réservé aux livres abandonnés en cours de lecture).
- **Jeux** : « Partie jouée » et « J'ai fini ce jeu ». **Séries** : « ▶ S02E05 vu ».
- Icône toujours à gauche du texte ; ligne d'état raccourcie (« Tome 1 · commencé il y a 12 jours ») ;
  « + Ajouter » devient « Ajouter un livre » (ou un jeu, un film, une série).
- Réorganiser : le menu « Déplacer » n'encadre plus « Monter » à l'ouverture.
- Correctif : le tome proposé est bien celui qui suit le dernier tome commencé ; fermer la fiche après
  « J'arrête là » ramène à la page d'origine.

## 0.30.0
- **Livres et jeux** : la liste en haut de la catégorie ne montre plus que ce qui est **en cours**.
  Les livres lus (ou jeux terminés) sont rangés dans une section « Lus » / « Terminés », repliée, avec
  leur nombre et la durée moyenne ; ceux arrêtés (« J'arrête là ») dans une section « Arrêtés ».
  Un livre en tomes dont le suivant reste à commencer reste dans « En cours ».
- **Graphique d'une catégorie** : choisir 30 jours, 12 semaines, 12 mois (ou Nombre / Somme) ne fait
  plus remonter la page en haut.
- **Apparence « Coin »** : triangle plus grand et › placé au milieu du triangle, plus facile à viser ;
  seul le triangle ouvre la catégorie, le reste de la tuile ajoute un bâton. Il fonce à l'appui.
- **Apparence « Pastille »** sur téléphone : le rond coloré passe au-dessus du nom, qui a toute la
  largeur de la tuile — fini les mots coupés en plein milieu (« Vidan-ge »).

## 0.29.0
- **Chronologie : recherche dans les notes.** Dans « Filtrer », un champ cherche un mot dans les notes et
  les titres d'œuvres, sans tenir compte des accents ni des majuscules (« ecole » trouve « École »). Le mot
  trouvé est surligné dans la liste.
- **Chronologie : période.** Tout, 7 jours, 30 jours, 12 mois, ou « Dates… » pour choisir du … au ….
- La pastille « Filtrer » compte maintenant les critères actifs (catégories, recherche, période) et le
  résumé à côté les reprend tous ; la croix efface tout d'un coup. L'adresse de la page garde le filtre :
  on peut la mettre en favori.

## 0.28.0
- **Réorganiser** : un sélecteur « Tout | Groupes seuls » au-dessus de la liste remplace le bouton
  « Tout replier ». « Groupes seuls » replie tous les groupes pour les déplacer facilement ; un groupe
  replié affiche son nombre de catégories. Le choix est mémorisé sur l'appareil.

## 0.27.0
- Version de rangement, **sans changement visible** : l'affichage est identique (vérifié écran par écran,
  en clair et en sombre, du téléphone à l'ordinateur).
- En coulisses : la feuille de style est découpée par partie de l'application et débarrassée des restes
  des anciennes versions ; le code des pages est rangé par domaine.
- Face ID / Touch ID : la vérification des passkeys est maintenant testée avec les **jeux d'essai officiels**
  de la norme WebAuthn (W3C) avant chaque publication. Le décodeur interne refuse aussi plus proprement
  les données inattendues.

## 0.26.0
- **Sauvegarde automatique** : chaque jour, une copie de la base est gardée dans le dossier de données
  (`backups/`), pour les 7 derniers jours. Un filet en cas de fausse manœuvre, en plus des sauvegardes
  Home Assistant.
- **Correctif** : ajouter un bâton à un livre ou un jeu marqué « J'arrête là » le remet bien en cours.
- **Correctif d'affichage** sur très petit écran (320 px) : les cases à cocher à long libellé (« Compter les
  bâtons à venir… », choix de l'export) débordaient de l'écran.
- Sécurité : en-têtes de protection du navigateur ajoutés (politique de contenu, etc.).
- En coulisses : des tests automatiques (calculs, parcours dans un navigateur, mise en page de 320 px à
  l'ordinateur, en clair et en sombre) sont lancés avant chaque publication ; une version qui les échoue
  n'est plus publiée.

## 0.25.2
- **Chronologie** : plus de croix isolée en haut à droite. Quand un filtre est actif, la pastille « Filtrer · 3 »
  est coupée en deux : la partie gauche ouvre le panneau, la croix à droite efface le filtre. « Tout afficher »
  est aussi proposé dans le panneau.
- Le titre « Filtrer la chronologie » (et celui du Menu) n'est plus encadré à l'ouverture du panneau.

## 0.25.1
- **Filtre de la Chronologie simplifié** : un seul bouton « Filtrer » et une ligne qui résume ce qui est affiché
  (✕ pour tout effacer) ; la rangée de pastilles de groupes disparaît.
- **Cocher un groupe entier** fonctionne enfin dans le panneau (sur iPhone, l'appui dépliait le groupe au lieu de le
  cocher) : la case à gauche coche tout le groupe, le chevron à droite déplie ses catégories.

## 0.25.0
- **Filtrer la Chronologie** : une rangée de pastilles de groupes en haut (cumulables : un appui ajoute le
  groupe, un second le retire ; « Tout » efface le filtre), qui reste visible en faisant défiler. Le bouton de
  réglage ouvre un panneau pour cocher des catégories précises, groupe par groupe, avec « Tout cocher /
  Tout décocher », une recherche quand il y a beaucoup de catégories et le nombre de bâtons affichés.
  Le filtre est gardé dans l'adresse (favori possible) et retrouvé après avoir modifié un bâton.

## 0.24.1
- Correctif d'affichage : l'encadré en tête de la fiche d'une œuvre avait pris le style du message de la page Exporter.

## 0.24.0
- **Option « Compter les bâtons à venir dans les statistiques »** dans chaque catégorie. Décochée, un bâton daté
  de plus tard (livraison prévue, rendez-vous…) n'entre dans les chiffres, le graphique et le calendrier qu'une fois
  son heure passée ; la page l'annonce comme « Prochain bâton ». Cochée pour tes catégories existantes (rien ne
  change), décochée par défaut pour les nouvelles. Dans l'historique, ces bâtons portent l'étiquette « à venir ».
- **Importer en trois étapes** : d'abord la provenance (Chronicling ou sauvegarde Bâtons), puis les fichiers
  attendus, puis une **vérification** de ce qui sera importé (catégories, nombre de bâtons, doublons) avant de
  confirmer. Rien n'est écrit avant « Importer ».
- **Nouvelle page Exporter** : tout, ou une seule catégorie, puis « Télécharger le fichier CSV ».
- **Croix ✕ sur toutes les pages du Menu** (Archives, Importer, Exporter, Compte, Confidentialité, éléments
  masqués…) : elle ramène à l'écran d'où tu avais ouvert le menu.

## 0.23.1
- **Correctif des statistiques** : un bâton daté de plus tard dans la journée (ou la semaine, le mois, l'année)
  n'était pas compté dans « Aujourd'hui », « Cette semaine », « Ce mois » et « Cette année ». Il l'est
  désormais ; le compteur du jour des tuiles en profite aussi.

## 0.23.0
- **Nouvelle page « Apparence »** dans le Menu (elle quitte la page Compte) : choix illustrés par des vignettes,
  aperçu de tes catégories qui reste visible pendant que tu choisis.
- **Thème** : Automatique (suit l'appareil, comme avant), Clair ou Sombre.
- **Bien plus de couleurs** pour les catégories : 16 teintes en version vive, moyenne et profonde, des neutres,
  et les couleurs d'origine. Même les plus claires restent lisibles : quand la couleur sert de texte
  (compteur du jour, boutons…), Bâtons utilise automatiquement une version assez contrastée.
- Correctif : à l'ouverture du Menu sur téléphone, « Archives » n'est plus encadré.

## 0.22.1
- **Correctif : les dégradés des tuiles s'affichent enfin** (Diagonal, Vertical, Lumière, Deux teintes) : ils
  étaient remplacés par une couleur unie, sur tous les navigateurs.

## 0.22.0
- **Apparence des tuiles** (Compte › Apparence, avec aperçu de tes catégories) : 6 styles — Liseré (l'actuel),
  Plein, Dégradé, Coin, Teinté, Pastille —, 6 dégradés (Diagonal, Vertical, Lumière, Deux teintes, Pastel,
  Voile latéral) et 5 formes (Arrondie, Carrée, Très arrondie, Un coin arrondi, Coin cassé). Le réglage suit
  ton compte sur tous tes appareils. Le texte reste lisible quelle que soit la couleur d'une catégorie
  (texte clair ou foncé, ou couleur légèrement assombrie, calculé automatiquement), en mode clair comme sombre.
- **Calendrier plus lisible** : les couleurs s'adaptent à chaque catégorie (une catégorie à un bâton par jour
  affiche ses jours en couleur pleine ; une journée exceptionnelle n'éteint plus les autres), premier niveau
  plus lumineux, couleurs éclaircies en mode sombre, et légende avec les vraies valeurs (« 1 bâton »,
  « 1–2 · 3–5 · 6–8 · 9+ »…).

## 0.21.1
- **Réorganiser sur iPhone** : en déplaçant un groupe alors que d'autres étaient dépliés, le groupe
  n'était plus sous le doigt (il se retrouvait plus haut ou plus bas). Il reste maintenant sous le doigt,
  et la page se recale pour garder les groupes voisins en vue.
- **Safari ne propose plus de remplir une fiche Contact** quand on renomme un groupe ou qu'on nomme une
  catégorie (le champ s'appelle désormais « Intitulé du groupe » pour les groupes).

## 0.21.0
- **Réorganiser par glisser-déposer** : la poignée ⠿ de chaque catégorie ou groupe se glisse au doigt
  comme à la souris. Une catégorie peut changer de groupe (ou aller dans « Sans groupe ») de la même façon.
  L'ordre est enregistré aussitôt. Les flèches disparaissent ; un simple appui sur la poignée propose
  Monter, Descendre, Tout en haut / en bas et « Vers le groupe… » (au clavier : flèches haut et bas).
- **Plier / déplier les groupes** (mémorisé sur l'appareil), avec « Tout replier » ; pendant qu'on
  déplace un groupe, tous se replient pour tenir à l'écran.
- **Renommer un groupe** avec le crayon ✎ à côté de son nom. Si le nom existe déjà, Bâtons propose
  de réunir les deux groupes.
- « Terminé » devient la croix ✕, comme sur les autres pages.
- Un groupe vidé de ses catégories disparaît, comme avant.

## 0.20.1
- **Correctif : la croix ✕ ramène là d'où l'on vient.** Par exemple : accueil › Statistiques et historique
  › fiche d'un film, puis ✕ revient à la liste, et ✕ encore revient à l'accueil. Idem depuis la
  Chronologie (modifier un bâton puis ✕ ou « Enregistrer » ramène à la Chronologie), les Archives, etc.

## 0.20.0
- **Aide « ? » réécrite** pour les films, séries, livres et jeux : elle commence par l'essentiel
  (ajouter un titre : le chercher, le choisir, puis « + Ajouter le bâton ») et renvoie aux vrais
  libellés des boutons.
- **Textes valables au doigt comme à la souris** : « touche » et « tap » remplacés par « choisis »,
  « ouvre », « appuie » partout dans l'application.
- Typographie : les guillemets « » et la ponctuation ne se retrouvent plus seuls en début de ligne
  dans les aides.

## 0.19.0
- **Écran d'une catégorie films / séries / livres / jeux** (celui qui s'ouvre en touchant la tuile) :
  une croix ✕ en haut à droite ramène à l'accueil.
- **« Fiche » devient « Statistiques et historique »**, une ligne en bas de cet écran : tous les titres,
  le graphique et le calendrier. Le mot « fiche » est réservé à la page d'une œuvre.
- L'onglet **Catégories** reste en surbrillance sur toutes les pages qui en dépendent.

## 0.18.0
- **Fiche d'une catégorie** : un crayon ✎ juste à côté du nom pour la modifier (à la place du bouton
  « Modifier ») et une croix ✕ en haut à droite pour fermer la fiche (retour à l'accueil, ou à l'écran
  « Continuer » pour les films, séries, livres et jeux).
- **La même croix ✕ en haut à droite** sur la fiche d'une œuvre, la modification d'une catégorie,
  l'ajout d'un bâton à une œuvre et la modification d'un bâton : plus besoin de chercher « Annuler »
  en bas (il reste disponible à côté d'« Enregistrer »).
- Petits écrans : le titre d'une œuvre ne se coupe plus au milieu d'un mot.

## 0.17.0
- **« Nouvelle catégorie » et « Réorganiser »** sont réunis sur une ligne à part, tout en bas de
  l'accueil, sous un filet : on ne croit plus ajouter une catégorie dans le dernier groupe.
- **Réorganiser** quitte le Menu (il n'avait pas de sens depuis la Chronologie).
- **Barre du haut (ordinateur)** : même allure que la barre du bas du téléphone : fond clair,
  icône à gauche du texte, pastille sur l'onglet actif.
- Les titres « Catégories » et « Chronologie » ne s'affichent plus sur téléphone : l'onglet
  en surbrillance suffit (ils restent annoncés aux lecteurs d'écran).

## 0.16.0
- **Sur téléphone, la navigation passe en bas** : onglets Catégories, Chronologie et Menu, à portée
  de pouce. Dans Safari, deux filets la séparent nettement de la barre du navigateur ; ajoutée à
  l'écran d'accueil, elle descend jusqu'en bas comme dans une app. Sur ordinateur, rien ne change.
- **Menu** : Réorganiser, Archives, Importer, Exporter, éléments masqués et Compte au même endroit
  (onglet Menu sur téléphone, logo sur ordinateur).
- **« + Nouvelle catégorie »** devient une tuile en pointillés à la fin de la grille : la ligne de
  boutons en haut de l'accueil disparaît.
- **Lisibilité sur iPhone** : l'aide « ? » ne sort plus de l'écran, les boutons ▶ / ✓ de « Continuer »
  prennent toute la largeur avec un texte plus grand, le « ? » est à côté du titre et « Fiche » devient
  un simple lien ; plus aucun texte en dessous de 13 px.

## 0.15.0
- **Boutons explicites** : fini les icônes seules pour les actions qui enregistrent quelque chose.
  « ▶ Tome 4 · tome 3 lu », « Tome 3 lu ✓ · aujourd'hui », « ▶ S02E05 · vu », « Terminé ✓ »…
- **Infobulles** détaillées au survol (ordinateur) : chaque bouton dit exactement ce qu'il va faire.
- **Aide « ? »** sur l'écran « Continuer », la fiche d'une œuvre et le bloc Périodes : une courte
  explication des actions, au doigt comme à la souris.
- **« J'arrête là »** sur la fiche d'une série, d'un livre ou d'un jeu : il n'est plus proposé dans
  « Continuer » (par exemple, tu ne liras pas la suite). « Reprendre » le remet ; ajouter un bâton aussi.

## 0.14.0
- Livres en plusieurs tomes : **chaque tome a son début et sa fin**. « ▶ Tome 2 » marque le tome 1 lu
  et commence le tome 2 (en une fois) ; 🏁 marque le tome en cours comme lu.
- « Continuer » et la liste affichent « Tome 2 en cours depuis 3 jours » / « Tome 2 lu ».
- Fiche du livre : section « Tome par tome » avec la durée de chaque tome.
- « Annuler » défait d'un coup les deux bâtons créés par « ▶ Tome suivant ».

## 0.13.1
- « Continuer » (jeux et livres) liste **tous** les titres en cours, même commencés il y a longtemps,
  chacun avec ▶ et 🏁. Seuls disparaissent les titres terminés, et ceux jamais marqués « commencé »
  sans activité depuis 3 mois.

## 0.13.0
- Option **« Suivre des périodes »** sur les catégories simples (un rhume, une cure…) : un tap sur la tuile
  commence la période, le suivant la termine ; la tuile affiche « En cours depuis 3 jours ».
- Fiche de la catégorie : liste des périodes avec leur durée, durée moyenne et la plus longue ;
  le calendrier colore tous les jours couverts. Dates passées : « Le début » / « La fin » à l'ajout ou à la modification.
- Jeux et livres : bouton **🏁** directement dans « Continuer » pour marquer la fin sans ouvrir la fiche.
- Dates courtes corrigées (« 14 nov. » au lieu de « 14 nove. »).

## 0.12.0
- Livres : **date de début et de fin de lecture**, comme pour les jeux. « Commencé aujourd'hui » /
  « 🏁 Lu aujourd'hui » sur la fiche du livre, ou n'importe quelle date à l'ajout ou en modifiant le bâton.
- Durée (« Lu en 18 jours », « En cours depuis 5 jours ») et durée moyenne des livres lus.
- Un livre en cours de lecture reste dans « Continuer » ; le tome suivant reste proposé après un « Lu ».

## 0.11.0
- Jeux vidéo : **date de début et date de fin**. « Commencé aujourd'hui » / « 🏁 Terminé aujourd'hui »
  sur la fiche du jeu, ou n'importe quelle date via « + Ajouter une partie… » ou en modifiant le bâton.
- Durée affichée (« Terminé en 47 jours », « En cours depuis 12 jours ») et durée moyenne des jeux terminés.
- Les jeux terminés sortent de « Continuer » ; « Recommencer » pour une nouvelle partie complète.
- Export CSV : nouvelle colonne « etape » (debut / fin), reprise à l'import.

## 0.10.0
- Nouveau type de catégorie **Jeux vidéo** : recherche RAWG (clé gratuite dans Compte), plateformes,
  « ▶ Partie » en un tap, note sur 10 ; saisie manuelle possible sans clé.
- **Fiche œuvre** : historique de l'œuvre, ▶ suivant, « + Ajouter un épisode / une lecture / un visionnage / une partie… ».
- Dans les listes, le titre ouvre la fiche ; le crayon ne sert plus qu'à modifier un bâton existant
  (bouton « Mettre à jour »).

## 0.9.0
- Catégories **œuvre** : Séries, Films, Livres. Recherche dans un catalogue (TMDB, TVmaze, Google Books,
  Open Library), épisode ou tome suivant proposé en un tap, note sur 10, affiches.
- Clé TMDB réglable dans Compte › Catalogues.
- Export CSV et réimport incluant les œuvres.

## 0.8.2
- Calendrier : plus d'ascenseur horizontal sur ordinateur.

## 0.8.1
- Icône et logo de l'add-on, icône de barre latérale « bâtons barrés », icônes d'écran d'accueil iPhone.

## 0.8.0
- **Vue calendrier** dans la fiche catégorie (52 semaines × 7 jours, intensité selon le nombre de bâtons).

## 0.7.1
- Titres « Catégories » et « Chronologie » masqués visuellement (ils doublaient l'onglet actif).

## 0.7.0
- **Accès direct** facultatif par un port (onglet Réseau), avec page de connexion ; même identifiant que
  dans Home Assistant et mot de passe défini dans Compte : mêmes données.
- Compatible Nginx Proxy Manager (voir Documentation).

## 0.6.0
- **Catégories et groupes masqués**, déverrouillage par code à 6 chiffres ou Face ID / Touch ID,
  reverrouillage automatique après 5 min d'inactivité.

## 0.5.0
- Menu sur le logo (Archives, Importer, Exporter).
- Réorganisation des groupes entre eux et des catégories dans leur groupe.

## 0.4.0
- Boutons-icônes Modifier / Supprimer, passe complète responsive et accessibilité.

## 0.3.0
- **Import** des exports CSV de Chronicling (catégories, groupes, événements) et de Bâtons, sans doublons.

## 0.2.0
- Icônes Material Design avec recherche ; plus de sélection de texte sur appui long (iPhone).

## 0.1.0
- Première version : catégories, groupes, bâtons, statistiques, graphique, chronologie, archives, export CSV.

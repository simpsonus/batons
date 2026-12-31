<?php
declare(strict_types=1);

namespace Batons;

/** Œuvres (films, séries, livres) et progression (épisode, tome). */
final class Works
{
    /** Hôtes autorisés pour le téléchargement des affiches (évite de suivre n'importe quelle URL). */
    private const POSTER_HOSTS = ['image.tmdb.org', 'static.tvmaze.com', 'books.google.com',
        'books.googleusercontent.com', 'covers.openlibrary.org', 'media.rawg.io', 'adb.arcadeitalia.net', 'www.arcade-history.com'];

    /** Taille gardée : deux fois la vignette affichée (80 × 120, écrans haute densité). */
    public const POSTER_BOX = [160, 240];

    /** Images d'un jeu d'arcade (Arcade Database) : clé => [largeur, hauteur] maximales gardées. */
    public const ART = ['marquee' => [860, 400], 'title' => [480, 480], 'ingame' => [480, 480]];

    public static function find(int $userId, int $id): ?array
    {
        return Db::one('SELECT * FROM works WHERE id = ? AND user_id = ?', [$id, $userId]);
    }

    /** Œuvre issue d'un catalogue : retrouvée si déjà connue, sinon créée (avec affiche et saisons). */
    public static function fromCatalog(int $userId, string $kind, array $item): int
    {
        $id = Db::value('SELECT id FROM works WHERE user_id = ? AND source = ? AND source_id = ?',
            [$userId, $item['source'], $item['source_id']]);
        if ($id !== null) {
            if (!empty($item['slug'])) {
                Db::run('UPDATE works SET slug = ? WHERE id = ? AND slug IS NULL', [mb_substr($item['slug'], 0, 200), $id]);
            }
            if (isset($item['seasons'])) {
                self::saveSeasons((int) $id, $item['seasons'], $item['info'] ?? null);
            }
            return (int) $id;
        }
        Db::run(
            'INSERT INTO works (user_id, kind, source, source_id, slug, title, subtitle, year, meta, meta_at, info, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$userId, $kind, $item['source'], $item['source_id'], !empty($item['slug']) ? mb_substr($item['slug'], 0, 200) : null, mb_substr($item['title'], 0, 200),
             $item['subtitle'] ? mb_substr($item['subtitle'], 0, 200) : null, $item['year'],
             isset($item['seasons']) ? json_encode($item['seasons']) : null,
             isset($item['seasons']) ? Time::nowUtc() : null, isset($item['info']) ? json_encode($item['info']) : null, Time::nowUtc()]
        );
        $id = Db::lastId();
        if (!empty($item['poster'])) {
            self::downloadPoster($id, $item['poster']);
        }
        if ($kind === 'arcade' && ($w = self::find($userId, $id))) {
            self::fetchArt($w);
        }
        return $id;
    }

    /** Noms affichés des catalogues (lien « Voir sur … »). */
    public const SOURCE_NAMES = ['tmdb' => 'TMDB', 'tvmaze' => 'TVmaze', 'gbooks' => 'Google Books', 'openlibrary' => 'Open Library', 'rawg' => 'RAWG', 'igdb' => 'IGDB', 'gh' => 'Gaming History', 'mame' => 'Arcade Database'];

    /**
     * Page publique de l'œuvre sur son catalogue : ['url', 'label'], ou null (saisie à la main, id inattendu).
     * Le navigateur n'ouvre ce lien que si la personne le choisit. RAWG : adresse par slug, récupéré au besoin
     * (une fois, réponse en cache) pour les jeux ajoutés avant la v0.35 ; à défaut, page de recherche du titre.
     */
    public static function externalLink(array $w, int $userId): ?array
    {
        $id = (string) $w['source_id'];
        $url = match ($w['source']) {
            'tmdb'        => ctype_digit($id) ? 'https://www.themoviedb.org/' . ($w['kind'] === 'serie' ? 'tv' : 'movie') . '/' . $id : null,
            'tvmaze'      => ctype_digit($id) ? 'https://www.tvmaze.com/shows/' . $id : null,
            'gbooks'      => preg_match('/^[\w-]+$/', $id) ? 'https://books.google.com/books?id=' . rawurlencode($id) : null,
            'openlibrary' => preg_match('/^OL\d+[WM]$/', $id) ? 'https://openlibrary.org/' . (str_ends_with($id, 'W') ? 'works' : 'books') . '/' . $id : null,
            'rawg'        => self::rawgUrl($w, $userId),
            'gh'          => ctype_digit($id) ? 'https://www.arcade-history.com/game/' . $id . '/' : null,
            'mame'        => preg_match('/^[a-z0-9_]{1,40}$/', $id) ? 'https://adb.arcadeitalia.net/?mame=' . $id : null,
            'igdb'        => !empty($w['slug']) && preg_match('/^[a-z0-9-]+$/', (string) $w['slug']) ? 'https://www.igdb.com/games/' . $w['slug'] : null,
            default       => null,
        };
        return $url ? ['url' => $url, 'label' => 'Voir sur ' . self::SOURCE_NAMES[$w['source']]] : null;
    }

    private static function rawgUrl(array $w, int $userId): ?string
    {
        $slug = $w['slug'] ?? null;
        if (!$slug && ctype_digit((string) $w['source_id'])) {
            $d = Catalog::details('rawg', (string) $w['source_id'], 'jeu', $userId);
            if (!empty($d['slug'])) {
                $slug = $d['slug'];
                Db::run('UPDATE works SET slug = ? WHERE id = ?', [mb_substr($slug, 0, 200), $w['id']]);
            }
        }
        if ($slug && preg_match('/^[a-z0-9-]+$/', $slug)) {
            return 'https://rawg.io/games/' . $slug;
        }
        return 'https://rawg.io/search?query=' . rawurlencode((string) $w['title']);
    }

    /** Œuvre saisie à la main (hors catalogue). */
    public static function manual(int $userId, string $kind, string $title, ?string $subtitle = null, ?int $year = null): int
    {
        $title = mb_substr(trim($title), 0, 200);
        $sid = hash('sha1', $kind . '|' . mb_strtolower($title) . '|' . mb_strtolower((string) $subtitle));
        $id = Db::value('SELECT id FROM works WHERE user_id = ? AND source = ? AND source_id = ?', [$userId, 'manual', $sid]);
        if ($id !== null) {
            return (int) $id;
        }
        Db::run('INSERT INTO works (user_id, kind, source, source_id, title, subtitle, year, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$userId, $kind, 'manual', $sid, $title, $subtitle ?: null, $year, Time::nowUtc()]);
        return Db::lastId();
    }

    /** Œuvres ayant au moins un bâton dans la catégorie, de la plus récemment vue à la plus ancienne. */
    public static function inCategory(int $userId, int $categoryId): array
    {
        return Db::all(
            'SELECT w.*, MAX(e.occurred_at) AS last_at, COUNT(e.id) AS n, AVG(e.rating) AS avg_rating
               FROM works w JOIN events e ON e.work_id = w.id
              WHERE e.category_id = ? AND w.user_id = ?
              GROUP BY w.id ORDER BY last_at DESC',
            [$categoryId, $userId]
        );
    }

    /** Dernier bâton (le plus récent) de l'œuvre dans la catégorie. */
    public static function lastEvent(int $workId, int $categoryId): ?array
    {
        return Db::one('SELECT * FROM events WHERE work_id = ? AND category_id = ? ORDER BY occurred_at DESC, id DESC LIMIT 1',
            [$workId, $categoryId]);
    }

    /** Saisons connues [numéro => nb d'épisodes]. */
    public static function seasons(array $work): array
    {
        $s = $work['meta'] ? json_decode($work['meta'], true) : null;
        $out = [];
        foreach (is_array($s) ? $s : [] as $n => $count) {
            $out[(int) $n] = (int) $count;
        }
        ksort($out);
        return $out;
    }

    private static function saveSeasons(int $workId, array $seasons, ?array $info = null): void
    {
        if ($info !== null) {
            // Saisons diffusées (éventuellement aucune) + état : toujours enregistrés ensemble.
            Db::run('UPDATE works SET meta = ?, meta_at = ?, info = ? WHERE id = ?',
                [json_encode((object) $seasons), Time::nowUtc(), json_encode($info), $workId]);
        } elseif ($seasons) {
            Db::run('UPDATE works SET meta = ?, meta_at = ? WHERE id = ?', [json_encode($seasons), Time::nowUtc(), $workId]);
        }
    }

    /**
     * Record d'un jeu d'arcade : ['value', 'id', 'at'] (le plus haut, ou le plus bas si works.score_low), null sans score.
     * $before : ignorer les bâtons à partir de cet id (record avant une partie qu'on vient d'ajouter).
     */
    public static function best(array $work, int $categoryId, ?int $before = null): ?array
    {
        $dir = !empty($work['score_low']) ? 'ASC' : 'DESC';
        return Db::one('SELECT value, id, occurred_at AS at FROM events WHERE work_id = ? AND category_id = ? AND value IS NOT NULL'
            . ($before ? ' AND id <> ?' : '') . " ORDER BY value $dir, occurred_at ASC, id ASC LIMIT 1",
            $before ? [$work['id'], $categoryId, $before] : [$work['id'], $categoryId]);
    }

    /** Le score $v bat-il le record $best ? (pas de record = premier score, pas un « record battu »). */
    public static function beats(array $work, float $v, ?array $best): bool
    {
        if ($best === null) {
            return false;
        }
        return !empty($work['score_low']) ? $v < (float) $best['value'] : $v > (float) $best['value'];
    }

    /** Plateforme de la dernière partie de ce jeu (sinon de la catégorie) : proposée pour la suivante. */
    public static function lastPlatform(int $workId, int $categoryId): ?string
    {
        $p = Db::value('SELECT platform FROM events WHERE work_id = ? AND category_id = ? AND platform IS NOT NULL ORDER BY occurred_at DESC, id DESC LIMIT 1', [$workId, $categoryId])
          ?? Db::value('SELECT platform FROM events WHERE category_id = ? AND platform IS NOT NULL ORDER BY occurred_at DESC, id DESC LIMIT 1', [$categoryId]);
        return $p !== null ? (string) $p : null;
    }

    /** Records battus depuis $sinceUtc dans la catégorie (chaque partie qui dépasse le meilleur score d'avant). */
    public static function recordsSince(int $categoryId, string $sinceUtc): int
    {
        $rows = Db::all('SELECT e.work_id, e.value, e.occurred_at, w.score_low FROM events e JOIN works w ON w.id = e.work_id
                          WHERE e.category_id = ? AND e.value IS NOT NULL ORDER BY e.occurred_at, e.id', [$categoryId]);
        $best = [];
        $n = 0;
        foreach ($rows as $r) {
            $v = (float) $r['value'];
            $k = $r['work_id'];
            if (isset($best[$k]) && ($r['score_low'] ? $v < $best[$k] : $v > $best[$k]) && $r['occurred_at'] >= $sinceUtc) {
                $n++;
            }
            $best[$k] = isset($best[$k]) ? ($r['score_low'] ? min($best[$k], $v) : max($best[$k], $v)) : $v;
        }
        return $n;
    }

    /** État d'une série d'après son catalogue (voir migration 010), [] si inconnu. */
    public static function info(array $work): array
    {
        $i = !empty($work['info']) ? json_decode((string) $work['info'], true) : null;
        return is_array($i) ? $i : [];
    }

    /**
     * Série sans épisode suivant diffusé : 'complete' (terminée ou annulée, tout vu) ou 'uptodate' (en attente),
     * avec un libellé (« À jour · S05E01 prévu le 12 mars », « Vue en entier · série terminée »…).
     * Lit l'état enregistré (pas d'appel réseau). null si un épisode reste à voir.
     */
    public static function seriesState(array $work, ?array $step): ?array
    {
        if ($work['kind'] !== 'serie' || $step !== null) {
            return null;
        }
        $fresh = Db::value('SELECT info FROM works WHERE id = ?', [$work['id']]);
        $i = self::info(['info' => $fresh ?? ($work['info'] ?? null)]);
        $status = $i['status'] ?? null;
        if ($status === 'ended' || $status === 'canceled') {
            return ['state' => 'complete', 'label' => 'Vue en entier · série ' . ($status === 'ended' ? 'terminée' : 'annulée')];
        }
        $label = 'À jour';
        if (!empty($i['next']['season'])) {
            $ep = self::progress((int) $i['next']['season'], (int) $i['next']['episode'], null);
            $when = '';
            if (!empty($i['next']['date'])) {
                $d = new \DateTimeImmutable($i['next']['date'], Time::tz());
                $when = ' prévu le ' . Time::shortDate($d) . ($d->format('Y') !== date('Y') ? ' ' . $d->format('Y') : '');
            }
            $label .= ' · ' . $ep . ($when ?: ' annoncé');
        } elseif (!empty($i['announced'])) {
            $label .= ' · saison ' . (int) $i['announced'] . ' annoncée';
        }
        return ['state' => 'uptodate', 'label' => $label];
    }

    /**
     * Étape suivante : ['season' => s, 'episode' => e] (série), ['volume' => n] (livre), ou null (rien à proposer).
     * Pour une série arrivée au bout des épisodes connus, les saisons sont rafraîchies (au plus une fois par jour).
     */
    public static function next(int $userId, array $work, ?array $last): ?array
    {
        if ($work['kind'] === 'jeu') {
            return ['session' => true]; // une partie de plus (le jeu terminé est écarté par l'appelant)
        }
        if ($work['kind'] === 'arcade') {
            return ['score' => true]; // une nouvelle partie, avec son score
        }
        if ($work['kind'] === 'livre') {
            // Dernier tome renseigné (le tout dernier bâton peut être un « Lu » sans tome).
            // Tome suivant = celui qui suit le tome commencé en dernier (« Commencé », tome N) ; à défaut, le dernier tome renseigné.
            $cur = $last ? self::currentVolume((int) $last['work_id'], (int) $last['category_id']) : null;
            $vol = $cur ?? ($last ? ($last['volume'] ?: Db::value(
                'SELECT volume FROM events WHERE work_id = ? AND category_id = ? AND volume IS NOT NULL
                  ORDER BY occurred_at DESC, id DESC LIMIT 1', [$last['work_id'], $last['category_id']])) : null);
            return $vol ? ['volume' => (int) $vol + 1] : null;
        }
        if ($work['kind'] !== 'serie') {
            return null;
        }
        if (!$last || !$last['season'] || !$last['episode']) {
            return ['season' => 1, 'episode' => 1];
        }
        $s = (int) $last['season'];
        $e = (int) $last['episode'];
        $seasons = self::seasons($work);
        // Sans liste de saisons : on avance (ancienne fiche ou saisie à la main) ; avec un état connu et rien de diffusé : rien.
        $step = $seasons ? self::stepIn($seasons, $s, $e) : (empty($work['info']) ? ['season' => $s, 'episode' => $e + 1] : null);
        // Relire le catalogue : une fois pour les séries enregistrées avant la v0.41 (épisodes annoncés comptés à tort),
        // puis au plus une fois par jour quand on est à jour (nouveaux épisodes diffusés).
        $age = $work['meta_at'] ? time() - strtotime($work['meta_at'] . ' UTC') : PHP_INT_MAX;
        // v0.46 : séries enregistrées avant les durées d'épisodes : relues une fois, 3 par affichage au plus.
        $noRuntime = !empty($work['info']) && !array_key_exists('avg', self::info($work)) && $age > 3600 && self::$runtimeBudget-- > 0;
        if ($work['source'] !== 'manual' && ((empty($work['info']) && $age > 3600) || ($step === null && $age > 86400) || $noRuntime)) {
            $d = Catalog::details($work['source'], $work['source_id'], 'serie', $userId);
            if ($d && isset($d['seasons'], $d['info'])) {
                self::saveSeasons((int) $work['id'], $d['seasons'], $d['info']);
                $step = $d['seasons'] ? self::stepIn($d['seasons'], $s, $e) : null;
            } else {
                Db::run('UPDATE works SET meta_at = ? WHERE id = ?', [Time::nowUtc(), $work['id']]);
            }
        }
        return $step;
    }

    private static function stepIn(array $seasons, int $s, int $e): ?array
    {
        if (isset($seasons[$s]) && $e < $seasons[$s]) {
            return ['season' => $s, 'episode' => $e + 1];
        }
        foreach ($seasons as $n => $count) {
            if ($n > $s && $count > 0) {
                return ['season' => $n, 'episode' => 1];
            }
        }
        if (!isset($seasons[$s])) {
            return ['season' => $s, 'episode' => $e + 1]; // saison inconnue du catalogue : on avance quand même
        }
        return null; // à jour
    }

    /**
     * Début, fin et durée d'une œuvre dans une catégorie (jeux vidéo).
     * Début = dernier « Commencé » (sinon premier bâton) ; fin = dernier « Terminé » postérieur au début.
     * Renvoie ['state' => none|playing|done, 'start' => utc|null, 'finish' => utc|null, 'days' => int|null].
     */
    public static function status(int $workId, int $categoryId): array
    {
        $rows = Db::all('SELECT occurred_at, milestone FROM events WHERE work_id = ? AND category_id = ? ORDER BY occurred_at, id',
            [$workId, $categoryId]);
        if (!$rows) {
            return ['state' => 'none', 'start' => null, 'finish' => null, 'days' => null];
        }
        $start = null;
        $finish = null;
        foreach ($rows as $r) {
            if ($r['milestone'] === 'start') {
                $start = $r['occurred_at'];
                $finish = null; // nouvelle partie complète (on recommence le jeu)
            } elseif ($r['milestone'] === 'finish') {
                $finish = $r['occurred_at'];
            }
        }
        $start ??= $rows[0]['occurred_at'];
        if ($finish !== null && $finish < $start) {
            $finish = null;
        }
        $end = Time::local($finish ?? Time::nowUtc())->setTime(0, 0);
        $days = (int) Time::local($start)->setTime(0, 0)->diff($end)->days;
        return ['state' => $finish ? 'done' : 'playing', 'start' => $start, 'finish' => $finish, 'days' => $days];
    }

    /** Types d'œuvre suivis avec un début et une fin. */
    public const TRACKED = ['jeu', 'livre'];

    /** Libellés des étapes selon le type : [bâton ordinaire, début, fin, nom au pluriel]. */
    public static function milestoneLabels(string $kind): array
    {
        return $kind === 'livre'
            ? ['' => 'Une séance de lecture', 'start' => 'Le début du livre', 'finish' => 'La fin du livre', 'plural' => 'livres', 'done' => 'Lu']
            : ['' => 'Une partie', 'start' => 'Le début du jeu', 'finish' => 'La fin du jeu', 'plural' => 'jeux', 'done' => 'Terminé'];
    }

    /** Tome du dernier « Commencé » d'un livre (le tome en cours ou le dernier lu), ou null. */
    public static function currentVolume(int $workId, int $categoryId): ?int
    {
        $v = Db::value("SELECT volume FROM events WHERE work_id = ? AND category_id = ? AND milestone = 'start'
                         ORDER BY occurred_at DESC, id DESC LIMIT 1", [$workId, $categoryId]);
        return $v !== null ? (int) $v : null;
    }

    /**
     * Lecture tome par tome : pour chaque tome ayant un « Commencé », [volume, start, finish|null, days].
     * Du plus récent au plus ancien.
     */
    public static function volumes(int $workId, int $categoryId): array
    {
        $rows = Db::all("SELECT occurred_at, milestone, volume FROM events
                          WHERE work_id = ? AND category_id = ? AND milestone IN ('start', 'finish') AND volume IS NOT NULL
                          ORDER BY occurred_at, id", [$workId, $categoryId]);
        $byVol = [];
        foreach ($rows as $r) {
            $v = (int) $r['volume'];
            if ($r['milestone'] === 'start') {
                $byVol[$v] = ['volume' => $v, 'start' => $r['occurred_at'], 'finish' => null];
            } elseif (isset($byVol[$v]) && $byVol[$v]['finish'] === null) {
                $byVol[$v]['finish'] = $r['occurred_at'];
            }
        }
        foreach ($byVol as &$p) {
            $end = Time::local($p['finish'] ?? Time::nowUtc())->setTime(0, 0);
            $p['days'] = (int) Time::local($p['start'])->setTime(0, 0)->diff($end)->days;
        }
        unset($p);
        usort($byVol, static fn($a, $b) => [$b['start'], $b['volume']] <=> [$a['start'], $a['volume']]);
        return $byVol;
    }

    /** « 47 jours », « 1 jour », « le jour même » */
    public static function daysLabel(int $days): string
    {
        return $days === 0 ? 'le jour même' : $days . ' jour' . ($days > 1 ? 's' : '');
    }

    /** « S02E05 », « Tome 3 » ou '' */
    public static function progress(?int $season, ?int $episode, ?int $volume): string
    {
        if ($season && $episode) {
            return sprintf('S%02dE%02d', $season, $episode);
        }
        if ($season) {
            return 'Saison ' . $season;
        }
        if ($volume) {
            return 'Tome ' . $volume;
        }
        return '';
    }

    /** Libellé lisible pour les lecteurs d'écran : « saison 2, épisode 5 ». */
    public static function progressLong(?int $season, ?int $episode, ?int $volume): string
    {
        if ($season && $episode) {
            return "saison $season, épisode $episode";
        }
        if ($season) {
            return "saison $season";
        }
        return $volume ? "tome $volume" : '';
    }

    // --- Affiches (copiées localement : pas de requête vers les catalogues depuis le navigateur) ---

    public static function posterFile(int $workId): string
    {
        return Config::get('data_dir') . '/posters/' . $workId . '.img';
    }

    /** URL d'image autorisée (https et hôte d'un catalogue connu) ; « a|b » = plusieurs candidats, tous vérifiés. */
    public static function allowedImageUrl(string $url): bool
    {
        $list = explode('|', $url);
        if ($url === '' || count($list) > 4) {
            return false;
        }
        foreach ($list as $u) {
            $host = strtolower((string) parse_url($u, PHP_URL_HOST));
            if (parse_url($u, PHP_URL_SCHEME) !== 'https' || !in_array($host, self::POSTER_HOSTS, true)) {
                return false;
            }
        }
        return true;
    }

    /** Télécharge une image d'un catalogue (le premier candidat qui répond) et vérifie que c'en est bien une. */
    public static function fetchImage(string $url): ?string
    {
        if (!self::allowedImageUrl($url)) {
            return null;
        }
        foreach (explode('|', $url) as $u) {
            $bin = Net::binary($u);
            if ($bin !== null && ($info = @getimagesizefromstring($bin))
                && in_array($info['mime'] ?? '', ['image/jpeg', 'image/png', 'image/webp'], true)) {
                return $bin;
            }
        }
        return null;
    }

    /**
     * Réduit une image pour qu'elle ne dépasse pas ce qui est affiché (v0.43). $cover : l'image doit COUVRIR
     * la boîte (vignette recadrée), sinon elle doit y TENIR. Jamais agrandie ; sans l'extension GD, inchangée.
     */
    public static function shrink(string $bin, int $w, int $h, bool $cover): string
    {
        $info = @getimagesizefromstring($bin);
        if (!$info || !function_exists('imagecreatefromstring')) {
            return $bin;
        }
        [$sw, $sh] = $info;
        $scale = $cover ? max($w / $sw, $h / $sh) : min($w / $sw, $h / $sh);
        if ($scale >= 1 || !($src = @imagecreatefromstring($bin))) {
            return $bin;
        }
        $dst = imagescale($src, max(1, (int) round($sw * $scale)), max(1, (int) round($sh * $scale)), IMG_BICUBIC);
        if ($dst === false) {
            return $bin;
        }
        ob_start();
        $info['mime'] === 'image/png' ? imagepng($dst, null, 9) : imagejpeg($dst, null, 82);
        $out = (string) ob_get_clean();
        return $out !== '' && strlen($out) < strlen($bin) ? $out : $bin;
    }

    /**
     * Vignette d'un résultat de recherche, relayée par le serveur (le navigateur ne contacte pas
     * les catalogues) et gardée 7 jours dans data_dir/thumbs.
     */
    public static function thumb(string $url): ?string
    {
        if (!self::allowedImageUrl($url)) {
            return null;
        }
        $dir = Config::get('data_dir') . '/thumbs';
        $file = $dir . '/' . hash('sha256', $url) . '.img';
        if (is_file($file) && filemtime($file) > time() - 7 * 86400) {
            return (string) file_get_contents($file);
        }
        $bin = self::fetchImage($url);
        if ($bin !== null) {
            $bin = self::shrink($bin, self::POSTER_BOX[0], self::POSTER_BOX[1], true);
            if (is_dir($dir) || @mkdir($dir, 0775, true)) {
                @file_put_contents($file, $bin);
            }
        }
        return $bin;
    }

    private static function downloadPoster(int $workId, string $url): void
    {
        $bin = self::fetchImage($url);
        if ($bin === null) {
            return;
        }
        $bin = self::shrink($bin, self::POSTER_BOX[0], self::POSTER_BOX[1], true);
        $dir = dirname(self::posterFile($workId));
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            return;
        }
        if (@file_put_contents(self::posterFile($workId), $bin) !== false) {
            Db::run('UPDATE works SET has_poster = 1 WHERE id = ?', [$workId]);
        }
    }

    // --- Images d'un jeu d'arcade (v0.43) : flyer en vignette, marquee et deux écrans sur la fiche ------------------

    public static function artFile(int $workId, string $key): string
    {
        return Config::get('data_dir') . '/posters/' . $workId . '-' . $key . '.img';
    }

    /** Images présentes pour ce jeu (clés de ART), d'après l'état enregistré. */
    public static function art(array $work): array
    {
        $a = self::info($work)['art'] ?? [];
        return array_values(array_filter(is_array($a) ? $a : [], static fn($k) => isset(self::ART[$k])
            && is_file(self::artFile((int) $work['id'], $k))));
    }

    /**
     * Récupère une fois (côté serveur) les images d'Arcade Database d'un jeu dont la ROM MAME est connue :
     * affiche (flyer) si le jeu n'en a pas, marquee, écran-titre, écran de jeu. Réessaie après 7 jours si rien
     * n'est venu (réseau coupé). Renvoie l'œuvre à jour.
     */
    public static function fetchArt(array $w): array
    {
        $rom = (string) ($w['slug'] ?? '');
        $info = self::info($w);
        if ($w['kind'] !== 'arcade' || !preg_match('/^[a-z0-9_]{1,40}$/', $rom)
            || (isset($info['art']) && ($info['art'] || ($info['art_at'] ?? 0) > time() - 7 * 86400))) {
            return $w;
        }
        $base = \Batons\Catalog::ADB_MEDIA . $rom . '/';
        if (empty($w['has_poster'])) {
            self::downloadPoster((int) $w['id'], $base . 'flyer|' . $base . 'title');
        }
        $got = [];
        $dir = dirname(self::posterFile((int) $w['id']));
        foreach (self::ART as $k => [$mw, $mh]) {
            $bin = self::fetchImage($base . $k);
            if ($bin !== null && (is_dir($dir) || @mkdir($dir, 0775, true))
                && @file_put_contents(self::artFile((int) $w['id'], $k), self::shrink($bin, $mw, $mh, false)) !== false) {
                $got[] = $k;
            }
        }
        $info['art'] = $got;
        $info['art_at'] = time();
        Db::run('UPDATE works SET info = ? WHERE id = ?', [json_encode($info), $w['id']]);
        return self::find((int) $w['user_id'], (int) $w['id']) ?? $w;
    }

    /** Empreinte du carnet (cases à cocher depuis la fiche : on vérifie que le texte n'a pas changé). */
    public static function notesHash(array $w): string
    {
        return substr(hash('sha256', (string) ($w['notes'] ?? '')), 0, 16);
    }

    /**
     * Épisodes diffusés qui restent dans une série (v0.45), à partir du prochain épisode à voir (compris) :
     * ['season', 'count' (épisodes diffusés de la saison), 'seen' (vus avant le prochain), 'left' (dans la saison),
     * 'total' (sur toute la série)]. null si les saisons ne sont pas connues du catalogue.
     */
    public static function seriesLeft(array $work, ?array $next): ?array
    {
        if ($work['kind'] !== 'serie' || empty($next['season']) || empty($next['episode'])) {
            return null;
        }
        $seasons = self::seasons($work);
        $s = (int) $next['season'];
        $e = (int) $next['episode'];
        if (!isset($seasons[$s]) || $seasons[$s] < $e) {
            return null;
        }
        $left = $seasons[$s] - $e + 1;
        $total = $left;
        foreach ($seasons as $n => $count) {
            if ($n > $s) {
                $total += $count;
            }
        }
        return ['season' => $s, 'count' => $seasons[$s], 'seen' => $e - 1, 'left' => $left, 'total' => $total];
    }

    // --- Durées des séries (v0.46) : vu, reste à voir, rythme ------------------------------------------------------

    private static int $runtimeBudget = 3;

    /** Durée d'un épisode : [minutes, exacte] (durée de l'épisode, sinon durée type de la série), null si inconnue. */
    public static function runtimeOf(array $work, int $s, int $e): ?array
    {
        $i = self::info($work);
        $m = (int) ($i['rt'][(string) $s][$e - 1] ?? 0);
        if ($m > 0) {
            return [$m, true];
        }
        return (int) ($i['avg'] ?? 0) > 0 ? [(int) $i['avg'], false] : null;
    }

    /** Épisode suivant sans interroger le catalogue (pages de statistiques). */
    public static function nextLocal(array $work, ?array $last): ?array
    {
        if (!$last || !$last['season'] || !$last['episode']) {
            return ['season' => 1, 'episode' => 1];
        }
        $seasons = self::seasons($work);
        return $seasons ? self::stepIn($seasons, (int) $last['season'], (int) $last['episode']) : null;
    }

    /** Somme de durées d'épisodes : ['min', 'n', 'unknown' (sans durée), 'approx' (au moins une durée type)]. */
    private static function addRuntime(array &$acc, ?array $rt): void
    {
        $acc['n']++;
        if ($rt === null) {
            $acc['unknown']++;
            return;
        }
        $acc['min'] += $rt[0];
        $acc['approx'] = $acc['approx'] || !$rt[1];
    }

    private const TIME0 = ['min' => 0, 'n' => 0, 'unknown' => 0, 'approx' => false];

    /**
     * Temps d'une série : 'seen' (chaque épisode regardé, revus compris), 'left' (épisodes diffusés à partir du
     * suivant ; rien si arrêtée ou à jour), 'avg' (minutes par épisode), 'pace' (épisodes par semaine sur 30 jours,
     * null sous 2 épisodes), 'days' (jours pour finir à ce rythme).
     */
    public static function seriesTime(array $work, int $categoryId, ?array $next): array
    {
        $seen = self::TIME0;
        $rows = Db::all('SELECT season, episode, occurred_at FROM events WHERE work_id = ? AND category_id = ? AND season IS NOT NULL AND episode IS NOT NULL',
            [$work['id'], $categoryId]);
        $recent = 0;
        $since = gmdate('Y-m-d H:i:s', time() - 30 * 86400);
        foreach ($rows as $r) {
            self::addRuntime($seen, self::runtimeOf($work, (int) $r['season'], (int) $r['episode']));
            $recent += $r['occurred_at'] >= $since && $r['occurred_at'] <= Time::nowUtc() ? 1 : 0;
        }
        $left = self::TIME0;
        if ($next && !$work['stopped_at'] && !empty($next['season']) && !empty($next['episode'])) {
            foreach (self::seasons($work) as $sn => $count) {
                if ($sn < $next['season']) {
                    continue;
                }
                for ($e = $sn === (int) $next['season'] ? (int) $next['episode'] : 1; $e <= $count; $e++) {
                    self::addRuntime($left, self::runtimeOf($work, $sn, $e));
                }
            }
        }
        $known = $seen['n'] - $seen['unknown'];
        $avg = (int) (self::info($work)['avg'] ?? 0) ?: ($known > 0 ? (int) round($seen['min'] / $known) : 0);
        $pace = $recent >= 2 ? $recent / 30 * 7 : null;
        return ['seen' => $seen, 'left' => $left, 'avg' => $avg ?: null, 'pace' => $pace,
                'days' => $pace && $left['n'] > 0 ? (int) ceil($left['n'] / ($recent / 30)) : null];
    }

    /**
     * Temps d'une catégorie Séries : minutes regardées par période (semaine, mois, année + semaine précédente),
     * et pour chaque série en cours : vu / reste. Les séries arrêtées ou vues en entier ne comptent pas dans « à voir ».
     */
    public static function categoryTime(int $categoryId, bool $countFuture): array
    {
        $works = [];
        foreach (Db::all('SELECT DISTINCT w.* FROM works w JOIN events e ON e.work_id = w.id WHERE e.category_id = ?', [$categoryId]) as $w) {
            $works[(int) $w['id']] = $w;
        }
        $periods = [];
        foreach (['week' => 0, 'prev_week' => 1, 'month' => 0, 'year' => 0] as $key => $back) {
            [$from, $to] = Time::periodUtc($key === 'prev_week' ? 'week' : $key, $back);
            if (!$countFuture) {
                $to = min($to, Time::nowUtc());
            }
            $acc = self::TIME0;
            foreach (Db::all('SELECT work_id, season, episode FROM events WHERE category_id = ? AND occurred_at >= ? AND occurred_at <= ?
                               AND work_id IS NOT NULL AND season IS NOT NULL', [$categoryId, $from, $to]) as $r) {
                if (isset($works[(int) $r['work_id']])) {
                    self::addRuntime($acc, self::runtimeOf($works[(int) $r['work_id']], (int) $r['season'], (int) $r['episode']));
                }
            }
            $periods[$key] = $acc;
        }
        $open = [];
        $todo = self::TIME0;
        foreach ($works as $w) {
            if ($w['stopped_at']) {
                continue;
            }
            $last = Db::one('SELECT * FROM events WHERE work_id = ? AND category_id = ? ORDER BY occurred_at DESC, id DESC LIMIT 1', [$w['id'], $categoryId]);
            $next = self::nextLocal($w, $last);
            if ($next === null) {
                continue; // à jour ou vue en entier
            }
            $t = self::seriesTime($w, $categoryId, $next);
            if ($t['left']['n'] === 0) {
                continue;
            }
            $open[] = ['work' => $w, 'time' => $t, 'last_at' => $last['occurred_at'] ?? ''];
            foreach (['min', 'n', 'unknown'] as $k) {
                $todo[$k] += $t['left'][$k];
            }
            $todo['approx'] = $todo['approx'] || $t['left']['approx'];
        }
        usort($open, static fn($a, $b) => strcmp($b['last_at'], $a['last_at']));
        return ['periods' => $periods, 'open' => $open, 'todo' => $todo];
    }

    /** « 47 min », « 10 h 40 », « 212 h » ; « ≈ » si une durée type a servi. */
    public static function duration(int $min, bool $approx = false): string
    {
        $txt = $min < 60 ? $min . ' min' : (intdiv($min, 60) . ' h' . ($min >= 6000 || $min % 60 === 0 ? '' : ' ' . str_pad((string) ($min % 60), 2, '0', STR_PAD_LEFT)));
        return ($approx ? '≈ ' : '') . $txt;
    }

    /** « 3 semaines », « 5 jours », « 2 mois » (fin estimée à ton rythme). */
    public static function etaLabel(int $days): string
    {
        return match (true) {
            $days <= 1  => 'demain',
            $days < 14  => $days . ' jours',
            $days < 60  => (int) round($days / 7) . ' semaines',
            default     => (int) round($days / 30) . ' mois',
        };
    }

    // --- Note de l'œuvre (v0.49) ------------------------------------------------------------------------------------

    /** Ce que la note des séances désigne, pour « épisodes : 8,2 en moyenne ». */
    public const SESSION_NOUN = ['serie' => 'épisodes', 'film' => 'visionnages', 'livre' => 'lectures', 'jeu' => 'parties', 'arcade' => 'parties'];

    /**
     * Note finale à proposer (une seule fois) : œuvre sans note, jamais proposée, et finie — série vue en entier,
     * livre lu (hors tome d'une suite) ou jeu terminé — ou arrêtée (« J'arrête là »). Films et arcade : non.
     */
    public static function rateDue(array $w, array $c): bool
    {
        if ($w['rating'] !== null || (int) $w['rate_asked'] === 1 || !in_array($c['kind'], ['serie', 'livre', 'jeu'], true)) {
            return false;
        }
        $last = self::lastEvent((int) $w['id'], (int) $c['id']);
        if (!$last) {
            return false;
        }
        if ($w['stopped_at']) {
            return true;
        }
        if ($c['kind'] === 'serie') {
            return (self::seriesState($w, self::nextLocal($w, $last))['state'] ?? null) === 'complete';
        }
        $st = self::status((int) $w['id'], (int) $c['id']);
        if ($st['state'] !== 'done') {
            return false;
        }
        return $c['kind'] !== 'livre' || Db::value("SELECT volume FROM events WHERE work_id = ? AND category_id = ? AND milestone = 'finish'
            ORDER BY occurred_at DESC, id DESC LIMIT 1", [$w['id'], $c['id']]) === null;
    }

    /** Note donnée (1–10), ou retirée si on choisit la même ; « Plus tard » = ne plus proposer. */
    public static function rate(int $userId, int $workId, ?int $rating): void
    {
        Db::run('UPDATE works SET rating = ?, rate_asked = 1 WHERE id = ? AND user_id = ?', [$rating, $workId, $userId]);
    }
}

<?php
declare(strict_types=1);

namespace Batons;

/**
 * Catalogues d'œuvres, interrogés côté serveur :
 *  - films  : TMDB (clé requise) ;
 *  - séries : TMDB (clé) sinon TVmaze (sans clé, titres surtout anglais) ;
 *  - livres : Google Books, sinon Open Library.
 *
 * Chaque résultat : ['source', 'source_id', 'title', 'subtitle', 'year', 'poster' (URL ou null)].
 * Les détails d'une série ajoutent 'seasons' => [numéro => nombre d'épisodes] (hors saison 0).
 */
final class Catalog
{
    public const KINDS = ['film' => 'Films', 'serie' => 'Séries', 'livre' => 'Livres', 'jeu' => 'Jeux vidéo', 'arcade' => 'Arcade'];

    private const TMDB = 'https://api.themoviedb.org/3';
    private const TMDB_IMG = 'https://image.tmdb.org/t/p/w185';

    /** Sources utilisées pour ce type, dans l'ordre (pour l'affichage des crédits). */
    public static function sources(string $kind, int $userId): array
    {
        $tmdb = Settings::tmdbKey($userId) !== '';
        return match ($kind) {
            'film'  => $tmdb ? ['TMDB'] : [],
            'serie' => $tmdb ? ['TMDB'] : ['TVmaze'],
            'livre' => ['Google Books', 'Open Library'],
            'jeu'   => Settings::rawgKey($userId) !== '' ? ['RAWG'] : [],
            'arcade' => Settings::ghKey($userId) !== '' ? ['la liste des jeux MAME', 'Gaming History'] : ['la liste des jeux MAME'],
            default => [],
        };
    }

    public static function search(string $kind, string $q, int $userId): array
    {
        $q = trim($q);
        if (mb_strlen($q) < 2) {
            return [];
        }
        $key = Settings::tmdbKey($userId);
        return match ($kind) {
            'film'  => $key !== '' ? self::tmdbSearch('movie', $q, $key) : [],
            'serie' => $key !== '' ? self::tmdbSearch('tv', $q, $key) : self::tvmazeSearch($q),
            'livre' => self::googleBooksSearch($q) ?: self::openLibrarySearch($q),
            'jeu'   => ($rk = Settings::rawgKey($userId)) !== '' ? self::rawgSearch($q, $rk) : [],
            // Arcade (v0.48) : index MAME local d'abord (titre ou nom de ROM, sans réseau) ; Gaming History seulement
            // s'il ne trouve rien (son site est souvent derrière une vérification Cloudflare).
            'arcade' => self::mameSearch($q) ?: (($gk = Settings::ghKey($userId)) !== '' ? self::ghSearch($q, $gk) : []),
            default => [],
        };
    }

    /** Détails d'une œuvre (null si introuvable ou catalogue injoignable). */
    public static function details(string $source, string $id, string $kind, int $userId): ?array
    {
        $key = Settings::tmdbKey($userId);
        return match ($source) {
            'tmdb'        => $key !== '' ? self::tmdbDetails($kind === 'serie' ? 'tv' : 'movie', $id, $key) : null,
            'tvmaze'      => self::tvmazeDetails($id),
            'gbooks'      => self::googleBooksDetails($id),
            'openlibrary' => self::openLibraryDetails($id),
            'rawg'        => ($rk = Settings::rawgKey($userId)) !== '' ? self::rawgDetails($id, $rk) : null,
            'gh'          => ($gk = Settings::ghKey($userId)) !== '' ? self::ghDetails($id, $gk) : null,
            'mame'        => self::mameItem($id),
            default       => null,
        };
    }

    // --- TMDB ----------------------------------------------------------------------------

    /** Clé v3 (32 caractères) en paramètre, ou jeton v4 (« eyJ… ») en en-tête Bearer. */
    private static function tmdbGet(string $path, array $params, string $key, int $ttl = 86400): ?array
    {
        $headers = [];
        if (strlen($key) > 40) {
            $headers[] = 'Authorization: Bearer ' . $key;
        } else {
            $params['api_key'] = $key;
        }
        $params['language'] = 'fr-FR';
        return Net::json(self::TMDB . $path . '?' . http_build_query($params), $headers, $ttl);
    }

    private static function tmdbSearch(string $type, string $q, string $key): array
    {
        $data = self::tmdbGet("/search/$type", ['query' => $q, 'include_adult' => 'false'], $key, 3600);
        $out = [];
        foreach (array_slice($data['results'] ?? [], 0, 12) as $r) {
            $out[] = self::tmdbItem($type, $r);
        }
        return $out;
    }

    private static function tmdbDetails(string $type, string $id, string $key): ?array
    {
        if (!ctype_digit($id)) {
            return null;
        }
        // Séries : relu chaque jour (nouveaux épisodes diffusés) ; films : une semaine.
        $r = self::tmdbGet("/$type/$id", [], $key, $type === 'tv' ? 86400 : 7 * 86400);
        if (!$r || !isset($r['id'])) {
            return null;
        }
        $item = self::tmdbItem($type, $r);
        if ($type === 'tv') {
            [$item['seasons'], $item['info']] = self::tmdbAired($r);
        }
        return $item;
    }

    private static function tmdbItem(string $type, array $r): array
    {
        $title = $type === 'tv' ? ($r['name'] ?? '') : ($r['title'] ?? '');
        $orig = $type === 'tv' ? ($r['original_name'] ?? '') : ($r['original_title'] ?? '');
        $date = $type === 'tv' ? ($r['first_air_date'] ?? '') : ($r['release_date'] ?? '');
        return [
            'source' => 'tmdb', 'source_id' => (string) $r['id'],
            'title' => $title,
            'subtitle' => ($orig !== '' && $orig !== $title) ? $orig : null,
            'year' => preg_match('/^\d{4}/', (string) $date, $m) ? (int) $m[0] : null,
            'poster' => !empty($r['poster_path']) ? self::TMDB_IMG . $r['poster_path'] : null,
        ];
    }

    // --- TVmaze (séries, sans clé) ------------------------------------------------------------

    private static function tvmazeSearch(string $q): array
    {
        $data = Net::json('https://api.tvmaze.com/search/shows?' . http_build_query(['q' => $q]), [], 3600) ?? [];
        $out = [];
        foreach (array_slice($data, 0, 12) as $r) {
            if (isset($r['show']['id'])) {
                $out[] = self::tvmazeItem($r['show']);
            }
        }
        return $out;
    }

    private static function tvmazeDetails(string $id): ?array
    {
        if (!ctype_digit($id)) {
            return null;
        }
        $show = Net::json("https://api.tvmaze.com/shows/$id", [], 7 * 86400);
        if (!$show || !isset($show['id'])) {
            return null;
        }
        $item = self::tvmazeItem($show);
        [$item['seasons'], $item['info']] = self::tvmazeAired($show, Net::json("https://api.tvmaze.com/shows/$id/episodes", [], 86400) ?? [], time());
        return $item;
    }

    private static function tvmazeItem(array $s): array
    {
        return [
            'source' => 'tvmaze', 'source_id' => (string) $s['id'],
            'title' => (string) ($s['name'] ?? ''),
            'subtitle' => null,
            'year' => preg_match('/^\d{4}/', (string) ($s['premiered'] ?? ''), $m) ? (int) $m[0] : null,
            'poster' => $s['image']['medium'] ?? null,
        ];
    }

    // --- Jeux vidéo : RAWG (clé gratuite ; lien vers RAWG obligatoire là où ses données s'affichent) ---

    private static function rawgSearch(string $q, string $key): array
    {
        $data = Net::json('https://api.rawg.io/api/games?' . http_build_query([
            'search' => $q, 'page_size' => 12, 'key' => $key,
        ]), [], 3600);
        $out = [];
        foreach ($data['results'] ?? [] as $r) {
            if (isset($r['id'])) {
                $out[] = self::rawgItem($r);
            }
        }
        return $out;
    }

    private static function rawgDetails(string $id, string $key): ?array
    {
        if (!ctype_digit($id)) {
            return null;
        }
        $r = Net::json("https://api.rawg.io/api/games/$id?" . http_build_query(['key' => $key]), [], 7 * 86400);
        return ($r && isset($r['id'])) ? self::rawgItem($r) : null;
    }

    private static function rawgItem(array $r): array
    {
        $platforms = array_filter(array_map(static fn($p) => $p['platform']['name'] ?? null, array_slice($r['platforms'] ?? [], 0, 3)));
        return [
            'source' => 'rawg', 'source_id' => (string) $r['id'], 'slug' => isset($r['slug']) ? (string) $r['slug'] : null,
            'title' => (string) ($r['name'] ?? ''),
            'subtitle' => $platforms ? implode(', ', $platforms) : null,
            'year' => preg_match('/^\d{4}/', (string) ($r['released'] ?? ''), $m) ? (int) $m[0] : null,
            'poster' => $r['background_image'] ?? null,
        ];
    }

    // --- Livres ---------------------------------------------------------------------------------

    private static function googleBooksSearch(string $q): array
    {
        $data = Net::json('https://www.googleapis.com/books/v1/volumes?' . http_build_query([
            'q' => $q, 'maxResults' => 12, 'printType' => 'books', 'langRestrict' => 'fr',
        ]), [], 3600);
        $out = [];
        foreach ($data['items'] ?? [] as $r) {
            $out[] = self::googleBooksItem($r);
        }
        return $out;
    }

    private static function googleBooksDetails(string $id): ?array
    {
        if (!preg_match('/^[\w-]{4,40}$/', $id)) {
            return null;
        }
        $r = Net::json('https://www.googleapis.com/books/v1/volumes/' . $id, [], 7 * 86400);
        return ($r && isset($r['id'])) ? self::googleBooksItem($r) : null;
    }

    private static function googleBooksItem(array $r): array
    {
        $v = $r['volumeInfo'] ?? [];
        $poster = $v['imageLinks']['thumbnail'] ?? $v['imageLinks']['smallThumbnail'] ?? null;
        return [
            'source' => 'gbooks', 'source_id' => (string) $r['id'],
            'title' => trim(($v['title'] ?? '') . (isset($v['subtitle']) ? ' — ' . $v['subtitle'] : '')),
            'subtitle' => isset($v['authors']) ? implode(', ', array_slice($v['authors'], 0, 3)) : null,
            'year' => preg_match('/^\d{4}/', (string) ($v['publishedDate'] ?? ''), $m) ? (int) $m[0] : null,
            'poster' => $poster ? preg_replace('/^http:/', 'https:', $poster) : null,
        ];
    }

    private static function openLibrarySearch(string $q): array
    {
        $data = Net::json('https://openlibrary.org/search.json?' . http_build_query([
            'q' => $q, 'limit' => 12, 'fields' => 'key,title,author_name,first_publish_year,cover_i',
        ]), [], 3600);
        $out = [];
        foreach ($data['docs'] ?? [] as $r) {
            $out[] = self::openLibraryItem($r);
        }
        return $out;
    }

    private static function openLibraryDetails(string $id): ?array
    {
        if (!preg_match('/^OL\d+W$/', $id)) {
            return null;
        }
        $r = Net::json("https://openlibrary.org/works/$id.json", [], 7 * 86400);
        if (!$r || empty($r['title'])) {
            return null;
        }
        return [
            'source' => 'openlibrary', 'source_id' => $id, 'title' => (string) $r['title'], 'subtitle' => null,
            'year' => null,
            'poster' => !empty($r['covers'][0]) ? 'https://covers.openlibrary.org/b/id/' . (int) $r['covers'][0] . '-M.jpg' : null,
        ];
    }

    private static function openLibraryItem(array $r): array
    {
        return [
            'source' => 'openlibrary', 'source_id' => basename((string) ($r['key'] ?? '')),
            'title' => (string) ($r['title'] ?? ''),
            'subtitle' => isset($r['author_name']) ? implode(', ', array_slice($r['author_name'], 0, 3)) : null,
            'year' => isset($r['first_publish_year']) ? (int) $r['first_publish_year'] : null,
            'poster' => !empty($r['cover_i']) ? 'https://covers.openlibrary.org/b/id/' . (int) $r['cover_i'] . '-M.jpg' : null,
        ];
    }

    // --- Compléments pour les liens de la fiche (IMDb, ISBN, bande-annonce, où regarder) -------------

    /**
     * Faits utiles aux liens d'une œuvre, lus côté serveur et mis en cache (http_cache) :
     * ['imdb' => 'tt…'|null, 'tmdb' => id|null, 'isbn' => '978…'|null, 'trailer' => clé YouTube|null,
     *  'watch' => liste de plateformes en abonnement en France | null (inconnu), 'watch_link' => URL|null].
     */
    public static function extras(array $w, int $userId, bool $withTmdb): array
    {
        $out = ['imdb' => null, 'tmdb' => null, 'isbn' => null, 'trailer' => null, 'watch' => null, 'watch_link' => null];
        $id = (string) $w['source_id'];
        $key = $withTmdb ? Settings::tmdbKey($userId) : '';
        $type = $w['kind'] === 'serie' ? 'tv' : 'movie';
        if ($w['source'] === 'tmdb' && ctype_digit($id)) {
            $out['tmdb'] = (int) $id;
        } elseif ($w['source'] === 'tvmaze' && ctype_digit($id)) {
            $show = Net::json("https://api.tvmaze.com/shows/$id", [], 7 * 86400);
            $imdb = (string) ($show['externals']['imdb'] ?? '');
            if (preg_match('/^tt\d+$/', $imdb)) {
                $out['imdb'] = $imdb;
                if ($key !== '') {
                    $f = self::tmdbGet("/find/$imdb", ['external_source' => 'imdb_id'], $key, 7 * 86400);
                    $out['tmdb'] = isset($f['tv_results'][0]['id']) ? (int) $f['tv_results'][0]['id'] : null;
                }
            }
        } elseif ($w['source'] === 'gbooks' && preg_match('/^[\w-]{4,40}$/', $id)) {
            $v = Net::json('https://www.googleapis.com/books/v1/volumes/' . $id, [], 7 * 86400);
            $out['isbn'] = self::isbn($v['volumeInfo']['industryIdentifiers'] ?? []);
        }
        if ($out['tmdb'] && $key !== '') {
            $r = self::tmdbGet("/$type/{$out['tmdb']}", [
                'append_to_response' => 'videos,external_ids,watch/providers', 'include_video_language' => 'fr,en,null',
            ], $key, 86400);
            if ($r) {
                $imdb = (string) ($r['imdb_id'] ?? $r['external_ids']['imdb_id'] ?? '');
                $out['imdb'] ??= preg_match('/^tt\d+$/', $imdb) ? $imdb : null;
                $out['trailer'] = self::trailer($r['videos']['results'] ?? []);
                [$out['watch'], $out['watch_link']] = self::watch($r['watch/providers']['results'] ?? null);
            }
        }
        return $out;
    }

    /** ISBN-13 de préférence, sinon ISBN-10. */
    public static function isbn(array $ids): ?string
    {
        $by = [];
        foreach ($ids as $i) {
            $by[$i['type'] ?? ''] = preg_replace('/[^0-9X]/', '', strtoupper((string) ($i['identifier'] ?? '')));
        }
        foreach (['ISBN_13' => 13, 'ISBN_10' => 10] as $t => $len) {
            if (isset($by[$t]) && strlen($by[$t]) === $len) {
                return $by[$t];
            }
        }
        return null;
    }

    /** Bande-annonce YouTube : en français d'abord, puis la première officielle. */
    public static function trailer(array $videos): ?string
    {
        $ok = array_values(array_filter($videos, static fn($v) => ($v['site'] ?? '') === 'YouTube'
            && in_array($v['type'] ?? '', ['Trailer', 'Teaser'], true) && preg_match('/^[\w-]{6,20}$/', (string) ($v['key'] ?? ''))));
        usort($ok, static fn($a, $b) => [($a['iso_639_1'] ?? '') !== 'fr', ($a['type'] ?? '') !== 'Trailer', empty($a['official'])]
            <=> [($b['iso_639_1'] ?? '') !== 'fr', ($b['type'] ?? '') !== 'Trailer', empty($b['official'])]);
        return $ok[0]['key'] ?? null;
    }

    /** Plateformes en abonnement en France (données JustWatch via TMDB) : [noms, lien] ; [null, null] si inconnu. */
    public static function watch(?array $results): array
    {
        if ($results === null) {
            return [null, null];
        }
        $fr = $results['FR'] ?? [];
        $list = $fr['flatrate'] ?? [];
        usort($list, static fn($a, $b) => ($a['display_priority'] ?? 99) <=> ($b['display_priority'] ?? 99));
        $names = array_values(array_unique(array_filter(array_map(static fn($p) => (string) ($p['provider_name'] ?? ''), $list))));
        $link = (string) ($fr['link'] ?? '');
        return [$names, str_starts_with($link, 'https://www.themoviedb.org/') ? $link : null];
    }

    // --- Épisodes diffusés seulement (v0.41) ---------------------------------------------------------

    /**
     * TMDB : saisons limitées au dernier épisode diffusé (« last_episode_to_air ») + état de la série.
     * @return array{0: array<int,int>, 1: array}
     */
    public static function tmdbAired(array $r): array
    {
        $last = $r['last_episode_to_air'] ?? null;
        $ls = (int) ($last['season_number'] ?? 0);
        $le = (int) ($last['episode_number'] ?? 0);
        $seasons = [];
        $maxAnnounced = 0;
        foreach ($r['seasons'] ?? [] as $s) {
            $n = (int) ($s['season_number'] ?? 0);
            $count = (int) ($s['episode_count'] ?? 0);
            if ($n <= 0) {
                continue;
            }
            $maxAnnounced = max($maxAnnounced, $n);
            if ($last && $n < $ls && $count > 0) {
                $seasons[$n] = $count;
            } elseif ($last && $n === $ls) {
                $seasons[$n] = $le;
            }
        }
        ksort($seasons);
        $nx = $r['next_episode_to_air'] ?? null;
        $status = match ((string) ($r['status'] ?? '')) {
            'Ended' => 'ended', 'Canceled' => 'canceled', 'Returning Series', 'In Production', 'Planned', 'Pilot' => 'running', default => null,
        };
        return [$seasons, [
            'status'    => $status,
            'next'      => $nx ? ['season' => (int) $nx['season_number'], 'episode' => (int) $nx['episode_number'],
                                  'date' => preg_match('/^\d{4}-\d\d-\d\d$/', (string) ($nx['air_date'] ?? '')) ? $nx['air_date'] : null] : null,
            'announced' => $maxAnnounced > $ls ? $maxAnnounced : null,
            // TMDB ne donne qu'une durée type par série (les durées par épisode demandent un appel par saison).
            'avg'       => (int) (($r['episode_run_time'] ?? [])[0] ?? 0) ?: ((int) ($last['runtime'] ?? 0) ?: null),
            'rt'        => [],
        ]];
    }

    /**
     * TVmaze : un épisode compte s'il est diffusé (airstamp passé) ; le premier à venir donne « next ».
     * @return array{0: array<int,int>, 1: array}
     */
    public static function tvmazeAired(array $show, array $episodes, int $now): array
    {
        $seasons = [];
        $next = null;
        $maxSeason = 0;
        $rt = [];
        foreach ($episodes as $ep) {
            $s = (int) ($ep['season'] ?? 0);
            if ($s <= 0 || !isset($ep['number'])) {
                continue;
            }
            $maxSeason = max($maxSeason, $s);
            $when = !empty($ep['airstamp']) ? strtotime((string) $ep['airstamp']) : (!empty($ep['airdate']) ? strtotime($ep['airdate'] . ' 23:59:59 UTC') : false);
            if ($when !== false && $when <= $now) {
                $seasons[$s] = max($seasons[$s] ?? 0, (int) $ep['number']);
                if ((int) ($ep['runtime'] ?? 0) > 0) {   // durée de l'épisode en minutes (v0.46)
                    $rt[$s][(int) $ep['number']] = (int) $ep['runtime'];
                }
            } elseif ($next === null || [$s, (int) $ep['number']] < [$next['season'], $next['episode']]) {
                $next = ['season' => $s, 'episode' => (int) $ep['number'],
                         'date' => preg_match('/^\d{4}-\d\d-\d\d$/', (string) ($ep['airdate'] ?? '')) ? $ep['airdate'] : null];
            }
        }
        ksort($seasons);
        $airedMax = $seasons ? max(array_keys($seasons)) : 0;
        $status = match ((string) ($show['status'] ?? '')) {
            'Ended' => 'ended', 'Running', 'In Development', 'To Be Determined' => 'running', default => null,
        };
        $known = $rt ? array_merge(...array_values(array_map('array_values', $rt))) : [];
        $avg = (int) ($show['averageRuntime'] ?? 0) ?: (int) ($show['runtime'] ?? 0) ?: ($known ? (int) round(array_sum($known) / count($known)) : 0);
        return [$seasons, ['status' => $status, 'next' => $next, 'announced' => $maxSeason > $airedMax ? $maxSeason : null,
                           'avg' => $avg ?: null, 'rt' => self::packRuntimes($rt)]];
    }

    /** Durées par épisode : {saison: [durée de l'ép. 1, de l'ép. 2…]} (0 = inconnue), pour works.info.rt. */
    public static function packRuntimes(array $rt): array
    {
        $out = [];
        ksort($rt);
        foreach ($rt as $s => $eps) {
            $max = max(array_keys($eps));
            $out[(string) $s] = array_map(static fn($i) => (int) ($eps[$i] ?? 0), range(1, $max));
        }
        return $out;
    }

    // --- Gaming History (arcade-history.com, v0.42.1) : source principale des jeux d'arcade ---------------------------
    // Clé gratuite (usage non commercial), en-tête X-API-Key. Réponse : {status, data: [{id, game, rom, publisher, year,
    // category, type, images}]}. Une fiche par modèle de borne : on regroupe les doublons d'un même titre.

    private const GH = 'https://www.arcade-history.com/api.php';

    /** Images MAME d'Arcade Database (sans clé) : <rom>/flyer, marquee, title, ingame. */
    public const ADB_MEDIA = 'https://adb.arcadeitalia.net/media/mame/machines/';

    // --- Index MAME local (v0.48) : app/catalog/mame.php, [titre, année, fabricant, ROM] -------------------------------

    private static ?array $mame = null;

    private static function mameIndex(): array
    {
        if (self::$mame === null) {
            $f = dirname(__DIR__) . '/catalog/mame.php';
            self::$mame = is_file($f) ? (require $f) : [];
        }
        return self::$mame;
    }

    /** Clé de comparaison : minuscules sans accents, ni ponctuation ni espaces (« Ghosts'n Goblins » = « ghostsngoblins »). */
    private static function mameKey(string $s): string
    {
        return preg_replace('/[^a-z0-9]+/', '', Db::fold($s)) ?? '';
    }

    /**
     * Recherche par titre ou nom de ROM : ROM exacte, titre exact, début du titre, début d'un mot, puis contenu ;
     * « digdug » trouve « Dig Dug » (espaces ignorés), « slapfight » trouve la ROM « slapfigh » (8 caractères).
     */
    public static function mameSearch(string $q): array
    {
        $k = self::mameKey($q);
        if (strlen($k) < 2) {
            return [];
        }
        $words = array_values(array_filter(preg_split('/\s+/', Db::fold($q)) ?: []));
        $hits = [];
        foreach (self::mameIndex() as $i => [$title, $year, $dev, $rom]) {
            $tk = self::mameKey($title);
            $rank = match (true) {
                $rom === $k || $rom === substr($k, 0, 8) => 0,
                $tk === $k                                => 1,
                str_starts_with($tk, $k)                  => 2,
                (bool) preg_match('/(^|[^a-z0-9])' . preg_quote(Db::fold($words[0] ?? ''), '/') . '/', Db::fold($title))
                    && self::allWords($words, Db::fold($title)) => 3,
                str_contains($tk, $k)                     => 4,
                default                                   => null,
            };
            if ($rank !== null) {
                $hits[] = [$rank, preg_match('/bootleg|hack/i', $dev) ? 1 : 0, strlen($title), $i];   // versions pirates après
            }
        }
        sort($hits);
        $idx = self::mameIndex();
        return array_map(static fn($h) => self::mameRow($idx[$h[3]]), array_slice($hits, 0, 12));
    }

    private static function allWords(array $words, string $title): bool
    {
        foreach ($words as $w) {
            if (!str_contains($title, $w)) {
                return false;
            }
        }
        return true;
    }

    private static function mameRow(array $r): array
    {
        [$title, $year, $dev, $rom] = $r;
        return [
            'source' => 'mame', 'source_id' => $rom, 'slug' => $rom,
            'title' => $title,
            'subtitle' => trim(($dev !== '' ? $dev . ' · ' : '') . 'Arcade'),
            'year' => $year,
            // Vignette : flyer d'Arcade Database, à défaut l'écran-titre (relayés par le serveur).
            'poster' => self::ADB_MEDIA . $rom . '/flyer|' . self::ADB_MEDIA . $rom . '/title',
        ];
    }

    /** Fiche d'un jeu de l'index par sa ROM (sans réseau). */
    public static function mameItem(string $rom): ?array
    {
        foreach (self::mameIndex() as $r) {
            if ($r[3] === $rom) {
                return self::mameRow($r);
            }
        }
        return null;
    }

    /** Dernière erreur d'un catalogue pendant cette requête (affichée à la place de « Aucun résultat », v0.47). */
    public static ?string $lastError = null;

    public static function ghSearch(string $q, string $key): array
    {
        $url = self::GH . '?' . http_build_query(['search' => $q]);
        $data = Net::json($url, ['X-API-Key: ' . $key], 3600, static fn(array $d) => ($d['status'] ?? '') === 'success');
        if (($data['status'] ?? '') !== 'success') {   // réponse refusée ou inattendue : on dit pourquoi
            $p = Net::probe($url, ['X-API-Key: ' . $key]);
            self::$lastError = self::ghExplain($p['status'], $p['body'], $p['headers'] ?? []);
            return [];
        }
        $rows = is_array($data['data'] ?? null) ? $data['data'] : [];
        $items = [];
        $seen = [];
        foreach ($rows as $r) {
            $it = self::ghItem($r);
            $dup = mb_strtolower($it['title']) . '|' . ($it['_arcade'] ? 'a' : $it['subtitle']);
            if ($it['title'] === '' || isset($seen[$dup])) {
                continue;
            }
            $seen[$dup] = true;
            $items[] = $it;
        }
        usort($items, static fn($a, $b) => $b['_arcade'] <=> $a['_arcade']); // tri stable : ordre du catalogue gardé
        return array_map(static function ($i) { unset($i['_arcade']); return $i; }, array_slice($items, 0, 12));
    }

    /** Message clair pour une réponse de Gaming History qui n'est pas un succès ; null si c'en est un. */
    public static function ghExplain(int $status, ?string $body, array $respHeaders = []): ?string
    {
        $d = $body !== null ? json_decode($body, true) : null;
        $msg = is_array($d) ? trim((string) ($d['message'] ?? $d['error'] ?? $d['msg'] ?? '')) : '';
        // Réponse en HTML (pas du JSON) : c'est le plus souvent la protection du site, pas l'API (v0.47.1).
        if (!is_array($d) && $status >= 400 && $status < 500 && $status !== 429) {
            $html = strtolower((string) $body) . ' ' . implode(' ', $respHeaders);
            $shield = match (true) {
                str_contains($html, 'cf-ray') || str_contains($html, 'cloudflare') => 'Cloudflare',
                str_contains($html, 'captcha') || str_contains($html, 'just a moment') => 'anti-robot',
                default => null,
            };
            $text = trim(preg_replace('/\s+/', ' ', strip_tags(preg_replace('#<(script|style)\b.*?</\1>#is', '', (string) $body))));
            return 'Gaming History a répondu « erreur ' . $status . ' » par une page web, pas par son API'
                . ($shield ? ' : la protection ' . $shield . ' du site bloque probablement les demandes venant de ton serveur. Ce n\'est sans doute pas la clé.' : '.')
                . ($text !== '' ? ' Début de la page : « ' . mb_substr($text, 0, 140) . ' ».' : ' Page vide.');
        }
        $msg = $msg !== '' ? ' Réponse du site : « ' . mb_substr($msg, 0, 160) . ' ».' : '';
        if ($status >= 200 && $status < 300 && is_array($d) && ($d['status'] ?? '') === 'success') {
            return null;
        }
        return match (true) {
            $status === 0                    => 'Gaming History ne répond pas (site injoignable depuis le serveur). Réessaie plus tard.',
            $status === 401 || $status === 403 => 'Gaming History refuse la clé (erreur ' . $status . ').' . $msg . ' Vérifie-la dans Menu › Compte.',
            $status === 429                  => 'Gaming History : trop de recherches pour aujourd\'hui (quota de la clé gratuite).' . $msg,
            $status >= 500                   => 'Gaming History est en panne (erreur ' . $status . '). Réessaie plus tard.',
            $status >= 300                   => 'Gaming History a répondu par une erreur ' . $status . '.' . $msg,
            !is_array($d)                    => 'Gaming History a répondu quelque chose d\'inattendu (pas du JSON).',
            default                          => 'Gaming History n\'a pas accepté la demande.' . ($msg ?: ' Statut : « ' . (string) ($d['status'] ?? '?') . ' ».'),
        };
    }

    /** « Tester la clé » (Menu › Compte) : recherche de « galaga » sans cache. */
    public static function ghCheck(string $key): array
    {
        $p = Net::probe(self::GH . '?' . http_build_query(['search' => 'galaga']), ['X-API-Key: ' . $key]);
        $err = self::ghExplain($p['status'], $p['body'], $p['headers'] ?? []);
        if ($err !== null) {
            return ['ok' => false, 'msg' => $err];
        }
        $n = count((array) (json_decode((string) $p['body'], true)['data'] ?? []));
        return ['ok' => true, 'msg' => 'Clé Gaming History acceptée : ' . $n . ' résultat' . ($n > 1 ? 's' : '') . ' pour « galaga ».'];
    }

    private static function ghDetails(string $id, string $key): ?array
    {
        if (!ctype_digit($id)) {
            return null;
        }
        $data = Net::json(self::GH . '?id=' . $id, ['X-API-Key: ' . $key], 7 * 86400, static fn(array $d) => ($d['status'] ?? '') === 'success');
        $r = $data['data'] ?? null;
        $r = is_array($r) && isset($r[0]) ? $r[0] : $r;
        if (!is_array($r) || empty($r['id'])) {
            return null;
        }
        $it = self::ghItem($r);
        unset($it['_arcade']);
        return $it;
    }

    public static function ghItem(array $r): array
    {
        $raw = (string) ($r['game'] ?? '');
        $title = trim((string) preg_replace('/\s*\[[^\]]*\]\s*$/u', '', $raw));
        $publisher = trim((string) preg_replace('/\s*\[[^\]]*\]/u', '', (string) ($r['publisher'] ?? '')));
        $arcade = strtoupper((string) ($r['category'] ?? '')) === 'ARCADE';
        $type = (string) ($r['type'] ?? '');
        $kind = $arcade ? 'Arcade' : rtrim(preg_replace('/\s+(cart|game|disk)\.?$/i', '', $type) ?? $type, '. ');
        $roms = array_values(array_filter(explode(',', (string) ($r['rom'] ?? '')), static fn($x) => preg_match('/^[a-z0-9_]+$/', $x)));
        $img = null;
        foreach ((array) ($r['images'] ?? []) as $u) {
            if (is_string($u) && str_starts_with($u, 'https://')) {
                $img = $u;
                break;
            }
        }
        // Vignette (v0.43) : flyer d'Arcade Database par la ROM (bornes seulement), sinon l'image du catalogue,
        // sinon la 1re copie d'écran de Gaming History. Candidats séparés par « | » (Works::fetchImage essaie dans l'ordre).
        $gid = (int) ($r['id'] ?? 0);
        $cands = array_filter([
            $arcade && $roms ? self::ADB_MEDIA . $roms[0] . '/flyer' : null,
            $img,
            $gid > 0 ? 'https://www.arcade-history.com/images/game/' . $gid . '_1.png' : null,
        ]);
        return [
            'source' => 'gh', 'source_id' => (string) $gid,
            'slug' => $roms[0] ?? null, // nom de ROM MAME : lien direct vers Arcade Database
            'title' => $title !== '' ? $title : $raw,
            'subtitle' => implode(' · ', array_filter([$publisher ?: null, $kind ?: null])) ?: null,
            'year' => preg_match('/^\d{4}$/', (string) ($r['year'] ?? '')) ? (int) $r['year'] : null,
            'poster' => $cands ? implode('|', $cands) : null,
            '_arcade' => $arcade,
        ];
    }
}

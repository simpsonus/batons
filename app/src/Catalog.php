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
            'arcade' => in_array('', Settings::igdb($userId), true) ? [] : ['IGDB'],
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
            'arcade' => self::igdbSearch($q, $userId),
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
            'igdb'        => self::igdbDetails($id, $userId),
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
        foreach ($episodes as $ep) {
            $s = (int) ($ep['season'] ?? 0);
            if ($s <= 0 || !isset($ep['number'])) {
                continue;
            }
            $maxSeason = max($maxSeason, $s);
            $when = !empty($ep['airstamp']) ? strtotime((string) $ep['airstamp']) : (!empty($ep['airdate']) ? strtotime($ep['airdate'] . ' 23:59:59 UTC') : false);
            if ($when !== false && $when <= $now) {
                $seasons[$s] = max($seasons[$s] ?? 0, (int) $ep['number']);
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
        return [$seasons, ['status' => $status, 'next' => $next, 'announced' => $maxSeason > $airedMax ? $maxSeason : null]];
    }

    // --- IGDB (jeux d'arcade, v0.42) : identifiants d'une application Twitch, jeton demandé par le serveur ------------

    private const IGDB = 'https://api.igdb.com/v4';
    public const IGDB_IMG = 'https://images.igdb.com/igdb/image/upload/t_cover_big/';

    /** Jeton d'application Twitch (client credentials), gardé dans les réglages jusqu'à son expiration. */
    private static function igdbToken(int $userId): ?string
    {
        [$id, $secret] = Settings::igdb($userId);
        if ($id === '' || $secret === '') {
            return null;
        }
        $cacheKey = 'igdb_token_' . substr(hash('sha256', $id . $secret), 0, 12);
        $saved = json_decode((string) Settings::get($userId, $cacheKey), true);
        if (is_array($saved) && ($saved['exp'] ?? 0) > time() + 300) {
            return (string) $saved['token'];
        }
        $r = Net::post('https://id.twitch.tv/oauth2/token?' . http_build_query(
            ['client_id' => $id, 'client_secret' => $secret, 'grant_type' => 'client_credentials']), '');
        if (empty($r['access_token'])) {
            return null;
        }
        Settings::set($userId, $cacheKey, json_encode(['token' => $r['access_token'], 'exp' => time() + (int) ($r['expires_in'] ?? 3600)]));
        return (string) $r['access_token'];
    }

    private static function igdbQuery(string $endpoint, string $query, int $userId, int $ttl): ?array
    {
        $token = self::igdbToken($userId);
        if ($token === null) {
            return null;
        }
        [$id] = Settings::igdb($userId);
        return Net::post(self::IGDB . '/' . $endpoint, $query,
            ['Client-ID: ' . $id, 'Authorization: Bearer ' . $token, 'Content-Type: text/plain'], $ttl);
    }

    private const IGDB_FIELDS = 'fields name,slug,first_release_date,cover.image_id,platforms.name,'
        . 'involved_companies.company.name,involved_companies.publisher,involved_companies.developer;';

    /** Recherche par titre, jeux sortis sur borne d'arcade en premier. */
    public static function igdbSearch(string $q, int $userId): array
    {
        $q = str_replace(['"', '\\'], '', $q);
        $data = self::igdbQuery('games', 'search "' . $q . '"; ' . self::IGDB_FIELDS . ' limit 20;', $userId, 3600) ?? [];
        $items = array_map([self::class, 'igdbItem'], $data);
        usort($items, static fn($a, $b) => ($b['_arcade'] <=> $a['_arcade']));
        return array_slice(array_map(static function ($i) { unset($i['_arcade']); return $i; }, $items), 0, 12);
    }

    private static function igdbDetails(string $id, int $userId): ?array
    {
        if (!ctype_digit($id)) {
            return null;
        }
        $data = self::igdbQuery('games', self::IGDB_FIELDS . ' where id = ' . $id . ';', $userId, 7 * 86400);
        if (!$data) {
            return null;
        }
        $item = self::igdbItem($data[0]);
        unset($item['_arcade']);
        return $item;
    }

    public static function igdbItem(array $r): array
    {
        $platforms = array_column($r['platforms'] ?? [], 'name');
        $company = null;
        foreach ($r['involved_companies'] ?? [] as $ic) {
            if (!empty($ic['publisher']) || !empty($ic['developer'])) {
                $company ??= $ic['company']['name'] ?? null;
            }
        }
        $arcade = (bool) array_filter($platforms, static fn($p) => stripos((string) $p, 'arcade') !== false);
        $plat = $arcade ? 'Arcade' : implode(', ', array_slice($platforms, 0, 2));
        return [
            'source' => 'igdb', 'source_id' => (string) $r['id'],
            'slug' => isset($r['slug']) && preg_match('/^[a-z0-9-]+$/', (string) $r['slug']) ? $r['slug'] : null,
            'title' => (string) ($r['name'] ?? ''),
            'subtitle' => implode(' · ', array_filter([$company, $plat !== '' ? $plat : null])) ?: null,
            'year' => !empty($r['first_release_date']) ? (int) gmdate('Y', (int) $r['first_release_date']) : null,
            'poster' => !empty($r['cover']['image_id']) && preg_match('/^\w+$/', (string) $r['cover']['image_id'])
                ? self::IGDB_IMG . $r['cover']['image_id'] . '.jpg' : null,
            '_arcade' => $arcade,
        ];
    }
}

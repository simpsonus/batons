<?php
declare(strict_types=1);

namespace Batons;

/**
 * Liens d'une fiche d'œuvre (v0.36) : le catalogue d'origine (toujours), puis les sites choisis par l'utilisateur
 * (page « Liens des fiches », réglages links_film / links_serie / links_livre / links_solutions / links_watch).
 * Lien direct quand on connaît l'identifiant (IMDb, ISBN, TMDB), sinon recherche du titre (« search » => true).
 * Rien n'est chargé par le navigateur : ce sont de simples liens, ouverts dans un nouvel onglet.
 */
final class Links
{
    public const OPTIONS = [
        'film'  => ['imdb' => 'IMDb', 'letterboxd' => 'Letterboxd', 'allocine' => 'AlloCiné', 'senscritique' => 'SensCritique',
                    'justwatch' => 'JustWatch', 'trailer' => 'Bande-annonce'],
        'serie' => ['seriebox' => 'SerieBox', 'imdb' => 'IMDb', 'allocine' => 'AlloCiné', 'senscritique' => 'SensCritique',
                    'trailer' => 'Bande-annonce'],
        'livre' => ['babelio' => 'Babelio', 'goodreads' => 'Goodreads', 'livraddict' => 'Livraddict'],
        'arcade' => ['adb' => 'Arcade Database', 'klov' => 'Arcade Museum'],
    ];

    public const SOLUTIONS = ['' => 'Aucun', 'web' => 'Recherche web « soluce »', 'supersoluce' => 'Supersoluce',
        'jvc' => 'jeuxvideo.com', 'gamefaqs' => 'GameFAQs'];

    /** Sites cochés pour un type d'œuvre (dans l'ordre de OPTIONS). */
    public static function chosen(int $userId, string $kind): array
    {
        $all = self::OPTIONS[$kind] ?? [];
        $set = explode(',', (string) Settings::get($userId, 'links_' . $kind, ''));
        return array_values(array_filter(array_keys($all), static fn($k) => in_array($k, $set, true)));
    }

    public static function save(int $userId, array $links, string $solutions, bool $watch): void
    {
        foreach (self::OPTIONS as $kind => $all) {
            $picked = array_values(array_intersect(array_keys($all), (array) ($links[$kind] ?? [])));
            Settings::set($userId, 'links_' . $kind, $picked ? implode(',', $picked) : null);
        }
        Settings::set($userId, 'links_solutions', isset(self::SOLUTIONS[$solutions]) && $solutions !== '' ? $solutions : null);
        Settings::set($userId, 'links_watch', $watch ? '1' : null);
    }

    public static function solutions(int $userId): string
    {
        $s = (string) Settings::get($userId, 'links_solutions', '');
        return isset(self::SOLUTIONS[$s]) ? $s : '';
    }

    public static function watchEnabled(int $userId): bool
    {
        return Settings::get($userId, 'links_watch') === '1';
    }

    /**
     * Tout ce qu'affiche la fiche : ['links' => [['label', 'url', 'search', 'title']…], 'watch' => null|['names', 'link']].
     * Les appels aux catalogues (mis en cache) n'ont lieu que si un lien ou « Où le regarder » en a besoin.
     */
    public static function forWork(array $w, int $userId): array
    {
        $kind = (string) $w['kind'];
        $chosen = self::chosen($userId, $kind);
        $solutions = $kind === 'jeu' ? self::solutions($userId) : '';
        $watch = in_array($kind, ['film', 'serie'], true) && self::watchEnabled($userId);
        $needs = $watch || array_intersect($chosen, ['imdb', 'letterboxd', 'trailer', 'goodreads']);
        $facts = $needs && $w['source'] !== 'manual'
            ? Catalog::extras($w, $userId, $watch || array_intersect($chosen, ['imdb', 'letterboxd', 'trailer']))
            : ['imdb' => null, 'tmdb' => null, 'isbn' => null, 'trailer' => null, 'watch' => null, 'watch_link' => null];
        $facts['rom'] = in_array($w['source'], ['gh', 'mame'], true) && !empty($w['slug']) && preg_match('/^[a-z0-9_]+$/', (string) $w['slug']) ? $w['slug'] : null;
        if ($w['source'] === 'tmdb' && ctype_digit((string) $w['source_id'])) {
            $facts['tmdb'] = (int) $w['source_id'];
        }

        $links = [];
        if ($origin = Works::externalLink($w, $userId)) {
            $links[] = ['label' => Works::SOURCE_NAMES[$w['source']], 'url' => $origin['url'], 'search' => str_contains($origin['url'], '/search?'),
                'title' => $origin['label']];
        }
        foreach ($chosen as $site) {
            $links[] = self::build($site, (string) $w['title'], $kind, $facts);
        }
        if ($solutions !== '') {
            $links[] = self::solution($solutions, (string) $w['title']);
        }
        return [
            'links' => $links,
            'watch' => $watch && $facts['watch'] !== null ? ['names' => $facts['watch'], 'link' => $facts['watch_link']] : null,
        ];
    }

    /** Un lien vers un site, direct si l'identifiant est connu, sinon recherche du titre. */
    public static function build(string $site, string $title, string $kind, array $facts): array
    {
        $q = rawurlencode($title);
        $label = self::OPTIONS[$kind][$site] ?? $site;
        [$url, $search] = match ($site) {
            'imdb'         => $facts['imdb'] ? ['https://www.imdb.com/title/' . $facts['imdb'] . '/', false] : ['https://www.imdb.com/find/?q=' . $q, true],
            'letterboxd'   => $facts['tmdb'] && $kind === 'film' ? ['https://letterboxd.com/tmdb/' . $facts['tmdb'] . '/', false] : ['https://letterboxd.com/search/' . $q . '/', true],
            'allocine'     => ['https://www.allocine.fr/rechercher/?q=' . $q, true],
            'senscritique' => ['https://www.senscritique.com/search?query=' . $q, true],
            'justwatch'    => ['https://www.justwatch.com/fr/recherche?q=' . $q, true],
            'trailer'      => $facts['trailer'] ? ['https://www.youtube.com/watch?v=' . $facts['trailer'], false]
                                                : ['https://www.youtube.com/results?search_query=' . rawurlencode($title . ' bande-annonce'), true],
            'goodreads'    => $facts['isbn'] ? ['https://www.goodreads.com/book/isbn/' . $facts['isbn'], false] : ['https://www.goodreads.com/search?q=' . $q, true],
            'seriebox'     => [self::web($title . ' site:seriebox.com'), true],
            'babelio'      => [self::web($title . ' site:babelio.com'), true],
            'livraddict'   => [self::web($title . ' site:livraddict.com'), true],
            'adb'          => !empty($facts['rom']) ? ['https://adb.arcadeitalia.net/?mame=' . rawurlencode($facts['rom']), false]
                                                    : [self::web($title . ' site:adb.arcadeitalia.net'), true],
            'klov'         => [self::web($title . ' site:arcade-museum.com'), true],
            default        => [self::web($title), true],
        };
        return ['label' => $label, 'url' => $url, 'search' => $search,
            'title' => $search ? 'Rechercher « ' . $title . ' » sur ' . $label : 'Ouvrir sur ' . $label];
    }

    public static function solution(string $site, string $title): array
    {
        $url = match ($site) {
            'gamefaqs'    => 'https://gamefaqs.gamespot.com/search?game=' . rawurlencode($title),
            'supersoluce' => self::web($title . ' site:supersoluce.com'),
            'jvc'         => self::web($title . ' soluce site:jeuxvideo.com'),
            default       => self::web($title . ' soluce'),
        };
        $where = $site === 'web' ? '' : ' sur ' . self::SOLUTIONS[$site];
        return ['label' => 'Solutions', 'url' => $url, 'search' => true, 'title' => 'Rechercher une solution de « ' . $title . ' »' . $where];
    }

    private static function web(string $q): string
    {
        return 'https://duckduckgo.com/?q=' . rawurlencode($q);
    }
}

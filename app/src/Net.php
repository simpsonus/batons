<?php
declare(strict_types=1);

namespace Batons;

/**
 * Petit client HTTP pour les catalogues (films, séries, livres), avec cache en base.
 *
 * Pour les tests hors ligne : BATONS_HTTP_FIXTURES=/chemin/fixtures.php, un fichier qui renvoie
 * un tableau [motif regex => réponse JSON (chaîne)] ; aucune requête réseau n'est alors faite.
 */
final class Net
{
    private static ?array $fixtures = null;

    /** GET JSON ; null en cas d'échec (réseau, statut, JSON invalide). $ttl en secondes (0 = pas de cache). */
    /** $valid(array) : la réponse n'est gardée en cache que si elle est jugée bonne (pas une erreur en 200). */
    public static function json(string $url, array $headers = [], int $ttl = 86400, ?callable $valid = null): ?array
    {
        $body = self::get($url, $headers, $ttl, $valid ? static function (string $b) use ($valid): bool {
            $d = json_decode($b, true);
            return is_array($d) && $valid($d);
        } : null);
        if ($body === null) {
            return null;
        }
        $data = json_decode($body, true);
        return is_array($data) ? $data : null;
    }

    /** GET brut (images) ; null en cas d'échec. Pas de cache en base. */
    public static function binary(string $url, int $maxBytes = 2_000_000): ?string
    {
        if (self::fixtureMode()) {
            return null;
        }
        $body = self::fetch($url, [], 8);
        return ($body !== null && strlen($body) <= $maxBytes) ? $body : null;
    }

    private static function get(string $url, array $headers, int $ttl, ?callable $cacheIf = null): ?string
    {
        if (self::fixtureMode()) {
            foreach (self::$fixtures as $pattern => $response) {
                if (preg_match($pattern, $url)) {
                    return $response;
                }
            }
            return null;
        }
        // La clé de cache ignore les secrets (clé d'API dans l'URL, en-têtes).
        // Les en-têtes (clé d'API envoyée en en-tête) entrent dans la clé de cache sous forme d'empreinte : une
        // nouvelle clé ne relit jamais une réponse obtenue avec l'ancienne (v0.47).
        $key = hash('sha256', preg_replace('/([?&])(api_key|key)=[^&]*/', '$1', $url) . ($headers ? "\n" . hash('sha256', implode("\n", $headers)) : ''));
        if ($ttl > 0) {
            $row = Db::one('SELECT body, fetched_at FROM http_cache WHERE key = ?', [$key]);
            if ($row !== null && (int) $row['fetched_at'] > time() - $ttl) {
                return $row['body'];
            }
        }
        $body = self::fetch($url, $headers, 6);
        if ($body !== null && $ttl > 0 && ($cacheIf === null || $cacheIf($body))) {
            Db::run('DELETE FROM http_cache WHERE key = ? OR fetched_at < ?', [$key, time() - 30 * 86400]);
            Db::run('INSERT INTO http_cache (key, body, fetched_at) VALUES (?, ?, ?)', [$key, $body, time()]);
        }
        return $body;
    }

    /**
     * Appel sans cache qui garde le statut HTTP et le corps même en cas d'erreur (diagnostic d'une clé d'API, v0.47) :
     * ['status' => code HTTP (0 = injoignable), 'body' => corps ou null].
     */
    public static function probe(string $url, array $headers = []): array
    {
        if (self::fixtureMode()) {
            $body = self::get($url, $headers, 0);
            return ['status' => $body === null ? 404 : 200, 'body' => $body];
        }
        $status = 0;
        $resp = [];
        $body = self::fetch($url, $headers, 8, $status, $resp);
        return ['status' => $status, 'body' => $body, 'headers' => $resp];
    }

    private static function fetch(string $url, array $headers, int $timeout, ?int &$statusOut = null, ?array &$headersOut = null): ?string
    {
        $headers[] = 'User-Agent: Batons/' . VERSION . ' (application auto-hebergee)';
        $headers[] = 'Accept: application/json, image/*';
        $ctx = stream_context_create(['http' => [
            'method' => 'GET',
            'header' => implode("\r\n", $headers),
            'timeout' => $timeout,
            'ignore_errors' => true,
            'follow_location' => 1,
            'max_redirects' => 3,
        ]]);
        $body = @file_get_contents($url, false, $ctx);
        if ($body === false) {
            $statusOut = 0;
            return null;
        }
        $status = 0;
        foreach ($http_response_header ?? [] as $h) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) {
                $status = (int) $m[1]; // le dernier statut (après redirections)
            }
        }
        if (func_num_args() > 3) {   // diagnostic : statut, en-têtes de réponse et corps, même en erreur
            $statusOut = $status;
            $headersOut = array_map('strtolower', $http_response_header ?? []);
            return $body;
        }
        return ($status >= 200 && $status < 300) ? $body : null;
    }

    private static function fixtureMode(): bool
    {
        $file = getenv('BATONS_HTTP_FIXTURES');
        if (!$file) {
            return false;
        }
        self::$fixtures ??= is_file($file) ? (require $file) : [];
        return true;
    }
}

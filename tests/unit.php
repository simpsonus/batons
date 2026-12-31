<?php
declare(strict_types=1);

/**
 * Tests unitaires de Bâtons, sans dépendance : php tests/unit.php
 * Chaque fonction test_* reçoit une base SQLite neuve (dossier temporaire). Sortie non nulle en cas d'échec.
 */

$dataDir = sys_get_temp_dir() . '/batons-unit-' . getmypid();
putenv('BATONS_DATA_DIR=' . $dataDir);
putenv('BATONS_TIMEZONE=Europe/Paris');
putenv('BATONS_BACKUP_DAYS=7');
@mkdir($dataDir, 0700, true);
require dirname(__DIR__) . '/app/src/bootstrap.php';

use Batons\Categories;
use Batons\Chart;
use Batons\Db;
use Batons\Events;
use Batons\Importer;
use Batons\Periods;
use Batons\Theme;
use Batons\Time;

$failures = 0;
$checks = 0;

function check(bool $ok, string $what): void
{
    global $failures, $checks;
    $checks++;
    if (!$ok) {
        $failures++;
        $t = debug_backtrace()[1]['function'] ?? '?';
        fwrite(STDERR, "  ÉCHEC [$t] $what\n");
    }
}

function same(mixed $expected, mixed $actual, string $what): void
{
    check($expected === $actual, $what . ' : attendu ' . var_export($expected, true) . ', obtenu ' . var_export($actual, true));
}

function user(): int
{
    static $n = 0;
    $n++;
    Db::run('INSERT INTO users (username, display_name, created_at) VALUES (?, ?, ?)', ["u$n", "U$n", Time::nowUtc()]);
    return (int) Db::pdo()->lastInsertId();
}

function cat(int $uid, string $name, array $extra = []): int
{
    return Categories::create($uid, $extra + ['name' => $name, 'icon' => '☕', 'color' => '#c2410c', 'unit' => '',
        'group' => '', 'hidden' => false, 'kind' => 'simple', 'periods' => false, 'count_future' => false]);
}

function utc(string $relative): string
{
    return (new DateTimeImmutable($relative, new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
}

// --- Périodes et bâtons à venir -----------------------------------------------------------

function test_period_covers_whole_day(): void
{
    [$from, $to] = Time::periodUtc('today');
    $start = new DateTimeImmutable($from, new DateTimeZone('UTC'));
    $end = new DateTimeImmutable($to, new DateTimeZone('UTC'));
    $hours = (float) (($end->getTimestamp() - $start->getTimestamp()) / 3600);
    check(in_array($hours, [23.0, 24.0, 25.0], true), "« aujourd'hui » couvre une journée entière ($hours h)");
    check($to > Time::nowUtc(), "la fin d'« aujourd'hui » est après maintenant");
}

function test_future_events_counted_or_not(): void
{
    $uid = user();
    $c = cat($uid, 'Fioul', ['unit' => 'l']);
    Events::add($c, utc('-40 days'), 500.0);
    Events::add($c, utc('+1 minute'), 1000.0);    // plus tard (aujourd'hui, sauf juste avant minuit)
    $with = Events::stats($c, true);
    $without = Events::stats($c, false);
    same(1500.0, (float) $with['total_value'], 'total en comptant les bâtons à venir');
    same(500.0, (float) $without['total_value'], 'total sans les bâtons à venir');
    check($without['next_at'] !== null, '« Prochain bâton » annoncé quand ils ne sont pas comptés');
    same(null, $with['next_at'], 'pas de « Prochain bâton » quand ils sont comptés');
}

function test_new_event_clears_stop(): void
{
    $uid = user();
    $c = cat($uid, 'Livres', ['kind' => 'livre']);
    Db::run("INSERT INTO works (user_id, kind, source, source_id, title, stopped_at, created_at) VALUES (?, 'livre', 'manual', 'dune', 'Dune', ?, ?)",
        [$uid, Time::nowUtc(), Time::nowUtc()]);
    $w = (int) Db::pdo()->lastInsertId();
    Events::addWork($c, Time::nowUtc(), $w, null, null, 1, null, null, 'start');
    same(null, Db::value('SELECT stopped_at FROM works WHERE id = ?', [$w]), "un nouveau bâton annule « J'arrête là »");
}

// --- Calendrier ---------------------------------------------------------------------------------

function test_calendar_scale(): void
{
    $unit = Chart::calendarScale([1, 1, 1, 1]);
    same(['4' => '1 bâton'], array_map('strval', $unit['legend']) + [], 'catégorie à 1 bâton par jour : couleur pleine');
    same(4, Chart::calendarLevel(1, $unit['ref']), 'un bâton = niveau 4 quand le maximum habituel est 1');
    $spike = Chart::calendarScale([1, 1, 1, 1, 1, 1, 1, 1, 1, 20]);
    same(1, $spike['ref'], 'une journée exceptionnelle ne fixe pas la référence');
    same(0, Chart::calendarLevel(0, 5), 'jour vide = niveau 0');
}

// --- Couleurs : contrastes garantis --------------------------------------------------------------

function test_theme_contrast(): void
{
    foreach (array_keys(Theme::palette()) + ['x' => '#ffffff', 'y' => '#000000', 'z' => '#fde047'] as $hex) {
        preg_match_all('/--c-([a-z0-9-]+): (#[0-9a-f]{6})/', Theme::tileVars($hex) . ' ' . Theme::baseVars($hex), $m);
        $v = array_combine($m[1], $m[2]);
        $on = Theme::rgb($v['on']);
        foreach (['solid', 'deep', 'glow', 'hue2'] as $k) {
            check(Theme::contrast(Theme::rgb($v[$k]), $on) >= 4.5, "$hex : texte sur --c-$k ≥ 4,5:1");
        }
        check(Theme::contrast(Theme::rgb($v['pastel']), Theme::rgb($v['pastel-ink'])) >= 4.5, "$hex : pastel ≥ 4,5:1");
        check(Theme::contrast(Theme::rgb('#f7f4ee'), Theme::rgb($v['ink-l'])) >= 4.5, "$hex : texte coloré sur fond clair ≥ 4,5:1");
    }
}

// --- Retour « d'où l'on vient » : pas de redirection ouverte -------------------------------------

function test_safe_from(): void
{
    same('./?r=timeline', safe_from('./?r=timeline'), 'URL relative acceptée');
    foreach (['https://evil.example', '//evil.example', '/?r=x', 'javascript:alert(1)', './\\evil', ''] as $bad) {
        same(null, safe_from($bad), "refusé : $bad");
    }
}

// --- Réorganisation ----------------------------------------------------------------------------------

function test_reorder_moves_between_groups(): void
{
    $uid = user();
    $a = cat($uid, 'A', ['group' => 'G1']);
    $b = cat($uid, 'B', ['group' => 'G1']);
    $c = cat($uid, 'C', ['group' => 'G2']);
    $groups = array_column(Categories::groups($uid), 'id', 'name');
    $ok = Categories::reorder($uid, [$groups['G2'], $groups['G1']], [$groups['G2'] => [$b, $c], $groups['G1'] => [$a], 0 => []]);
    check($ok, 'ordre accepté');
    same((int) $groups['G2'], (int) Db::value('SELECT group_id FROM categories WHERE id = ?', [$b]), 'B a changé de groupe');
    same(['G2', 'G1'], array_column(Categories::groups($uid), 'name'), 'groupes réordonnés');
    check(!Categories::reorder($uid, [$groups['G1']], [0 => [$a]]), 'demande incomplète refusée');
}

// --- Import : la vérification n'écrit rien ---------------------------------------------------------

function test_import_dry_run_writes_nothing(): void
{
    $uid = user();
    $f = tempnam(sys_get_temp_dir(), 'csv');
    file_put_contents($f, "DateTime,Category,Value,Note\n2026-11-10T08:00:00.000Z,Thé,,\n2026-11-11T08:00:00.000Z,Thé,,\n");
    $dry = new Importer($uid);
    $dry->importFiles([$f => 'events.csv'], true);
    same(2, $dry->report['events_imported'], 'la vérification annonce 2 bâtons');
    same(0, (int) Db::value('SELECT COUNT(*) FROM categories WHERE user_id = ?', [$uid]), 'rien écrit pendant la vérification');
    $real = new Importer($uid);
    $real->importFiles([$f => 'events.csv']);
    same(2, (int) Db::value('SELECT COUNT(*) FROM events e JOIN categories c ON c.id = e.category_id WHERE c.user_id = ?', [$uid]), 'import réel');
    $again = new Importer($uid);
    $again->importFiles([$f => 'events.csv']);
    same(2, $again->report['events_skipped'], 'réimport : doublons ignorés');
    unlink($f);
}

// --- Sauvegarde quotidienne -------------------------------------------------------------------------

function test_backup(): void
{
    Batons\Backup::maybeRun();
    $list = Batons\Backup::list();
    check(count($list) === 1, 'une sauvegarde créée');
    check(reset($list) > 0, 'sauvegarde non vide');
    Batons\Backup::maybeRun();
    same(1, count(Batons\Backup::list()), 'une seule par jour');
}

// --- Chronologie : recherche dans les notes, période ------------------------------------------------

function test_timeline_search_and_dates(): void
{
    $uid = user();
    $car = cat($uid, 'Voiture');
    $home = cat($uid, 'Maison');
    $secret = cat($uid, 'Secret', ['hidden' => true]);
    Events::add($car, utc('-2 days'), null, 'Vidange + filtres');
    Events::add($home, utc('-40 days'), null, 'École : réunion');
    Events::add($home, utc('-1 day'), null, '50% de remise_ok');
    Events::add($secret, utc('-1 day'), null, 'vidange secrète');
    $notes = static fn(array $rows): array => array_column($rows, 'note');

    same(['Vidange + filtres'], $notes(Events::timeline($uid, 10, 0, null, ['q' => 'VIDANGE'])), 'majuscules ignorées, masquée exclue');
    same(['École : réunion'], $notes(Events::timeline($uid, 10, 0, null, ['q' => 'ecole'])), 'accents ignorés');
    same(['50% de remise_ok'], $notes(Events::timeline($uid, 10, 0, null, ['q' => '0%'])), '% cherché tel quel');
    same([], $notes(Events::timeline($uid, 10, 0, null, ['q' => 'e_r'])), '_ cherché tel quel (pas un joker)');
    same(1, Events::timelineCount($uid, [$car], ['q' => 'filtre']), 'recherche combinée à une catégorie');
    same(2, Events::timelineCount($uid, null, ['from' => Time::lastDaysUtc(7)]), '7 derniers jours');
    same(3, Events::timelineCount($uid, null, ['from' => Time::lastDaysUtc(365)]), '12 derniers mois');

    $d = static fn(string $rel): string => (new DateTimeImmutable($rel, Time::tz()))->format('Y-m-d');
    [$from, $to] = Time::daysUtc($d('-41 days'), $d('-39 days'));
    same(['École : réunion'], $notes(Events::timeline($uid, 10, 0, null, ['from' => $from, 'to' => $to])), 'intervalle de dates');
    same(Time::daysUtc($d('-41 days'), $d('-39 days')), Time::daysUtc($d('-39 days'), $d('-41 days')), 'dates inversées remises dans l\'ordre');
    check(Time::daysUtc('2026-02-30', '2026-03-01') === null, 'date impossible refusée');
    [$a, $b] = Time::daysUtc('2026-03-29', '2026-03-29');
    same(23, (strtotime($b . ' UTC') - strtotime($a . ' UTC')) / 3600, 'jour du passage à l\'heure d\'été : 23 h');
}

function test_highlight(): void
{
    same('<mark>École</mark> &amp; <mark>ecole</mark>', highlight('École & ecole', 'ÉCOLE'), 'accents et majuscules, sortie échappée');
    same('a &lt;b&gt;', highlight('a <b>', 'zz'), 'rien trouvé : texte échappé');
    same('<mark>œu</mark>vre', highlight('œuvre', 'oeu'), 'ligature');
    same('x', highlight('x', '  '), 'recherche vide');
}

// --- Lien vers la page de l'œuvre sur son catalogue ------------------------------------------------------

function test_work_external_link(): void
{
    $uid = user();
    $L = static fn(array $w) => Batons\Works::externalLink($w + ['id' => 0, 'slug' => null, 'title' => 'X'], $uid);
    same('https://www.themoviedb.org/movie/603', $L(['source' => 'tmdb', 'source_id' => '603', 'kind' => 'film'])['url'], 'TMDB film');
    same('https://www.themoviedb.org/tv/1396', $L(['source' => 'tmdb', 'source_id' => '1396', 'kind' => 'serie'])['url'], 'TMDB série');
    same('Voir sur TMDB', $L(['source' => 'tmdb', 'source_id' => '603', 'kind' => 'film'])['label'], 'libellé');
    same('https://www.tvmaze.com/shows/169', $L(['source' => 'tvmaze', 'source_id' => '169', 'kind' => 'serie'])['url'], 'TVmaze');
    same('https://books.google.com/books?id=zyTCAlFPjgYC', $L(['source' => 'gbooks', 'source_id' => 'zyTCAlFPjgYC', 'kind' => 'livre'])['url'], 'Google Books');
    same('https://openlibrary.org/works/OL45804W', $L(['source' => 'openlibrary', 'source_id' => 'OL45804W', 'kind' => 'livre'])['url'], 'Open Library (œuvre)');
    same('https://rawg.io/games/the-witcher-3-wild-hunt', $L(['source' => 'rawg', 'source_id' => '3328', 'kind' => 'jeu', 'slug' => 'the-witcher-3-wild-hunt'])['url'], 'RAWG par slug');
    same('https://rawg.io/search?query=Hades%20II', $L(['source' => 'rawg', 'source_id' => '1', 'kind' => 'jeu', 'title' => 'Hades II'])['url'], 'RAWG sans slug ni clé : recherche');
    same(null, $L(['source' => 'manual', 'source_id' => 'abc', 'kind' => 'livre']), 'saisie à la main : pas de lien');
    same(null, $L(['source' => 'tmdb', 'source_id' => '../x', 'kind' => 'film']), 'id inattendu : pas de lien');
}

// --- Liens des fiches (sites choisis, ISBN, bande-annonce, où regarder) -------------------------------

function test_links_build(): void
{
    $none = ['imdb' => null, 'tmdb' => null, 'isbn' => null, 'trailer' => null];
    $L = static fn(string $site, string $kind, array $f = []) => Batons\Links::build($site, 'Dune : deuxième partie', $kind, $f + $none);
    same('https://www.imdb.com/title/tt15239678/', $L('imdb', 'film', ['imdb' => 'tt15239678'])['url'], 'IMDb direct');
    same(false, $L('imdb', 'film', ['imdb' => 'tt15239678'])['search'], 'IMDb direct = pas une recherche');
    same('https://www.imdb.com/find/?q=Dune%20%3A%20deuxi%C3%A8me%20partie', $L('imdb', 'film')['url'], 'IMDb sans id : recherche');
    same('https://letterboxd.com/tmdb/693134/', $L('letterboxd', 'film', ['tmdb' => 693134])['url'], 'Letterboxd par id TMDB');
    same(true, $L('allocine', 'film')['search'], 'AlloCiné = recherche');
    same('https://www.youtube.com/watch?v=abc123XYZ', $L('trailer', 'film', ['trailer' => 'abc123XYZ'])['url'], 'bande-annonce directe');
    same('https://www.goodreads.com/book/isbn/9782070368228', $L('goodreads', 'livre', ['isbn' => '9782070368228'])['url'], 'Goodreads par ISBN');
    check(str_contains($L('seriebox', 'serie')['url'], rawurlencode('site:seriebox.com')), 'SerieBox : recherche limitée au site');
    same('Solutions', Batons\Links::solution('gamefaqs', 'Hades')['label'], 'solutions : libellé');
    same('https://gamefaqs.gamespot.com/search?game=Hades', Batons\Links::solution('gamefaqs', 'Hades')['url'], 'GameFAQs');
}

function test_links_settings(): void
{
    $uid = user();
    same([], Batons\Links::chosen($uid, 'film'), 'rien de coché par défaut');
    Batons\Links::save($uid, ['film' => ['trailer', 'imdb', 'pirate'], 'serie' => ['seriebox']], 'gamefaqs', true);
    same(['imdb', 'trailer'], Batons\Links::chosen($uid, 'film'), 'ordre fixe, valeur inconnue ignorée');
    same('gamefaqs', Batons\Links::solutions($uid), 'site de solutions');
    same(true, Batons\Links::watchEnabled($uid), 'où le regarder');
    $c = cat($uid, 'Livres', ['kind' => 'livre']);
    $w = Batons\Works::find($uid, Batons\Works::manual($uid, 'livre', 'Mon carnet'));
    Batons\Links::save($uid, ['livre' => ['babelio']], '', false);
    $r = Batons\Links::forWork($w, $uid);
    same(['Babelio'], array_column($r['links'], 'label'), 'saisie à la main : pas de catalogue, Babelio en recherche');
    same(null, $r['watch'], 'livre : pas de bloc « Où le regarder »');
}

function test_catalog_extras_parsing(): void
{
    same('9782070368228', Batons\Catalog::isbn([['type' => 'ISBN_10', 'identifier' => '2070368223'], ['type' => 'ISBN_13', 'identifier' => '978-2-07-036822-8']]), 'ISBN-13 préféré');
    same('2070368223', Batons\Catalog::isbn([['type' => 'ISBN_10', 'identifier' => '2070368223']]), 'ISBN-10 sinon');
    same(null, Batons\Catalog::isbn([['type' => 'OTHER', 'identifier' => 'X']]), 'pas d\'ISBN');
    $v = [
        ['site' => 'YouTube', 'type' => 'Trailer', 'key' => 'enTrailer01', 'iso_639_1' => 'en', 'official' => true],
        ['site' => 'Vimeo', 'type' => 'Trailer', 'key' => 'vimeo00001', 'iso_639_1' => 'fr'],
        ['site' => 'YouTube', 'type' => 'Teaser', 'key' => 'frTeaser01', 'iso_639_1' => 'fr'],
        ['site' => 'YouTube', 'type' => 'Trailer', 'key' => 'frTrailer1', 'iso_639_1' => 'fr', 'official' => true],
    ];
    same('frTrailer1', Batons\Catalog::trailer($v), 'bande-annonce française officielle d\'abord');
    same(null, Batons\Catalog::trailer([]), 'pas de vidéo');
    same([['Netflix', 'Canal+'], 'https://www.themoviedb.org/movie/1/watch?locale=FR'], Batons\Catalog::watch(['FR' => [
        'link' => 'https://www.themoviedb.org/movie/1/watch?locale=FR',
        'flatrate' => [['provider_name' => 'Canal+', 'display_priority' => 5], ['provider_name' => 'Netflix', 'display_priority' => 1]],
        'rent' => [['provider_name' => 'Apple TV', 'display_priority' => 2]],
    ]]), 'abonnement seulement, par priorité');
    same([[], null], Batons\Catalog::watch(['US' => []]), 'rien en France');
    same([null, null], Batons\Catalog::watch(null), 'inconnu');
}

// --- Onglet Statistiques : résumé d'une ligne ------------------------------------------------------

function test_stats_summary_line(): void
{
    $P = static fn(int $t, int $w, int $m, $yv = null, $avg = null) => ['total' => $t, 'last_at' => gmdate('Y-m-d H:i:s', time() - 3 * 86400),
        'avg_interval' => $avg, 'periods' => ['week' => ['n' => $w, 'v' => null], 'month' => ['n' => $m, 'v' => null], 'year' => ['n' => $t, 'v' => $yv]]];
    $S = static fn(array $c, array $st, $p = null) => Batons\Events::summaryLine($c + ['kind' => 'simple', 'unit' => '', 'periods' => 0], $st, $p);
    same('aucun bâton', $S([], $P(0, 0, 0)), 'catégorie vide');
    same('2 cette semaine · tous les 3 j', $S([], $P(10, 2, 5, null, 3 * 86400)), 'semaine + rythme');
    same('dernier il y a 3 j', $S([], $P(1, 0, 0)), 'rien cette semaine, pas de rythme sur 1 bâton');
    same('1 800 L en ' . date('Y'), $S(['unit' => 'L'], $P(2, 0, 0, 1800)), 'unité : total de l\'année');
    same('14 épisodes ce mois', $S(['kind' => 'serie'], $P(30, 3, 14)), 'séries : épisodes du mois');
    same('1 film ce mois', $S(['kind' => 'film'], $P(5, 0, 1)), 'films');
    $open = ['start' => gmdate('Y-m-d H:i:s', time() - 2 * 86400 - 60), 'finish' => null];
    same('en cours depuis 2 j', $S(['periods' => 1], $P(3, 1, 1), $open), 'période en cours');
    same('5 h', Batons\Events::span(5 * 3600), 'durée courte en heures');
    same('2 mois', Batons\Events::span(61 * 86400), 'durée en mois');
}

// --- Graphique et calendrier (v0.38) -------------------------------------------------------------------

function test_chart_scale_and_tips(): void
{
    same([1.0, 1.0], Batons\Chart::niceScale(0), 'axe vide');
    same([1.0, 3.0], Batons\Chart::niceScale(3), 'petits nombres : une ligne par unité');
    same([2.0, 8.0], Batons\Chart::niceScale(7), 'max 7 : 0, 2, 4, 6, 8');
    same([500.0, 2000.0], Batons\Chart::niceScale(1800), 'max 1 800 : pas de 500');
    $tz = Batons\Time::tz();
    $mon = (new DateTimeImmutable('now', $tz))->modify('monday this week')->setTime(0, 0);
    $t = Batons\Chart::tip('week', $mon);
    check(preg_match('~^S\d+ · du \d\d/\d\d(/\d{4})? au \d\d/\d\d(/\d{4})?$~', $t) === 1, "format de semaine ($t)");
    same('S1 · du 29/12/2025 au 04/01/2026', Batons\Chart::tip('week', new DateTimeImmutable('2025-12-29', $tz)), 'semaine à cheval sur deux années : années affichées');
    same('Novembre 2026', Batons\Chart::tip('month', new DateTimeImmutable('2026-11-01', $tz)), 'mois');
    same('jeu. 3 déc.', Batons\Chart::tip('day', new DateTimeImmutable('2026-12-03', $tz)), 'jour');
}

function test_chart_bars_markers(): void
{
    $tz = Batons\Time::tz();
    $series = [];
    $d = new DateTimeImmutable('2026-11-20', $tz);
    for ($i = 0; $i < 30; $i++) {
        $series[] = ['label' => $d->format('j'), 'date' => $d, 'count' => $i % 3 === 0 ? 2 : 0, 'sum' => 0.0];
        $d = $d->modify('+1 day');
    }
    $svg = Batons\Chart::bars($series, 'count', '#336699', null, 'day', 360);
    check(str_contains($svg, 'class="chart-sep-label">déc.<'), '30 jours : repère du changement de mois');
    check(str_contains($svg, 'class="chart-tick"'), 'graduations');
    check(str_contains($svg, 'class="chart-avg"'), 'ligne de moyenne');
    check(str_contains($svg, 'class="chart-current"') === ($series[29]['count'] > 0), 'période en cours plus claire');
    check(!str_contains($svg, 'class="chart-value"'), '30 jours : pas de chiffre au-dessus des barres');
    $w = [];
    $m = new DateTimeImmutable('2026-09-21', $tz);
    for ($i = 0; $i < 12; $i++) {
        $w[] = ['label' => '', 'date' => $m, 'count' => $i, 'sum' => 0.0];
        $m = $m->modify('+1 week');
    }
    $svg = Batons\Chart::bars($w, 'count', '#336699', null, 'week', 640);
    check(str_contains($svg, '>S39<') && str_contains($svg, '>S50<'), '12 semaines : S39 … S50');
    check(str_contains($svg, 'class="chart-sub">oct.<'), '12 semaines : mois sous sa 1re semaine');
    check(str_contains($svg, 'S50 · du 07/12 au 13/12 : 11 bâtons (en cours)'), 'info-bulle de la semaine en cours');
}

function test_calendar_month_labels(): void
{
    $tz = Batons\Time::tz();
    $start = (new DateTimeImmutable('now', $tz))->modify('monday this week')->setTime(0, 0)->modify('-51 weeks');
    $svg = Batons\Chart::calendar($start, []);
    $months = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    $cur = $months[(int) (new DateTimeImmutable('now', $tz))->format('n') - 1];
    check(str_contains($svg, '>' . $cur . '</text>'), "mois en cours nommé ($cur)");
    check(substr_count($svg, 'class="cal-sep"') >= 11, 'filets entre les mois');
}

function test_previous_periods(): void
{
    $uid = user();
    $c = cat($uid, 'Comparaison');
    $tz = Batons\Time::tz();
    $utc = static fn(DateTimeImmutable $d) => $d->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    $now = new DateTimeImmutable('now', $tz);
    Batons\Events::add($c, $utc($now->modify('-1 day')->setTime(12, 0)), null, null);
    Batons\Events::add($c, $utc($now->modify('first day of last month')->setTime(12, 0)), null, null);
    Batons\Events::add($c, $utc($now->modify('-1 year')->setDate((int) $now->format('Y') - 1, 6, 15)->setTime(12, 0)), null, null);
    $st = Batons\Events::stats($c);
    same(1, (int) $st['periods']['today']['prev']['n'], 'hier : 1');
    same(1, (int) $st['periods']['year']['prev']['n'], 'année précédente : 1');
    check((int) $st['periods']['month']['prev']['n'] >= 1, 'mois précédent compté');
    [$a, $b] = Batons\Time::periodUtc('month', 1);
    [$c2] = Batons\Time::periodUtc('month');
    same($b, $c2, 'le mois précédent finit où commence le mois en cours');
}

// --- Séries : épisodes diffusés seulement, à jour / vue en entier (v0.41) -------------------------------

function test_series_aired_only(): void
{
    $now = strtotime('2026-12-10 12:00:00 UTC');
    $eps = [];
    foreach ([1 => 10, 2 => 10, 3 => 10, 4 => 10] as $sn => $n) {
        for ($i = 1; $i <= $n; $i++) {
            $eps[] = ['season' => $sn, 'number' => $i, 'airdate' => '2025-01-01', 'airstamp' => '2025-01-01T00:00:00+00:00'];
        }
    }
    $eps[] = ['season' => 5, 'number' => 1, 'airdate' => '2027-03-12', 'airstamp' => '2027-03-12T01:00:00+00:00'];
    $eps[] = ['season' => 5, 'number' => 2, 'airdate' => '', 'airstamp' => null];
    [$seasons, $info] = Batons\Catalog::tvmazeAired(['status' => 'Running'], $eps, $now);
    same([1 => 10, 2 => 10, 3 => 10, 4 => 10], $seasons, 'TVmaze : saison 5 non diffusée ignorée');
    same(['season' => 5, 'episode' => 1, 'date' => '2027-03-12'], $info['next'], 'TVmaze : prochain épisode daté');
    same(5, $info['announced'], 'TVmaze : saison 5 annoncée');
    same('running', $info['status'], 'TVmaze : en cours');

    $tmdb = ['status' => 'Ended', 'last_episode_to_air' => ['season_number' => 3, 'episode_number' => 6],
        'next_episode_to_air' => null,
        'seasons' => [['season_number' => 0, 'episode_count' => 4], ['season_number' => 1, 'episode_count' => 10],
                      ['season_number' => 2, 'episode_count' => 10], ['season_number' => 3, 'episode_count' => 6]]];
    [$s2, $i2] = Batons\Catalog::tmdbAired($tmdb);
    same([1 => 10, 2 => 10, 3 => 6], $s2, 'TMDB : saisons jusqu\'au dernier épisode diffusé');
    same('ended', $i2['status'], 'TMDB : terminée');
    [$s3, $i3] = Batons\Catalog::tmdbAired(['status' => 'Returning Series', 'last_episode_to_air' => ['season_number' => 4, 'episode_number' => 10],
        'next_episode_to_air' => null, 'seasons' => [['season_number' => 4, 'episode_count' => 10], ['season_number' => 5, 'episode_count' => 10]]]);
    same([4 => 10], $s3, 'TMDB : saison 5 annoncée non comptée');
    same(5, $i3['announced'], 'TMDB : saison 5 annoncée');

    // État affiché quand on est à jour.
    $uid = user();
    $cid = cat($uid, 'Séries test', ['kind' => 'serie']);
    $wid = Batons\Works::manual($uid, 'serie', 'Strange New Worlds');
    Batons\Db::run('UPDATE works SET info = ?, meta = ? WHERE id = ?', [json_encode($info), json_encode($seasons), $wid]);
    $w = Batons\Works::find($uid, $wid);
    $st = Batons\Works::seriesState($w, null);
    same('uptodate', $st['state'], 'à jour');
    same('À jour · S05E01 prévu le 12 mars 2027', $st['label'], 'libellé avec la date du prochain épisode');
    Batons\Db::run('UPDATE works SET info = ? WHERE id = ?', [json_encode(['status' => 'running', 'next' => null, 'announced' => 5]), $wid]);
    same('À jour · saison 5 annoncée', Batons\Works::seriesState(Batons\Works::find($uid, $wid), null)['label'], 'saison annoncée sans date');
    Batons\Db::run('UPDATE works SET info = ? WHERE id = ?', [json_encode($i2), $wid]);
    same('Vue en entier · série terminée', Batons\Works::seriesState(Batons\Works::find($uid, $wid), null)['label'], 'série terminée');
    same(null, Batons\Works::seriesState(Batons\Works::find($uid, $wid), ['season' => 1, 'episode' => 2]), 'un épisode reste à voir : pas d\'état');
    // Épisode suivant d'après les saisons diffusées : rien après S04E10.
    Batons\Db::run('UPDATE works SET info = ?, meta = ?, meta_at = ? WHERE id = ?', [json_encode($info), json_encode($seasons), Batons\Time::nowUtc(), $wid]);
    Batons\Events::add($cid, Batons\Time::nowUtc(), null, null);
    Batons\Db::run('UPDATE events SET work_id = ?, season = 4, episode = 10 WHERE category_id = ?', [$wid, $cid]);
    same(null, Batons\Works::next($uid, Batons\Works::find($uid, $wid), Batons\Works::lastEvent($wid, $cid)), 'S04E10 vu : pas de S05E01 proposé');
}

function test_local_input_current_minute_keeps_seconds(): void
{
    $now = new DateTimeImmutable('now', Batons\Time::tz());
    $got = Batons\Time::fromLocalInput($now->format('Y-m-d\TH:i'));
    check(abs(strtotime($got . ' UTC') - time()) <= 1, "minute en cours = maintenant, secondes comprises ($got)");
    check(str_ends_with((string) Batons\Time::fromLocalInput('2020-01-01T12:30'), ':30:00'), 'autre minute : telle quelle, à la seconde 0');
}

// --- Arcade : scores, record (v0.42) ---------------------------------------------------------------

function test_arcade_scores(): void
{
    $uid = user();
    $cid = cat($uid, 'Arcade', ['kind' => 'arcade']);
    $wid = Batons\Works::manual($uid, 'arcade', 'Galaga');
    $w = Batons\Works::find($uid, $wid);
    same(['score' => true], Batons\Works::next($uid, $w, null), 'arcade : toujours une nouvelle partie');
    $t = static fn(int $d) => gmdate('Y-m-d H:i:s', time() - $d * 86400);
    $e1 = Batons\Events::addWork($cid, $t(40), $wid, null, null, null, null, null, null, 50000.0, 'Borne');
    $e2 = Batons\Events::addWork($cid, $t(20), $wid, null, null, null, null, null, null, 84350.0, null);
    $e3 = Batons\Events::addWork($cid, $t(1), $wid, null, null, null, null, null, null, 91200.0, 'MiSTer');
    $best = Batons\Works::best($w, $cid);
    same(91200.0, (float) $best['value'], 'record = le plus haut');
    same($e3, (int) $best['id'], 'record : la bonne partie');
    $before = Batons\Works::best($w, $cid, $e3);
    same(84350.0, (float) $before['value'], 'record avant la dernière partie');
    check(Batons\Works::beats($w, 91200.0, $before), '91 200 bat 84 350');
    check(!Batons\Works::beats($w, 100.0, null), 'premier score : pas un « record battu »');
    same('MiSTer', Batons\Works::lastPlatform($wid, $cid), 'plateforme de la dernière partie');
    same(1, Batons\Works::recordsSince($cid, $t(10)), 'un record battu ces 10 derniers jours');
    same(2, Batons\Works::recordsSince($cid, $t(100)), 'deux records battus sur 100 jours');
    Batons\Db::run('UPDATE works SET score_low = 1 WHERE id = ?', [$wid]);
    $wLow = Batons\Works::find($uid, $wid);
    same(50000.0, (float) Batons\Works::best($wLow, $cid)['value'], 'jeu au temps : record = le plus bas');
    check(Batons\Works::beats($wLow, 40000.0, Batons\Works::best($wLow, $cid)), 'jeu au temps : plus bas = mieux');
    same('85k', Batons\Chart::short(85000), 'graduation courte en milliers');
    same('1,2M', Batons\Chart::short(1200000), 'graduation courte en millions');
    check(str_contains(Batons\Chart::scores([['at' => $t(3), 'value' => 10], ['at' => $t(1), 'value' => 20]], '#336699', 20.0, 360), 'polyline'), 'courbe des scores');
}

function test_gaming_history(): void
{
    $i = Batons\Catalog::ghItem(['id' => 898, 'game' => 'Galaga [Upright model]', 'rom' => 'galaga,galagao,', 'publisher' => 'NAMCO, Ltd. [Japan]',
        'year' => '1981', 'category' => 'ARCADE', 'type' => 'Arcade Video Game', 'images' => null]);
    same('Galaga', $i['title'], 'titre sans le modèle de borne');
    same('NAMCO, Ltd. · Arcade', $i['subtitle'], 'éditeur sans pays + « Arcade »');
    same(1981, $i['year'], 'année');
    same('galaga', $i['slug'], 'nom de ROM MAME gardé');
    same('https://adb.arcadeitalia.net/media/mame/machines/galaga/flyer|https://www.arcade-history.com/images/game/898_1.png', $i['poster'], 'vignette : flyer Arcade Database puis copie d\'écran');
    check(Batons\Works::allowedImageUrl($i['poster']), 'candidats d\'image autorisés');
    check(!Batons\Works::allowedImageUrl('https://adb.arcadeitalia.net/x.jpg|https://evil.example/x.jpg'), 'un candidat hors liste refuse le tout');
    check(!Batons\Works::allowedImageUrl('http://adb.arcadeitalia.net/x.jpg'), 'http refusé');
    $c = Batons\Catalog::ghItem(['id' => 50139, 'game' => 'Galaga [Model CX7805]', 'rom' => 'galaga,', 'publisher' => 'Atari Corp. [CA, USA]',
        'year' => '199?', 'category' => 'CONSOLES', 'type' => 'Atari 7800 cart.']);
    same('Atari Corp. · Atari 7800', $c['subtitle'], 'console : type nettoyé');
    same('https://www.arcade-history.com/images/game/50139_1.png', $c['poster'], 'console : pas de flyer de borne');
    same(null, $c['year'], 'année incertaine (199?) : pas d\'année');
    same('https://www.arcade-history.com/game/898/', Batons\Works::externalLink(['source' => 'gh', 'source_id' => '898', 'kind' => 'arcade', 'title' => 'Galaga', 'slug' => 'galaga', 'id' => 0], user())['url'], 'lien Gaming History');
    same('https://adb.arcadeitalia.net/?mame=galaga', Batons\Links::build('adb', 'Galaga', 'arcade', ['imdb' => null, 'tmdb' => null, 'isbn' => null, 'trailer' => null, 'rom' => 'galaga'])['url'], 'Arcade Database : lien direct par ROM');
}

function test_mame_index(): void
{
    $first = static fn(string $q) => Batons\Catalog::mameSearch($q)[0] ?? null;
    same('digdug', $first('digdug')['source_id'] ?? null, 'nom de ROM exact');
    same('digdug', $first('Dig Dug')['source_id'] ?? null, 'titre avec espaces');
    same('slapfigh', $first('slapfight')['source_id'] ?? null, 'ROM limitée à 8 caractères');
    same('Rolling Thunder', $first('rolling thun')['title'] ?? null, 'début du titre');
    same('gng', $first("ghosts n goblins")['source_id'] ?? null, 'ponctuation ignorée');
    same('Pac-Man', $first('pac')['title'] ?? null, 'versions pirates après les originaux');
    same([], Batons\Catalog::mameSearch('zzzqqq'), 'rien trouvé');
    $g = Batons\Catalog::mameItem('galaga');
    same(['Galaga', 1981, 'Namco · Arcade'], [$g['title'], $g['year'], $g['subtitle']], 'fiche d\'un jeu par sa ROM');
    check(str_starts_with($g['poster'], Batons\Catalog::ADB_MEDIA . 'galaga/flyer|') && Batons\Works::allowedImageUrl($g['poster']), 'vignette : flyer Arcade Database');
    same('https://adb.arcadeitalia.net/?mame=galaga', Batons\Works::externalLink(['source' => 'mame', 'source_id' => 'galaga', 'kind' => 'arcade'], 0)['url'] ?? null, 'lien vers Arcade Database');
}

function test_gh_errors(): void
{
    same(null, Batons\Catalog::ghExplain(200, '{"status":"success","data":[]}'), 'succès : pas de message');
    check(str_contains(Batons\Catalog::ghExplain(401, '{"status":"error","message":"Invalid API key"}'), 'refuse la clé (erreur 401)')
        && str_contains(Batons\Catalog::ghExplain(401, '{"message":"Invalid API key"}'), 'Invalid API key'), 'clé refusée, avec la réponse du site');
    check(str_contains(Batons\Catalog::ghExplain(200, '{"status":"error","message":"Quota exceeded"}'), 'Quota exceeded'), 'erreur renvoyée en 200');
    check(str_contains(Batons\Catalog::ghExplain(0, null), 'injoignable'), 'site injoignable');
    $cf = Batons\Catalog::ghExplain(403, '<html><head><title>Attention Required! | Cloudflare</title></head><body>Sorry, you have been blocked</body></html>', ['server: cloudflare']);
    check(str_contains($cf, 'protection Cloudflare') && str_contains($cf, 'Sorry, you have been blocked'), 'page de blocage Cloudflare reconnue : ' . $cf);
    check(str_contains(Batons\Catalog::ghExplain(403, ''), 'Page vide'), '403 vide');
    check(str_contains(Batons\Catalog::ghExplain(429, ''), 'quota'), 'quota');
    putenv('BATONS_HTTP_FIXTURES=' . __DIR__ . '/fixtures.php');
    $r = Batons\Catalog::ghCheck('cle-de-test');
    putenv('BATONS_HTTP_FIXTURES');
    check($r['ok'] && str_contains($r['msg'], '5 résultats'), 'tester la clé : galaga trouvé (réponse figée) : ' . $r['msg']);
}

function test_series_time(): void
{
    // Durées TVmaze : par épisode, durée type de la série sinon (v0.46).
    $eps = [['season' => 1, 'number' => 1, 'runtime' => 50, 'airstamp' => '2025-01-01T00:00:00+00:00'],
            ['season' => 1, 'number' => 2, 'runtime' => null, 'airstamp' => '2025-01-08T00:00:00+00:00'],
            ['season' => 1, 'number' => 3, 'runtime' => 40, 'airstamp' => '2025-01-15T00:00:00+00:00'],
            ['season' => 2, 'number' => 1, 'runtime' => 60, 'airstamp' => '2026-01-01T00:00:00+00:00'],
            ['season' => 2, 'number' => 2, 'runtime' => 61, 'airstamp' => '2099-01-01T00:00:00+00:00']];
    [$seasons, $info] = Batons\Catalog::tvmazeAired(['status' => 'Running', 'averageRuntime' => 45], $eps, strtotime('2026-12-01'));
    same(['1' => [50, 0, 40], '2' => [60]], $info['rt'], 'durées par épisode diffusé (0 = inconnue)');
    same(45, $info['avg'], 'durée type de la série');
    same(50, Batons\Catalog::tvmazeAired([], $eps, strtotime('2026-12-01'))[1]['avg'], 'sans durée type : moyenne des épisodes diffusés');
    same(48, Batons\Catalog::tmdbAired(['episode_run_time' => [48], 'seasons' => []])[1]['avg'], 'TMDB : durée type');

    $w = ['kind' => 'serie', 'meta' => json_encode($seasons), 'info' => json_encode($info), 'stopped_at' => null];
    same([50, true], Batons\Works::runtimeOf($w, 1, 1), 'durée exacte');
    same([45, false], Batons\Works::runtimeOf($w, 1, 2), 'durée type à défaut');
    same('47 min', Batons\Works::duration(47), 'minutes');
    same('≈ 10 h 05', Batons\Works::duration(605, true), 'heures et minutes, approchées');
    same('212 h', Batons\Works::duration(12720), 'heures rondes');
    same('3 semaines', Batons\Works::etaLabel(20), 'fin estimée en semaines');

    $uid = user();
    $cid = cat($uid, 'Séries durée', ['kind' => 'serie']);
    Db::run("INSERT INTO works (user_id, kind, source, source_id, title, meta, info, created_at) VALUES (?, 'serie', 'tvmaze', '9', 'Test', ?, ?, ?)",
        [$uid, $w['meta'], $w['info'], Time::nowUtc()]);
    $wid = (int) Db::pdo()->lastInsertId();
    foreach ([[1, 1, '-10 days'], [1, 2, '-3 days']] as [$sn, $ep, $ago]) {
        Db::run('INSERT INTO events (category_id, occurred_at, work_id, season, episode, created_at) VALUES (?, ?, ?, ?, ?, ?)',
            [$cid, utc($ago), $wid, $sn, $ep, Time::nowUtc()]);
    }
    $work = Batons\Works::find($uid, $wid);
    $t = Batons\Works::seriesTime($work, $cid, ['season' => 1, 'episode' => 3]);
    same(['min' => 95, 'n' => 2, 'unknown' => 0, 'approx' => true], $t['seen'], 'vu : 50 + 45 (durée type)');
    same(['min' => 100, 'n' => 2, 'unknown' => 0, 'approx' => false], $t['left'], 'reste : S01E03 + S02E01 diffusés');
    same(30, $t['days'], 'fini dans 30 jours au rythme de 2 épisodes en 30 jours');
    $ct = Batons\Works::categoryTime($cid, false);
    same(95, $ct['open'][0]['time']['seen']['min'], 'catégorie : vu par série en cours');
    same(100, $ct['todo']['min'], 'catégorie : à voir');
    Db::run('UPDATE works SET stopped_at = ? WHERE id = ?', [Time::nowUtc(), $wid]);
    same(0, Batons\Works::categoryTime($cid, false)['todo']['n'], 'série arrêtée : rien à voir');
}

function test_series_left(): void
{
    $w = ['kind' => 'serie', 'meta' => json_encode(['1' => 9, '2' => 10, '3' => 6])];
    same(['season' => 2, 'count' => 10, 'seen' => 4, 'left' => 6, 'total' => 12], Batons\Works::seriesLeft($w, ['season' => 2, 'episode' => 5]), 'S02E05 : 6 dans la saison, 12 en tout');
    same(1, Batons\Works::seriesLeft($w, ['season' => 3, 'episode' => 6])['left'], 'dernier épisode diffusé');
    same(null, Batons\Works::seriesLeft($w, ['season' => 4, 'episode' => 1]), 'saison inconnue : rien');
    same(null, Batons\Works::seriesLeft(['kind' => 'serie', 'meta' => null], ['season' => 1, 'episode' => 2]), 'saisons inconnues : rien');
    same(null, Batons\Works::seriesLeft(['kind' => 'film', 'meta' => null], null), 'pas une série');
}

function test_markdown_notes(): void
{
    $md = "## À faire\n- [ ] Battre le **boss**\n- [x] Acheter la carte\n\n## Découvertes\nMur cassable\nprès du banc.\n\n## Codes\n\n## Astuces\nVoir https://example.org/a.";
    $h = Batons\Markdown::render($md);
    check(str_contains($h, '<h3>À faire</h3>') && str_contains($h, '<h3>Découvertes</h3>'), 'titres ## -> h3');
    check(!str_contains($h, 'Codes'), 'chapitre vide masqué');
    check(str_contains($h, '<strong>boss</strong>'), 'gras');
    check(str_contains($h, 'Mur cassable<br>près du banc.'), 'retour à la ligne gardé');
    check(str_contains($h, '<a href="https://example.org/a"') && str_contains($h, '>example.org/a</a>.'), 'adresse nue -> lien, sans le point final');
    same(1, Batons\Markdown::todo($md), 'une case non cochée');
    $x = Batons\Markdown::render('<script>alert(1)</script> [x](javascript:alert(1)) <b>');
    check(!str_contains($x, '<script') && !str_contains($x, 'href="javascript') && str_contains($x, '&lt;b&gt;'), 'aucun HTML ni lien javascript');
    $lines = [];
    Batons\Markdown::render($md, static function (int $n, bool $done, string $html) use (&$lines) { $lines[] = [$n, $done]; return ''; });
    same([[1, false], [2, true]], $lines, 'cases : numéro de ligne et état');
    $t = Batons\Markdown::toggle($md, 1);
    check(str_contains($t, "- [x] Battre le **boss**\n- [x] Acheter"), 'cocher une case par sa ligne');
    check(str_contains(Batons\Markdown::toggle($md, 2), '- [ ] Acheter la carte'), 'décocher');
    same(null, Batons\Markdown::toggle($md, 4), 'ligne qui n\'est pas une case : rien');
    check(str_contains(Batons\Markdown::toggle("a\r\n- [ ] b", 1), "a\r\n- [x] b"), 'fins de ligne Windows conservées');
    check(str_contains(Batons\Markdown::template('jeu'), '## Astuces'), 'chapitres des jeux');
    same('', Batons\Markdown::render(Batons\Markdown::template('livre')), 'carnet de chapitres vides : rien à afficher');
    check(str_contains(Batons\Markdown::render("1. un\n2. deux\n- [ ] long\n  suite"), '<ol><li>un</li><li>deux</li></ol>'), 'liste numérotée');
    check(str_contains(Batons\Markdown::render("- [ ] long\n  suite"), 'long suite'), 'ligne indentée = suite de l\'élément');
    check(str_contains(Batons\Markdown::inline('un *mot* et 2 * 3 * 4'), '<em>mot</em> et 2 * 3 * 4'), 'italique sans casser les multiplications');
}

function test_image_shrink(): void
{
    if (!function_exists('imagecreatetruecolor')) {
        return;
    }
    $img = static function (int $w, int $h, string $type): string {
        $im = imagecreatetruecolor($w, $h);
        for ($i = 0; $i < 400; $i++) { // un peu de bruit : un JPEG uni serait déjà minuscule
            imagefilledrectangle($im, random_int(0, $w), random_int(0, $h), random_int(0, $w), random_int(0, $h), random_int(0, 0xFFFFFF));
        }
        ob_start();
        $type === 'png' ? imagepng($im) : imagejpeg($im, null, 95);
        return (string) ob_get_clean();
    };
    $s = getimagesizefromstring(Batons\Works::shrink($img(850, 1200, 'jpg'), 160, 240, true));
    same([170, 240], [$s[0], $s[1]], 'flyer : couvre juste la vignette 160 × 240');
    $s = getimagesizefromstring(Batons\Works::shrink($img(1200, 431, 'jpg'), 860, 400, false));
    same([860, 309], [$s[0], $s[1]], 'marquee : tient dans 860 de large');
    $small = $img(224, 288, 'png');
    same($small, Batons\Works::shrink($small, 480, 480, false), 'copie d\'écran plus petite : gardée telle quelle');
}

// --- Livres en tomes : tome suivant ------------------------------------------------------------------

function test_book_next_volume(): void
{
    $uid = user();
    $c = cat($uid, 'Livres', ['kind' => 'livre']);
    $w = Batons\Works::manual($uid, 'livre', '1Q84');
    $work = Batons\Works::find($uid, $w);
    Events::addWork($c, utc('-12 days'), $w, null, null, 1, null, null, 'start');
    same(['volume' => 2], Batons\Works::next($uid, $work, Batons\Works::lastEvent($w, $c)), 'tome 1 commencé : suivant = tome 2');
    Events::addWork($c, utc('-1 day'), $w, null, null, 1, null, null, 'finish');
    same('done', Batons\Works::status($w, $c)['state'], 'tome 1 fini');
    same(['volume' => 2], Batons\Works::next($uid, $work, Batons\Works::lastEvent($w, $c)), 'tome 1 fini : on propose le tome 2');
    // Bâtons ordinaires d'un tome antérieur saisis après coup : le tome suivant reste celui qui suit le tome commencé.
    Events::addWork($c, utc('-30 days'), $w, null, null, 3, null, null);
    Events::addWork($c, utc('-2 hours'), $w, null, null, 4, null, null, 'start');
    Events::addWork($c, utc('-1 hour'), $w, null, null, 2, null, null);
    same(['volume' => 5], Batons\Works::next($uid, $work, Batons\Works::lastEvent($w, $c)), 'suivant = tome commencé + 1');
}

// --- Périodes : durée courte des tuiles ; palette ---------------------------------------------------------

function test_period_short_duration(): void
{
    $now = Time::nowUtc();
    same('1 min', Periods::shortDuration($now, $now), 'moins d\'une minute : 1 min');
    same('45 min', Periods::shortDuration(utc('-45 minutes'), $now), 'minutes');
    $start = (new DateTimeImmutable('today 08:00', Time::tz()))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    $end = (new DateTimeImmutable('today 11:30', Time::tz()))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    same('3 h', Periods::shortDuration($start, $end), 'heures dans la même journée');
    same('4 j', Periods::shortDuration(utc('-4 days'), $now), 'jours calendaires');
}

function test_palette_hues_and_tones(): void
{
    $hues = Theme::hues();
    same(16, count($hues), '16 teintes');
    check(array_reduce($hues, static fn($ok, $t) => $ok && count($t) === 4, true), '4 nuances par teinte');
    same(64, count(Theme::palette()), '64 couleurs distinctes');
    same(['Vert moyen', 'Vert'], Theme::palette()['#16a34a'], 'nom « Vert moyen »');
}

function test_group_name_without_duplicate(): void
{
    $uid = user();
    $a = cat($uid, 'Tension', ['group' => 'Santé']);
    $b = cat($uid, 'Migraine', ['group' => 'sante']);
    same(Categories::find($uid, $a)['group_id'], Categories::find($uid, $b)['group_id'], '« sante » rejoint « Santé »');
    same(['Santé'], Categories::groupNames($uid), 'un seul groupe');
}

// --- CBOR : exemples de la RFC 8949, annexe A ----------------------------------------------------------

function test_cbor_rfc8949_examples(): void
{
    $ok = [
        '00' => 0, '01' => 1, '0a' => 10, '17' => 23, '1818' => 24, '1819' => 25, '1864' => 100, '1903e8' => 1000,
        '1a000f4240' => 1000000, '1b000000e8d4a51000' => 1000000000000, '1b7fffffffffffffff' => PHP_INT_MAX,
        '20' => -1, '29' => -10, '3863' => -100, '3903e7' => -1000,
        '40' => '', '4401020304' => "\x01\x02\x03\x04", '60' => '', '6161' => 'a', '6449455446' => 'IETF',
        '62225c' => "\"\\", '62c3bc' => 'ü', '63e6b0b4' => '水', '64f0908591' => '𐅑',
        '80' => [], '83010203' => [1, 2, 3], '8301820203820405' => [1, [2, 3], [4, 5]],
        '98190102030405060708090a0b0c0d0e0f101112131415161718181819' => range(1, 25),
        'a0' => [], 'a201020304' => [1 => 2, 3 => 4], 'a26161016162820203' => ['a' => 1, 'b' => [2, 3]],
        '826161a161626163' => ['a', ['b' => 'c']],
        'a56161614161626142616361436164614461656145' => ['a' => 'A', 'b' => 'B', 'c' => 'C', 'd' => 'D', 'e' => 'E'],
        'f4' => false, 'f5' => true, 'f6' => null, 'f7' => null,
    ];
    foreach ($ok as $hex => $expected) {   // (string) : PHP change les clés '17', '20'… en entiers
        $hex = (string) $hex;
        same($expected, Batons\Cbor::decode(hex2bin($hex)), "CBOR $hex");
    }
    Batons\Cbor::decode(hex2bin('8301020304'), $end);
    same(4, $end, 'position après la valeur (octets restants ignorés)');

    // Hors du sous-ensemble WebAuthn ou invalides : refusés proprement, jamais une valeur fausse.
    $refused = [
        '1bffffffffffffffff' => 'entier ≥ 2^63', '3bffffffffffffffff' => 'négatif < -2^63',
        'f93c00' => 'flottant', 'fb3ff199999999999a' => 'flottant double', 'c11a514b67b0' => 'étiquette (date)',
        '5f42010243030405ff' => 'longueur indéfinie', '9fff' => 'tableau indéfini', 'f820' => 'valeur simple 32',
        '' => 'vide', '19' => 'tronqué', '6461' => 'texte tronqué', '83' => 'tableau tronqué', 'a1' => 'table tronquée',
        'a1800102' => 'clé de table non scalaire',
        str_repeat('81', 20) . '00' => 'imbrication trop profonde',
    ];
    foreach ($refused as $hex => $what) {
        $hex = (string) $hex;
        try {
            Batons\Cbor::decode((string) hex2bin($hex));
            check(false, "CBOR refusé : $what");
        } catch (RuntimeException) {
            check(true, "CBOR refusé : $what");
        }
    }
}

// --- WebAuthn : jeux d'essai officiels du W3C (tests/webauthn-vectors.php) -----------------------------

/** Réponse du navigateur (champs en base64url) pour une création de passkey. */
function wa_create(array $v, ?string $challenge = null): array
{
    $_SESSION['webauthn'] = ['type' => 'create', 'challenge' => Batons\WebAuthn::b64u(hex2bin($challenge ?? $v['reg_challenge'])), 'exp' => time() + 60];
    return ['clientDataJSON' => Batons\WebAuthn::b64u(hex2bin($v['reg_client_data'])),
            'attestationObject' => Batons\WebAuthn::b64u(hex2bin($v['attestation_object']))];
}

/** Réponse du navigateur pour une signature (déverrouillage). */
function wa_get(array $v, array $change = []): array
{
    $_SESSION['webauthn'] = ['type' => 'get', 'challenge' => Batons\WebAuthn::b64u(hex2bin($change['challenge'] ?? $v['auth_challenge'])), 'exp' => time() + 60];
    return ['id' => Batons\WebAuthn::b64u(hex2bin($v['credential_id'])),
            'clientDataJSON' => Batons\WebAuthn::b64u(hex2bin($v['auth_client_data'])),
            'authenticatorData' => Batons\WebAuthn::b64u(hex2bin($change['authenticator_data'] ?? $v['authenticator_data'])),
            'signature' => Batons\WebAuthn::b64u(hex2bin($change['signature'] ?? $v['signature']))];
}

/** Exécute $fn et renvoie le message d'erreur (ou '' si tout s'est bien passé). */
function wa_error(callable $fn): string
{
    try {
        $fn();
        return '';
    } catch (RuntimeException $e) {
        return $e->getMessage();
    }
}

function test_webauthn_official_vectors_es256(): void
{
    $vectors = require __DIR__ . '/webauthn-vectors.php';
    foreach (['packed-es256', 'tpm-es256'] as $name) {
        $v = $vectors[$name];
        $uid = user();
        same('', wa_error(fn() => Batons\WebAuthn::register($uid, wa_create($v), 'Test')), "$name : création acceptée");
        $key = Db::one('SELECT * FROM passkeys WHERE user_id = ?', [$uid]);
        same(Batons\WebAuthn::b64u(hex2bin($v['credential_id'])), $key['credential_id'] ?? null, "$name : identifiant enregistré");
        same('example.org', $key['rp_id'] ?? null, "$name : domaine (rpId) enregistré avec la clé");
        same('', wa_error(fn() => Batons\WebAuthn::verify($uid, wa_get($v))), "$name : signature officielle acceptée");

        // Falsifications : chacune doit être refusée.
        $sig = hex2bin($v['signature']);
        $sig[10] = chr(ord($sig[10]) ^ 1);
        check(wa_error(fn() => Batons\WebAuthn::verify($uid, wa_get($v, ['signature' => bin2hex($sig)]))) !== '', "$name : signature altérée refusée");
        check(wa_error(fn() => Batons\WebAuthn::verify($uid, wa_get($v, ['challenge' => str_repeat('00', 32)]))) !== '', "$name : autre défi refusé");
        $auth = hex2bin($v['authenticator_data']);
        $auth[0] = chr(ord($auth[0]) ^ 1);
        check(wa_error(fn() => Batons\WebAuthn::verify($uid, wa_get($v, ['authenticator_data' => bin2hex($auth)]))) !== '', "$name : autre domaine refusé");
        $in = wa_get($v);
        same('', wa_error(fn() => Batons\WebAuthn::verify($uid, $in)), "$name : nouvelle signature acceptée");
        check(wa_error(fn() => Batons\WebAuthn::verify($uid, $in)) !== '', "$name : défi à usage unique (rejeu refusé)");
        $other = user();
        check(wa_error(fn() => Batons\WebAuthn::verify($other, wa_get($v))) !== '', "$name : clé d'un autre utilisateur refusée");
        check(wa_error(fn() => Batons\WebAuthn::register($uid, wa_create($v), 'Test')) !== '', "$name : même appareil pas enregistré deux fois");
    }
}

function test_webauthn_official_vectors_refused(): void
{
    $vectors = require __DIR__ . '/webauthn-vectors.php';
    // Sans vérification de l'utilisateur (bit UV absent) : refusé, Bâtons exige biométrie ou code de l'appareil.
    foreach (['none-es256', 'none-es256-long-credential-id'] as $name) {
        $uid = user();
        check(str_contains(wa_error(fn() => Batons\WebAuthn::register($uid, wa_create($vectors[$name]), 'T')), 'vérification'), "$name : création sans UV refusée");
    }
    $uid = user();
    check(str_contains(wa_error(fn() => Batons\WebAuthn::register($uid, wa_create($vectors['none-es256-crossOrigin']), 'T')), 'autre site'), 'crossOrigin : refusé');
    check(str_contains(wa_error(fn() => Batons\WebAuthn::register($uid, wa_create($vectors['packed-es512']), 'T')), 'non pris en charge'), 'ES512 : type de clé refusé');
    check(wa_error(fn() => Batons\WebAuthn::register($uid, wa_create($vectors['packed-es256'], str_repeat('11', 32)), 'T')) !== '', 'création avec un autre défi refusée');

    // Création acceptée, signature refusée faute d'UV ; la clé et la signature restent mathématiquement valides.
    foreach (['packed-self-es256' => OPENSSL_ALGO_SHA256, 'packed-rs256' => OPENSSL_ALGO_SHA256] as $name => $algo) {
        $v = $vectors[$name];
        $uid = user();
        same('', wa_error(fn() => Batons\WebAuthn::register($uid, wa_create($v), 'T')), "$name : création acceptée (clé COSE convertie)");
        $pem = (string) Db::value('SELECT public_key FROM passkeys WHERE user_id = ?', [$uid]);
        $signed = hex2bin($v['authenticator_data']) . hash('sha256', hex2bin($v['auth_client_data']), true);
        same(1, openssl_verify($signed, hex2bin($v['signature']), $pem, $algo), "$name : clé convertie en PEM vérifie la signature officielle");
        check(str_contains(wa_error(fn() => Batons\WebAuthn::verify($uid, wa_get($v))), 'vérification'), "$name : signature sans UV refusée");
    }
}

// --- Exécution ---------------------------------------------------------------------------------------

$tests = array_values(array_filter(get_defined_functions()['user'], static fn($f) => str_starts_with($f, 'test_')));
foreach ($tests as $t) {
    $before = $failures;
    try {
        $t();
    } catch (Throwable $e) {
        $failures++;
        fwrite(STDERR, "  ERREUR [$t] " . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\n");
    }
    echo ($failures === $before ? '✓ ' : '✗ ') . substr($t, 5) . "\n";
}
exec('rm -rf ' . escapeshellarg($dataDir));
echo "\n$checks vérifications, $failures échec(s).\n";
exit($failures ? 1 : 0);

<?php
// Construit app/catalog/mame.php : index local des jeux d'arcade MAME (titre, année, fabricant, ROM), pour chercher
// un jeu par son titre sans réseau ni clé (v0.48). Source : liste MAME de libretro-database (metadat/mame/MAME.dat).
// Usage : php app/bin/build-mame-index.php [fichier.dat]   (sans fichier : téléchargement depuis GitHub)
declare(strict_types=1);

$src = $argv[1] ?? 'https://raw.githubusercontent.com/libretro/libretro-database/master/metadat/mame/MAME.dat';
$t = @file_get_contents($src);
if ($t === false || $t === '') {
    fwrite(STDERR, "Impossible de lire $src\n");
    exit(1);
}
preg_match_all('/game \(\s*name "((?:[^"\\\\]|\\\\.)*)"\s*(?:year "([^"]*)"\s*)?(?:developer "((?:[^"\\\\]|\\\\.)*)"\s*)?rom \( name (\S+)\.zip/u', $t, $m, PREG_SET_ORDER);
$groups = [];
foreach ($m as $g) {
    [, $title, $year, $dev, $rom] = $g + ['', '', '', '', ''];
    $clean = trim(str_replace(' _ ', ' & ', preg_replace('/\s*\(.*$/u', '', $title)));   // libretro écrit « & » en « _ »
    // Machines à sous (fruit machines) écartées : ce ne sont pas des jeux d'arcade à score.
    if ($clean === '' || preg_match('/\((Scorpion|MPU|JPM|Impact|Barcrest|Bellfruit|Maygay|Ace|Global|Project|Electrocoin|Sys5|System 5|Mazooma|Qps|Empire|Astra|Pcp)\b/i', $title)) {
        continue;
    }
    // Un titre = une ligne : on garde la version d'origine (ni bootleg ni hack, année connue, ROM la plus courte = jeu parent).
    // Clé : titre sans accents, ponctuation ni espaces (« Street Fighter II: … » = « Street Fighter II - … »).
    $key = preg_replace('/[^a-z0-9]+/', '', strtr(mb_strtolower($clean), ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'à' => 'a', 'ç' => 'c', 'ô' => 'o', 'ü' => 'u', 'ö' => 'o']));
    $score = (preg_match('/bootleg|hack|prototype/i', $title . ' ' . $dev) ? 100 : 0) + (preg_match('/^\d{4}$/', $year) ? 0 : 50) + strlen($rom)
        - (str_starts_with($key, $rom) ? 5 : 0);   // ROM qui reprend le titre (« galaga88 ») = jeu d'origine
    if (!isset($groups[$key]) || $score < $groups[$key][4] || ($score === $groups[$key][4] && $rom < $groups[$key][3])) {
        $groups[$key] = [$clean, preg_match('/^\d{4}$/', $year) ? (int) $year : null, trim(preg_replace('/\s*\(.*\)$/u', '', $dev)), $rom, $score];
    }
}
$rows = array_map(static fn($g) => array_slice($g, 0, 4), array_values($groups));
usort($rows, static fn($a, $b) => strcmp(mb_strtolower($a[0]), mb_strtolower($b[0])));
$out = dirname(__DIR__) . '/catalog/mame.php';
file_put_contents($out, "<?php\n// Généré par app/bin/build-mame-index.php depuis la liste MAME de libretro-database. Ne pas modifier à la main.\n"
    . "// [titre, année, fabricant, ROM MAME]\nreturn " . var_export($rows, true) . ";\n");
echo count($rows), " jeux -> $out\n";

<?php
declare(strict_types=1);

// Fonctions globales utilisées dans les vues (espace de noms global, accessibles partout).

use Batons\Http;

/** Échappement HTML. */
function e(mixed $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** URL relative vers une route. */
function url(string $route = 'home', array $params = []): string
{
    return Http::url($route, $params);
}

/** Champ caché CSRF. */
function csrf(): string
{
    return Http::csrfField();
}

/** URL de la page courante (relative), pour revenir après un POST. */
function here(): string
{
    $q = $_SERVER['QUERY_STRING'] ?? '';
    return './' . ($q !== '' ? '?' . $q : '');
}

/*
 * Retour « d'où l'on vient » : les liens vers une page secondaire portent ?from=<page d'origine>, et la croix ✕
 * (ou « Annuler », ou la redirection après enregistrement) y ramène. Sans « from » valide : un écran fixe par défaut.
 * Seules les URL relatives de l'application sont acceptées (pas de redirection ouverte).
 */
function safe_from(mixed $v): ?string
{
    return is_string($v) && $v !== '' && strlen($v) < 1500 && str_starts_with($v, './')
        && !str_contains($v, '//') && !str_contains($v, '\\') ? $v : null;
}

/** Page d'origine transmise par « from », sinon $default. */
function from_url(string $default): string
{
    return safe_from($_GET['from'] ?? null) ?? $default;
}

/** Paramètres d'un lien qui doit ramener ici (ajoute from = page courante). */
function from_here(array $params): array
{
    return $params + ['from' => here()];
}

/** Paramètres d'un lien vers la même page (pagination, échelle…) : conserve le « from » reçu. */
function keep_from(array $params): array
{
    $f = safe_from($_GET['from'] ?? null);
    return $f ? $params + ['from' => $f] : $params;
}

/** Attribut style d'une zone colorée par une catégorie (couleur + variantes lisibles), déjà échappé. */
function cvars(?string $color): string
{
    return e(Batons\Theme::baseVars($color ?? '#c2410c'));
}

/** HTML d'une icône de catégorie (émoji ou « mdi:nom »). */
function icon(?string $icon): string
{
    return Batons\Icons::html($icon);
}

/** Petites icônes d'interface (Material Design Icons, Apache 2.0), indépendantes de la table MDI. */
function ui_icon(string $name): string
{
    static $paths = [
        'menu'   => 'M3,6H21V8H3V6M3,11H21V13H3V11M3,16H21V18H3V16Z',
        'grid'   => 'M3,11H11V3H3M5,5H9V9H5M13,21H21V13H13M15,15H19V19H15M3,21H11V13H3M5,15H9V19H5M13,3V11H21V3M19,9H15V5H19Z',
        'clock'  => 'M12,20A8,8 0 0,0 20,12A8,8 0 0,0 12,4A8,8 0 0,0 4,12A8,8 0 0,0 12,20M12,2A10,10 0 0,1 22,12A10,10 0 0,1 12,22C6.47,22 2,17.5 2,12A10,10 0 0,1 12,2M12.5,7V12.25L17,14.92L16.25,16.15L11,13V7H12.5Z',
        'reorder'=> 'M9,3L5,7H8V14H10V7H13M16,17V10H14V17H11L15,21L19,17H16Z',
        'archive'=> 'M3,3H21V8H3Z M4,9H20V21H4Z M6,11V19H18V11Z M9,12H15V14H9Z',
        'import' => 'M2,12H4V17H20V12H22V17C22,18.11 21.11,19 20,19H4C2.9,19 2,18.11 2,17V12M12,15L17.55,9.54L16.13,8.13L13,11.25V2H11V11.25L7.88,8.13L6.46,9.55L12,15Z',
        'export' => 'M2,12H4V17H20V12H22V17C22,18.11 21.11,19 20,19H4C2.9,19 2,18.11 2,17V12M12,2L6.46,7.46L7.88,8.88L11,5.75V15H13V5.75L16.13,8.88L17.55,7.45L12,2Z',
        'account'=> 'M12,4A4,4 0 0,1 16,8A4,4 0 0,1 12,12A4,4 0 0,1 8,8A4,4 0 0,1 12,4M12,6A2,2 0 0,0 10,8A2,2 0 0,0 12,10A2,2 0 0,0 14,8A2,2 0 0,0 12,6M12,13C14.67,13 20,14.33 20,17V20H4V17C4,14.33 9.33,13 12,13M12,14.9C9.03,14.9 5.9,16.36 5.9,17V18.1H18.1V17C18.1,16.36 14.97,14.9 12,14.9Z',
        'logout' => 'M17,7L15.59,8.41L18.17,11H8V13H18.17L15.59,15.58L17,17L22,12M4,5H12V3H4C2.9,3 2,3.9 2,5V19C2,20.1 2.9,21 4,21H12V19H4V5Z',
        'chart'  => 'M22,21H2V3H4V19H6V10H10V19H12V6H16V19H18V14H22V21Z',
        'drag'   => 'M9,3H11V5H9V3M13,3H15V5H13V3M9,7H11V9H9V7M13,7H15V9H13V7M9,11H11V13H9V11M13,11H15V13H13V11M9,15H11V17H9V15M13,15H15V17H13V15M9,19H11V21H9V19M13,19H15V21H13V19Z',
        'palette'=> 'M17.5,12A1.5,1.5 0 0,1 16,10.5A1.5,1.5 0 0,1 17.5,9A1.5,1.5 0 0,1 19,10.5A1.5,1.5 0 0,1 17.5,12M14.5,8A1.5,1.5 0 0,1 13,6.5A1.5,1.5 0 0,1 14.5,5A1.5,1.5 0 0,1 16,6.5A1.5,1.5 0 0,1 14.5,8M9.5,8A1.5,1.5 0 0,1 8,6.5A1.5,1.5 0 0,1 9.5,5A1.5,1.5 0 0,1 11,6.5A1.5,1.5 0 0,1 9.5,8M6.5,12A1.5,1.5 0 0,1 5,10.5A1.5,1.5 0 0,1 6.5,9A1.5,1.5 0 0,1 8,10.5A1.5,1.5 0 0,1 6.5,12M12,3A9,9 0 0,0 3,12A9,9 0 0,0 12,21A1.5,1.5 0 0,0 13.5,19.5C13.5,19.11 13.35,18.76 13.11,18.5C12.88,18.23 12.73,17.88 12.73,17.5A1.5,1.5 0 0,1 14.23,16H16A5,5 0 0,0 21,11C21,6.58 16.97,3 12,3Z',
        'theme'  => 'M12,2A10,10 0 0,0 2,12A10,10 0 0,0 12,22A10,10 0 0,0 22,12A10,10 0 0,0 12,2M12,4A8,8 0 0,1 20,12A8,8 0 0,1 12,20V4Z',
        'shape'  => 'M3,3H11V11H3V3M5,5V9H9V5H5M17,3A4,4 0 0,1 21,7A4,4 0 0,1 17,11A4,4 0 0,1 13,7A4,4 0 0,1 17,3M17,5A2,2 0 0,0 15,7A2,2 0 0,0 17,9A2,2 0 0,0 19,7A2,2 0 0,0 17,5M7,13L11,21H3L7,13M13,13H21V21H13V13Z',
        'check'  => 'M21,7L9,19L3.5,13.5L4.91,12.09L9,16.17L19.59,5.59L21,7Z',
        'filter' => 'M3,17V19H9V17H3M3,5V7H13V5H3M13,21V19H21V17H13V15H11V21H13M7,9V11H3V13H7V15H9V9H7M21,13V11H11V13H21M15,9H17V7H21V5H17V3H15V9Z',
        'search' => 'M9.5,3A6.5,6.5 0 0,1 16,9.5C16,11.11 15.41,12.59 14.44,13.73L14.71,14H15.5L20.5,19L19,20.5L14,15.5V14.71L13.73,14.44C12.59,15.41 11.11,16 9.5,16A6.5,6.5 0 0,1 3,9.5A6.5,6.5 0 0,1 9.5,3M9.5,5C7,5 5,7 5,9.5C5,12 7,14 9.5,14C12,14 14,12 14,9.5C14,7 12,5 9.5,5Z',
        'plus'   => 'M19,13H13V19H11V13H5V11H11V5H13V11H19V13Z',
        'pencil' => 'M14.06,9L15,9.94L5.92,19H5V18.08L14.06,9M17.66,3C17.41,3 17.15,3.1 16.96,3.29L15.13,5.12L18.88,8.87L20.71,7.04C21.1,6.65 21.1,6 20.71,5.63L18.37,3.29C18.17,3.09 17.92,3 17.66,3M14.06,6.19L3,17.25V21H6.75L17.81,9.94L14.06,6.19Z',
        'trash'  => 'M9,3V4H4V6H5V19A2,2 0 0,0 7,21H17A2,2 0 0,0 19,19V6H20V4H15V3H9M7,6H17V19H7V6M9,8V17H11V8H9M13,8V17H15V8H13Z',
        'close'  => 'M19,6.41L17.59,5L12,10.59L6.41,5L5,6.41L10.59,12L5,17.59L6.41,19L12,13.41L17.59,19L19,17.59L13.41,12L19,6.41Z',
        'pencil-plus' => 'M20.7 7c.4-.4.4-1 0-1.4l-2.3-2.3c-.4-.4-1-.4-1.4 0l-1.8 1.8L19 8.9M3 17.2V21h3.8l11-11.1-3.7-3.8zM7 2v3h3v2H7v3H5V7H2V5h3V2z',
        'star' => 'M12,15.39L8.24,17.66L9.23,13.38L5.91,10.5L10.29,10.13L12,6.09L13.71,10.13L18.09,10.5L14.77,13.38L15.76,17.66M22,9.24L14.81,8.63L12,2L9.19,8.63L2,9.24L7.45,13.97L5.82,21L12,17.27L18.18,21L16.54,13.97L22,9.24Z',
        'checkbox' => 'M19,19H5V5H15V3H5C3.89,3 3,3.89 3,5V19A2,2 0 0,0 5,21H19A2,2 0 0,0 21,19V11H19M7.91,10.08L6.5,11.5L11,16L21,6L19.59,4.58L11,13.17L7.91,10.08Z',
        'trophy' => 'M18 2c-.9 0-2 1-2 2H8c0-1-1.1-2-2-2H2v9c0 1 1 2 2 2h2.2c.4 2 1.7 3.7 4.8 4v2.08C8 19.54 8 22 8 22h8s0-2.46-3-2.92V17c3.1-.3 4.4-2 4.8-4H20c1 0 2-1 2-2V2zM6 11H4V4h2zm14 0h-2V4h2z',
        'open'   => 'M14,3V5H17.59L7.76,14.83L9.17,16.24L19,6.41V10H21V3M19,19H5V5H12V3H5C3.89,3 3,3.9 3,5V19A2,2 0 0,0 5,21H19A2,2 0 0,0 21,19V12H19V19Z',
        'play'   => 'M8,5.14V19.14L19,12.14L8,5.14Z',
        'book'   => 'M21,5C19.89,4.65 18.67,4.5 17.5,4.5C15.55,4.5 13.45,4.9 12,6C10.55,4.9 8.45,4.5 6.5,4.5C4.55,4.5 2.45,4.9 1,6V20.65C1,20.9 1.25,21.15 1.5,21.15C1.6,21.15 1.65,21.1 1.75,21.1C3.1,20.45 5.05,20 6.5,20C8.45,20 10.55,20.4 12,21.5C13.35,20.65 15.8,20 17.5,20C19.15,20 20.85,20.3 22.25,21.05C22.35,21.1 22.4,21.1 22.5,21.1C22.75,21.1 23,20.85 23,20.6V6C22.4,5.55 21.75,5.25 21,5M21,18.5C19.9,18.15 18.7,18 17.5,18C15.8,18 13.35,18.65 12,19.5V8C13.35,7.15 15.8,6.5 17.5,6.5C18.7,6.5 19.9,6.65 21,7V18.5Z',
        'chevron'=> 'M8.59,16.58L13.17,12L8.59,7.41L10,6L16,12L10,18L8.59,16.58Z',
        'up'     => 'M7.41,15.41L12,10.83L16.59,15.41L18,14L12,8L6,14L7.41,15.41Z',
        'down'   => 'M7.41,8.58L12,13.17L16.59,8.58L18,10L12,16L6,10L7.41,8.58Z',
        'eye'    => 'M12,9A3,3 0 0,0 9,12A3,3 0 0,0 12,15A3,3 0 0,0 15,12A3,3 0 0,0 12,9M12,17A5,5 0 0,1 7,12A5,5 0 0,1 12,7A5,5 0 0,1 17,12A5,5 0 0,1 12,17M12,4.5C7,4.5 2.73,7.61 1,12C2.73,16.39 7,19.5 12,19.5C17,19.5 21.27,16.39 23,12C21.27,7.61 17,4.5 12,4.5Z',
        'eye-off'=> 'M11.83,9L15,12.16C15,12.11 15,12.05 15,12A3,3 0 0,0 12,9C11.94,9 11.89,9 11.83,9M7.53,9.8L9.08,11.35C9.03,11.56 9,11.77 9,12A3,3 0 0,0 12,15C12.22,15 12.44,14.97 12.65,14.92L14.2,16.47C13.53,16.8 12.79,17 12,17A5,5 0 0,1 7,12C7,11.21 7.2,10.47 7.53,9.8M2,4.27L4.28,6.55L4.73,7C3.08,8.3 1.78,10 1,12C2.73,16.39 7,19.5 12,19.5C13.55,19.5 15.03,19.2 16.38,18.66L16.81,19.08L19.73,22L21,20.73L3.27,3M12,7A5,5 0 0,1 17,12C17,12.64 16.87,13.26 16.64,13.82L19.57,16.75C21.07,15.5 22.27,13.86 23,12C21.27,7.61 17,4.5 12,4.5C10.6,4.5 9.26,4.75 8,5.2L10.17,7.35C10.74,7.13 11.35,7 12,7Z',
        'lock'   => 'M12,17A2,2 0 0,0 14,15C14,13.89 13.1,13 12,13A2,2 0 0,0 10,15A2,2 0 0,0 12,17M18,8A2,2 0 0,1 20,10V20A2,2 0 0,1 18,22H6A2,2 0 0,1 4,20V10C4,8.89 4.9,8 6,8H7V6A5,5 0 0,1 12,1A5,5 0 0,1 17,6V8H18M12,3A3,3 0 0,0 9,6V8H15V6A3,3 0 0,0 12,3Z',
        'lock-open' => 'M18,8A2,2 0 0,1 20,10V20A2,2 0 0,1 18,22H6C4.89,22 4,21.1 4,20V10A2,2 0 0,1 6,8H15V6A3,3 0 0,0 12,3A3,3 0 0,0 9,6H7A5,5 0 0,1 12,1A5,5 0 0,1 17,6V8H18M12,17A2,2 0 0,0 14,15A2,2 0 0,0 12,13A2,2 0 0,0 10,15A2,2 0 0,0 12,17Z',
    ];
    return '<svg class="ui" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="' . $paths[$name] . '"/></svg>';
}

/** Croix « fermer la page » (en haut à droite des pages secondaires) : un lien vers un écran fixe. */
function close_link(string $href, string $label): string
{
    return '<a class="icon-btn close-btn" href="' . e($href) . '" aria-label="' . e($label) . '" title="' . e($label) . '">' . ui_icon('close') . '</a>';
}

/** Note affichée : « ★ 7/10 » (avec texte lisible par les lecteurs d'écran). */
function rating_badge(?int $r): string
{
    if (!$r) {
        return '';
    }
    return '<span class="rating" title="Note : ' . $r . ' sur 10"><span aria-hidden="true">★ ' . $r . '</span><span class="sr">Note : ' . $r . ' sur 10</span><span aria-hidden="true" class="rating-max">/10</span></span>';
}

/** Choix de la note : pastilles 1 à 10 + « aucune » (boutons radio, utilisable sans JS). */
function rating_input(?int $current, string $legend = 'Note (facultatif)'): string
{
    $html = '<fieldset class="rating-input"><legend>' . e($legend) . '</legend><div class="rating-chips">';
    $html .= '<label class="chip"><input type="radio" name="rating" value=""' . (!$current ? ' checked' : '') . '><span>–<span class="sr">aucune</span></span></label>';
    for ($i = 1; $i <= 10; $i++) {
        $html .= '<label class="chip"><input type="radio" name="rating" value="' . $i . '"' . ($current === $i ? ' checked' : '')
            . '><span>' . $i . '<span class="sr"> sur 10</span></span></label>';
    }
    return $html . '</div></fieldset>';
}

/** URL de l'affiche d'une œuvre (ou null). */
function poster_url(array $w): ?string
{
    return !empty($w['has_poster']) ? url('poster', ['id' => $w['id']]) : null;
}

/** Image d'un jeu d'arcade (marquee, title, ingame), servie depuis la copie locale. */
function art_url(array $w, string $key): string
{
    return url('poster', ['id' => $w['id'], 'k' => $key]);
}

/**
 * Petite aide contextuelle « ? » (details/summary : clavier, lecteurs d'écran, tactile, sans JS).
 * $items : liste de phrases (HTML déjà échappé autorisé, à n'utiliser qu'avec du texte de l'application).
 */
function help_box(string $title, array $items, ?string $intro = null, ?string $outro = null): string
{
    // Espaces insécables de la typographie française : « mot » et « : ; ? ! » ne se retrouvent pas seuls en début de ligne.
    $nb = static fn(string $t): string => str_replace(['« ', ' »', ' :', ' ;', ' ?', ' !'], ["«\u{00A0}", "\u{00A0}»", "\u{00A0}:", "\u{00A0};", "\u{00A0}?", "\u{00A0}!"], $t);
    $html = '<details class="help-box"><summary aria-label="Aide : ' . e($title) . '" title="Aide"><span aria-hidden="true">?</span></summary>'
        . '<div class="help-pop" role="note"><p class="help-title">' . e($title) . '</p>'
        . ($intro ? '<p class="help-intro">' . $nb($intro) . '</p>' : '') . '<ul>';
    foreach (array_filter($items) as $it) {
        $html .= '<li>' . $nb($it) . '</li>';
    }
    return $html . '</ul>' . ($outro ? '<p class="help-intro">' . $nb($outro) . '</p>' : '') . '</div></details>';
}

/**
 * Texte échappé, avec les occurrences de $q surlignées (<mark>), sans tenir compte des majuscules ni des accents
 * (même règle que la recherche de la Chronologie, Db::fold).
 */
function highlight(string $text, string $q): string
{
    $q = Batons\Db::fold(trim($q));
    if ($q === '') {
        return e($text);
    }
    $chars = mb_str_split($text);
    $folded = '';
    $src = [];                    // pour chaque caractère replié : indice du caractère d'origine
    foreach ($chars as $i => $ch) {
        foreach (mb_str_split(Batons\Db::fold($ch)) as $f) {
            $folded .= $f;
            $src[] = $i;
        }
    }
    $out = '';
    $done = 0;                    // caractères d'origine déjà écrits
    $from = 0;
    $len = mb_strlen($q);
    while ($len > 0 && ($pos = mb_strpos($folded, $q, $from)) !== false) {
        $a = $src[$pos];
        $b = $src[$pos + $len - 1] + 1;
        if ($a >= $done) {
            $out .= e(implode('', array_slice($chars, $done, $a - $done)))
                . '<mark>' . e(implode('', array_slice($chars, $a, $b - $a))) . '</mark>';
            $done = $b;
        }
        $from = $pos + $len;
    }
    return $out . e(implode('', array_slice($chars, $done)));
}

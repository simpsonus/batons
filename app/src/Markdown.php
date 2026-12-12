<?php
declare(strict_types=1);

namespace Batons;

/**
 * Carnet d'une œuvre (v0.44) : petit Markdown maison, rendu côté serveur, sans HTML permis (tout est échappé).
 * Reconnu : titres (#, ##, ###), listes (-, *, 1.), cases à cocher (- [ ] / - [x]), **gras**, *italique*,
 * `code`, [lien](https://…) et adresses web nues. Les chapitres vides ne sont pas affichés.
 */
final class Markdown
{
    private const TASK = '/^(\s*[-*+]\s+)\[([ xX])\]\s?(.*)$/u';

    /**
     * HTML du carnet. $task(int $ligne, bool $fait, string $html) rend une case à cocher (ligne = index dans le texte,
     * pour la cocher sans passer par l'édition) ; null = case inerte (aperçu).
     */
    public static function render(string $md, ?callable $task = null, int $level = 3): string
    {
        $lines = preg_split('/\R/u', $md) ?: [];
        $sections = [['title' => null, 'depth' => 0, 'html' => '']];
        $para = [];
        $list = null; // ['ol'|'ul', [items html]]
        $flushPara = static function () use (&$para, &$sections): void {
            if ($para) {
                $sections[array_key_last($sections)]['html'] .= '<p>' . implode('<br>', $para) . '</p>';
                $para = [];
            }
        };
        $flushList = static function () use (&$list, &$sections): void {
            if ($list) {
                $cls = $list[2] ? ' class="md-tasks"' : '';
                $sections[array_key_last($sections)]['html'] .= '<' . $list[0] . $cls . '>' . implode('', $list[1]) . '</' . $list[0] . '>';
                $list = null;
            }
        };
        foreach ($lines as $n => $raw) {
            $line = rtrim($raw);
            if (trim($line) === '') {
                $flushPara();
                $flushList();
                continue;
            }
            if (preg_match('/^(#{1,3})\s+(.+?)\s*#*$/u', $line, $m)) {
                $flushPara();
                $flushList();
                $sections[] = ['title' => self::inline($m[2]), 'depth' => strlen($m[1]), 'html' => ''];
                continue;
            }
            if (preg_match(self::TASK, $line, $m)) {
                $flushPara();
                if ($list && $list[0] !== 'ul') {
                    $flushList();
                }
                $list ??= ['ul', [], true];
                $list[2] = true;
                $done = $m[2] !== ' ';
                $html = self::inline($m[3]);
                $list[1][] = '<li class="md-task' . ($done ? ' done' : '') . '">'
                    . ($task ? $task($n, $done, $html) : '<span class="md-box" aria-hidden="true">' . ($done ? '✓' : '') . '</span>')
                    . '<span class="md-task-text">' . ($task ? '' : ($done ? '<span class="sr">(fait) </span>' : '')) . $html . '</span></li>';
                continue;
            }
            if (preg_match('/^\s*(?:([-*+])|(\d{1,3})[.)])\s+(.*)$/u', $line, $m)) {
                $flushPara();
                $type = $m[1] !== '' ? 'ul' : 'ol';
                if ($list && $list[0] !== $type) {
                    $flushList();
                }
                $list ??= [$type, [], false];
                $list[1][] = '<li>' . self::inline($m[3]) . '</li>';
                continue;
            }
            if ($list && preg_match('/^\s{2,}\S/u', $raw)) { // suite d'un élément de liste (ligne indentée)
                $list[1][array_key_last($list[1])] = preg_replace('#</span></li>$|</li>$#', ' ' . self::inline(trim($line)) . '$0', $list[1][array_key_last($list[1])], 1);
                continue;
            }
            $flushList();
            $para[] = self::inline(trim($line));
        }
        $flushPara();
        $flushList();

        // Chapitre vide (ni contenu ni sous-chapitre rempli) : masqué.
        $out = '';
        $count = count($sections);
        foreach ($sections as $i => $s) {
            if ($s['title'] === null) {
                $out .= $s['html'];
                continue;
            }
            $hasContent = $s['html'] !== '';
            for ($j = $i + 1; !$hasContent && $j < $count && $sections[$j]['depth'] > $s['depth']; $j++) {
                $hasContent = $sections[$j]['html'] !== '';
            }
            if (!$hasContent) {
                continue;
            }
            $h = min(6, $level + max(0, $s['depth'] - 2));
            $out .= '<section class="md-sec"><h' . $h . '>' . $s['title'] . '</h' . $h . '>' . $s['html'] . '</section>';
        }
        return $out;
    }

    /** Mise en forme d'une ligne : tout est échappé, puis gras, italique, code, liens. */
    public static function inline(string $text): string
    {
        $codes = [];
        $text = preg_replace_callback('/`([^`]+)`/u', static function ($m) use (&$codes) {
            $codes[] = '<code>' . e($m[1]) . '</code>';
            return "\x01" . (count($codes) - 1) . "\x01";
        }, $text) ?? $text;
        $links = [];
        $keep = static function (string $html) use (&$links): string {
            $links[] = $html;
            return "\x02" . (count($links) - 1) . "\x02";
        };
        $text = preg_replace_callback('/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/u',
            static fn($m) => $keep('<a href="' . e($m[2]) . '" target="_blank" rel="noopener noreferrer">' . e($m[1]) . '</a>'), $text) ?? $text;
        $text = preg_replace_callback('/\bhttps?:\/\/[^\s<>()]+[^\s<>().,;:!?»"\']/u',
            static fn($m) => $keep('<a href="' . e($m[0]) . '" target="_blank" rel="noopener noreferrer">' . e(preg_replace('#^https?://(www\.)?#', '', $m[0])) . '</a>'), $text) ?? $text;
        $text = e($text);
        $text = preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $text) ?? $text;
        $text = preg_replace('/(?<![\w*])\*(?!\s)(.+?)(?<!\s)\*(?![\w*])/u', '<em>$1</em>', $text) ?? $text;
        $text = preg_replace_callback("/\x02(\d+)\x02/", static fn($m) => $links[(int) $m[1]], $text) ?? $text;
        return preg_replace_callback("/\x01(\d+)\x01/", static fn($m) => $codes[(int) $m[1]], $text) ?? $text;
    }

    /** Nombre de cases non cochées (« 2 à faire » dans Continuer). */
    public static function todo(?string $md): int
    {
        return $md ? preg_match_all('/^\s*[-*+]\s+\[ \]/mu', $md) : 0;
    }

    /** Coche ou décoche la case de la ligne $n ; null si la ligne n'est plus une case (texte modifié entre-temps). */
    public static function toggle(string $md, int $n): ?string
    {
        $lines = preg_split('/(\R)/u', $md, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $i = $n * 2; // lignes et fins de ligne alternent
        if (!isset($lines[$i]) || !preg_match(self::TASK, $lines[$i], $m)) {
            return null;
        }
        $lines[$i] = $m[1] . '[' . ($m[2] === ' ' ? 'x' : ' ') . '] ' . $m[3];
        return implode('', $lines);
    }

    /** Chapitres proposés à la première ouverture du carnet, selon le type d'œuvre. */
    public static function template(string $kind): string
    {
        $chapters = [
            'jeu'    => ['À faire', 'Découvertes', 'Astuces', 'Codes et mots de passe'],
            'arcade' => ['Réglages de la borne', 'Parcours', 'Astuces'],
            'livre'  => ['Personnages', 'Citations'],
            'serie'  => ['Personnages', 'À retenir'],
            'film'   => ['À retenir'],
        ][$kind] ?? ['Notes'];
        return implode("\n\n", array_map(static fn($c) => '## ' . $c . "\n", $chapters)) . "\n";
    }
}

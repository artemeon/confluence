<?php

declare(strict_types=1);

namespace Artemeon\Confluence\MacroReplacer;

/**
 * Replace the "toc" macro (Table of Contents) with a nested list linking to the page's headings.
 *
 * Headings without an id get one, so the links have a target. Honors the macro's minLevel and maxLevel parameters,
 * all other parameters (style, outline, include/exclude, flat type) are ignored.
 * Must run after {@see IncludeMacroReplacer} so included headings are listed, and before {@see OtherMacroRemover}.
 */
class TocMacroReplacer implements MacroReplacerInterface
{
    private const MACRO_PATTERN = '/<ac:structured-macro\s+ac:name="toc"(?:[^>]*\/>|[^>]*>(.*?)<\/ac:structured-macro>)/is';
    private const HEADING_PATTERN = '/<h([1-6])([^>]*)>(.*?)<\/h\1>/is';

    public function replace(string $haystack): string
    {
        if (stripos($haystack, 'ac:name="toc"') === false) {
            return $haystack;
        }

        /** @var list<array{level: int, id: string, text: string}> $headings */
        $headings = [];
        $usedIds = [];
        $haystack = preg_replace_callback(
            self::HEADING_PATTERN,
            function (array $match) use (&$headings, &$usedIds): string {
                // kept encoded: the HTML repair step afterwards mangles raw non-ASCII characters
                $text = trim(strip_tags($match[3]));
                $heading = $match[0];
                if (preg_match('/\sid="([^"]*)"/i', $match[2], $existingId)) {
                    $id = $existingId[1];
                } else {
                    $id = $this->uniqueId(html_entity_decode($text, ENT_QUOTES | ENT_HTML5), $usedIds);
                    $heading = sprintf('<h%s id="%s"%s>%s</h%1$s>', $match[1], $id, $match[2], $match[3]);
                }

                $usedIds[$id] = true;
                if ($text !== '') {
                    $headings[] = ['level' => (int) $match[1], 'id' => $id, 'text' => $text];
                }

                return $heading;
            },
            $haystack
        ) ?? $haystack;

        return preg_replace_callback(
            self::MACRO_PATTERN,
            fn (array $match): string => $this->renderToc($headings, $match[1] ?? ''),
            $haystack
        ) ?? $haystack;
    }

    /**
     * @param array<string, true> $usedIds
     */
    private function uniqueId(string $text, array $usedIds): string
    {
        // ASCII only, even with a correct charset: the HTML repair step afterwards percent-encodes non-ASCII hrefs, but not ids
        $text = strtr(mb_strtolower($text), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
        $slug = trim(preg_replace('/[^a-z0-9]+/', '-', $text) ?? '', '-');
        $id = 'toc-' . ($slug === '' ? 'heading' : $slug);
        $candidate = $id;
        for ($i = 2; isset($usedIds[$candidate]); $i++) {
            $candidate = $id . '-' . $i;
        }

        return $candidate;
    }

    /**
     * @param list<array{level: int, id: string, text: string}> $headings
     */
    private function renderToc(array $headings, string $macroBody): string
    {
        $minLevel = $this->findLevelParameter($macroBody, 'minLevel') ?? 1;
        $maxLevel = $this->findLevelParameter($macroBody, 'maxLevel') ?? 6;

        $html = '';
        $openLevels = [];
        foreach ($headings as $heading) {
            if ($heading['level'] < $minLevel || $heading['level'] > $maxLevel) {
                continue;
            }

            while ($openLevels !== [] && end($openLevels) > $heading['level']) {
                $html .= '</li></ul>';
                array_pop($openLevels);
            }

            if ($openLevels !== [] && end($openLevels) === $heading['level']) {
                $html .= '</li>';
            } else {
                $html .= '<ul>';
                $openLevels[] = $heading['level'];
            }

            $html .= sprintf('<li><a href="#%s">%s</a>', $heading['id'], $heading['text']);
        }

        if ($html === '') {
            return '';
        }

        return '<nav class="toc">' . $html . str_repeat('</li></ul>', count($openLevels)) . '</nav>';
    }

    private function findLevelParameter(string $macroBody, string $name): ?int
    {
        return preg_match('/<ac:parameter\s+ac:name="' . $name . '"[^>]*>\s*(\d+)\s*<\/ac:parameter>/i', $macroBody, $match)
            ? (int) $match[1]
            : null;
    }
}

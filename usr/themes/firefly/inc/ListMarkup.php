<?php
namespace FireflyTheme;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class ListMarkup
{
    private array $loose = [];
    private string $authored;
    private string $taskMarker;

    public function __construct()
    {
        $token = bin2hex(random_bytes(6));
        $this->authored = ' data-ff-list-paragraph-'.$token;
        $this->taskMarker = 'FFLIST'.$token.'X';
    }

    public function begin(array $lines, array $meta): array
    {
        $this->loose[] = self::isLoose($lines, $meta[0]);
        // Mark only real source markers at the start of a direct Markdown list item.
        $task = '~^( {'.$meta[0].'}(?:\d+\.|[-+*]) +)\[([ xX])\](?= +|$)~D';
        return preg_replace_callback($task, fn(array $match): string =>
            $match[1].$this->taskMarker.($match[2] === ' ' ? '_' : $match[2]), $lines) ?? $lines;
    }

    /** Follow HyperDown's list indentation and ignore gaps inside a subordinate block. */
    private static function isLoose(array $lines, int $indent): bool
    {
        $item = '~^ {'.$indent.'}(?:\d+\.|[-+*])( +)~';
        $bodyIndent = $indent + 2;
        $blank = $nestedList = false;
        $fence = '';
        foreach ($lines as $line) {
            if ($fence !== '') {
                if (preg_match('~^ *'.preg_quote($fence, '~').preg_quote($fence[0], '~').'* *$~D', $line)) $fence = '';
                continue;
            }
            if (trim($line) === '') {
                $blank = true;
                continue;
            }
            if (preg_match($item, $line, $marker)) {
                if ($blank) return true;
                $bodyIndent = strlen($marker[0]);
                $line = substr($line, $bodyIndent);
                $blank = $nestedList = false;
            } else {
                $offset = strspn($line, ' ');
                if ($offset > $bodyIndent) {
                    $blank = false;
                    continue;
                }
                $line = ltrim($line, ' ');
                $subitem = (bool)preg_match('~^(?:\d+\.|[-+*]) +~', $line);
                if ($blank && !($nestedList && $subitem)) return true;
                $nestedList = $subitem;
                $blank = false;
            }
            if (preg_match('~^(\x60{3,}|\x7e{3,})(?:[^\x60\x7e]*)$~D', $line, $opening)) $fence = $opening[1];
        }
        return false;
    }

    public function preserveAuthoredParagraph(string $html): string
    {
        return $this->loose ? preg_replace('~^(\s*<p)(?=>)~i', '$1'.$this->authored, $html) : $html;
    }

    public function finish(string $html): string
    {
        $loose = array_pop($this->loose);
        $pattern = <<<'REGEX'
~
  <!--.*?(?:-->|$)(*SKIP)(*F)
| <(pre|code|script|style|textarea|template)(?=[\s/>])(?:"[^"]*"|'[^']*'|[^"'>])*+>.*?(?:</\1\s*>|$)(*SKIP)(*F)
| <(/?)([a-z][\w:-]*)(?=[\s/>])(?:"[^"]*"|'[^']*'|[^"'>])*+>
~isx
REGEX;
        if (!preg_match_all($pattern, $html, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) return $html;

        $depth = $cursor = 0;
        $hasTasks = false;
        $result = '';
        foreach ($tags as [[$tag, $offset], , [$closing], [$name]]) {
            if (strcasecmp($name, 'li') !== 0) continue;
            if ($closing === '') {
                if ($depth++ === 0) $start = $offset + strlen($tag);
                continue;
            }
            if ($depth === 0 || --$depth !== 0) continue;
            $item = self::paragraph(substr($html, $start, $offset - $start), $loose);
            $opening = substr($html, $cursor, $start - $cursor);
            $task = $this->task($item, $loose);
            if ($task !== null) {
                $hasTasks = true;
                $opening = substr($opening, 0, -1).' class="task-list-item">';
                $item = $task;
            }
            $result .= $opening.$item;
            $cursor = $offset;
        }
        $result .= substr($html, $cursor);
        return $hasTasks ? preg_replace('~^<(ol|ul)\b([^>]*)>~', '<$1$2 class="contains-task-list">', $result, 1) : $result;
    }

    private function task(string $item, bool $loose): ?string
    {
        // FigureMarkup can move the first text run into a paragraph before the captioned image.
        $pattern = '~^(<div class="ff-photo-flow"(?: data-inline)?>)?(<p>)?'.$this->taskMarker
            .'([_xX])(?:[ \t]+|<br>)[ \t]*(?=\S)~';
        if (!preg_match($pattern, $item, $match)) return null;
        [, $flow, $paragraph, $state] = $match;
        $rest = substr($item, strlen($match[0]));
        if ($flow === '' && (str_starts_with($rest, '</p>') || str_starts_with($rest, '<br>'))) return null;

        $checkbox = '<input type="checkbox"'.($state === '_' ? '' : ' checked').' disabled> ';
        if ($flow !== '' && !$loose && ($end = strpos($rest, '</p>')) !== false) {
            $text = substr($rest, 0, $end);
            $photos = substr($rest, $end + strlen('</p>'));
            // The image link may have been split across the two runs.
            if (preg_match('~^(<a\b[^>]*>)<figure\b~', $photos, $link)
                && str_ends_with($text, $link[1].'</a>')) {
                $text = substr($text, 0, -(strlen($link[1]) + strlen('</a>')));
            }
            return $checkbox.$text.'<div class="ff-photo-flow" data-inline>'.$photos;
        }
        return $flow.$paragraph.$checkbox.$rest;
    }

    private static function paragraph(string $item, bool $loose): string
    {
        if (!$loose) {
            // HyperDown emits a paragraph before a tight item's nested list or other block.
            return preg_replace('~^<p>(.*?)</p>(?=<(?:ul|ol|blockquote|div|pre|figure|table|hr)\b)~is', '$1', $item, 1) ?? $item;
        }
        // A loose list also wraps items whose only block is an inline text run.
        $block = '~</?(?:address|article|aside|blockquote|center|details|div|dl|fieldset|figure|form|h[1-6]|hr|menu|ol|p|pre|section|table|ul)\b~i';
        return trim($item) !== '' && !preg_match($block, $item) ? '<p>'.$item.'</p>' : $item;
    }

    public function clean(string $html): string
    {
        return str_replace(
            [$this->authored, $this->taskMarker.'_',$this->taskMarker.'x',$this->taskMarker.'X'],
            ['', '[ ]', '[x]', '[X]'],
            $html
        );
    }
}

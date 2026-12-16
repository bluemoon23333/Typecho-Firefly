<?php
namespace FireflyTheme;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class FootnoteMarkup
{
    private const LABEL = '(?=.{1,999}\])(?:\\\\[\[\]\\\\]|\\\\(?![\[\]\\\\])|[^\[\]\\\\\s])+';
    private const DEFINITION = '~^ {0,3}\[\^('.self::LABEL.')\]:[ \t]*(.*)$~uD';
    private const INLINE = <<<'REGEX'
~
    \\[[:punct:]]
  | (?<!\x60)(?<ticks>\x60+)(?!\x60)[^\r\n]*?(?<!\x60)\k<ticks>(?!\x60)
  | (?<!\$)(?<dollars>\$+)(?!\$)[^\r\n]*?(?<!\$)\k<dollars>(?!\$)
  | <!--.*?-->
  | </?[a-z][\w:-]*(?=[\s/>])(?:"[^"]*"|'[^']*'|[^"'>])*+>
  | \[\^(?<label>(?:\\[\[\]\\]|[^\]\r\n])+)\]
~isux
REGEX;

    private string $prefix;
    private array $definitions = [];
    private array $linkDefinitions = [];
    private array $scannedBodies = [];
    private array $markers = [];
    private array $notes = [];
    private array $usedIds = [];
    private string $headingId;

    public function __construct()
    {
        $this->prefix = 'FFNOTE'.bin2hex(random_bytes(6)).'X';
    }

    public static function needed(string $source): bool
    {
        return str_contains($source, '[^');
    }

    private static function key(string $label): string
    {
        return function_exists('mb_strtoupper')
            ? mb_strtolower(mb_strtoupper($label, 'UTF-8'), 'UTF-8')
            : strtolower($label);
    }

    public function install(
        \Utils\HyperDown $parser, bool $readingText = false, bool $insideFootnote = false, bool $onlyDefinitions = false
    ): void
    {
        $depth = $insideFootnote ? 1 : 0;
        $parser->hook('afterOptimizeBlocks', function (array $blocks, array $lines) use ($onlyDefinitions, &$depth): array {
            $blocks = $this->blocks($blocks, $lines, $depth > 0);
            if (!$onlyDefinitions) return $blocks;
            // The discovery pass only walks containers and definition nodes.
            return array_values(array_filter($blocks, static fn(array $block): bool =>
                in_array($block[0], ['list','quote','definition'], true)
            ));
        });
        $parser->hook('beforeParseQuote', function (array $lines, $meta) use ($readingText, &$depth): array {
            if (!isset($meta['footnoteDefinition'])) return $lines;
            [$key, $body] = $meta['footnoteDefinition'];
            $source = implode("\n", $body);
            // Register at the definition's position, including inside quotes and list items.
            $this->definitions[$key] ??= $source;
            if ($readingText) {
                $depth++;
                return array_map(static fn(string $line): string => '> '.$line, $body);
            }
            $this->discoverBodyDefinitions($source);
            return [];
        });
        if ($readingText) {
            $parser->hook('afterParseQuote', static function (string $html, $meta) use (&$depth): string {
                if (isset($meta['footnoteDefinition'])) $depth--;
                return $html;
            });
        }
        $parser->hook('beforeParseDefinition', function (array $lines): array {
            $this->linkDefinitions[$lines[0]] = true;
            return $lines;
        });
    }

    private function discoverBodyDefinitions(string $source): void
    {
        if (!str_contains($source, ']:') || isset($this->scannedBodies[$source])) return;
        $this->scannedBodies[$source] = true;
        $parser = new \Utils\HyperDown();
        $parser->enableHtml(true);
        if (OrderedListMarkup::needed($source)) OrderedListMarkup::install($parser);
        $this->install($parser, insideFootnote: true, onlyDefinitions: true);
        $parser->makeHtml($source);
    }

    private function blocks(array $blocks, array $lines, bool $nested): array
    {
        $result = [];
        $consumed = -1;
        foreach ($blocks as [$type, $first, $last, $meta]) {
            for ($index = max($first, $consumed + 1); $index <= $last; $index++) {
                if (!in_array($type, ['footnote','definition','normal'], true)
                    || !preg_match(self::DEFINITION, $lines[$index], $definition)) continue;
                if ($index > max($first, $consumed + 1)) {
                    $result[] = [$type, max($first, $consumed + 1), $index - 1, $meta];
                }
                $body = [$definition[2]];
                $consumed = self::definitionBody($lines, $index, $body, $nested);
                $result[] = ['quote', $index, $index, ['footnoteDefinition'=>[self::key($definition[1]), $body]]];
                $index = $consumed;
            }
            if ($last <= $consumed) continue;
            $result[] = [$type, max($first, $consumed + 1), $last, $meta];
        }
        return $result;
    }

    private static function definitionBody(array $lines, int $start, array &$body, bool $nested): int
    {
        $end = $start;
        $paragraph = self::paragraph($body[0]);
        for ($index = $start + 1; isset($lines[$index]); $index++) {
            $line = $lines[$index];
            if (trim($line) === '') {
                $paragraph = false;
                continue;
            }
            if (str_starts_with($line, '    ')) {
                $line = substr($line, 4);
            // A nested GFM definition stays open until the enclosing container closes.
            } elseif (!$nested && (!$paragraph || !self::paragraph($line))) {
                break;
            }
            while (++$end < $index) $body[] = '';
            $body[] = $line;
            $paragraph = self::paragraph($line);
        }
        return $end;
    }

    private static function paragraph(string $line): bool
    {
        return (bool)preg_match('~^ {0,3}(?![ \t]|$|>|#{1,6}(?:\s|$)|[-+*]\s|1[.)]\s|[-=_*]{3}|\x60{3}|\x7e{3}|</?[a-z]|!?\[[^\]]+\]:)~iD', $line);
    }

    public static function softBreaks(array $lines): array
    {
        $result = [];
        foreach ($lines as $line) {
            $last = array_key_last($result);
            if ($last !== null && trim($result[$last]) !== '' && trim($line) !== '') {
                $previous = $result[$last];
                $slashes = strlen($previous) - strlen(rtrim($previous, '\\'));
                if ($slashes % 2) $result[$last] = substr($previous, 0, -1).'  ';
                elseif (!str_ends_with($previous, '  ')) {
                    $result[$last] = rtrim($previous).' '.ltrim($line);
                    continue;
                }
            }
            $result[] = $line;
        }
        return $result;
    }

    public function protect(string $line, \Utils\HyperDown $parser, bool $raw = false): string
    {
        if (!self::needed($line)) return $line;
        return preg_replace_callback(self::INLINE, function (array $match) use ($parser, $raw): string {
            if (!isset($match['label'])) return $match[0];
            $reference = ff_e($match[0]);
            if ($raw || !preg_match('~^'.self::LABEL.'\]$~uD', $match['label'].']')) return $parser->makeHolder($reference);
            $mark = $this->prefix.count($this->markers).'Z';
            $this->markers[$mark] = [self::key($match['label']), $reference];
            return $parser->makeHolder($mark);
        }, $line) ?? $line;
    }

    public function readingText(string $html): string
    {
        $changes = [];
        foreach ($this->markers as $mark => [$key, $reference]) {
            $changes[$mark] = isset($this->definitions[$key]) ? '' : $reference;
        }
        return strtr($html, $changes);
    }

    public function finish(string $html, callable $render): string
    {
        preg_match_all('~\sid=(["\'])(.*?)\1~s', $html, $ids);
        $this->usedIds = array_fill_keys($ids[2], true);
        $this->headingId = $this->reserve('footnote-label');
        $html = $this->resolve($html);
        if (!$this->notes) return $html;

        // A note can reference another note. Render bodies first so each
        // definition sees all of its return links, including calls from other notes.
        $keys = array_keys($this->notes);
        $bodies = [];
        for ($index = 0; $index < count($keys); $index++) {
            $key = $keys[$index];
            $source = $this->definitions[$key];
            $definitions = array_keys($this->linkDefinitions);
            $body = $source === '' ? '' : $render($source.($definitions ? "\n\n".implode("\n", $definitions) : ''));
            $bodies[$key] = $this->resolve($body);
            if (count($keys) !== count($this->notes)) $keys = array_keys($this->notes);
        }

        $html .= '<section data-footnotes="" class="footnotes"><h2 id="'.ff_e($this->headingId)
            .'" class="sr-only" data-footnote-heading>Footnotes</h2><ol>';
        foreach ($this->notes as $key => [$number, $id, $references]) {
            $links = [];
            foreach ($references as $index => $ref) {
                $count = $index + 1;
                $label = 'Back to reference '.$number.($count > 1 ? '-'.$count : '');
                $links[] = '<a href="#'.ff_e($ref).'" data-footnote-backref="" aria-label="'.$label
                    .'" class="data-footnote-backref footnote-backref">↩'.($count > 1 ? '<sup>'.$count.'</sup>' : '').'</a>';
            }
            $body = $bodies[$key];
            $back = implode(' ', $links);
            $html .= '<li id="'.ff_e($id).'">'.$this->legacy('fn-'.$number)
                .(str_ends_with($body, '</p>') ? substr($body, 0, -4).' '.$back.'</p>' : $body.$back).'</li>';
        }
        return $html.'</ol></section>';
    }

    private function resolve(string $html): string
    {
        if (!str_contains($html, $this->prefix)) return $html;
        $pattern = '~'.$this->prefix.'[0-9]+Z|<!--.*?-->|</?[a-z][\w:-]*(?=[\s/>])(?:"[^"]*"|\'[^\']*\'|[^"\'>])*+>~is';
        return preg_replace_callback($pattern, function (array $match): string {
            $token = $match[0];
            if (str_starts_with($token, '<')) {
                return preg_replace_callback('~'.$this->prefix.'[0-9]+Z~', function (array $marker): string {
                    return $this->markers[$marker[0]][1];
                }, $token) ?? $token;
            }
            [$key, $reference] = $this->markers[$token];
            if (!isset($this->definitions[$key])) return $reference;
            $safe = LiteralUrlMarkup::normalizeUri((string)$key);
            $this->notes[$key] ??= [count($this->notes) + 1, $this->reserve('user-content-fn-'.$safe), []];
            [$number, $id, $references] = $this->notes[$key];
            $count = count($references) + 1;
            $ref = $this->reserve('user-content-fnref-'.$safe.($count > 1 ? '-'.$count : ''));
            $this->notes[$key][2][] = $ref;
            return '<sup>'.($count === 1 ? $this->legacy('fnref-'.$number) : '')
                .'<a href="#'.ff_e($id).'" id="'.ff_e($ref).'" data-footnote-ref="" class="footnote-ref" aria-describedby="'
                .ff_e($this->headingId).'">'.$number.'</a></sup>';
        }, $html) ?? $html;
    }

    private function reserve(string $preferred): string
    {
        $id = $preferred;
        for ($suffix = 2; isset($this->usedIds[$id]); $suffix++) $id = $preferred.'-'.$suffix;
        $this->usedIds[$id] = true;
        return $id;
    }

    private function legacy(string $id): string
    {
        if (isset($this->usedIds[$id])) return '';
        $this->usedIds[$id] = true;
        return '<span id="'.$id.'" data-footnote-legacy aria-hidden="true"></span>';
    }
}

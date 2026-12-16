<?php
namespace FireflyTheme;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class StrikethroughMarkup
{
    private const ATTRIBUTES = '(?:[^>"\']|"[^"]*"|\'[^\']*\')*';
    private const VOID = ['area','base','br','col','embed','hr','img','input','link','meta','param','source','track','wbr'];
    private const INLINE = <<<'REGEX'
~
    (?<escape>\\.)
  | (?<!\x60)(?<ticks>\x60+)(?!\x60)[^\r\n]*?(?<!\x60)\k<ticks>(?!\x60)
  | (?<!\$)(?<dollars>\$+)(?!\$)[^\r\n]*?(?<!\$)\k<dollars>(?!\$)
  | <!--.*?-->
  | </?[a-z][\w:-]*(?=[\s/>])(?:"[^"]*"|'[^']*'|[^"'>])*+>
  | <(?:[a-z][a-z0-9+.-]+:)?[^\s<>]*[@:/][^\s<>]*>
  | !\[(?<alt>(?:\\.|[^\]\\])*)\](?=[(\[])
  | \]\K(?:\((?:\\.|"[^"]*"|'[^']*'|\([^()]*\)|[^\\()"'])*\)|\[(?:\\.|[^\]\\])*\])
  | (?<url>https?://|www\.)
  | (?<run>\x7e+)
  | (?<emphasis>\*+|_+)
  | (?<bracket>[\[\]])
~isux
REGEX;

    private string $prefix;
    private string $hard;
    private array $markers = [];
    private array $literals = [];

    public function __construct(private bool $softBreaks = true)
    {
        $this->prefix = 'FFDEL'.bin2hex(random_bytes(6));
        $this->hard = $this->prefix."H\f";
    }

    public function protect(string $line): string
    {
        if (!str_contains($line, '~')) return $line;
        preg_match_all(self::INLINE, $line, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);
        $edits = [];
        $delimiters = [];
        $urlEnd = 0;
        foreach ($matches as $match) {
            [$text, $position] = $match[0];
            if ($position < $urlEnd) continue;
            if ($match['url'][0] !== null) {
                $urlEnd = $position + strlen(LiteralUrlMarkup::match($line, $position, $text));
                continue;
            }
            if ($match['run'][0] !== null || $match['emphasis'][0] !== null) {
                $length = strlen($text);
                $before = self::character($line, $position, true);
                $after = self::character($line, $position + $length, false);
                $opens = $after === 'text' || ($after === 'punctuation' && $before !== 'text');
                $closes = $before === 'text' || ($before === 'punctuation' && $after !== 'text');
                if ($text[0] === '_') {
                    [$opens, $closes] = [
                        $opens && (!$closes || $before === 'punctuation'),
                        $closes && (!$opens || $after === 'punctuation')
                    ];
                }
                if ($match['run'][0] !== null) {
                    $opens = $length <= 2 && $opens;
                    $closes = $length <= 2 && $closes;
                    $edits[$position] = [$length, $this->marker($text, $opens, $closes)];
                }
                if ($length <= 3) $delimiters[$position] = [$text, $opens, $closes];
            } elseif ($match['escape'][0] === '\\~') {
                $edits[$position] = [2, $this->marker('~', false, false)];
            } elseif ($match['alt'][0] !== null && str_contains($match['alt'][0], '~')) {
                $value = '!['.$this->render($this->protect($match['alt'][0]), true).']';
                $edits[$position] = [strlen($text), $value];
            } elseif ($match['bracket'][0] !== null || str_starts_with($text, '(')) {
                $delimiters[$position] = null;
            }
        }
        foreach (self::crossingEmphasis($delimiters) as $position => $text) {
            $edits[$position] = [strlen($text), $this->marker($text, false, false)];
        }
        ksort($edits, SORT_NUMERIC);
        $output = '';
        $offset = 0;
        foreach ($edits as $position => [$length, $value]) {
            $output .= substr($line, $offset, $position - $offset).$value;
            $offset = $position + $length;
        }
        return $output.substr($line, $offset);
    }

    /** An emphasis delimiter inside an earlier matched deletion cannot close outside it. */
    private static function crossingEmphasis(array $delimiters): array
    {
        $openers = [];
        $interrupted = [];
        $literal = [];
        foreach ($delimiters as $position => $delimiter) {
            if ($delimiter === null) {
                $openers = $interrupted = [];
                continue;
            }
            [$text, $opens, $closes] = $delimiter;
            if ($closes && !empty($openers[$text])) {
                $start = array_pop($openers[$text]);
                foreach ($openers as $marker => &$positions) {
                    while ($positions && end($positions) > $start) {
                        $inner = array_pop($positions);
                        if ($text[0] === '~' && $marker[0] !== '~') $interrupted[$marker][] = $inner;
                    }
                }
                unset($positions);
            } elseif ($closes && !empty($interrupted[$text])) {
                $literal[array_pop($interrupted[$text])] = $text;
            } elseif ($opens) {
                $openers[$text][] = $position;
            }
        }
        return $literal;
    }

    private function marker(string $text, bool $opens, bool $closes): string
    {
        $key = $this->prefix.count($this->markers)."\f";
        $this->markers[$key] = [strlen($text), $opens, $closes];
        $this->literals[$key] = $text;
        return "\f".$key;
    }

    private static function character(string $text, int $offset, bool $previous): string
    {
        if ($previous) {
            if ($offset === 0) return 'space';
            do {
                $offset--;
            } while ($offset > 0 && (ord($text[$offset]) & 0xc0) === 0x80);
        }
        if ($offset === strlen($text) || preg_match('~\G[\s\x{FEFF}]~u', $text, $character, 0, $offset)) return 'space';
        return preg_match('~\G[\p{P}\p{S}]~u', $text, $character, 0, $offset) ? 'punctuation' : 'text';
    }

    public function markHardBreaks(array $lines): array
    {
        foreach ($lines as $index => &$line) {
            if (!isset($lines[$index + 1]) || trim($lines[$index + 1]) === '') continue;
            $slashes = strlen($line) - strlen(rtrim($line, '\\'));
            if ($slashes % 2 === 1) $line = substr($line, 0, -1)."\f".$this->hard;
        }
        return $lines;
    }

    /**
     * HyperDown first renders links and emphasis. Match equal-length runs within each
     * resulting inline scope so a delimiter cannot pair across a link or paragraph.
     */
    public function render(string $html, bool $plain = false): string
    {
        if (!str_contains($html, $this->prefix)) return $html;
        // HyperDown can consume the leading separator when it joins blank lines.
        $marker = '\x0c?'.preg_quote($this->prefix, '~').'[0-9]+\x0c';
        $tags = '<!--.*?-->|<(/?)([a-z][\w:-]*)(?=[\s/>])'.self::ATTRIBUTES.'>';
        preg_match_all('~'.$marker.'|'.$tags.'~is', $html, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $parents = [['', [], []]];
        $edits = [];
        foreach ($matches as $match) {
            [$token, $position] = $match[0];
            $key = ltrim($token, "\f");
            if (isset($this->markers[$key])) {
                [$length, $opens, $closes] = $this->markers[$key];
                $level = array_key_last($parents);
                if ($closes && $parents[$level][$length]) {
                    [$start, $opening] = array_pop($parents[$level][$length]);
                    $other = 3 - $length;
                    while ($parents[$level][$other] && end($parents[$level][$other])[0] > $start) {
                        array_pop($parents[$level][$other]);
                    }
                    $edits[$start] = [$opening, $plain ? '' : '<del>'];
                    $edits[$position] = [$token, $plain ? '' : '</del>'];
                } elseif ($opens) {
                    $parents[$level][$length][] = [$position, $token];
                }
            } elseif (isset($match[2])) {
                $name = strtolower($match[2][0]);
                if ($match[1][0] === '/') {
                    if (end($parents)[0] === $name) array_pop($parents);
                } elseif (!in_array($name, self::VOID, true) && !str_ends_with($token, '/>')) {
                    $parents[] = [$name, [], []];
                } elseif ($name === 'br' && !$plain && $this->softBreaks) {
                    $edits[$position] = [$token, $token];
                }
            }
        }

        ksort($edits, SORT_NUMERIC);
        $output = '';
        $offset = 0;
        $depth = 0;
        foreach ($edits as $position => [$token, $replacement]) {
            $output .= substr($html, $offset, $position - $offset);
            if ($replacement === '<del>') $depth++;
            elseif ($replacement === '</del>') $depth--;
            elseif ($depth > 0 && $token === $replacement) {
                if (str_ends_with($output, $this->hard)) {
                    $output = rtrim(substr($output, 0, -strlen($this->hard)), "\f");
                } elseif (str_ends_with($output, '  ')) {
                    $output = rtrim($output, ' ');
                } else {
                    $replacement = ' ';
                }
            }
            $output .= $replacement;
            $offset = $position + strlen($token);
        }
        $literals = $this->literals + [$this->hard => '\\'];
        foreach ($literals as $key => $value) $literals["\f".$key] = $value;
        return strtr($output.substr($html, $offset), $literals);
    }
}

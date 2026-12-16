<?php
namespace FireflyTheme;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class LiteralUrlMarkup
{
    private const PREFIX = '~https?://|www\.~i';
    private const INLINE = <<<'REGEX'
~
    \\[[:punct:]]
  | (?<!\x60)(?<ticks>\x60+)(?!\x60)[^\r\n]*?(?<!\x60)\k<ticks>(?!\x60)
  | (?<!\$)(?<dollars>\$+)(?!\$)[^\r\n]*?(?<!\$)\k<dollars>(?!\$)
  | <!--.*?-->
  | </?(?<tag>[a-z][\w:-]*)(?=[\s/>])(?:"[^"]*"|'[^']*'|[^"'>])*+>
  | <[a-z][a-z\d+.-]+:[^\s<>]+>
  | !?\[(?&label)\](?:\((?&destination)\)|\[(?&label)\])
  | (?<prefix>https?://|www\.)
  (?(DEFINE)
      (?<label>(?:\\.|[^\[\]\\]++|\[(?&label)\])*)
      (?<destination>(?:\\.|"[^"]*"|'[^']*'|[^\\()"']++|\((?&destination)\))*)
  )
~isux
REGEX;
    private const LITERAL_TAGS = ['a','code','pre','script','style','textarea'];
    private const TRAIL = '~(?:[!"\x27),.:;?*_\x7e\]]|&[a-zA-Z]+;)+\z~D';

    public static function needed(string $source): bool
    {
        return (bool)preg_match(self::PREFIX, $source);
    }

    public static function install(\Utils\HyperDown $parser, ?\Closure $inRawBlock = null): void
    {
        $depth = 0;
        $parser->hook('beforeParseInline', static function (string $line) use (&$depth, $parser, $inRawBlock): string {
            $nested = $depth++ > 0;
            if (($inRawBlock && $inRawBlock()) || !self::needed($line)) return $line;
            return self::replace($line, $parser, !$nested);
        });
        $parser->hook('afterParseInlineBeforeRelease', static function (string $html) use (&$depth): string {
            $depth--;
            return $html;
        });
    }

    private static function replace(string $line, \Utils\HyperDown $parser, bool $allowLink): string
    {
        preg_match_all(self::INLINE, $line, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);
        $literal = 0;
        $offset = 0;
        $html = '';
        foreach ($matches as $match) {
            [$text, $position] = $match[0];
            if ($position < $offset) continue;
            $tag = strtolower($match['tag'][0] ?? '');
            if (in_array($tag, self::LITERAL_TAGS, true)) {
                if (str_starts_with($text, '</')) $literal = max(0, $literal - 1);
                elseif (!str_ends_with($text, '/>')) $literal++;
            }
            if ($match['prefix'][0] === null) continue;

            $url = self::match($line, $position, $text);
            if ($url === '' && strlen($text) === 4) continue;
            // A rejected scheme can still match HyperDown's more permissive URL rule.
            $label = ff_e($url === '' ? $text : $url);
            $replacement = $label;
            if ($url !== '' && $allowLink && $literal === 0) {
                $href = strlen($text) === 4 ? 'http://'.$url : $url;
                $replacement = '<a href="'.ff_e(self::normalizeUri($href)).'">'.$label.'</a>';
            }
            $html .= substr($line, $offset, $position - $offset).$parser->makeHolder($replacement);
            $offset = $position + strlen($url === '' ? $text : $url);
        }
        return $html.substr($line, $offset);
    }

    /** Return the exact source span, leaving prose punctuation for the inline parser. */
    public static function match(string $line, int $offset, string $prefix): string
    {
        $www = strlen($prefix) === 4;
        $previous = $offset === 0 ? '' : $line[$offset - 1];
        if ($www) {
            if ($previous !== '' && !str_contains(" \t\r\n\v\f(*_[]~", $previous)
                && !preg_match('~\s\z~u', substr($line, 0, $offset))) return '';
        } elseif ($previous !== '' && preg_match('~[A-Za-z]~D', $previous)) {
            return '';
        }

        $hostOffset = $offset + strlen($prefix);
        if (!preg_match('~\G[\p{L}\p{M}\p{N}][\p{L}\p{M}\p{N}._-]*~u', $line, $host, 0, $hostOffset)) return '';
        $labels = explode('.', rtrim($host[0], '._'));
        if (str_contains(implode('.', array_slice($labels, -2)), '_')) return '';
        if (!preg_match('~\G[^\s\p{Cc}\x{FEFF}<\x60]+~u', $line, $match, 0, $offset)) return '';
        $url = $match[0];
        if (preg_match('~\](?=[(\[])~', $url, $boundary, PREG_OFFSET_CAPTURE)) {
            $url = substr($url, 0, $boundary[0][1]);
        }
        if (preg_match(self::TRAIL, $url, $trail, PREG_OFFSET_CAPTURE)) {
            [$suffix, $position] = $trail[0];
            $url = substr($url, 0, $position);
            $balance = substr_count($url, '(') - substr_count($url, ')');
            $end = 0;
            while ($balance-- > 0 && ($close = strpos($suffix, ')', $end)) !== false) $end = $close + 1;
            $url .= substr($suffix, 0, $end);
        }
        return strlen($url) > strlen($prefix) ? $url : '';
    }

    public static function normalizeUri(string $url): string
    {
        // Preserve existing URI escapes and encode Unicode path characters as UTF-8 bytes.
        return preg_replace_callback('~%(?![a-zA-Z0-9]{2})|[^!#$&-;=?-Z_a-z\x7e%]+~',
            static fn(array $match): string => rawurlencode($match[0]), $url);
    }
}

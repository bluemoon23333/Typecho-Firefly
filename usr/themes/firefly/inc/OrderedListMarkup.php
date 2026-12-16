<?php
namespace FireflyTheme;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class OrderedListMarkup
{
    public static function needed(string $source): bool
    {
        return (bool)preg_match('~^(?:[ \t]*>[ \t]?)*[ \t]*[0-9]{1,9}\)(?=[ \t\r]|$)~m', $source);
    }

    public static function install(\Utils\HyperDown $parser): void
    {
        $parser->hook('afterOptimizeBlocks', self::blocks(...));
        $parser->hook('beforeParseList', self::lines(...));
    }

    private static function blocks(array $blocks, array $lines): array
    {
        // Ask HyperDown to find the block boundaries with canonical markers.
        // The real parser keeps the source lines, including non-list text and code.
        $canonical = $lines;
        foreach ($blocks as [$type, $start, $end, $meta]) {
            if ($type !== 'normal' && $type !== 'list') continue;
            $indent = $type === 'list' ? $meta[0] : null;
            $paragraph = false;
            for ($index = $start; $index <= $end; $index++) {
                $line = $lines[$index];
                if ($type === 'normal' && trim($line) === '') {
                    $indent = null;
                    $paragraph = false;
                    continue;
                }
                $spacing = $indent === null ? ' {0,3}' : ' {'.$indent.'}';
                if (preg_match('~^('.$spacing.')([0-9]{1,9})\)(?= |$)(.*)$~D', $line, $marker)) {
                    [, $space, $number, $body] = $marker;
                    // Only a nonempty list starting at 1 can interrupt a paragraph.
                    if (!$paragraph || ((int)$number === 1 && trim($body) !== '')) {
                        $canonical[$index] = $space.$number.'.'.($body === '' ? ' ' : $body);
                        $indent = strlen($space);
                        $paragraph = false;
                        continue;
                    }
                }
                if ($type === 'normal' && $indent === null) $paragraph = true;
            }
        }
        if ($canonical === $lines) return $blocks;

        $lexer = new \Utils\HyperDown();
        $lexer->enableHtml(true);
        $parsed = [];
        $lexer->hook('afterOptimizeBlocks', static function (array $native) use (&$parsed): array {
            $parsed = $native;
            return [];
        });
        $lexer->makeHtml(implode("\n", $canonical));

        $result = [];
        foreach ($parsed as $block) {
            if ($block[0] === 'list') array_push($result, ...self::splitDelimiters($block, $lines, $canonical));
            else $result[] = $block;
        }
        return $result;
    }

    private static function splitDelimiters(array $block, array $source, array $canonical): array
    {
        [, $start, $end, [$indent, $type, $width]] = $block;
        $pattern = '~^ {'.$indent.'}(?:[0-9]+([.)])|([-+*]))( +|$)~D';
        $delimiter = null;
        $result = [];
        $hasParentheses = false;
        for ($index = $start; $index <= $end; $index++) {
            if (!preg_match($pattern, $source[$index], $marker)) continue;
            $next = $marker[1] ?: $marker[2];
            if ($next === ')') {
                if ($source[$index] === $canonical[$index]) continue;
                $hasParentheses = true;
            }
            if ($delimiter !== null && $next !== $delimiter) {
                $result[] = ['list', $start, $index - 1, [$indent, $type, $width]];
                $start = $index;
                $type = $marker[1] !== '' ? 'ol' : 'ul';
                $width = strlen($marker[0]) - $indent + (str_ends_with($marker[0], ' ') ? 0 : 1);
            }
            $delimiter = $next;
        }
        $result[] = ['list', $start, $end, [$indent, $type, $width]];
        return $hasParentheses ? $result : [$block];
    }

    /** In prose, a non-interrupting marker keeps its literal text and a soft break. */
    public static function foldSoftContinuations(array $lines): array
    {
        $result = [];
        foreach ($lines as $line) {
            $last = array_key_last($result);
            if ($last !== null && trim($result[$last]) !== ''
                && preg_match('~^ {0,3}[0-9]{1,9}\)(?: |$)~D', $line)) {
                $before = $result[$last];
                $slashes = strlen($before) - strlen(rtrim($before, '\\'));
                if ($slashes % 2 === 1) {
                    $result[$last] = substr($before, 0, -1);
                } elseif (str_ends_with($before, '  ')) {
                    $result[$last] = rtrim($before, ' ');
                } else {
                    $result[$last] = rtrim($before, ' ').' '.ltrim($line, ' ');
                    continue;
                }
            }
            $result[] = $line;
        }
        return $result;
    }

    private static function lines(array $lines, array $meta): array
    {
        $marker = '~^( {'.$meta[0].'}[0-9]{1,9})\)(?= |$)(.*)$~D';
        return preg_replace_callback($marker, static fn(array $match): string =>
            $match[1].'.'.($match[2] === '' ? ' ' : $match[2]), $lines) ?? $lines;
    }
}

<?php
namespace FireflyTheme;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

require_once __DIR__.'/OrderedListMarkup.php';
require_once __DIR__.'/LiteralUrlMarkup.php';
require_once __DIR__.'/StrikethroughMarkup.php';
require_once __DIR__.'/FootnoteMarkup.php';
require_once __DIR__.'/InlineCodeMarkup.php';

final class ReadingStats
{
    private const EAST_ASIAN = '\x{3040}-\x{309F}\x{4E00}-\x{9FFF}\x{AC00}-\x{D7A3}';
    private const SPACES = ' \t\r\n';
    private const PUNCTUATION = '\x{21}-\x{2F}\x{3A}-\x{40}\x{5B}-\x{60}\x{7B}-\x{7E}\x{3000}-\x{303F}\x{FF00}-\x{FFEF}';
    private const HARD_BREAK = "\x1D";
    private const DIRECTIVE_CLOSER = '~^ {0,3}(:{3,})[ \t]*$~D';
    // CommonMark type 6 closing tags can start a block even next to a paragraph.
    private const HTML_BLOCK_CLOSER = '~^ {0,3}</(?:address|article|aside|base|basefont|blockquote|body|caption|center|col|colgroup|dd|details|dialog|dir|div|dl|dt|fieldset|figcaption|figure|footer|form|frame|frameset|h[1-6]|head|header|hr|html|iframe|legend|li|link|main|menu|menuitem|nav|noframes|ol|optgroup|option|p|param|search|section|summary|table|tbody|td|tfoot|th|thead|title|tr|track|ul)(?=[ \t]|/?>|$)~iD';
    private const DIRECTIVE_SYNTAX = <<<'REGEX'
(?(DEFINE)
    (?<directiveName> [\p{L}\p{N}]+ (?: [-_]+ [\p{L}\p{N}]+ )* )
    (?<directiveLabel> \[ (?: \\. | [^\[\]\\\r\n]++ | (?&directiveLabel) )* \] )
    (?<directiveAttributes> \{
        (?:
            [ \t]++
          | [.#] [^\s{}.#="'`<>]++
          | [\w-][\w:.-]*+ (?: [ \t]* = [ \t]* (?: "[^"\r\n]*" | '[^'\r\n]*' | [^\s{}="'`<>]++ ) )?
        )*
    \} )
)
REGEX;

    public static function forEntry($entry): array
    {
        if ($entry->hidden) return [0,1];
        if (!$entry->isMarkdown || self::hasMarkdownFilters()) {
            return self::measure(self::htmlText((string)$entry->content));
        }
        // The banner and article heading can both use the same Markdown during a request.
        static $stats = [];
        return $stats[(int)$entry->cid] ??= self::measure(self::markdownText((string)$entry->text));
    }

    public static function hasMarkdownFilters(bool $includeExcerpt = false): bool
    {
        $handles = \Typecho\Plugin::export()['handles'];
        $filters = ['content','markdown','contentEx'];
        if ($includeExcerpt) array_push($filters, 'excerpt','excerptEx');
        foreach (['Widget_Abstract_Contents', 'Widget_Base_Contents'] as $handle) {
            foreach ($filters as $filter) {
                foreach ($handles[$handle.':'.$filter] ?? [] as $callback) {
                    // Our URL-only contentEx hook is also applied after Firefly's Markdown renderer.
                    if ($callback!==[\TypechoPlugin\FireflyCore\Module\MediaMarkup::class,'aliases']) return true;
                }
            }
        }
        return false;
    }

    public static function firstParagraph(string $source): string
    {
        return self::markdownText($source, true);
    }

    private static function measure(string $text): array
    {
        // reading-time 1.5 walks UTF-16 code units. Its single-character ranges are in the BMP.
        // An East Asian character consumes following punctuation and spaces. Other runs end at a space or that class.
        $eastAsian = self::EAST_ASIAN;
        $spaces = self::SPACES;
        $punctuation = self::PUNCTUATION;
        $words = (int) preg_match_all("~[$eastAsian][$spaces$punctuation]*|[^$eastAsian$spaces]+~u", $text);
        return [$words,max(1,(int)round($words/200))];
    }

    private static function markdownText(string $source, bool $excerpt = false): string
    {
        // Flatten Typecho's Markdown blocks without introducing separators between sibling nodes.
        $parser = new \Utils\HyperDown();
        $parser->enableHtml(true);
        if (InlineCodeMarkup::hasWrappedSpan($source)) {
            $parser->hook('beforeParseNormal',InlineCodeMarkup::joinLines(...));
        }
        if (OrderedListMarkup::needed($source)) OrderedListMarkup::install($parser);
        $notes = FootnoteMarkup::needed($source) ? new FootnoteMarkup() : null;
        if ($notes) $notes->install($parser, readingText: true);
        if (str_contains($source, '~')) {
            $strike = new StrikethroughMarkup(false);
            $parser->hook('beforeParseInline', $strike->protect(...));
            $parser->hook('makeHtml', $strike->render(...));
        }
        $parser->hook('beforeParseNormal', static function (array $lines, $block): array {
            if ($block === 'readingFootnote') {
                $lines[0] = preg_replace('~^\s*\[\^[^\]]+\]:[ \t]*~', '', $lines[0]);
            } elseif (is_array($block) && isset($block['readingText'])) {
                return [$block['readingText']];
            }
            foreach ($lines as $index=>&$line) {
                if (isset($lines[$index+1]) && trim($lines[$index+1]) !== '') {
                    $line = preg_replace('~(?: {2,}|(?<!\\\\)\\\\)$~D', self::HARD_BREAK, $line);
                }
                $line = rtrim($line," \t");
            }
            return $lines;
        });
        if ($excerpt) {
            $findParagraph = true;
            $parser->hook('afterOptimizeBlocks', static function (array $blocks, array $lines) use (&$findParagraph, $notes): array {
                $planned = self::markdownBlocks($blocks, $lines, $findParagraph);
                if (!$findParagraph) return $planned;
                $findParagraph = false;
                return self::excerptBlocks($planned, $lines, $notes !== null);
            });
            $parser->hook('afterParseNormal', static fn(string $html, $meta): string =>
                $meta === 'firstExcerptParagraph' ? '<p data-ff-excerpt>'.$html.'</p>' : $html);
        } else {
            $parser->hook('afterOptimizeBlocks', self::markdownBlocks(...));
        }
        $parser->hook('beforeParseQuote', static function (array $lines, $block): array {
            // Register references revealed by a repaired block before rendering the surrounding Markdown.
            $replacement = $block['readingDefinitions'] ?? null;
            return $replacement === null ? $lines : array_map(static fn(string $line): string => '> '.$line, $replacement);
        });
        $parser->hook('beforeParseList', static fn(array $lines): array => preg_replace(
            '~^(\s*(?:[-+*]|[0-9]+\.)\s+)\[[xX ]\][ \t]+~', '$1', $lines
        ));
        $parser->hook('beforeParseAhtml', static fn(array $lines): array => [ff_e(implode("\n", $lines))]);
        $parser->hook('beforeParseMath', static function (array $lines): array {
            $body = array_slice($lines,1);
            if ($body && trim(end($body)) === '$$') array_pop($body);
            return $body;
        });
        $parser->hook('beforeParsePre', static function (array $lines): array {
            while ($lines && trim(end($lines)) === '') array_pop($lines);
            return $lines;
        });
        $code = '';
        $parser->hook('beforeParseCode', static function (array $lines, array $fence) use (&$code): array {
            if (strlen($fence[0])>=4) {
                $code = implode("\n",array_map(static fn(string $line): string => substr($line,4),$lines));
                return $lines;
            }
            preg_match('/^\s*(`{3,}|~{3,})/', $lines[0], $opening);
            $fenced = $opening[1] ?? '';
            $body = array_slice($lines,1);
            if ($body && $fenced !== '' && preg_match('/^\s*'.preg_quote($fenced,'/').preg_quote($fenced[0],'/').'*\s*$/D',end($body))) {
                array_pop($body);
            }
            $indent = strlen($fence[0]);
            $body = array_map(static fn(string $line): string => preg_replace('/^ {0,'.$indent.'}/', '', $line), $body);
            $code = implode("\n", $body);
            if (self::fenceOptions($fence[1]) === 'npm2yarn') {
                require_once __DIR__.'/PackageCommands.php';
                $managers = ['npm','pnpm','yarn','bun'];
                $variants = PackageCommands::variants($code) ?: array_fill_keys($managers,$code);
                $code = self::codeGroup($managers).implode('', $variants).':::';
            }
            return $lines;
        });
        $parser->hook('afterParseCode', static function () use (&$code): string { return ff_e($code); });
        $parser->hook('beforeParseInline', static fn(string $line): string => self::inlineText($line,$parser));
        if (LiteralUrlMarkup::needed($source)) LiteralUrlMarkup::install($parser);
        if ($notes) {
            $parser->hook('beforeParseInline', static fn(string $line): string => $notes->protect($line, $parser));
        }

        $html = $parser->makeHtml(str_replace(["\r\n","\r"], "\n", $source));
        if ($notes) $html = $notes->readingText($html);
        $html = preg_replace('~<div class="footnotes"><hr><ol>.*</ol></div>$|<sup id="fnref-\d+">.*?</sup>~sD', '', $html);
        if ($excerpt) {
            preg_match('~<p data-ff-excerpt>(.*?)</p>~s', $html, $match);
            $html = $match[1] ?? '';
        }
        return self::htmlText(str_replace(self::HARD_BREAK.'<br>', '', $html));
    }

    private static function excerptBlocks(array $blocks, array $lines, bool $hasNotes): array
    {
        foreach ($blocks as $index=>[$type,$first,$last,$meta]) {
            if ($type !== 'normal' || $meta !== null) continue;
            while ($first <= $last && trim($lines[$first]) === '') $first++;
            if ($first > $last) continue;
            $end = $first;
            while ($end < $last && trim($lines[$end+1]) !== '') $end++;
            $paragraph = ['normal',$first,$end,'firstExcerptParagraph'];
            if ($hasNotes) {
                // Notes may be defined after the excerpt or inside other blocks.
                $blocks[$index] = $paragraph;
                return $blocks;
            }
            $definitions = array_filter($blocks, static fn(array $block): bool => isset($block[3]['readingDefinitions']));
            return [...array_values($definitions), $paragraph];
        }
        return [];
    }

    private static function inlineText(string $line, \Utils\HyperDown $parser): string
    {
        // Recognize literals before directives, so code, image destinations and HTML retain their original text.
        $inline = <<<'REGEX'
  \\. (*SKIP)(*F)
| (?<tick>`+)(?!`)(?<code>.+?)\k<tick>(?!`)
| (?<dollar>\$+)(?!\$)(?<math>.+?)\k<dollar>(?!\$)
| !\[(?<alt>(?:\\.|[^\]\\])*)\]\((?:\\.|"[^"]*"|'[^']*'|\([^()]*\)|[^\\()"'])*\)
| (?<html><!--.*?-->|</?[a-z][a-z0-9-]*(?=[\s/>])(?:"[^"]*"|'[^']*'|[^"'>])*>|<![A-Z][^>]*>)
| (?<!:) : (?&directiveName) (?<inlineLabel>(?&directiveLabel)) (?&directiveAttributes)?
REGEX;
        $pattern = '~(?:'.$inline.')'.self::DIRECTIVE_SYNTAX.'~ixu';
        return preg_replace_callback($pattern, static function (array $match) use ($parser): string {
            if (!empty($match['html'])) return $parser->makeHolder(ff_e($match['html']));
            if (!empty($match['inlineLabel'])) {
                // Parse the label as a unit, so emphasis markers cannot pair across the directive boundary.
                $text = self::markdownText('x '.substr($match['inlineLabel'],1,-1).' x');
                return $parser->makeHolder('<span>'.ff_e(substr($text,2,-2)).'</span>');
            }
            if (str_starts_with($match[0],'![')) {
                $alt = preg_replace('/\\\\([[:punct:]])/', '$1', $match['alt']);
                return $parser->makeHolder('<img alt="'.ff_e(html_entity_decode($alt,ENT_QUOTES | ENT_HTML5,'UTF-8')).'">');
            }
            $value = $match['math'] ?? $match['code'];
            if (str_starts_with($value,' ') && str_ends_with($value,' ') && trim($value,' ') !== '') {
                $value = substr($value,1,-1);
            }
            return $parser->makeHolder(ff_e($value));
        }, $line) ?? $line;
    }

    private static function markdownBlocks(array $blocks, array $lines, bool $excerpt = false): array
    {
        [$result,$remaining,$containers] = self::blockPlan($blocks,$lines,[],true,$excerpt);
        $repaired = $remaining !== null;
        while ($remaining !== null && $remaining<count($lines)) {
            $available = count($lines)-$remaining;
            $length = min(64,$available);
            do {
                $plan = self::blockPlan(self::continuationBlocks($lines,$remaining,$length),$lines,$containers,$length===$available,$excerpt);
                if ($plan === null) $length = min($length*2,$available);
            } while ($plan === null);
            [$prefix,$remaining,$containers] = $plan;
            array_push($result,...$prefix);
        }
        if ($repaired) {
            $definitions = [];
            foreach ($result as [$type,$first]) {
                if ($type === 'definition') $definitions[] = $lines[$first];
            }
            if ($definitions) array_unshift($result,['quote',0,0,['readingDefinitions'=>$definitions]]);
        }
        if (count($result)===1 && isset($result[0][3]['readingText'])) {
            // Preserve the label override when HyperDown would convert a single nested prose block to inline mode.
            $end = count($lines);
            $result[] = ['normal',$end,$end,null];
        }
        return $result;
    }

    private static function blockPlan(array $blocks, array $lines, array $containers, bool $complete, bool $excerpt): ?array
    {
        $result = [];
        $rawEnd = -1;
        // Leave the last blocks uncommitted while later lines may extend a block or combine adjacent blocks.
        $limit = count($blocks)-($complete ? 0 : 2);
        for ($index=0;$index<$limit;$index++) {
            $block = $blocks[$index];
            [$type,$first,$last,$meta] = $block;
            if ($first<=$rawEnd) continue;
            if ($containers && (in_array($type,['math','ahtml'],true) || ($type === 'code' && strlen($meta[0])<4))) {
                $split = self::directiveBlockEnd($lines,$first+1,$last,$containers);
                if ($split !== null) {
                    [$line,$container] = $split;
                    $result[] = [$type,$first,$line-1,$meta];
                    return [$result,$line+1,array_slice($containers,0,$container)];
                }
            }
            if ($type === 'footnote') {
                $result[] = ['normal',$first,$last,'readingFootnote'];
            } elseif ($type === 'normal') {
                $text = self::blockText($block,$lines);
                $labels = $text === '::: code-group' ? self::codeGroupLabels($blocks,$lines,$index+1,$limit) : [];
                if (!$complete && $labels === null) return null;
                if ($labels) {
                    $result[] = ['normal',$first,$last,['readingText'=>self::codeGroup($labels)]];
                } elseif (str_contains($text,'::') || str_contains($text,'</')) {
                    array_push($result,...self::directiveBlocks($lines,$first,$last,$meta,$containers,$excerpt));
                } else {
                    if ($excerpt && $containers) $meta = 'excerptNestedParagraph';
                    array_push($result,...self::shortTableBlocks($lines,$first,$last,$meta));
                }
            } elseif ($type === 'ahtml' && ($blocks[$index+1][0] ?? null) === 'hr'
                && $blocks[$index+1][1] === $last+1 && !str_starts_with(ltrim($lines[$first]),'<!--')
                && !in_array('',array_map('trim',array_slice($lines,$first,$last-$first+1)),true)) {
                // A block element without an intervening blank line includes an adjacent thematic break in CommonMark.
                $rawEnd = $blocks[$index+1][2];
                $result[] = ['ahtml',$first,$rawEnd,$meta];
            } else {
                $result[] = $block;
            }
        }
        return $complete ? [$result,null,$containers] : null;
    }

    private static function directiveBlockEnd(array $lines, int $first, int $last, array $containers): ?array
    {
        for ($line=$first;$line<=$last;$line++) {
            $closed = self::closingContainer($containers,$lines[$line]);
            if ($closed !== null) return [$line,$closed];
        }
        return null;
    }

    private static function continuationBlocks(array $lines, int $start, int $length): array
    {
        // Ask HyperDown for the new block boundaries, then render through the original parser.
        $blocks = [];
        $lexer = new \Utils\HyperDown();
        $lexer->enableHtml(true);
        $source = implode("\n", array_slice($lines, $start, $length));
        if (OrderedListMarkup::needed($source)) OrderedListMarkup::install($lexer);
        $lexer->hook('afterOptimizeBlocks', static function (array $parsed) use (&$blocks,$start): array {
            foreach ($parsed as [$type,$first,$last,$meta]) $blocks[] = [$type,$first+$start,$last+$start,$meta];
            return [];
        });
        $lexer->makeHtml($source);
        return $blocks;
    }

    private static function directiveBlocks(array $lines, int $first, int $last, $meta, array &$containers, bool $excerpt): array
    {
        $opening = '~^[ ]{0,3}(:{2,})(?&directiveName)(?<label>(?&directiveLabel))?(?&directiveAttributes)?[ \t]*$'
            .self::DIRECTIVE_SYNTAX.'~uxD';
        $result = [];
        for ($line=$first;$line<=$last;$line++) {
            $segmentMeta = $excerpt && $containers ? 'excerptNestedParagraph' : $meta;
            if (preg_match(self::HTML_BLOCK_CLOSER,$lines[$line])) {
                if ($line>$first) array_push($result,...self::shortTableBlocks($lines,$first,$line-1,$segmentMeta));
                $htmlStart = $line;
                while ($line<$last && trim($lines[$line+1])!=='' && self::closingContainer($containers,$lines[$line+1])===null) $line++;
                $result[] = ['ahtml',$htmlStart,$line,null];
                $first = $line+1;
                continue;
            }
            if (preg_match($opening,$lines[$line],$marker)) {
                if (strlen($marker[1])>=3) $containers[] = strlen($marker[1]);
                $text = isset($marker['label']) ? substr($marker['label'],1,-1) : '';
            } elseif ($containers && ($closed = self::closingContainer($containers,$lines[$line])) !== null) {
                // The outer parser closes first when a fence is long enough to close both an outer and an inner directive.
                array_splice($containers,$closed);
                $text = '';
            } else {
                continue;
            }
            if ($line>$first) array_push($result,...self::shortTableBlocks($lines,$first,$line-1,$segmentMeta));
            if ($text !== '') $result[] = ['normal',$line,$line,['readingText'=>$text]];
            $first = $line+1;
        }
        array_push($result,...self::shortTableBlocks($lines,$first,$last,$excerpt && $containers ? 'excerptNestedParagraph' : $meta));
        return $result;
    }

    private static function closingContainer(array $containers, string $line): ?int
    {
        if (!preg_match(self::DIRECTIVE_CLOSER,$line,$marker)) return null;
        $length = strlen($marker[1]);
        foreach ($containers as $index=>$opening) {
            if ($length>=$opening) return $index;
        }
        return null;
    }

    private static function blockText(array $block, array $lines): string
    {
        return trim(implode("\n",array_slice($lines,$block[1],$block[2]-$block[1]+1)));
    }

    private static function codeGroupLabels(array $blocks, array $lines, int $index, int $limit): ?array
    {
        $labels = [];
        for (;$index<$limit;$index++) {
            $block = $blocks[$index];
            if ($block[0] === 'normal' && self::blockText($block,$lines) === '') continue;
            if ($block[0] === 'normal' && self::blockText($block,$lines) === ':::') return $labels;
            if ($block[0] !== 'code' || !preg_match('~(?:^|\s)\[([^\]]+)\](?:\s|$)~',self::fenceOptions($block[3][1]),$label)) return [];
            $labels[] = $label[1];
        }
        return null;
    }

    private static function shortTableBlocks(array $lines, int $first, int $last, $meta): array
    {
        // GFM accepts one hyphen per delimiter cell. HyperDown recognizes two or more.
        $result = [];
        for ($line=$first+1;$line<=$last;$line++) {
            if (!str_contains($lines[$line-1],'|') || !str_contains($lines[$line],'|')) continue;
            $head = explode('|',trim(trim($lines[$line-1]),'|'));
            $delimiter = array_map('trim',explode('|',trim(trim($lines[$line]),'|')));
            if (count($head) !== count($delimiter) || array_filter($delimiter,static fn(string $cell): bool => !preg_match('/^:?-+:?$/D',$cell))) continue;
            $start = $line-1;
            $end = $line;
            while ($end<$last && str_contains($lines[$end+1],'|')) $end++;
            if ($start>$first) $result[] = ['normal',$first,$start-1,$meta];
            $result[] = ['table',$start,$end,[[1],array_fill(0,count($head),'none')]];
            $first = $end+1;
            $line = $first;
        }
        if ($first<=$last) $result[] = ['normal',$first,$last,$meta];
        return $result;
    }

    private static function fenceOptions(string $info): string
    {
        return preg_split('~\s+~',trim($info),2)[1] ?? '';
    }

    private static function codeGroup(array $labels): string
    {
        $labels = array_map(static fn(string $label) => json_encode($label,JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $labels);
        return '::: code-group labels=['.implode(', ', $labels).']';
    }

    private static function htmlText(string $html): string
    {
        $html = preg_replace_callback('~<img\b[^>]*\balt="([^"]*)"[^>]*>~i', static fn(array $image): string => $image[1], $html);
        $html = preg_replace('~<br\s*/?>~i', "\n", $html);
        return html_entity_decode(strip_tags($html),ENT_QUOTES | ENT_HTML5,'UTF-8');
    }
}

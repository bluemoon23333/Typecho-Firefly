<?php
namespace FireflyTheme;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

require_once __DIR__.'/CodeGroups.php';
require_once __DIR__.'/Callouts.php';
require_once __DIR__.'/CodeFrame.php';
require_once __DIR__.'/MathMarkup.php';
require_once __DIR__.'/ImageReferrer.php';
require_once __DIR__.'/FigureMarkup.php';
require_once __DIR__.'/ImageGrid.php';
require_once __DIR__.'/WikiLinks.php';
require_once __DIR__.'/Diagrams.php';
require_once __DIR__.'/ReadingStats.php';
require_once __DIR__.'/TableMarkup.php';
require_once __DIR__.'/HeadingMarkup.php';
require_once __DIR__.'/ListMarkup.php';
require_once __DIR__.'/SpoilerMarkup.php';
require_once __DIR__.'/InlineCodeMarkup.php';

final class Reading
{
    private static function linkAuthority(string $address): ?array
    {
        $parts = parse_url($address);
        if (empty($parts['host'])) return null;
        $port = $parts['port'] ?? null;
        $defaultPort = strtolower($parts['scheme'] ?? '') === 'https' ? 443 : 80;
        return [strtolower($parts['host']), $port === $defaultPort ? null : $port];
    }

    private static function repositoryCard(string $name, ?\Closure $endpoint): string
    {
        $link = ' href="https://github.com/'.ff_e($name).'" target="_blank" rel="noopener noreferrer"';
        if (!$endpoint) return '<p><a class="ff-repo-link"'.$link.'>GitHub · '.ff_e($name).'</a></p>';
        [$owner,$repo] = explode('/',$name,2);
        $readSnapshot = ff_capabilities()['repositorySnapshot'] ?? null;
        $snapshot = is_callable($readSnapshot) ? $readSnapshot($name) : null;
        $unavailable = ff_t('repositoryUnavailable');
        $empty = ff_t('repositoryNoDescription');
        $description = $snapshot['description'] ?? '';
        if ($description === '') $description = $snapshot ? $empty : $unavailable;
        $avatar = $snapshot['avatar'] ?? '';
        $avatarImage = preg_match('~^https://avatars\.githubusercontent\.com/u/\d+\?s=64$~D',$avatar)
            ? '<img src="'.ff_e($avatar).'" width="24" height="24" alt="" loading="lazy" referrerpolicy="no-referrer">' : '';
        $stats = '';
        $license = $snapshot['license'] ?? '';
        foreach (['stars'=>'repositoryStars','forks'=>'repositoryForks','license'=>'license','language'=>'repositoryLanguage'] as $key=>$label) {
            $stat = $key==='license' && $snapshot ? ($license !== '' ? $license : 'no-license') : '—';
            $stats .= '<span data-repo-stat="'.$key.'" data-label="'.ff_e(ff_t($label)).'"'
                .($key==='language' ? ' hidden>'.ff_e($snapshot['language'] ?? '') : ' title="'.ff_e(ff_t($label)).'">'.ff_e($stat)).'</span>';
        }
        return '<a class="ff-repo-link card-github"'.$link.' data-repository-url="'.ff_e($endpoint($name)).'"'
            .' data-repository-state="'.($snapshot ? 'snapshot' : 'unavailable').'">'
            .'<span class="gc-titlebar"><span class="gc-titlebar-left"><span class="gc-owner">'
            .'<span class="gc-avatar" aria-hidden="true">'.$avatarImage.'</span><span class="gc-user">'.ff_e($owner).'</span></span>'
            .'<span>/</span><strong class="gc-repo">'.ff_e($repo).'</strong>'
            .'</span><span class="github-logo" aria-label="GitHub"></span></span>'
            .'<span class="gc-description" data-empty="'.ff_e($empty).'" data-unavailable="'.ff_e($unavailable).'">'
            .ff_e($description).'</span><span class="gc-infobar">'.$stats.'</span></a>';
    }

    public static function content($entry): string
    {
        if ($entry->hidden) return (string)$entry->content;
        // A content plugin can replace, restrict or sanitize the body. Its final HTML takes precedence.
        if (!$entry->isMarkdown || ReadingStats::hasMarkdownFilters()) {
            return self::decorate(HeadingMarkup::prepare((string)$entry->content));
        }
        $source = (string)$entry->text;
        $mail = preg_match('~mailto:|@[a-z0-9._-]+\.[a-z]{2}~i', $source);
        if (!$mail && stripos($source, '<details') === false && stripos($source, ':spoiler') === false
            && !preg_match('~(?:^|\n)\s*(?:[\x7e\x60]{3}|:{3}|!!!|\?\?\?|::github\{|>\s*\[!|\[grid\]|\#{1,6}\s|[=-]{2,}\s*(?:\n|$))|\$|\[\[|\][(\[:]|\||<https?://~', $source)
            && !self::hasLists($source) && !OrderedListMarkup::needed($source) && !str_contains($source, '~')
            && !LiteralUrlMarkup::needed($source) && !FootnoteMarkup::needed($source)
            && !InlineCodeMarkup::hasWrappedSpan($source)) {
            return self::decorate(HeadingMarkup::prepare((string)$entry->content));
        }
        $server = stripos($source, 'plantuml') !== false ? Diagrams::plantServer($entry) : '';
        $provider = null;
        if (str_contains($source,'::github{')) {
            if (Cover::published($entry)) $provider = ff_capabilities()['repository'] ?? null;
            elseif ((string)$entry->password !== '') $provider = ff_capabilities()['repositoryProtected'] ?? null;
        }
        return self::decorate(self::render($source, $server, ff_opt('siteUrl'), is_callable($provider) ? $provider($entry) : null));
    }

    private static function decorate(string $html): string
    {
        $pictures = function_exists('ff_capabilities') ? (ff_capabilities()['articlePictures'] ?? null) : null;
        if (is_callable($pictures)) $html = $pictures($html);
        return TableMarkup::wrap(ImageReferrer::content($html));
    }

    private static function hasLists(string $source): bool
    {
        return (bool)preg_match('~^(?:[ \t]*>[ \t]?)*[ \t]*(?:\d+\.|[-+*])[ \t]+~m', $source);
    }

    private static function escapeMarkdownColons(string $line): string
    {
        if (!str_contains($line, '\\:')) return $line;
        // HyperDown retains the slash on a colon. Preserve escaped text through directive parsing.
        $pattern = <<<'REGEX'
~
  (?<!\\)(\x60+).*?\1(*SKIP)(*F)
| <!--.*?-->(*SKIP)(*F)
| <(code|pre|script|style|textarea)(?=[\s/>])(?:"[^"]*"|'[^']*'|[^"'>])*+>.*?</\2\s*>(*SKIP)(*F)
| </?[a-z][\w:-]*(?=[\s/>])(?:"[^"]*"|'[^']*'|[^"'>])*+>(*SKIP)(*F)
| (?<!\\)(?:\\\\)*\K\\:
~isx
REGEX;
        return preg_replace($pattern, '&#58;', $line) ?? $line;
    }

    /** Keep standalone details tags out of Markdown paragraphs without skipping the body. */
    private static function detailsBlocks(array $blocks, array $lines): array
    {
        $result = [];
        $attribute = '(?:[^>"\']|"[^"]*"|\'[^\']*\')*';
        $structure = '~^ {0,3}(?:<(?:details|summary)(?:[ \t]'.$attribute.')?>(?:.*</summary[ \t]*>)?|</(?:details|summary)[ \t]*>)[ \t]*$~iD';
        foreach ($blocks as $block) {
            [$type, $from, $to, $meta] = $block;
            if ($type !== 'normal' || $meta !== null) {
                $result[] = $block;
                continue;
            }
            $start = $from;
            for ($line = $from; $line <= $to; $line++) {
                if (!preg_match($structure, $lines[$line])) continue;
                if ($line > $start) $result[] = ['normal', $start, $line - 1, null];
                $result[] = ['ahtml', $line, $line, null];
                $start = $line + 1;
            }
            if ($start <= $to) $result[] = ['normal', $start, $to, null];
        }
        return $result;
    }

    public static function render(string $source, string $plantServer = '', string $site = '', ?\Closure $repository = null): string
    {
        $notes = FootnoteMarkup::needed($source) ? new FootnoteMarkup() : null;
        $headingMark = 'data-ff-heading-'.bin2hex(random_bytes(6));
        $html = self::markdown($source, $plantServer, $site, $repository, $headingMark, $notes);
        if ($notes) {
            $html = $notes->finish($html, static fn(string $body): string =>
                self::markdown($body, $plantServer, $site, $repository, $headingMark, $notes, true)
            );
        }
        return HeadingMarkup::prepare($html,$headingMark);
    }

    private static function markdown(
        string $source, string $plantServer, string $site, ?\Closure $repository, string $headingMark,
        ?FootnoteMarkup $notes, bool $footnoteBody = false
    ): string
    {
        $parser = new \Utils\HyperDown();
        $parser->enableHtml(true);
        if (InlineCodeMarkup::hasWrappedSpan($source)) {
            $parser->hook('beforeParseNormal',InlineCodeMarkup::joinLines(...));
        }
        $hasParentheses = OrderedListMarkup::needed($source);
        if ($hasParentheses) {
            OrderedListMarkup::install($parser);
            $parser->hook('beforeParseNormal', OrderedListMarkup::foldSoftContinuations(...));
        }
        if ($notes) $notes->install($parser, insideFootnote: $footnoteBody);
        if ($footnoteBody) $parser->hook('beforeParseNormal', FootnoteMarkup::softBreaks(...));
        $lists = $hasParentheses || self::hasLists($source) ? new ListMarkup() : null;
        if ($lists) {
            $parser->hook('beforeParseList', $lists->begin(...));
            $parser->hook('afterParseList', $lists->finish(...));
            $parser->hook('afterParseAhtml', $lists->preserveAuthoredParagraph(...));
            $parser->hook('afterParseHtml', $lists->preserveAuthoredParagraph(...));
        }
        if (str_contains($source, "\t") && preg_match('~mermaid|plantuml~i', $source)) {
            // HyperDown expands tabs before parsing. Keep the author's diagram text for top-level fences.
            $original = explode("\n", str_replace("\r", '', $source));
            $topLevel = true;
            $parser->hook('afterOptimizeBlocks', static function ($blocks) use ($original, &$topLevel) {
                if (!$topLevel) return $blocks;
                $topLevel = false;
                foreach ($blocks as &$block) {
                    if ($block[0] !== 'code' || $block[3][0] !== '' || !preg_match('~^(mermaid|plantuml)(\s|$)~i', trim($block[3][1]))) continue;
                    $block[3]['diagramText'] = implode("\n", array_slice($original, $block[1]+1, max(0,$block[2]-$block[1]-1)));
                }
                return $blocks;
            });
        }
        $wiki = str_contains($source, '[[') ? new WikiLinks() : null;
        $markHeading = static fn($html)=>preg_replace('~^<h([1-6])>~', '<h$1 '.$headingMark.'>', $html);
        $parser->hook('afterParseSh', $markHeading);
        $parser->hook('afterParseMh', $markHeading);
        if (stripos($source, '<details') !== false) {
            $parser->hook('afterOptimizeBlocks', self::detailsBlocks(...));
        }
        if (str_contains($source, ':::')) {
            $parser->hook('afterOptimizeBlocks', [CodeGroups::class, 'decorate']);
            $parser->hook('beforeParseNormal',static fn($lines,$meta)=>isset($meta['callout']) ? [$meta['title']] : $lines);
        }
        $inlineGrid = false;
        if (str_contains($source, '[grid]')) {
            $parser->hook('afterOptimizeBlocks', [ImageGrid::class, 'blocks']);
            $parser->hook('beforeParseNormal', static function ($lines, $value) use (&$inlineGrid) {
                // HyperDown replaces metadata with true for a sole normal block in a list item or quote.
                $inlineGrid = $value === true && trim($lines[0]) === '[grid]' && trim($lines[count($lines)-1]) === '[/grid]';
                return $lines;
            });
        }
        $figures = str_contains($source, '![') ? new FigureMarkup() : null;
        $parser->hook('afterParseNormal', static function ($html, $value) use ($repository, &$inlineGrid, $figures) {
            if (isset($value['callout'])) {
                $kind = $value['callout'];
                return Callouts::start($kind,$html) ?: '<blockquote><p>[!'.strtoupper($kind).']'.($html !== '' ? ' '.$html : '').'</p>';
            }
            if ($inlineGrid || !empty($value['grid'])) return ImageGrid::render($html);
            if (isset($value['html'])) return $value['html'];
            if ($figures) $html = $figures->paragraphs($html, $value === true);
            return preg_replace_callback('~<p>::github\{repo=("|&quot;|\'|&#039;)([A-Za-z0-9][A-Za-z0-9-]{0,38}/[A-Za-z0-9_.-]{1,100})\1\}</p>~', static function ($m) use ($repository) {
                if (in_array(basename($m[2]), ['.','..'], true)) return $m[0];
                return self::repositoryCard($m[2],$repository);
            }, $html);
        });
        $parser->hook('afterParseCode', static fn($html,$meta)=>CodeFrame::render($html,$meta,$plantServer));
        if (ff_opt('ffPythonAdmonitions','off') === 'on' && preg_match('~!!!|\?\?\?~',$source)) {
            $parser->hook('afterOptimizeBlocks',[Callouts::class,'pythonBlocks']);
            $parser->hook('beforeParseQuote',[Callouts::class,'quoteLines']);
        }
        if (str_contains($source,'[!')) $parser->hook('afterOptimizeBlocks',[Callouts::class,'splitQuotes']);
        $parser->hook('afterParseQuote', [Callouts::class,'quote']);
        $parser->hook('afterParseMath', [MathMarkup::class,'block']);
        $raw = false;
        $protectedLine = false;
        $opaqueLine = false;
        $rawLinkMark = ' data-ff-raw-link-'.bin2hex(random_bytes(6));
        $emailMark = 'FFMAIL'.bin2hex(random_bytes(6));
        if (stripos($source, ':spoiler') !== false) {
            $parser->hook('beforeParseInline', static function (string $line) use (&$raw, $parser): string {
                return $raw ? $line : SpoilerMarkup::protect($line, $parser);
            });
        }
        if (str_contains($source, '~')) {
            $strike = new StrikethroughMarkup();
            $parser->hook('beforeParseNormal', $strike->markHardBreaks(...));
            $parser->hook('beforeParseInline', static function (string $line) use (&$raw, $strike): string {
                return $raw ? $line : $strike->protect($line);
            });
            $parser->hook('makeHtml', $strike->render(...));
        }
        if (LiteralUrlMarkup::needed($source)) {
            LiteralUrlMarkup::install($parser, static function () use (&$raw): bool { return $raw; });
        }
        if ($notes) {
            $parser->hook('beforeParseInline', static function (string $line) use (&$raw, $notes, $parser): string {
                return $notes->protect($line, $parser, $raw);
            });
        }
        $parser->hook('parseLink', static function ($label) use ($emailMark) {
            // HyperDown passes the cleaned address as the label for angle autolinks.
            $prefix = 'mailto:'.$emailMark;
            return str_starts_with($label, $prefix) ? substr($label, strlen($prefix)) : $label;
        });
        $parser->hook('beforeParseHtml', static function ($lines) use (&$raw) { $raw = true; return $lines; });
        $parser->hook('afterParseHtml', static function ($html) use (&$raw) { $raw = false; return $html; });
        $parser->hook('beforeParseInline', static function ($line) use (&$raw, &$protectedLine, &$opaqueLine, $wiki, $rawLinkMark, $emailMark, $figures) {
            $protectedLine = (bool)preg_match('~<(?:code|pre|script|style|textarea|a|img)\b~i', $line);
            $opaqueLine = $protectedLine && preg_match('~<(?:code|pre|script|style|textarea)\b~i', $line);
            if ($raw) return $line;
            // Native Markdown and authored HTML anchors can occur together in one paragraph.
            $line = preg_replace('~<a(?=[\s/>])~i', '$0'.$rawLinkMark, $line);
            // Mark only implicit angle addresses. An explicit <mailto:…> keeps its label.
            if (str_contains($line, '@')) {
                $line = preg_replace('~(?<!\\\\)<(?=[a-z0-9_.+-]+@[\w-]+(?:\.[a-z]{2,})+>)~i', '<'.$emailMark, $line);
            }
            $line = self::escapeMarkdownColons($line);
            if ($wiki) $line = $wiki->protectPathSeparators($wiki->protectLinkLabels($line));
            if ($opaqueLine) return $line;
            if ($figures) $line = $figures->markImages($line);
            return $line;
        });
        if ($wiki) {
            $parser->hook('afterParseInlineBeforeRelease', static function ($inline) use (&$raw, $wiki) {
                return !$raw && str_contains($inline, '[[') ? $wiki->inline($inline) : $inline;
            });
        }
        $siteHost = self::linkAuthority($site);
        $maskEmail = ff_opt('ffMaskEmail','on')==='on';
        $parser->hook('afterParseInline', static function ($html) use (&$raw, &$protectedLine, &$opaqueLine, $siteHost, $maskEmail, $emailMark, $figures) {
            if ($raw) return $html;
            $html = str_replace($emailMark, '', $html);
            if ($maskEmail && str_contains($html, 'mailto:')) {
                $html = preg_replace_callback('~<a href="(mailto:[^"]*)"~', static function ($match) {
                    $address = ff_mailto_address(html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    return $address === '' ? $match[0] : '<a href="#" data-ff-mail="'.ff_e(base64_encode($address)).'"';
                }, $html);
            }
            if ($figures && !$opaqueLine) $html = $figures->restoreImages($html);
            $html = preg_replace_callback('~<a href="(https?://[^"]+)"(?! target=")~', static function ($match) use ($siteHost) {
                $host = self::linkAuthority(html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                return $host !== null && $host !== $siteHost ? $match[0].' target="_blank" rel="noopener noreferrer"' : $match[0];
            }, $html);
            if ($protectedLine || $opaqueLine) return $html;
            return MathMarkup::inline($html);
        });
        $html = str_replace([$rawLinkMark, $emailMark, '<p><!--more--></p>'], ['', '', '<!--more-->'], $parser->makeHtml($source));
        if ($lists) $html = $lists->clean($html);
        if ($figures) $html = $figures->cleanup($html);
        return $wiki ? $wiki->finish($html) : $html;
    }

}

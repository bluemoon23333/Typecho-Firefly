<?php
namespace FireflyTheme;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;
require_once __DIR__.'/Ansi.php';
require_once __DIR__.'/PackageCommands.php';

final class CodeFrame
{
    /** Language families used by Expressive Code to validate file-name comments. */
    private const FILE_EXTENSIONS = [
        'code' => ['astro', 'cjs', 'htm', 'html', 'js', 'jsx', 'mjs', 'svelte', 'ts', 'tsx', 'typescript', 'vb', 'vue', 'vue-html'],
        'terminal' => [
            'ansi', 'bash', 'bat', 'batch', 'cmd', 'console', 'fish', 'nu', 'nushell', 'powershell',
            'ps', 'ps1', 'psd1', 'psm1', 'sh', 'shell', 'shellscript', 'shellsession', 'zsh',
        ],
        'data' => ['csv', 'env', 'ini', 'json', 'toml', 'xml', 'yaml', 'yml'],
        'styles' => ['css', 'less', 'sass', 'scss', 'styl', 'stylus', 'xsl'],
        'text' => ['markdown', 'md', 'mdx'],
    ];

    public static function info(string $info): array
    {
        return array_pad(preg_split('~\s+~', trim($info), 2), 2, '');
    }

    public static function render(string $native, array $meta, string $plantServer = ''): string
    {
        if ($native === '') return '';
        [$lang, $options] = self::info($meta[1]);
        $attrs = CodeGroups::attributes($options);
        if (str_contains($lang, ':')) {
            [$lang, $rel] = explode(':', $lang, 2);
            $attrs['rel'] = $rel;
        }
        if (!preg_match('~^<pre><code\b[^>]*>(.*)</code></pre>$~sD', $native, $match)) return $native;
        $source = html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (in_array(strtolower($lang), ['mermaid','plantuml'], true)) {
            if (isset($meta['diagramText']) && str_replace("\t", '    ', $meta['diagramText']) === $source) $source = $meta['diagramText'];
            $diagram = Diagrams::frame(strtolower($lang), $source, $plantServer);
            return isset($meta['panel']) ? $meta['panel'].$diagram.'</div>' : $diagram;
        }
        // Match Expressive Code's display and copy text while keeping indentation and interior blank lines.
        $source = trim(preg_replace('~[\p{Z}\t\r\x0B\x0C\x{FEFF}]+(?=\n|$)~u', '', $source) ?? $source, "\n");
        if (!isset($meta['panel']) && preg_match('~(?:"[^"\n]*"|\'[^\'\n]*\')(*SKIP)(*F)|(?:^|\s)npm2yarn(?=\s|$)~', $options)) {
            $variants = PackageCommands::variants($source);
            if ($variants) {
                $html = CodeGroups::start($attrs);
                foreach ($variants as $manager=>$command) {
                    $html .= CodeGroups::panel($manager, $manager).self::frame($command, $lang, $options, $attrs).'</div>';
                }
                return $html.'</div>';
            }
        }
        $frame = self::frame($source, $lang, $options, $attrs);
        return isset($meta['panel']) ? $meta['panel'].$frame.'</div>' : $frame;
    }

    private static function frame(string $source, string $lang, string $options, array $attrs): string
    {
        $language = strtolower($lang);
        $terminal = in_array($language, self::FILE_EXTENSIONS['terminal'], true);
        $frame = match ($attrs['frame'] ?? 'auto') {
            'auto' => 'auto',
            'code', 'editor' => 'code',
            'terminal', 'shell' => 'terminal',
            '', 'none' => 'none',
            default => 'code',
        };
        $caption = $attrs['title'] ?? null;
        if ($caption === null && $frame !== 'none') {
            [$source, $caption] = self::extractFileName($source, $language);
        }
        if ($frame === 'auto') {
            $scriptFile = $terminal && (
                self::fileNameFromComment('// '.($caption ?? ''), $language) !== null
                || preg_match('~\A(?:[^\n]*\n){0,3}[^\S\n]*#!~', $source)
            );
            $frame = $terminal && !$scriptFile ? 'terminal' : 'code';
        }
        $caption ??= '';
        $syntax = $lang === 'diff' ? ($attrs['lang'] ?? 'diff') : $lang;
        $diffMarks = [];
        if ($syntax === 'diff' || ($attrs['useDiffSyntax'] ?? ($lang === 'diff' ? 'true' : 'false')) === 'true') {
            [$source, $diffMarks] = self::diffSource($source);
        }
        $ansi = '';
        if (strtolower($syntax)==='ansi') {
            [$source,$ansi] = Ansi::frameText($source);
        }
        $html = '<figure class="ff-frame" data-frame="'.$frame.'" data-language="'.ff_e($syntax)
            .'" data-wrap="'.(int)preg_match('~(?:^|\s)wrap(?:=true)?(?:$|\s)~', $options)
            .'" data-numbers="'.(int)(($attrs['showLineNumbers'] ?? '') !== 'false')
            .'" data-start="'.max(0, (int)($attrs['startLineNumber'] ?? 1)).'"';
        foreach ($diffMarks as $type=>$lines) $html .= ' data-diff-'.$type.'="'.implode(',', $lines).'"';
        if ($ansi !== '') $html .= ' data-ansi="'.$ansi.'"';
        preg_match_all('~(?:^|\s)(?:(ins|del|mark|collapse)=)?\{([\d,\s-]+)\}~', $options, $sets, PREG_SET_ORDER);
        $ranges = [];
        foreach ($sets as $set) $ranges[$set[1] ?: 'mark'][] = $set[2];
        foreach ($ranges as $type=>$items) $html .= ' data-'.$type.'="'.ff_e(implode(',', $items)).'"';
        if (strlen($source) <= 100000 && strlen($options) <= 4096) {
            $marks = self::textMarks($options, $source);
            if ($marks) $html .= ' data-text-marks="'.ff_e(json_encode($marks, JSON_INVALID_UTF8_SUBSTITUTE)).'"';
        }
        $rel = isset($attrs['rel']) ? ' rel="'.ff_e($attrs['rel']).'"' : '';
        $languageClass = $syntax !== '' ? ' class="lang-'.ff_e($syntax).'"' : '';
        $hideBadge = ($attrs['hide-badge'] ?? '')==='true' || preg_match('~(?:^|\s)hide-badge(?=$|\s)~',$options);
        $badge = !$hideBadge && ff_opt('ffCodeLanguageBadge','on')==='on';
        $html .= ' data-titled="'.(int)($caption !== '').'"><figcaption><span class="ff-file">'.ff_e($caption).'</span>'
            .($badge ? '<span class="ff-lang">'.ff_e($lang).'</span>' : '')
            .'</figcaption><pre tabindex="0"><code'.$languageClass.$rel.'>'.ff_e($source).'</code></pre>'
            .($hideBadge ? '' : self::logo($lang,$attrs['badge-color'] ?? '',!str_contains($source,"\n"))).'</figure>';
        return $html;
    }

    private static function extractFileName(string $source, string $language): array
    {
        $lines = explode("\n", $source);
        foreach (array_slice($lines, 0, 4) as $index => $line) {
            $fileName = self::fileNameFromComment($line, $language);
            if ($fileName === null) continue;

            array_splice($lines, $index, 1);
            if ($index > 0 && in_array($language, ['astro', 'markdown', 'md', 'mdx', 'toml', 'yaml', 'yml'], true)) {
                $opener = trim($lines[$index - 1]);
                if (in_array($opener, ['---', '+++'], true) && $opener === trim($lines[$index] ?? '')) {
                    array_splice($lines, --$index, 2);
                }
            }
            if (($lines[$index] ?? null) === '') array_splice($lines, $index, 1);
            return [implode("\n", $lines), $fileName];
        }
        return [$source, null];
    }

    private static function fileNameFromComment(string $line, string $language): ?string
    {
        // See @expressive-code/plugin-frames. Leave regular comments and TS playground directives in the code.
        $pattern = <<<'REGEX'
    ~^\s*(?://|\#(?!!)|<!--|/\*)\s*(?:((?![a-z]:).*?)(?:\x{ff1a}|:(?!//)))?\s*((?:[a-z]:)?[a-z0-9_./\~%\[\]+\\\-]*?)\s*(?:-->|\*/)?\s*$~iuD
    REGEX;
        if (!preg_match($pattern, $line, $match)) return null;
        [, $label, $path] = $match;
        if (strtolower(trim($label)) === '@filename' || !preg_match('~[^.:/\\\\\~]~', $path)
            || preg_match('~^\.{2,}(?![/\\\\])~', $path)) return null;

        $extensionGroup = [];
        foreach (self::FILE_EXTENSIONS as $extensions) {
            if (in_array($language, $extensions, true)) {
                $extensionGroup = $extensions;
                break;
            }
        }
        $normalizedPath = str_replace('\\', '/', $path);
        $file = basename($normalizedPath);
        $relativePath = str_contains($normalizedPath, '/') && preg_match('~[^/0-9.]~', $normalizedPath)
            && strtolower($path) === $path;
        $looksLikePath = preg_match('~^(?:/|\./|\~|[a-z]:).+~i', $normalizedPath)
            || str_starts_with($file, '.') || $relativePath;
        if ($looksLikePath && ($label === '' || $extensionGroup === self::FILE_EXTENSIONS['terminal'])) return $path;

        $extension = pathinfo($file, PATHINFO_EXTENSION);
        return $extension !== '' && (!$extensionGroup || in_array($extension, $extensionGroup, true)) ? $path : null;
    }

    private static function diffSource(string $source): array
    {
        $lines = explode("\n", $source);
        foreach (array_slice($lines, 0, 4) as $line) {
            if (preg_match('~^(?:[*+-]{3}\s|@@\s|[0-9,]+[acd][0-9,]+\s*$)~u', $line)) return [$source, []];
        }

        $indentation = PHP_INT_MAX;
        $markers = [];
        $markedLines = [];
        foreach ($lines as $index=>$line) {
            preg_match('~^([+-](?![+-]))?[\p{Z}\t\r\x0B\x0C\x{FEFF}]*~u', $line, $prefix);
            if (strlen($prefix[0] ?? '') < strlen($line)) {
                $indentation = min($indentation, mb_strlen($prefix[0] ?? '', 'UTF-8'));
            }
            if (isset($prefix[1])) {
                $markers[$prefix[1] === '+' ? 'ins' : 'del'][] = $index + 1;
                $markedLines[$index] = true;
            }
        }
        foreach ($lines as $index=>&$line) {
            // A context line at column zero makes only the change markers removable.
            $remove = $indentation ?: (int)isset($markedLines[$index]);
            if ($remove > 0) $line = mb_substr($line, $remove, null, 'UTF-8');
        }
        return [implode("\n", $lines), $markers];
    }

    private static function logo(string $language, string $color, bool $singleLine): string
    {
        if (ff_opt('ffCodeLanguageLogo','off')!=='on') return '';
        static $logos;
        $logos ??= json_decode(file_get_contents(__DIR__.'/../assets/code-logos.json'),true) ?: [];
        $language = strtolower($language);
        $excluded = preg_split('~[\s,]+~',strtolower(ff_opt('ffCodeLanguageLogoExclude')));
        if (!isset($logos[$language]) || in_array($language,$excluded,true)) return '';
        [$slug,$brand] = $logos[$language];
        $color = $color!=='' ? $color : ff_opt('ffCodeLanguageLogoColor','mono');
        $fill = match ($color) {
            'original'=>$brand, 'theme'=>'var(--editor-fg)', default=>preg_match('~^#[a-fA-F0-9]{6}$~D',$color) ? $color : '',
        };
        return '<div class="ff-code-logo"'.($singleLine ? ' data-single' : '').($fill!=='' ? ' style="--code-logo-fill:'.$fill.'"' : '').'>'
            .BannerIcons::render('simple-icons:'.$slug).'</div>';
    }
    private static function textMarks(string $options, string $source): array
    {
        // Consume named options as whole tokens so file titles never become match expressions.
        preg_match_all('~(?:^|\s)(?:(\w+)=)?(\{"[^"\n]+":[\d, -]+\}|"(?:\\\\.|[^"\\\\])*"|/(?:\\\\.|[^/\\\\])+/)(?=\s|$)~', $options, $tokens, PREG_SET_ORDER);
        $marks = [];
        foreach (array_slice($tokens,0,32) as [, $name, $value]) {
            $type = $name ?: 'mark';
            if (!in_array($type, ['mark','ins','del'],true)) continue;
            if ($value[0] === '{') {
                if (preg_match('~^\{"([^"]+)":([\d, -]+)\}$~', $value, $m)) $marks['labels'][] = [$type,$m[1],$m[2]];
                continue;
            }
            $pattern = $value[0] === '/' ? substr($value,1,-1) : preg_quote(str_replace('\"','"',substr($value,1,-1)), '/');
            // Bound author-defined PCRE work, and omit zero-width matches.
            $regex = '/(*NOTEMPTY)(*LIMIT_MATCH=20000)(*LIMIT_DEPTH=100)(?:'.$pattern.')/u';
            $start = 0;
            while (@preg_match($regex,$source,$match,PREG_OFFSET_CAPTURE,$start) === 1) {
                [$text,$offset] = $match[0];
                if ($text === '' || $offset < $start) break;
                $start = $offset + strlen($text);
                if (str_contains($text,"\n")) continue;
                $marks['spans'][] = [$type,$offset,strlen($text)];
                if (count($marks['spans']) >= 512) break 2;
            }
        }
        return $marks;
    }

}

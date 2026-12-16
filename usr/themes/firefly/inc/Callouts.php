<?php
namespace FireflyTheme;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class Callouts
{
    public static function theme(): string
    {
        $theme = ff_opt('ffCallouts','github');
        return in_array($theme,['github','obsidian','vitepress','docusaurus'],true) ? $theme : 'github';
    }

    public static function definition(string $kind): ?array
    {
        static $themes = [];
        $theme = self::theme();
        $themes[$theme] ??= json_decode(file_get_contents(__DIR__.'/../assets/callouts/'.$theme.'.json'),true,512,JSON_THROW_ON_ERROR);
        return $themes[$theme][strtolower($kind)] ?? null;
    }

    public static function start(string $kind, string $title, string $fold = ''): string
    {
        $kind = strtolower($kind);
        $entry = self::definition($kind);
        if (!$entry) return '';
        $container = $fold ? 'details' : 'div';
        $heading = $fold ? 'summary' : 'div';
        $chevron = $fold ? '<div class="callout-fold-icon" aria-hidden="true"><svg width="1em" height="1em" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"></path></svg></div>' : '';
        return '<'.$container.' class="callout ff-callout" data-kind="'.$kind.'" data-callout="'.$kind.'" data-collapsible="'.($fold ? 'true' : 'false').'"'.($fold === '+' ? ' open' : '').'>'
            .'<'.$heading.' class="callout-title"><div class="callout-title-icon" aria-hidden="true">'.$entry['indicator'].'</div>'
            .'<div class="callout-title-text">'.($title !== '' ? $title : ff_e($entry['title'])).'</div>'.$chevron.'</'.$heading.'><div class="callout-content">';
    }

    public static function quote(string $html): string
    {
        if (!preg_match('~^<blockquote>(<p>)?\[!([\w-]+)\]([+-]?)[ \t]*(.*?)(<br>|</p>|(?=<(?:blockquote|div|details)\b)|</blockquote>)~is',$html,$m)) return $html;
        $start = self::start($m[2],trim($m[4]),$m[3]);
        if ($start === '') return $html;
        $body = $m[5] === '</blockquote>' ? '' : substr($html,strlen($m[0]),-strlen('</blockquote>'));
        if ($m[5] === '<br>') $body = '<p>'.$body.($m[1] ? '' : '</p>');
        return $start.$body.'</div>'.($m[3] ? '</details>' : '</div>');
    }

    /** HyperDown merges adjacent quotes across blank lines; Markdown callouts need separate containers. */
    public static function splitQuotes(array $blocks,array $lines): array
    {
        $result = [];
        foreach ($blocks as [$type,$from,$to,$meta]) {
            if ($type === 'quote' && !isset($meta['python'])) {
                $start = $from;
                $hasMarker = false;
                for ($i=$from; $i<=$to; $i++) {
                    if (preg_match('~^\s*>\s*\[!~',$lines[$i])) {
                        $hasMarker = true;
                        break;
                    }
                }
                if (!$hasMarker) {
                    $result[] = [$type,$from,$to,$meta];
                    continue;
                }
                for ($i=$from; $i<=$to; $i++) {
                    if (trim($lines[$i]) !== '') continue;
                    if ($i>$start) $result[] = [$type,$start,$i-1,$meta];
                    $start = $i+1;
                }
                $from = $start;
            }
            if ($from <= $to) $result[] = [$type,$from,$to,$meta];
        }
        return $result;
    }

    /** Only native prose blocks can start a Python-Markdown admonition. The parser handles its body recursively. */
    public static function pythonBlocks(array $blocks, array $lines): array
    {
        $result = [];
        $consumed = -1;
        foreach ($blocks as [$type,$from,$to,$meta]) {
            $from = max($from,$consumed+1);
            if ($from > $to) continue;
            if ($type !== 'normal' || is_array($meta)) {
                $result[] = [$type,$from,$to,$meta];
                continue;
            }
            $start = $from;
            for ($i=$from; $i<=$to; $i++) {
                if (!preg_match('~^( {0,3})(!!!|\?\?\?)(\+?) ?([\w-]+)(?: +[\w-]+)*(?: +"([^"]*)")? *$~D',$lines[$i],$m)) continue;
                $indent = null;
                $end = $i;
                for ($j=$i+1; isset($lines[$j]); $j++) {
                    if (trim($lines[$j]) === '') continue;
                    $spaces = strspn($lines[$j],' ');
                    if ($spaces <= strlen($m[1])) break;
                    $indent = $indent === null ? $spaces : min($spaces,$indent);
                    $end = $j;
                }
                if ($start < $i) $result[] = [$type,$start,$i-1,$meta];
                $fold = $m[2] === '!!!' ? '' : ($m[3] === '+' ? '+' : '-');
                $result[] = ['quote',$i,$end,['python'=>'[!'.$m[4].']'.$fold.' '.($m[5] ?? ''),'indent'=>$indent ?? 0]];
                $consumed = $end;
                $start = $end+1;
                $i = $end;
            }
            if ($start <= $to) $result[] = [$type,$start,$to,$meta];
        }
        return $result;
    }

    public static function quoteLines(array $lines, $meta): array
    {
        if (!isset($meta['python'])) return $lines;
        $lines[0] = '> '.$meta['python'];
        foreach ($lines as $i=>$line) if ($i) $lines[$i] = '> '.substr($line,$meta['indent']);
        return $lines;
    }
}

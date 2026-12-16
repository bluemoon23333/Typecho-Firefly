<?php
namespace FireflyTheme;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

require_once __DIR__.'/WikiLinks.php';

final class HeadingMarkup
{
    private const TAGS = <<<'REGEX'
~
  <!--.*?(?:-->|$)
| <(?<opaque>pre|code|script|style|textarea)(?=[\s/>])
    (?<opaqueAttrs>(?:"[^"]*"|'[^']*'|[^"'<>])*+)>
    .*?(?:</\k<opaque>\s*>|$)
| <(?<close>/?)(?<name>[a-z][\w:-]*)(?=[\s/>])
    (?<attrs>(?:"[^"]*"|'[^']*'|[^"'<>])*+)>
~isx
REGEX;

    private static function attributes(string $source): array
    {
        $pattern = <<<'REGEX'
~\s+([^\s/=<>"']+)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s"'=<>\x60]+)))?~
REGEX;
        preg_match_all($pattern,$source,$matches,PREG_SET_ORDER|PREG_OFFSET_CAPTURE|PREG_UNMATCHED_AS_NULL);
        $attributes = [];
        foreach ($matches as [[$markup,$offset],[$name],[$double],[$single],[$bare]]) {
            $attributes[strtolower($name)] ??= [
                'value'=>html_entity_decode($double ?? $single ?? $bare ?? '',ENT_QUOTES|ENT_HTML5,'UTF-8'),
                'offset'=>$offset, 'length'=>strlen($markup),
            ];
        }
        return $attributes;
    }

    private static function label(string $html): string
    {
        $html = preg_replace('~<a\b[^>]*\sdata-heading-permalink\b[^>]*>.*?</a>~is','',$html) ?? $html;
        return trim(html_entity_decode(strip_tags($html),ENT_QUOTES|ENT_HTML5,'UTF-8'));
    }

    private static function scan(string $html): array
    {
        $ids = array_fill_keys(['content-column','main-grid','comments','comment-form','textarea',
            'ff-page-top','ff-floating-toc','ff-reader-directory'],true);
        $headings = [];
        if (!preg_match('~<h[1-6](?=[\s>])~i',$html)
            || !preg_match_all(self::TAGS,$html,$tags,PREG_SET_ORDER|PREG_OFFSET_CAPTURE|PREG_UNMATCHED_AS_NULL)) {
            return [$headings,$ids];
        }
        $open = null;
        $templates = 0;
        foreach ($tags as $tag) {
            [$markup,$offset] = $tag[0];
            $name = strtolower($tag['name'][0] ?? '');
            $closing = $tag['close'][0] === '/';
            if ($name==='template') {
                if ($closing) $templates = max(0,$templates-1);
                else $templates++;
                if ($templates!==1 || $closing) continue;
            } elseif ($templates>0) continue;
            if ($closing) {
                if ($open && $open['name'] === $name) {
                    $open['end'] = $offset;
                    $open['body'] = substr($html,$open['bodyStart'],$offset-$open['bodyStart']);
                    $headings[] = $open;
                    $open = null;
                }
                continue;
            }
            $source = $tag['attrs'][0] ?? $tag['opaqueAttrs'][0] ?? '';
            $heading = strlen($name)===2 && $name[0]==='h' && $name[1]>='1' && $name[1]<='6';
            $attrs = $heading || stripos($source,'id')!==false ? self::attributes($source) : [];
            $id = $attrs['id']['value'] ?? '';
            if ($id!=='') $ids[$id] = true;
            if ($heading) {
                $open = isset($attrs['data-footnote-heading']) ? null : [
                    'name'=>$name, 'attrs'=>$attrs, 'source'=>$source,
                    'id'=>$id, 'start'=>$offset, 'bodyStart'=>$offset+strlen($markup),
                ];
            }
        }
        return [$headings,$ids];
    }

    public static function prepare(string $html, ?string $markdownFlag = null): string
    {
        [$headings,$ids] = self::scan($html);
        $pending = array_filter($headings,static fn(array $heading): bool => $heading['id']==='');
        // Keep Markdown's historic anchors when a native heading with the same label precedes it.
        $markdown = $markdownFlag === null ? [] : array_filter($pending,
            static fn(array $heading): bool => isset($heading['attrs'][$markdownFlag]));
        $anchors = [];
        foreach ($markdown + $pending as $position=>$heading) {
            $title = self::label($heading['body']);
            $base = WikiLinks::anchor($title);
            $id = $base;
            for ($number=1; isset($ids[$id]); $number++) $id = $base.'-'.$number;
            $ids[$id] = true;
            $anchors[$position] = [$id,$title];
        }
        $output = '';
        $cursor = 0;
        foreach ($pending as $position=>$heading) {
            [$id,$title] = $anchors[$position];
            $source = $heading['source'];
            if ($markdownFlag !== null && isset($heading['attrs'][$markdownFlag])) {
                $source = str_replace(' '.$markdownFlag,'',$source);
            }
            if (isset($heading['attrs']['id'])) {
                $empty = $heading['attrs']['id'];
                $source = substr_replace($source,'',$empty['offset'],$empty['length']);
            }
            $attributes = ' id="'.ff_e($id).'"';
            if ($title!=='' && !isset($heading['attrs']['aria-label'])) {
                $attributes .= ' aria-label="'.ff_e($title).'"';
            }
            $permalink = $title==='' ? '' : '<a class="heading-permalink" data-heading-permalink href="#'.ff_e(rawurlencode($id))
                .'" aria-label="'.ff_e(sprintf(ff_t('headingPermalink'),$title)).'"><span aria-hidden="true">#</span></a>';
            $output .= substr($html,$cursor,$heading['start']-$cursor)
                .'<'.$heading['name'].$source.$attributes.'>'.$heading['body'].$permalink;
            $cursor = $heading['end'];
        }
        return $output.substr($html,$cursor);
    }

    public static function directory(string $html): array
    {
        [$headings] = self::scan($html);
        $entries = [];
        foreach ($headings as $heading) {
            $id = $heading['id'];
            if ($id==='') continue;
            $title = self::label($heading['body']);
            $entries[] = [(int)$heading['name'][1],$id,$title!=='' ? $title : $id];
        }
        return $entries;
    }
}

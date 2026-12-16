<?php
namespace FireflyTheme;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class FooterMarkup
{
    private const BASIC_TAGS = '<p><br><strong><b><em><i><small>';
    private const TAGS = [
        'section','div','span','p','br','hr','h1','h2','h3','h4','h5','h6','a','abbr','b','strong','i','em',
        's','del','ins','u','small','sub','sup','mark','code','kbd','pre','blockquote','cite','q','time',
        'ul','ol','li','dl','dt','dd','figure','figcaption','img','table','caption','thead','tbody','tfoot',
        'tr','th','td','details','summary',
    ];
    private const DROP = ['script','style','template','noscript','iframe','object','embed','svg','math','form','textarea'];
    private const VOID = ['br','hr','img'];
    private const GLOBAL_ATTRIBUTES = ['id','class','lang','dir','title','role','aria-label','aria-hidden'];
    private const TAG_ATTRIBUTES = [
        'a'=>['href','target'],'img'=>['src','alt','width','height','loading','decoding'],
        'time'=>['datetime'],'blockquote'=>['cite'],'q'=>['cite'],
        'ol'=>['start','reversed'],'li'=>['value'],'details'=>['open'],
        'th'=>['scope','colspan','rowspan'],'td'=>['colspan','rowspan'],
    ];

    public static function render(string $markup): string
    {
        if (!method_exists(\DOMDocument::class,'loadHTML')) return \Typecho\Common::stripTags($markup,self::BASIC_TAGS);

        $doc = new \DOMDocument();
        $options = LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING;
        if (!$doc->loadHTML('<!doctype html><html><head><meta charset="UTF-8"></head><body>'.$markup.'</body></html>',$options)) {
            return \Typecho\Common::stripTags($markup,self::BASIC_TAGS);
        }
        $body = $doc->getElementsByTagName('body')->item(0);
        return $body ? trim(self::children($body)) : '';
    }

    private static function children(\DOMNode $parent): string
    {
        $html = '';
        foreach ($parent->childNodes as $child) {
            if ($child instanceof \DOMText) {
                $html .= ff_e($child->data);
            } elseif ($child instanceof \DOMElement) {
                $html .= self::element($child);
            }
        }
        return $html;
    }

    private static function element(\DOMElement $node): string
    {
        $tag = strtolower($node->tagName);
        if (in_array($tag,self::DROP,true)) return '';
        if (!in_array($tag,self::TAGS,true)) return self::children($node);

        $attrs = [];
        foreach (array_merge(self::GLOBAL_ATTRIBUTES,self::TAG_ATTRIBUTES[$tag] ?? []) as $name) {
            if (!$node->hasAttribute($name)) continue;
            $value = $node->getAttribute($name);
            if (in_array($name,['href','src','cite'],true)) {
                $value = self::url($value,$name==='href');
                if ($value==='') continue;
            }
            if ($name==='target' && $value!=='_blank') continue;
            $attrs[$name] = $value;
        }
        if ($tag==='img' && !isset($attrs['src'])) return '';
        if ($tag==='a') {
            if (!isset($attrs['href'])) return self::children($node);
            if (isset($attrs['target'])) $attrs['rel'] = 'noopener noreferrer';
        }

        $html = '<'.$tag;
        foreach ($attrs as $name=>$value) $html .= ' '.$name.'="'.ff_e($value).'"';
        $html .= '>';
        return in_array($tag,self::VOID,true) ? $html : $html.self::children($node).'</'.$tag.'>';
    }

    private static function url(string $value, bool $link): string
    {
        $value = trim($value);
        if ($value==='' || preg_match('~[\x00-\x20\x7f\\\\]~',$value)) return '';
        if (Pages::url($value)!=='') return $value;
        if (str_starts_with($value,'//')) return '';
        $parts = parse_url($value);
        if (!$parts || isset($parts['host'])) return '';
        if (!isset($parts['scheme'])) return !$link && $value[0]==='#' ? '' : $value;
        return $link && in_array(strtolower($parts['scheme']),['mailto','tel'],true) ? $value : '';
    }
}

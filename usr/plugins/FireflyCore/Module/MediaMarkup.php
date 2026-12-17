<?php
namespace TypechoPlugin\FireflyCore\Module;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class MediaMarkup
{
    // Preserve the author's markup, including quoted '>' and URLs embedded in code examples.
    private const TAG = <<<'REGEX'
~<!--.*?(?:-->|$)(*SKIP)(*F)|<(script|style|textarea|title|xmp|iframe|noembed|noframes|code|pre|svg)(?=[\s/>])(?:"[^"]*"|'[^']*'|[^"'>])*+>.*?(?:</\1\s*>|$)(*SKIP)(*F)|</?(img|a|picture)(?=[\s/>])(?:"[^"]*"|'[^']*'|[^"'>])*+>|</?[a-z][\w:-]*(?=[\s/>])(?:"[^"]*"|'[^']*'|[^"'>])*+>(*SKIP)(*F)~is
REGEX;
    private const ATTR = <<<'REGEX'
~\s+([^\s"'<>/=]+)(?:\s*=\s*("[^"]*"|'[^']*'|[^\s"'=<>\x60]+))?~
REGEX;

    public static function aliases($html)
    {
        return is_string($html) ? self::render($html,false) : $html;
    }

    public static function render(string $html,bool $responsive=true): string
    {
        if (stripos($html,'<img')===false && stripos($html,'href=')===false) return $html;
        if (!preg_match_all(self::TAG,$html,$matches,PREG_SET_ORDER|PREG_OFFSET_CAPTURE)) return $html;
        $tags = [];
        $urls = [];
        $inside = false;
        foreach ($matches as $match) {
            [$tag,$offset] = $match[0];
            $type = strtolower($match[2][0]);
            if ($type==='picture') $inside = $tag[1]!=='/';
            if ($tag[1]==='/' || $type==='picture') continue;
            preg_match_all(self::ATTR,$tag,$attrs,PREG_SET_ORDER|PREG_OFFSET_CAPTURE);
            $fields = [];
            foreach ($attrs as $attr) $fields[strtolower($attr[1][0])] ??= $attr[2] ?? ['',-1];
            [$value,$index] = $fields[$type==='a'?'href':'src'] ?? ['',-1];
            if (!$value) continue;
            $url = html_entity_decode(trim($value,"\"'"),ENT_QUOTES|ENT_HTML5,'UTF-8');
            $urls[$url] = $url;
            $wrap = $responsive && !$inside && $type==='img' && !isset($fields['srcset']);
            $tags[] = [$offset,$tag,$url,$index,strlen($value),$wrap];
        }
        $pictures = MediaLibrary::pictures(array_values($urls));
        if (!$pictures) return $html;
        $output = '';
        $last = 0;
        foreach ($tags as [$offset,$tag,$url,$index,$length,$wrap]) {
            $picture = $pictures[$url] ?? null;
            if (!$picture) continue;
            $output .= substr($html,$last,$offset-$last);
            $last = $offset+strlen($tag);
            $tag = substr_replace($tag,'"'.htmlspecialchars($picture['url'],ENT_QUOTES,'UTF-8').'"',$index,$length);
            if ($wrap && $picture['sources']) {
                $output .= '<picture class="ff-attachment">';
                foreach ($picture['sources'] as $format=>$srcset) {
                    $output .= '<source type="image/'.$format.'" sizes="(max-width: 900px) 94vw, 828px" srcset="'
                        .htmlspecialchars($srcset,ENT_QUOTES,'UTF-8').'">';
                }
                $output .= $tag.'</picture>';
            } else $output .= $tag;
        }
        return $output.substr($html,$last);
    }
}

<?php
namespace FireflyTheme;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class ImageReferrer
{
    public const DEFAULT_DOMAINS = '*.hdslb.com *.bilibili.com *.myanimelist.net *.vndb.org';

    public static function domains(): array
    {
        static $domains;
        return $domains ??= preg_split('/[\s,]+/', strtolower(ff_opt('ffImageDomains',self::DEFAULT_DOMAINS,true)),
            -1, PREG_SPLIT_NO_EMPTY);
    }

    public static function attribute(string $url): string
    {
        if (!preg_match('~^(?:https?:)?//~i',trim($url))) return '';
        $host = strtolower((string)parse_url(trim($url),PHP_URL_HOST));
        if ($host === '') return '';
        foreach (self::domains() as $pattern) {
            if (preg_match('~^'.str_replace('\*','.*',preg_quote($pattern,'~')).'$~D',$host)) {
                return ' referrerpolicy="no-referrer"';
            }
        }
        return '';
    }

    public static function content(string $html): string
    {
        if (stripos($html,'<img')===false || !self::domains()) return $html;
        // Leave the authored HTML intact and skip img text in comments, attributes and raw text elements.
        $tag = <<<'REGEX'
~<!--.*?(?:-->|$)(*SKIP)(*F)|<(script|style|textarea|title|xmp|iframe|noembed|noframes)(?=[\s/>])(?:"[^"]*"|'[^']*'|[^"'>])*+>.*?(?:</\1\s*>|$)(*SKIP)(*F)|<img(?=[\s/>])(?:"[^"]*"|'[^']*'|[^"'>])*+>|</?[a-z][\w:-]*(?=[\s/>])(?:"[^"]*"|'[^']*'|[^"'>])*+>(*SKIP)(*F)~is
REGEX;
        $attribute = <<<'REGEX'
~\s+([^\s"'<>/=]+)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s"'=<>`]+)))?~
REGEX;
        return preg_replace_callback($tag, static function (array $match) use ($attribute): string {
            preg_match_all($attribute,$match[0],$attributes,PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
            $src = null;
            foreach ($attributes as $value) {
                $name = strtolower($value[1]);
                if ($name==='referrerpolicy') return $match[0];
                if ($name==='src' && $src===null) $src = $value[2] ?? $value[3] ?? $value[4] ?? '';
            }
            if ($src===null) return $match[0];
            $policy = self::attribute(html_entity_decode($src,ENT_QUOTES | ENT_HTML5,'UTF-8'));
            return substr_replace($match[0],$policy,4,0);
        },$html) ?? $html;
    }
}

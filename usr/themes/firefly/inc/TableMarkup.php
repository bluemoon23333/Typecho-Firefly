<?php
namespace FireflyTheme;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class TableMarkup
{
    public static function wrap(string $html): string
    {
        if (stripos($html, '<table') === false) return $html;

        // Work on tag offsets so the authored table and surrounding HTML keep their original bytes.
        $pattern = <<<'REGEX'
~
  <!--.*?(?:-->|$)(*SKIP)(*F)
| <(script|style|textarea|title|xmp|iframe|noembed|noframes|noscript|pre|code|template)(?=[\s/>])
      (?:"[^"]*"|'[^']*'|[^"'>])*+>.*?(?:</\1\s*>|$)(*SKIP)(*F)
| <(/?)([a-z][\w:-]*)(?=[\s/>])(?:"[^"]*"|'[^']*'|[^"'>])*+>
~isx
REGEX;
        if (!preg_match_all($pattern, $html, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) return $html;

        $tables = $insert = [];
        $wrapperEnd = null;
        foreach ($tags as [[$tag, $offset], , [$closing], [$name]]) {
            $name = strtolower($name);
            if ($name === 'table') {
                if ($closing === '') {
                    $wrapped = $wrapperEnd !== null
                        && preg_match('~^(?:\s|<!--.*?-->)*$~sD', substr($html, $wrapperEnd, $offset - $wrapperEnd));
                    $tables[] = $wrapped ? null : $offset;
                } elseif ($tables && ($start = array_pop($tables)) !== null) {
                    $end = $offset + strlen($tag);
                    $insert[$start] = ($insert[$start] ?? '').'<div class="ff-table-scroll" tabindex="0">';
                    $insert[$end] = ($insert[$end] ?? '').'</div>';
                }
            }
            $wrapperEnd = $name === 'div' && $closing === '' && self::isScrollContainer($tag)
                ? $offset + strlen($tag) : null;
        }
        if (!$insert) return $html;

        ksort($insert);
        $result = '';
        $start = 0;
        foreach ($insert as $offset => $markup) {
            $result .= substr($html, $start, $offset - $start).$markup;
            $start = $offset;
        }
        return $result.substr($html, $start);
    }

    private static function isScrollContainer(string $tag): bool
    {
        $attribute = <<<'REGEX'
~\s+([^\s"'<>/=]+)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s"'=<>`]+)))?~
REGEX;
        preg_match_all($attribute, $tag, $attributes, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        foreach ($attributes as [, $name, $double, $single, $bare]) {
            if (strcasecmp($name, 'class') !== 0) continue;
            $classes = html_entity_decode($double ?? $single ?? $bare ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
            return (bool)preg_match('~(?:^|\s)(?:ff-table-scroll|horizontal-scroll-container)(?=\s|$)~', $classes);
        }
        return false;
    }
}

<?php
namespace FireflyTheme;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class SpoilerMarkup
{
    private const INLINE = <<<'REGEX'
~
    \\. (*SKIP)(*F)
  | (?<!\x60)(?<ticks>\x60+)(?!\x60)[^\r\n]*?(?<!\x60)\k<ticks>(?!\x60) (*SKIP)(*F)
  | <!--.*?--> (*SKIP)(*F)
  | <(?<opaque>code|pre|script|style|textarea)(?=[\s/>])(?:"[^"]*"|'[^']*'|[^"'>])*+>.*?</\k<opaque>\s*> (*SKIP)(*F)
  | </?[a-z][\w:-]*(?=[\s/>])(?:"[^"]*"|'[^']*'|[^"'>])*+> (*SKIP)(*F)
  | \]\((?:\\.|"[^"]*"|'[^']*'|\([^()]*\)|[^\\()"'])*\) (*SKIP)(*F)
  | (?<!:) :spoiler (?=[\[{])
    (?<label> \[ (?: \\. | [^\[\]\\\r\n]++ | (?&label) )* \] )?
    (?<attributes> \{ (?: (?&attribute) | [ \t]+ )* \} )?
  (?(DEFINE)
    (?<attribute>
        [.#][^\s{}.#="'`<>]++
      | [\w-][\w:.-]*+ (?: [ \t]* = [ \t]* (?:"[^"\r\n]*"|'[^'\r\n]*'|[^\s{}="'`<>]++) )?
    )
  )
~ixu
REGEX;

    public static function protect(string $line, \Utils\HyperDown $parser): string
    {
        if (stripos($line, ':spoiler') === false) return $line;
        return preg_replace_callback(self::INLINE, static function (array $match) use ($parser): string {
            $text = isset($match['label']) ? substr($match['label'], 1, -1) : '';
            // An empty directive contributes no readable text or interactive stop.
            $attributes = self::attributes($match['attributes'] ?? '');
            if ($text === '') return $parser->makeHolder('<span'.$attributes.'></span>');
            return $parser->makeHolder('<span'.$attributes.'><span class="ff-spoiler-text">')
                .self::protect($text, $parser).$parser->makeHolder('</span></span>');
        }, $line) ?? $line;
    }

    private static function attributes(string $text): string
    {
        $classes = ['ff-spoiler'];
        $attributes = [];
        preg_match_all('~[.#][^\s{}.#="\']+|([\w-]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s{}]+)))?~u',
            $text, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        foreach ($matches as $match) {
            $name = $match[1] ?? null;
            $value = $match[2] ?? $match[3] ?? $match[4] ?? '';
            if ($match[0][0] === '.') $classes[] = substr($match[0], 1);
            if ($match[0][0] === '#') $attributes['id'] = substr($match[0], 1);
            if ($name === 'class') $classes[] = $value;
            if ($name === 'id' || $name === 'title') $attributes[$name] = $value;
        }
        $html = ' class="'.ff_e(implode(' ', $classes)).'"';
        foreach ($attributes as $name => $value) $html .= ' '.$name.'="'.ff_e($value).'"';
        return $html;
    }
}

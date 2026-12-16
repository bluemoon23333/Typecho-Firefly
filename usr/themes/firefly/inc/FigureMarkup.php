<?php
namespace FireflyTheme;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class FigureMarkup
{
    private const ATTRIBUTES = '(?:[^>"\']|"[^"]*"|\'[^\']*\')*';
    public const ITEM = '(?:(?<link><a\b'.self::ATTRIBUTES.'>)\s*)?(?<image><img\b'.self::ATTRIBUTES.'>)(?(link)\s*</a>)';

    private string $mark;
    private string $attribute;
    private array $titles = [];

    public function __construct()
    {
        $this->mark = 'FFIMG'.bin2hex(random_bytes(6)).'X';
        $this->attribute = ' data-'.strtolower($this->mark);
    }

    public function markImages(string $line): string
    {
        if (!str_contains($line, '![')) return $line;
        $pattern = <<<'REGEX'
~ (?<!\\)(`+)[^\r\n]*?\1(*SKIP)(*F)
| <!--.*?-->(*SKIP)(*F)
| </?[a-z][\w:-]*(?=[\s/>])(?:"[^"]*"|'[^']*'|[^"'>])*+>(*SKIP)(*F)
| (?<!\\)!\[(?<alt>(?:\\.|[^\]\\])*)\](?:
      \((?<src>(?:\\.|[^)\s\\])+)(?:[ \t]+(?:"(?<double>(?:\\.|[^"\\])*)"|'(?<single>(?:\\.|[^'\\])*)'))?[ \t]*\)
    | (?<ref>\[(?:\\.|[^\]\\])+\])
  )
~ix
REGEX;
        return preg_replace_callback($pattern, function ($match) {
            // Let HyperDown parse the URL and alt normally. Typecho 1.3.0 uses the title as the alt when a title is passed in.
            $token = $this->mark.count($this->titles);
            $this->titles[$token] = $match['double'] ?? $match['single'] ?? null;
            $destination = $match['ref'] ?? '('.$match['src'].')';
            return '!['.$match['alt'].$token.']'.$destination;
        }, $line, -1, $count, PREG_UNMATCHED_AS_NULL) ?? $line;
    }

    public function restoreImages(string $html): string
    {
        if (!str_contains($html, $this->mark)) return $html;
        $pattern = '~(<img\b[^<>]*?\salt=")([^"]*)('.$this->mark.'\d+)"(?: title="[^"]*")?~';
        return preg_replace_callback($pattern, function ($match) {
            $title = $this->titles[$match[3]] ?? null;
            $image = $match[1].$match[2].'"'.$this->attribute;
            if ($title === null) return $image;
            $title = preg_replace('~\\\\([[:punct:]])~', '$1', $title);
            return $image.' title="'.ff_e(html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8')).'"';
        }, $html) ?? $html;
    }

    private static function caption(string $image): string
    {
        preg_match('~\salt="([^"]*)"~i', $image, $alt);
        return html_entity_decode($alt[1] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private static function figure(array $match, string $caption, string $attributes = '', array $formatting = []): string
    {
        $link = $match['link'] ?? '';
        $label = ff_e($caption);
        foreach (array_reverse($formatting) as $tag) $label = '<'.$tag.'>'.$label.'</'.$tag.'>';
        return $link.'<figure'.$attributes.'>'.$match['image']
            .(trim($caption) === '' ? '' : '<figcaption>'.$label.'</figcaption>').'</figure>'
            .($link === '' ? '' : '</a>');
    }

    public static function gridItem(array $match): string
    {
        return self::figure($match, self::caption($match['image']));
    }

    public function paragraphs(string $html, bool $inline): string
    {
        if (!str_contains($html, $this->attribute)) return $html;
        if ($inline && !str_starts_with($html, '<p>')) return $this->flow($html, false) ?? $html;
        return preg_replace_callback('~<p>(.*?)</p>~s', function ($match) {
            return $this->flow($match[1], true) ?? $match[0];
        }, $html) ?? $html;
    }

    private function flow(string $html, bool $paragraph): ?string
    {
        if (!str_contains($html, $this->attribute)) return null;
        $tokens = preg_split('~(<!--.*?-->|</?[a-z][\w:-]*(?=[\s/>])'.self::ATTRIBUTES.'>)~is',
            $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        if (!$tokens) return null;

        $parts = [];
        $parents = [];
        $fragment = '';
        $hasContent = false;
        $figureAttributes = ' class="ff-photo-caption"';
        foreach ($tokens as $token) {
            if (!preg_match('~^<(/?)([a-z][\w:-]*)(?=[\s/>])~i', $token, $tag)) {
                $fragment .= $token;
                $hasContent = $hasContent || trim($token) !== '';
                continue;
            }

            $name = strtolower($tag[2]);
            if ($tag[1] === '/') {
                if (array_key_last($parents) === null || end($parents)[0] !== $name) return null;
                array_pop($parents);
            } elseif ($name === 'img') {
                $caption = str_contains($token, $this->attribute) ? self::caption($token) : '';
                $wrapper = trim($caption) === '' ? null : self::figureParents($parents);
                if ($wrapper !== null) {
                    if ($hasContent) $parts[] = [false, $fragment.self::closeTags($parents)];
                    [$link,$formatting] = $wrapper;
                    $attributes = $formatting ? $figureAttributes.' data-caption-format' : $figureAttributes;
                    $parts[] = [true, self::figure(['image'=>$token,'link'=>$link], $caption, $attributes, $formatting)];
                    $fragment = implode('', array_column($parents, 1));
                    $hasContent = false;
                    continue;
                }
                $hasContent = true;
            } elseif (in_array($name, ['br','hr','input','wbr'], true)) {
                $hasContent = true;
            } else {
                $parents[] = [$name,$token];
            }
            $fragment .= $token;
        }

        if (!$parts || $parents) return null;
        if ($hasContent) $parts[] = [false,$fragment];
        if (count($parts) === 1 && $parts[0][0]) return $parts[0][1];

        // Each run of text retains balanced inline tags and reading order around the block figures.
        $body = '';
        foreach ($parts as [$isFigure,$markup]) {
            $body .= $isFigure ? $markup : '<p>'.$markup.'</p>';
        }
        return '<div class="ff-photo-flow"'.($paragraph ? '' : ' data-inline').'>'.$body.'</div>';
    }

    private static function closeTags(array $parents): string
    {
        return implode('', array_map(static fn($tag) => '</'.$tag[0].'>', array_reverse($parents)));
    }

    private static function figureParents(array $parents): ?array
    {
        $link = '';
        $formatting = [];
        foreach ($parents as [$name,$tag]) {
            if ($name === 'a' && $link === '' && !preg_match('~\s(?:id|name)\s*=~i', $tag)) {
                $link = $tag;
            } elseif (in_array($name, ['b','del','em','i','mark','s','small','strong','sub','sup'], true)
                && $tag === '<'.$name.'>') {
                $formatting[] = $name;
            } else {
                return null;
            }
        }
        return [$link,$formatting];
    }

    public function cleanup(string $html): string
    {
        $html = str_replace($this->attribute, '', $html);
        return preg_replace('~'.$this->mark.'\d+~', '', $html) ?? $html;
    }
}

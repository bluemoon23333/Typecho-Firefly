<?php
namespace FireflyTheme;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class Ansi
{
    // Match terminal string controls before CSI so their payload does not become visible code.
    private const CONTROLS = <<<'REGEX'
~ (?: \x1b[\]PX^_] | [\x{0090}\x{0098}\x{009d}-\x{009f}] ) [^\n]*? (?: \x07 | \x1b\\ | \x{009c} | (?=\n|\z) )
| (?: \x1b\[ | \x{009b} ) ([0-?]*[\x20-\x2f]*) ([@-\x7e])
| \x1b[\x20-\x2f]*[0-\x7e]
| [\x00-\x08\x0b-\x1f\x7f-\x{009f}]
~ux
REGEX;

    public static function plain(string $source): string
    {
        return preg_replace(self::CONTROLS,'',$source) ?? $source;
    }

    public static function frameText(string $source): array
    {
        $styled = preg_replace_callback(self::CONTROLS,static function ($match) {
            $params = $match[1] ?? '';
            if (($match[2] ?? '')!=='m' || !preg_match('/^[0-9;]{0,96}$/D',$params)) return '';
            $params = array_map(static fn($value)=>(string)(int)$value,explode(';',$params));
            return "\x1b[".implode(';',$params).'m';
        },$source);
        if ($styled === null) return [$source,''];
        $plain = self::plain($styled);
        return [$plain,$plain!==$styled && strlen($styled)<=100000 ? base64_encode($styled) : ''];
    }
}

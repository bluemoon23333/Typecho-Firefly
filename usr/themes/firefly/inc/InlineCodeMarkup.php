<?php
namespace FireflyTheme;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class InlineCodeMarkup
{
    public const SPAN = '(?<![\x60\x5c])(\x60++)((?:(?!\R[ \t]*\R).)*?)(?<!\x60)\1(?!\x60)';

    public static function hasWrappedSpan(string $source): bool
    {
        if (!str_contains($source,"\n") || !str_contains($source,'`')) return false;
        preg_match_all('~'.self::SPAN.'~s',$source,$matches);
        foreach ($matches[2] as $code) {
            if (str_contains($code,"\n")) return true;
        }
        return false;
    }

    public static function joinLines(array $lines): array
    {
        if (count($lines)<2) return $lines;
        $source = implode("\n",$lines);
        $result = preg_replace_callback('~'.self::SPAN.'~s',static function (array $match): string {
            [$full,$delimiter,$code] = $match;
            if (!str_contains($code,"\n")) return $full;
            $code = str_replace("\n",' ',$code);
            if ($code[0]===' ' && str_ends_with($code,' ') && trim($code,' ')!=='') {
                $code = substr($code,1,-1);
            }
            return $delimiter.$code.$delimiter;
        },$source);
        return $result === null ? $lines : explode("\n",$result);
    }
}

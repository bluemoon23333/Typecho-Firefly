<?php
namespace FireflyTheme;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class LocaleOrder
{
    // Latin, combining marks, Greek, Cyrillic, Hangul, punctuation, Kana, Han and common symbols.
    public const RANGES = [[0x0020,0x052f],[0x1100,0x11ff],[0x2000,0x2bff],[0x3000,0x30ff],
        [0x3130,0x318f],[0x3400,0x4dbf],[0x4e00,0x9fff],[0xac00,0xd7ff],[0xff00,0xffef],[0x1f000,0x1faff]];
    private const DATA = __DIR__.'/../assets/collation/';

    public static function key(string $text): string
    {
        static $collators = [];
        $locale = \ff_locale();
        if (class_exists(\Collator::class)) {
            $collator = $collators[$locale] ??= new \Collator($locale);
            return $collator->getSortKey($text) ?: $text;
        }
        return self::portableKey($text,$locale);
    }

    private static function portableKey(string $text,string $locale): string
    {
        static $tables = [], $compositions;
        if (!array_key_exists($locale,$tables)) {
            $tables[$locale] = @file_get_contents(self::DATA.$locale.'.bin') ?: '';
        }
        $data = $tables[$locale];
        if ($data === '') return $text;
        if (preg_match('/[\p{M}\x{1100}-\x{11ff}]/u',$text)) {
            $compositions ??= json_decode(@file_get_contents(self::DATA.'compositions.json') ?: '{}',true) ?: [];
            $text = strtr($text,$compositions);
        }

        $stride = ord($data[0]);
        $primary = $secondary = $tertiary = '';
        foreach (mb_str_split($text,1,'UTF-8') as $character) {
            $code = mb_ord($character,'UTF-8');
            $index = 0;
            $key = '';
            foreach (self::RANGES as [$first,$last]) {
                if ($code < $first) break;
                if ($code <= $last) {
                    $key = rtrim(substr($data,1+($index+$code-$first)*$stride,$stride),"\0");
                    break;
                }
                $index += $last-$first+1;
            }
            if ($key === '') {
                $primary .= "\xff".pack('N',$code);
                continue;
            }
            [$letter,$accent,$case] = array_pad(explode("\x01",$key,3),3,'');
            $primary .= $letter;
            $secondary .= $accent;
            $tertiary .= $case;
        }
        return $primary."\x01".$secondary."\x01".$tertiary;
    }
}

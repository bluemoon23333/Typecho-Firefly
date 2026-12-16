<?php
namespace FireflyTheme;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class Petals
{
    public static function options($input): ?array
    {
        $defaults = ['limitTimes'=>-1,'size'=>[.5,1.1],'opacity'=>[.3,.9],'horizontal'=>[-1.7,-1.2],
            'vertical'=>[1.5,2.2],'rotation'=>.03,'fadeSpeed'=>.03,'zIndex'=>100];
        if ($input===null || $input==='') return $defaults;
        if (!is_string($input) || strlen($input)>4096) return null;
        $parsed = json_decode($input);
        if (!is_object($parsed) || array_diff_key((array)$parsed,$defaults)) return null;
        $data = (array)$parsed + $defaults;
        foreach (['size'=>[.1,4],'opacity'=>[.01,1],'horizontal'=>[-12,12],'vertical'=>[-12,12]] as $key=>[$minimum,$maximum]) {
            $range = $data[$key];
            if (!is_array($range) || count($range)!==2 || !self::between($range[0],$minimum,$maximum)
                || !self::between($range[1],$range[0],$maximum)) return null;
        }
        if (!is_int($data['limitTimes']) || $data['limitTimes']< -1 || $data['limitTimes']>1000
            || !is_int($data['zIndex']) || $data['zIndex']<1 || $data['zIndex']>200
            || !self::between($data['rotation'],-1,1) || !self::between($data['fadeSpeed'],0,$data['opacity'][0])) return null;
        return $data;
    }

    private static function between($value, float $minimum, float $maximum): bool
    {
        return (is_int($value) || is_float($value)) && $value>=$minimum && $value<=$maximum;
    }
}

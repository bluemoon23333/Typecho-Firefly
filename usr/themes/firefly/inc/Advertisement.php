<?php
namespace FireflyTheme;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class Advertisement
{
    public static function valid($ad): bool
    {
        if (!is_object($ad)) return false;
        $fields = get_object_vars($ad);
        foreach ($fields as $key=>$value) {
            $valid = match ($key) {
                'id'=>is_string($value) && preg_match('/^[a-zA-Z0-9_-]{1,48}$/D',$value)===1,
                'title'=>self::text($value,120),
                'content'=>self::text($value,1200),
                'closable'=>is_bool($value),
                'displayCount'=>is_int($value) && ($value===-1 || ($value>=1 && $value<=9999)),
                'expireDate'=>is_string($value) && ($value==='' || ArticleActivity::validDay($value)),
                'image'=>self::image($value),
                'link'=>self::link($value),
                'padding'=>self::padding($value),
                default=>false,
            };
            if (!$valid) return false;
        }
        return true;
    }

    public static function visible(object $ad): bool
    {
        $until = $ad->expireDate ?? '';
        return ($until==='' || ArticleActivity::day(\Widget\Options::alloc()->time)<=$until)
            && (trim($ad->content ?? '')!=='' || isset($ad->image) || isset($ad->link));
    }

    public static function key(object $ad): string
    {
        if (isset($ad->id)) return $ad->id;
        return substr(hash('sha256',implode("\n",[$ad->title ?? '',$ad->content ?? '',$ad->image->src ?? '',
            $ad->image->link ?? '',$ad->link->url ?? '',$ad->link->text ?? '',$ad->expireDate ?? ''])),0,32);
    }

    public static function style(object $ad): string
    {
        $padding = (array)($ad->padding ?? []);
        if (isset($padding['all'])) return 'padding:'.$padding['all'];
        return implode(';',array_map(static fn($key)=>'padding-'.$key.':'.$padding[$key],array_keys($padding)));
    }

    private static function text($value,int $length): bool
    {
        return is_string($value) && mb_strlen($value)<=$length;
    }

    private static function url($value): bool
    {
        return self::text($value,2048) && Pages::url($value)!=='';
    }

    private static function image($image): bool
    {
        return is_object($image) && !array_diff(array_keys(get_object_vars($image)),['src','alt','link','external'])
            && self::url($image->src ?? null)
            && (!property_exists($image,'alt') || self::text($image->alt,120))
            && (!property_exists($image,'link') || self::url($image->link))
            && (!property_exists($image,'external') || is_bool($image->external));
    }

    private static function link($link): bool
    {
        return is_object($link) && !array_diff(array_keys(get_object_vars($link)),['url','text','external'])
            && self::url($link->url ?? null) && self::text($link->text ?? null,120) && trim($link->text)!==''
            && (!property_exists($link,'external') || is_bool($link->external));
    }

    private static function padding($padding): bool
    {
        if (!is_object($padding)) return false;
        foreach (get_object_vars($padding) as $side=>$length) {
            if (!in_array($side,['all','top','right','bottom','left'],true) || !is_string($length)
                || !preg_match('/^(?:0|(?:[0-9]|[1-5][0-9]|6[0-4])px|[0-4](?:\.[0-9]{1,2})?rem)$/D',$length)) return false;
        }
        return true;
    }
}

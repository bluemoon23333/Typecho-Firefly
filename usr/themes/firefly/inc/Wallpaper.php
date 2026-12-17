<?php
namespace FireflyTheme;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class Wallpaper
{
    public const VISITOR_OPTIONS = [
        'waves'=>['ffWaves','ffWavesAccess','wavesAnimation','on',null,'hero'],
        'gradient'=>['ffGradient','ffGradientAccess','gradientTransition','on',null,'hero'],
        'bannerText'=>['ffBannerText','ffBannerTextAccess','wallpaperTitle','on',null,'hero'],
        'carousel'=>['ffWallpaperCarousel','ffCarouselAccess','wallpaperCarousel','off',null,'hero'],
        'wallOpacity'=>['ffWallpaperOpacity','ffWallpaperOpacityAccess','overlayOpacity','80',[0,100],'overlay'],
        'wallBlur'=>['ffWallpaperBlur','ffWallpaperBlurAccess','overlayBlur','10',[0,30],'translucent'],
        'cardOpacity'=>['ffWallpaperCardOpacity','ffCardOpacityAccess','overlayCardOpacity','60',[0,100],'translucent'],
    ];

    public static function iconLinks($value): ?array
    {
        if ($value===null || $value==='') return [];
        if (!is_string($value)) return null;
        $value = trim($value);
        if ($value==='') return [];
        if (strlen($value)>16384) return null;
        $data = json_decode($value);
        if (!is_array($data) || count($data)>8) return null;
        $links = [];
        foreach ($data as $item) {
            if (!is_object($item) || !is_string($item->name??null) || !is_string($item->url??null)
                || (property_exists($item,'showName') && !is_bool($item->showName))) return null;
            $name = trim($item->name);
            $url = trim($item->url);
            $icon = $item->icon??'link';
            if ($name==='' || mb_strlen($name)>32 || strlen($url)>2048 || !is_string($icon)
                || strlen($icon)>128 || (ff_mailto_address($url)==='' && Pages::url($url)==='')) return null;
            $links[] = ['name'=>$name,'url'=>$url,'icon'=>trim($icon),'showName'=>$item->showName??false];
        }
        return $links;
    }

    public static function preferences(): array
    {
        $settings = [];
        foreach (self::VISITOR_OPTIONS as $key=>[$option,$access,$label,$default,$range,$scope]) {
            $value = $range ? (string)self::number($option,(int)$default,...$range) : ff_opt($option,$default);
            $settings[$key] = ['value'=>$value,'allowed'=>self::visitorCan($access),'range'=>$range];
        }
        return $settings;
    }

    public static function position($value): ?string
    {
        if (!is_string($value)) return null;
        $value = trim($value);
        $part = '(?:left|right|top|bottom|center|0|-?\d{1,4}(?:\.\d{1,3})?(?:%|px|em|rem|vw|vh))';
        return preg_match('~\A'.$part.'(?: +'.$part.'){0,3}\z~D',$value) ? $value : null;
    }

    public static function playlist($value): ?array
    {
        if ($value !== null && !is_string($value)) return null;
        if (strlen($value ?? '') > 16384) return null;
        $lines = preg_split('/\R/u', trim($value ?? ''), -1, PREG_SPLIT_NO_EMPTY);
        if ($lines === false || count($lines)>11) return null;
        $urls = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') continue;
            $url = Pages::url($line);
            // A picture source must be a single URL in srcset.
            if ($url === '' || str_contains($url,',')) return null;
            $urls[$url] = $url;
        }
        return array_values($urls);
    }

    public static function videos(): array
    {
        return ff_opt('ffWallpaperVideo','off')==='on' ? (self::playlist(ff_opt('ffWallpaperVideos')) ?? []) : [];
    }

    public static function subtitleLines($value): ?array
    {
        if ($value !== null && !is_string($value)) return null;
        if (strlen($value ?? '')>8192) return null;
        $lines = preg_split('/\R/u',trim($value ?? ''),-1,PREG_SPLIT_NO_EMPTY);
        if ($lines===false) return null;
        $lines = array_values(array_filter(array_map('trim',$lines),static fn($line)=>$line!==''));
        if (count($lines)>12) return null;
        foreach ($lines as $line) {
            if (mb_strlen($line)>160) return null;
        }
        return $lines;
    }

    public static function images(): array
    {
        $images = [];
        foreach (['desktop'=>['ffBannerImage','ffDesktopSlides'],'mobile'=>['ffMobileImage','ffMobileSlides']] as $side=>[$primary,$list]) {
            $first = Pages::url(ff_opt($primary));
            $rest = self::playlist(ff_opt($list)) ?? [];
            $images[$side] = $first === '' ? $rest : array_values(array_unique(array_merge([$first],$rest)));
            $images[$side] = array_map('ff_url',$images[$side]);
        }
        if (!$images['desktop'] && !$images['mobile'] && ff_opt('ffPresetWallpaper','off')==='on') {
            $images['mobile'] = [ff_asset(AppearancePreset::MOBILE_ART)];
        }
        if (!$images['desktop']) $images['desktop'] = [ff_asset('meadow.webp')];
        if (!$images['mobile']) $images['mobile'] = $images['desktop'];
        return $images;
    }

    public static function fullscreenLayout(): string
    {
        $saved = ff_opt('ffFullscreenLayout',ff_opt('ffWallpaper') === 'fullscreen' ? 'hero' : 'classic');
        return $saved === 'hero' ? 'hero' : 'classic';
    }

    public static function visitorCan(string $option): bool
    {
        return ff_opt('ffSettings','off')==='on' && ff_opt($option,'off')==='on';
    }

    public static function number(string $key, int $default, int $minimum, int $maximum): int
    {
        return max($minimum,min($maximum,(int)ff_opt($key,(string)$default)));
    }
}

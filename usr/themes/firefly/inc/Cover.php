<?php
namespace FireflyTheme;

use Typecho\Config;
use Typecho\Db;
use Widget\Options;
use Widget\Upload;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class Cover
{
    private static function enabled($entry, string $field, string $setting, string $default): bool
    {
        $value = ff_field($entry,$field);
        return $value==='on' || ($value!=='off' && ff_opt($setting,$default)==='on');
    }

    public static function detail($entry, bool $asWallpaper = false): array
    {
        if (!$entry->is('single') || $entry->hidden || !self::enabled($entry,'ff_cover_in_post','ffCoverInPost','on')) return [];
        $replace = (ff_opt('ffWallpaper','banner')!=='none' || Wallpaper::visitorCan('ffWallpaperAccess'))
            && self::enabled($entry,'ff_cover_wallpaper','ffCoverWallpaper','off');
        return $replace===$asWallpaper ? self::sources($entry,false,true) : [];
    }

    public static function wallHeading($entry): bool
    {
        if (!$entry->is('post') || $entry->hidden) return false;
        return match (ff_opt('ffCoverOverlay','off')) {
            'wallpaper' => ff_opt('ffWallpaper','banner')!=='none' || Wallpaper::visitorCan('ffWallpaperAccess'),
            'on' => (bool)self::detail($entry,asWallpaper:true),
            default => false,
        };
    }

    public static function published($entry): bool
    {
        return !$entry->hidden && in_array($entry->type,['post','page'],true) && $entry->status==='publish'
            && (string)$entry->password==='' && (int)$entry->created<Options::alloc()->time
            && !in_array($entry->template,Pages::disabled(),true);
    }

    public static function sources($entry, bool $forSharing = false, bool $authorizedSingle = false): array
    {
        if (!self::published($entry) && ($forSharing || !$authorizedSingle || $entry->hidden)) return [];
        $value = ff_field($entry,'ff_cover');
        if ($value==='api') {
            if ($forSharing || ff_opt('ffCoverRandom','off')!=='on') return [];
            $urls = self::urls(ff_opt('ffCoverSources')) ?? [];
            if (!$urls || ff_opt('ffCoverSeed','off')!=='on') return $urls;
            return self::seededUrls($urls, rawurldecode((string)$entry->slug));
        }
        if (preg_match('/^attachment:([1-9][0-9]{0,9})$/D',$value,$match)) {
            $url = self::attachment((int)$match[1],$authorizedSingle && !$forSharing ? (int)$entry->cid : 0);
        } else {
            $url = ff_url($value);
        }
        return $url!=='' ? [$url] : [];
    }

    private static function seededUrls(array $urls, string $slug): array
    {
        // Firefly's JavaScript hash uses signed 32-bit arithmetic over UTF-16 code units.
        $hash = 0;
        foreach (unpack('v*',mb_convert_encoding($slug,'UTF-16LE','UTF-8')) as $code) {
            $hash = fmod($hash * 31 + $code, 4294967296);
        }
        $seed = sprintf('%.0f',$hash >= 2147483648 ? 4294967296 - $hash : $hash);
        if ($seed==='0') return $urls;
        return array_map(static function (string $url) use ($seed): string {
            [$address,$fragment] = array_pad(explode('#',$url,2),2,null);
            return $address.(str_contains($address,'?') ? '&' : '?').'v='.$seed
                .($fragment===null ? '' : '#'.$fragment);
        },$urls);
    }

    public static function urls($value): ?array
    {
        if ($value===null || $value==='') return [];
        if (!is_string($value) || strlen($value)>8192) return null;
        $rows = preg_split('/\R/u',trim($value),-1,PREG_SPLIT_NO_EMPTY);
        if ($rows===false || count($rows)>8) return null;
        $urls = [];
        foreach ($rows as $row) {
            if (trim($row)==='') continue;
            $url = Pages::url($row);
            if ($url==='') return null;
            $urls[$url] = $url;
        }
        return array_values($urls);
    }

    private static function attachment(int $cid,int $authorizedParent): string
    {
        static $resolved = [];
        $key = $cid.':'.$authorizedParent;
        if (isset($resolved[$key])) return $resolved[$key];
        $db = Db::get();
        $row = $db->fetchRow($db->select('a.text','a.parent','p.status','p.password','p.created','p.type','p.template')
            ->from('table.contents AS a')->join('table.contents AS p','a.parent = p.cid',Db::LEFT_JOIN)
            ->where('a.cid = ?',$cid)->where('a.type = ?','attachment')->limit(1));
        if (!$row || ((int)$row['parent']!==0 && (int)$row['parent']!==$authorizedParent && (
            $row['status']!=='publish' || (string)$row['password']!=='' || (int)$row['created']>=Options::alloc()->time
            || !in_array($row['type'],['post','page'],true) || in_array($row['template'],Pages::disabled(),true)
        ))) return $resolved[$key] = '';
        $data = json_decode($row['text'] ?? '',true);
        if (!is_array($data) || !is_string($data['path'] ?? null) || !in_array(strtolower((string)($data['type'] ?? '')),
            ['jpg','jpeg','png','gif','webp','avif','bmp'],true)) return $resolved[$key] = '';
        return $resolved[$key] = Pages::url(Upload::attachmentHandle(new Config($data)));
    }

    public static function image(array $sources, string $class = '', string $loading = 'lazy', $entry = null): string
    {
        if (!$sources) return '';
        $default = ff_asset('share-default.jpg');
        $fallback = ff_url(ff_opt('ffCoverFallback')) ?: $default;
        $urls = array_values(array_unique([...$sources,$fallback,$default]));
        $media = self::media($entry,$urls[0]);
        $palette = $media['palette'] ?? '';
        $style = '';
        if (preg_match('/^[a-f0-9]{18}$/D',$palette)) {
            [$first,$middle,$last] = str_split($palette,6);
            $style = ' style="--cover-gradient:linear-gradient(135deg,#'.$first.' 0%,#'.$middle.' 50%,#'.$last.' 100%)"';
        }
        $showLoading = ff_opt('ffCoverLoading','off')==='on';
        $autoSizes = $media && $loading==='lazy';
        $dimensions = $media ? ' width="'.$media['width'].'" height="'.$media['height'].'"' : '';
        $image = '<img class="'.ff_e($class).'"'.ImageReferrer::attribute($urls[0]).' src="'.ff_e($urls[0]).'" alt="" loading="'.ff_e($loading)
            .'" decoding="async" data-cover-sources="'.ff_e(json_encode($urls,JSON_INVALID_UTF8_SUBSTITUTE))
            .'"'.($autoSizes ? ' sizes="auto"' : '').$dimensions.'>';
        if ($media) {
            $sizes = $class==='entry-cover' ? '(max-width: 767px) 94vw, (max-width: 1279px) 72vw, 828px'
                : '(max-width: 767px) 92vw, (max-width: 1279px) 42vw, 380px';
            if ($autoSizes) $sizes = 'auto, '.$sizes;
            $preview = array_key_exists('palette',$media) ? '' : ' data-cover-preview="'.ff_e($media['preview']).'"';
            $picture = '<picture class="ff-cover-picture"'.$preview.'>';
            foreach ($media['sources'] as $format=>$srcset) {
                $picture .= '<source type="image/'.ff_e($format).'" srcset="'.ff_e($srcset).'" sizes="'.$sizes.'">';
            }
            $image = $picture.$image.'</picture>';
        }
        return '<span class="ff-cover-frame"'.($media || str_starts_with($urls[0],'/') ? ' data-cover-site-image' : '').$style.'>'
            .$image.($showLoading ? '<span class="ff-cover-spinner" aria-hidden="true"><span></span></span>' : '')
            .'<span class="ff-cover-error" hidden><span>'.ff_e(ff_t('imageLoadError')).'</span></span></span>';
    }

    private static function media($entry, string $original): ?array
    {
        $lookup = ff_capabilities()['pictures'] ?? null;
        if ($entry && self::published($entry) && ff_opt('ffMediaVariants','on')==='on' && is_callable($lookup)) {
            $picture = $lookup([$original])[$original] ?? null;
            if ($picture && ff_opt('ffMediaLibrary','off')==='on') return $picture;
        }
        $provider = ff_capabilities()['media'] ?? null;
        if (!$entry || !is_callable($provider) || !self::published($entry) || ff_opt('ffMediaVariants','on')!=='on'
            || !preg_match('/^attachment:([1-9][0-9]{0,9})$/D',ff_field($entry,'ff_cover'),$match)) return null;
        return $provider((int)$match[1],(int)$entry->cid,$original);
    }
}

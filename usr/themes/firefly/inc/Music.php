<?php
namespace FireflyTheme;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class Music
{
    public const MODES = ['list'=>'musicLoopList','one'=>'musicLoopOne','random'=>'musicShuffle'];
    public const METING_SERVERS = ['netease'=>'网易云音乐','tencent'=>'QQ 音乐','kugou'=>'酷狗音乐','xiami'=>'虾米音乐','baidu'=>'百度音乐','kuwo'=>'酷我音乐'];
    public const METING_TYPES = ['playlist'=>'歌单','song'=>'单曲','album'=>'专辑','search'=>'搜索','artist'=>'艺人'];
    public const METING_API = 'https://api.i-meto.com/meting/api?server=:server&type=:type&id=:id&r=:r';
    public const METING_FALLBACKS = "https://api.injahow.cn/meting/?server=:server&type=:type&id=:id\nhttps://api.moeyao.cn/meting/?server=:server&type=:type&id=:id";
    private static bool $renderedView = false;

    public static function parse($raw): ?array
    {
        if (!is_string($raw) || strlen($raw)>262144) return null;
        if (trim($raw)==='') return [];
        $list = json_decode($raw,false,8);
        if (!is_array($list) || count($list)>200) return null;
        $tracks = [];
        foreach ($list as $value) {
            if (!is_object($value) || array_diff(array_keys((array)$value),['name','artist','url','cover','lrc'])) return null;
            $name = self::text($value->name ?? '',160);
            $artist = self::text($value->artist ?? '',160);
            $url = self::url($value->url ?? '');
            $cover = self::url($value->cover ?? '');
            $lrc = self::text($value->lrc ?? '',131072);
            if ($name===null || $name==='' || !$url || $artist===null || $cover===null || $lrc===null) return null;
            $lrcUrl = '';
            if ($lrc!=='' && !preg_match('/\[\d{1,3}:\d{1,2}(?:[.:]\d{1,3})?\]/',$lrc)) {
                $lrcUrl = self::url($lrc);
                if (!$lrcUrl) return null;
                $lrc = '';
            }
            $tracks[] = compact('name','artist','url','cover','lrc','lrcUrl');
        }
        return $tracks;
    }

    private static function text($text, int $limit): ?string
    {
        return is_string($text) && mb_strlen($text)<=$limit && !str_contains($text,"\0") ? trim($text) : null;
    }

    private static function url($value): ?string
    {
        if (!is_string($value) || strlen($value)>2048) return null;
        return trim($value)==='' ? '' : (ff_url($value) ?: null);
    }

    public static function tracks(): array
    {
        static $tracks;
        if ($tracks !== null) return $tracks;
        $playlist = ff_opt('ffMusicPlaylist','',true);
        if (trim($playlist)==='' && ff_opt('ffMusicSource','local')==='local' && ff_opt('ffPresetTrack','off')==='on') {
            return $tracks = [[
                'name'=>AppearancePreset::SAMPLE_NAME, 'artist'=>'Firefly for Typecho',
                'url'=>ff_asset(AppearancePreset::SAMPLE_AUDIO), 'cover'=>ff_asset(AppearancePreset::MOBILE_ART),
                'lrc'=>'','lrcUrl'=>'',
            ]];
        }
        return $tracks = self::parse($playlist) ?? [];
    }

    public static function metingTemplate($value): bool
    {
        if (!is_string($value)) return false;
        $value = trim($value);
        if ($value==='') return true;
        $sample = strtr($value,[':server'=>'netease',':type'=>'playlist',':id'=>'1',':auth'=>'token',':r'=>'0']);
        return (bool)self::url($sample) && !parse_url($sample,PHP_URL_USER)
            && !parse_url($sample,PHP_URL_PASS) && !str_contains($sample,'#');
    }

    public static function metingFallbacks($value): ?array
    {
        if (!is_string($value) || strlen($value)>8192) return null;
        $items = preg_split('/\R/u',trim($value),-1,PREG_SPLIT_NO_EMPTY);
        if ($items===false || count($items)>4) return null;
        $items = array_values(array_unique(array_filter(array_map('trim',$items))));
        foreach ($items as $item) {
            if (!self::metingTemplate($item)) return null;
        }
        return $items;
    }

    private static function meting(): ?array
    {
        if (ff_opt('ffMusicSource','local')!=='meting') return null;
        $id = self::text(ff_opt('ffMetingId','',true),200);
        $api = trim(ff_opt('ffMetingApi',self::METING_API)) ?: self::METING_API;
        $server = ff_opt('ffMetingServer','netease');
        $type = ff_opt('ffMetingType','playlist');
        if ($id===null || $id==='' || !self::metingTemplate($api)
            || !isset(self::METING_SERVERS[$server],self::METING_TYPES[$type])) return null;
        $fallbacks = self::metingFallbacks(ff_opt('ffMetingFallbackApis',self::METING_FALLBACKS,true)) ?? [];
        $auth = self::text(ff_opt('ffMetingPublicAuth','',true),256) ?? '';
        return compact('server','type','id','api','fallbacks','auth');
    }

    public static function enabled(string $position): bool
    {
        return ff_opt('ffMusic'.$position,'on')==='on' && (self::tracks()!==[] || self::meting()!==null);
    }

    public static function viewId(string $placement): string
    {
        self::$renderedView = true;
        return 'ff-music-'.$placement;
    }

    public static function hasViews(): bool
    {
        return self::$renderedView;
    }

    public static function config(): array
    {
        $labels = ['music'=>'music','noSongs'=>'musicNoSongs','noPlaying'=>'musicNoPlaying',
            'play'=>'musicPlay','pause'=>'musicPause','mode'=>'musicPlayMode','error'=>'musicError',
            'skipping'=>'musicSkippingFailedTrack','noPlayable'=>'musicNoPlayableTracks',
            'loading'=>'musicLoadingPlaylist','unavailable'=>'musicPlaylistUnavailable','fallback'=>'musicLocalFallback',
            'retry'=>'musicRetryPlaylist',
            'noLyrics'=>'musicNoLyrics','loadingLyrics'=>'musicLoadingLyrics','failedLyrics'=>'musicFailedLyrics',...self::MODES];
        $mode = ff_opt('ffMusicMode','list');
        return ['tracks'=>self::tracks(),'meting'=>self::meting(),'labels'=>array_map('ff_t',$labels),
            'volume'=>max(0,min(100,(int)ff_opt('ffMusicVolume','70'))),
            'mode'=>isset(self::MODES[$mode]) ? $mode : 'list',
            'lyrics'=>ff_opt('ffMusicLyrics','off')==='on'];
    }
}

<?php
namespace FireflyTheme;

use Typecho\Request;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class Analytics
{
    public const IDS = [
        'ffAnalyticsGa'=>'/^G-[A-Z0-9]{4,20}$/iD',
        'ffAnalyticsClarity'=>'/^[A-Z0-9]{3,32}$/iD',
        'ffAnalyticsUmami'=>'/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/iD',
        'ffAnalyticsLa'=>'/^[A-Z0-9_-]{3,64}$/iD',
        'ffAnalyticsLaCk'=>'/^[A-Z0-9_-]{3,64}$/iD',
    ];
    public const URLS = [
        'ffAnalyticsUmamiScript'=>'https://cloud.umami.is/script.js',
        'ffAnalyticsUmamiRecorder'=>'https://cloud.umami.is/recorder.js',
        'ffAnalyticsLaScript'=>'https://sdk.51.la/js-sdk-pro.min.js',
    ];

    public static function id(string $key, $value): string
    {
        return is_string($value) && preg_match(self::IDS[$key],trim($value)) ? trim($value) : '';
    }

    public static function url($value): string
    {
        if (!is_string($value)) return '';
        $url = ff_url($value);
        if ($url==='' || parse_url($url,PHP_URL_USER)!==null || parse_url($url,PHP_URL_PASS)!==null) return '';
        return $url;
    }

    public static function config(): array
    {
        static $config;
        if ($config!==null) return $config;
        $config = [];
        if (ff_opt('ffAnalytics','on')!=='on') return $config;
        $ids = [];
        foreach (self::IDS as $key=>$_) $ids[$key] = self::id($key,ff_opt($key));
        $scripts = [];
        foreach (self::URLS as $key=>$default) $scripts[$key] = self::url(ff_opt($key,$default)) ?: $default;
        if ($ids['ffAnalyticsGa']) $config['google'] = ['id'=>strtoupper($ids['ffAnalyticsGa'])];
        if ($ids['ffAnalyticsClarity']) $config['clarity'] = ['id'=>$ids['ffAnalyticsClarity']];
        if ($ids['ffAnalyticsUmami']) {
            $replay = ff_opt('ffAnalyticsUmamiReplay','off')==='on';
            $mask = ff_opt('ffAnalyticsUmamiMask','strict');
            $config['umami'] = [
                'id'=>strtolower($ids['ffAnalyticsUmami']),
                'script'=>$scripts['ffAnalyticsUmamiScript'],
                'outbound'=>ff_opt('ffAnalyticsUmamiOutbound','on')==='on',
                'performance'=>ff_opt('ffAnalyticsUmamiVitals','off')==='on',
                'replay'=>$replay ? [
                    'script'=>$scripts['ffAnalyticsUmamiRecorder'],
                    'mask'=>$mask==='moderate' ? 'moderate' : 'strict',
                    'sample'=>max(0,min(100,(int)ff_opt('ffAnalyticsUmamiSample','15')))/100,
                    'duration'=>max(1000,min(3600000,(int)ff_opt('ffAnalyticsUmamiDuration','300000'))),
                    'block'=>mb_substr(trim(ff_opt('ffAnalyticsUmamiBlock','',true)),0,240),
                ] : null,
            ];
        }
        if ($ids['ffAnalyticsLa']) {
            $config['la'] = [
                'id'=>$ids['ffAnalyticsLa'],
                'ck'=>$ids['ffAnalyticsLaCk'] ?: $ids['ffAnalyticsLa'],
                'script'=>$scripts['ffAnalyticsLaScript'],
                'events'=>ff_opt('ffAnalyticsLaEvents','off')==='on',
                'record'=>ff_opt('ffAnalyticsLaRecord','off')==='on',
            ];
        }
        return $config;
    }

    public static function eligible($archive): bool
    {
        $request = Request::getInstance();
        return self::config()!==[] && $request->isGet()
            && !str_contains($request->getRequestUrl(),'?') && ShareMetadata::indexable($archive);
    }
}

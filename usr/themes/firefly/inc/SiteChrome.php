<?php
namespace FireflyTheme;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class SiteChrome
{
    public static bool $commentsAvailable = false;
    public const FONTS = ['system'=>'系统默认','zen'=>'Zen Maru Gothic','inter'=>'Inter','jetbrains'=>'JetBrains Mono'];

    public static function fontStyles(): string
    {
        $enabled = ff_opt('ffCustomFonts','on')==='on';
        $mono = 'ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,"Liberation Mono","Courier New",monospace';
        $bundled = [
            'zen'=>'"Zen Maru Gothic","Zen Maru Gothic fallback: Arial","Zen Maru Gothic fallback: Arial Bold",sans-serif',
            'inter'=>'Inter,"Inter fallback: Arial","Inter fallback: Arial Bold",sans-serif',
            'jetbrains'=>'"JetBrains Mono","JetBrains Mono fallback: Courier New",'.$mono,
        ];
        $body = $enabled ? ($bundled[ff_opt('ffBodyFont','system')] ?? '') : '';
        $styles = $body==='' ? '' : ';--ff-body-font:'.$body;
        foreach (['title'=>['ffBannerTitleFont','zen'],'subtitle'=>['ffBannerSubFont','inter'],
            'nav'=>['ffNavFont','inherit'],'code'=>['ffCodeFont','jetbrains']] as $area=>[$key,$default]) {
            $choice = $enabled ? ff_opt($key,$default) : 'system';
            $fallback = $area==='code' ? $mono : 'system-ui,sans-serif';
            $styles .= ';--ff-'.$area.'-font:'.match ($choice) {
                'inherit'=>$area==='code' ? $fallback : 'var(--ff-body-font,system-ui,sans-serif)',
                default=>$bundled[$choice] ?? $fallback,
            };
        }
        return $styles;
    }

    public static function licenseIcon(string $name): string
    {
        $name = mb_strtolower($name);
        return match (true) {
            (bool)preg_match('~cc0|creative commons zero~u',$name)=>'fa7-brands:creative-commons-zero',
            (bool)preg_match('~public domain|公共领域~u',$name)=>'fa7-brands:creative-commons-pd',
            (bool)preg_match('~^cc($|[\s-])|creative commons|知识共享~u',$name)=>'fa7-brands:creative-commons',
            (bool)preg_match('~\b(mit|apache|bsd|isc|mpl|gpl|lgpl|agpl|mulanpsl|unlicense)\b~u',$name)=>'fa7-brands:osi',
            default=>'fa7-regular:copyright',
        };
    }

    public static function defaultArticleLicense(): array
    {
        $name = ff_opt('ffArticleLicense','on')==='on' ? trim(ff_opt('ffArticleLicenseName')) : '';
        return [$name,$name!=='' ? ff_url(ff_opt('ffArticleLicenseUrl')) : ''];
    }

    public static function version(): string
    {
        static $version;
        return $version ??= \Typecho\Plugin::parseInfo(dirname(__DIR__).'/index.php')['version'];
    }

    public static function links($value): ?array
    {
        if ($value===null || $value==='') return [];
        if (!is_string($value) || strlen($value)>8192) return null;
        $lines = preg_split('/\R/u',trim($value),-1,PREG_SPLIT_NO_EMPTY);
        if ($lines===false || count($lines)>12) return null;
        $links = [];
        foreach ($lines as $line) {
            if (trim($line)==='') continue;
            $parts = explode('|',$line,3);
            $label = trim($parts[0]);
            $url = Pages::url($parts[1] ?? '');
            if ($label==='' || mb_strlen($label)>120 || $url==='') return null;
            $icon = trim($parts[2] ?? '');
            if ($icon!=='' && !Pages::url($icon) && !preg_match('/^[a-z0-9-]+(?::[a-z0-9-]+)?$/iD',$icon)) return null;
            $links[] = ['label'=>$label,'url'=>$url,'icon'=>$icon];
        }
        return $links;
    }

    public static function domain(string $site): string
    {
        $url = parse_url($site);
        return ($url['host'] ?? '').(isset($url['port']) ? ':'.$url['port'] : '').rtrim($url['path'] ?? '', '/');
    }
}

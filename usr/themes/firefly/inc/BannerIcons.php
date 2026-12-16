<?php
namespace FireflyTheme;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class BannerIcons
{
    private const LEGACY = [
        'github'=>'bannerGitHub', 'email'=>'bannerEmail', 'favorite'=>'favorite', 'rss'=>'rss-feed',
    ];

    public static function render(string $name): string
    {
        if (isset(self::LEGACY[$name])) return ff_layout_icon(self::LEGACY[$name]);
        if (!preg_match('~\A([a-z0-9-]+):([a-z0-9-]+)\z~', $name, $parts)) return ff_layout_icon('link');
        [, $collection, $icon] = $parts;
        $data = self::read($collection, $icon);
        if ($data===null || count($data)!==4) return ff_layout_icon('link');
        [$viewBox, $width, $height, $body] = $data;
        if (str_contains($body, 'FF_BANNER_ICON_')) {
            static $instance = 0;
            $body = str_replace('FF_BANNER_ICON_', 'ff-banner-icon-'.(++$instance).'-', $body);
        }
        return '<svg class="ff-iconify" aria-hidden="true" focusable="false" viewBox="'.ff_e($viewBox)
            .'" width="'.ff_e($width).'" height="'.ff_e($height).'" data-icon="'.ff_e($name).'">'.$body.'</svg>';
    }

    private static function read(string $collection, string $icon): ?array
    {
        // Reuse the source data, keeping SVG fragment IDs unique per render.
        static $indexes = [], $icons = [];
        if (isset($icons[$collection][$icon])) return $icons[$collection][$icon];
        $path = __DIR__.'/../assets/banner-icons/'.$collection;
        // sync-banner-icons.mjs writes a flat map of ASCII names to byte offsets.
        // Only a few keys are used per page, so keep the large index as a string.
        $index = $indexes[$collection] ??= @file_get_contents($path.'.index.json') ?: '';
        $key = '"'.$icon.'"';
        $position = strpos($index,$key);
        if ($position===false || !preg_match('~\G\s*:\s*([0-9]+)\s*[,}]~',$index,$match,0,$position+strlen($key))) return null;
        $offset = (int)$match[1];
        $file = @fopen($path.'.jsonl', 'rb');
        if (!$file) return null;
        $row = fseek($file, $offset) === 0 ? fgets($file) : false;
        fclose($file);
        $data = $row === false ? null : json_decode($row, true);
        if (!is_array($data)) return null;
        return $icons[$collection][$icon] = $data;
    }
}

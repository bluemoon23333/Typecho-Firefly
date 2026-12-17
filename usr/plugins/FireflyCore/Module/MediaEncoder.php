<?php
namespace TypechoPlugin\FireflyCore\Module;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

/** Decode once per attachment. Never hand a worker a URL or a user-selected output path. */
final class MediaEncoder
{
    private static function widths(): array
    {
        $options = \Widget\Options::alloc();
        $input = preg_split('/[\s,，]+/u',trim((string)$options->ffMediaWidths));
        $widths = [];
        foreach ($input ?: [] as $value) {
            if (ctype_digit($value) && $value>=64 && $value<=4096) $widths[] = (int)$value;
        }
        if (!$widths || count($widths)>8) $widths = [480,828,1280,1600];
        sort($widths);
        return $widths;
    }

    public static function includesMaster(int $width): bool
    {
        return $width<=max(self::widths());
    }

    public static function recipe(int $width): array
    {
        $widths = array_map(static fn($size)=>min($size,$width),self::widths());
        $formats = [];
        foreach (Media::formats() as $format) {
            $quality = Media::quality($format) ?? ($format==='avif' ? 52 : 82);
            foreach (array_unique($widths) as $size) {
                // A full-width WebP already exists. Never re-encode it as a thumbnail.
                if ($format==='webp' && $size===$width) continue;
                $formats[$format][$size] = $quality;
            }
        }
        return $formats;
    }

    public static function inspect(string $path): array
    {
        $size = @filesize($path);
        $info = @getimagesize($path);
        if (!$size || !$info || !in_array($info[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP,IMAGETYPE_AVIF],true)) {
            throw new \RuntimeException('文件损坏或格式不支持');
        }
        $pixels = $info[0]*$info[1];
        if ($size>64*1024*1024 || $pixels>48000000) throw new \RuntimeException('超过 64 MiB 或 4800 万像素');
        $limit = strtolower(trim((string)ini_get('memory_limit')));
        $bytes = (int)$limit * (['g'=>1073741824,'m'=>1048576,'k'=>1024][substr($limit,-1)] ?? 1);
        if ($bytes>0 && memory_get_usage(true)+$size*2+$pixels*14+16777216>$bytes) {
            throw new \RuntimeException('PHP 内存不足，请提高 memory_limit');
        }
        return $info;
    }

    public static function decode(string $path, array $info): \GdImage
    {
        if (!function_exists('imagecreatefromstring') || !function_exists('imagewebp') || !Media::formats()) {
            throw new \RuntimeException('GD 缺少 WebP 或所选格式支持');
        }
        $data = @file_get_contents($path);
        if (!$data) throw new \RuntimeException('无法读取图片');
        if (($info[2]===IMAGETYPE_WEBP && substr($data,12,4)==='VP8X' && (ord($data[20]) & 2))
            || ($info[2]===IMAGETYPE_PNG && strpos($data,'acTL')!==false && strpos($data,'acTL')<strpos($data,'IDAT'))
            || ($info[2]===IMAGETYPE_AVIF && str_contains(substr($data,0,128),'avis'))) {
            throw new \DomainException('跳过动画图片');
        }
        $image = @imagecreatefromstring($data);
        if (!$image) throw new \RuntimeException('GD 无法解码原图');
        // GD ignores EXIF orientation. Refuse to discard a possibly rotated original without EXIF support.
        if ($info[2]===IMAGETYPE_JPEG && str_contains($data,"Exif\0\0")) {
            if (!function_exists('exif_read_data')) throw new \RuntimeException('带 EXIF 的照片需要 PHP exif 扩展');
            $orientation = (int)(@exif_read_data($path)['Orientation'] ?? 1);
            if (in_array($orientation,[2,4,5,7],true)) imageflip($image,IMG_FLIP_HORIZONTAL);
            $angle = match ($orientation) {3,4=>180,5,8=>90,6,7=>-90,default=>0};
            if ($angle) $image = imagerotate($image,$angle,0);
        }
        if (!imageistruecolor($image)) imagepalettetotruecolor($image);
        imagealphablending($image,false);
        imagesavealpha($image,true);
        return $image;
    }

    /** Publish only complete, decodable files. Never overwrite an existing upload. */
    public static function write(\GdImage $image, int $width, string $format, int $quality, string $path): int
    {
        $height = max(1,(int)round(imagesy($image)*$width/imagesx($image)));
        $scaled = $image;
        if ($width!==imagesx($image)) {
            $scaled = imagecreatetruecolor($width,$height);
            imagealphablending($scaled,false);
            imagesavealpha($scaled,true);
            if (!imagecopyresampled($scaled,$image,0,0,0,0,$width,$height,imagesx($image),imagesy($image))) {
                throw new \RuntimeException('缩放失败');
            }
        }
        $temp = @tempnam(dirname($path),'ff-');
        if (!$temp) throw new \RuntimeException('上传目录不可写');
        try {
            $ok = $format==='webp' ? @imagewebp($scaled,$temp,$quality) : @imageavif($scaled,$temp,$quality,7);
            unset($scaled);
            $check = $ok ? @getimagesize($temp) : false;
            $decoded = $check ? @imagecreatefromstring(file_get_contents($temp)) : false;
            if (!$decoded || $check['mime']!=='image/'.$format || imagesx($decoded)!==$width || imagesy($decoded)!==$height) {
                throw new \RuntimeException('生成或校验 '.$width.'px '.$format.' 失败');
            }
            unset($decoded);
            $length = filesize($temp);
            $out = @fopen($path,'xb');
            if (!$out) throw new \RuntimeException('目标文件已存在或目录不可写');
            try {
                $written = @fwrite($out,file_get_contents($temp));
            } finally {
                fclose($out);
            }
            if ($written!==$length || @hash_file('sha256',$temp)!==@hash_file('sha256',$path)) {
                @unlink($path);
                throw new \RuntimeException('写入校验失败');
            }
            return $length;
        } finally {
            @unlink($temp);
        }
    }
}

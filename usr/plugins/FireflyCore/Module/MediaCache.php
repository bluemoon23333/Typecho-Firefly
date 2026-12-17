<?php
namespace TypechoPlugin\FireflyCore\Module;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class MediaCache
{
    private const MAX_BYTES = 24 * 1024 * 1024;
    private const MAX_PIXELS = 12000000;
    private const MAX_CACHE = 96 * 1024 * 1024;
    private const LIFETIME = 604800;

    public static function directory(): ?string
    {
        $directory = defined('__FIREFLY_MEDIA_CACHE_DIR__') ? (string)__FIREFLY_MEDIA_CACHE_DIR__
            : rtrim(sys_get_temp_dir(),'/\\').'/firefly-media-'.substr(hash('sha256',__TYPECHO_ROOT_DIR__),0,24);
        if (is_link($directory)) return null;
        if (!is_dir($directory) && !@mkdir($directory,0700,true) && !is_dir($directory)) return null;
        $path = realpath($directory);
        $webRoot = realpath(__TYPECHO_ROOT_DIR__) ?: __TYPECHO_ROOT_DIR__;
        if (!$path || self::contains($webRoot,$path) || !is_writable($path)) return null;
        return $path;
    }

    public static function contains(string $root, string $path): bool
    {
        $root = rtrim(str_replace('\\','/',$root),'/');
        $path = rtrim(str_replace('\\','/',$path),'/');
        if (DIRECTORY_SEPARATOR==='\\') [$root,$path] = [strtolower($root),strtolower($path)];
        return $path===$root || str_starts_with($path,$root.'/');
    }

    public static function source(string $path): ?array
    {
        $bytes = @filesize($path);
        if (!$bytes || $bytes>self::MAX_BYTES || !function_exists('imagecreatefromstring')) return null;
        $info = @getimagesize($path);
        if (!$info || $info[0]*$info[1]>self::MAX_PIXELS || !in_array($info[2],
            [IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP,IMAGETYPE_AVIF],true)) return null;
        $hash = @hash_file('sha256',$path);
        if (!$hash) return null;
        $mime = $info['mime'];
        return ['path'=>$path,'width'=>$info[0],'height'=>$info[1],'hash'=>$hash,'mime'=>$mime,'bytes'=>$bytes];
    }

    public static function formats(): array
    {
        $formats = [];
        if (function_exists('imageavif')) $formats[] = 'avif';
        if (function_exists('imagewebp')) $formats[] = 'webp';
        return $formats;
    }

    private static function hasMemory(array $source, int $width, int $height): bool
    {
        $limit = strtolower(trim((string)ini_get('memory_limit')));
        if ($limit==='-1') return true;
        $factor = ['g'=>1073741824,'m'=>1048576,'k'=>1024][substr($limit,-1)] ?? 1;
        $needed = $source['bytes']+$source['width']*$source['height']*8+$width*$height*8+8*1048576;
        return memory_get_usage(true)+$needed < (float)$limit*$factor;
    }

    public static function variant(array $source, int $width, string $format, ?int $quality = null): ?string
    {
        $base = 'resize:1|'.$source['hash'].'|'.$width.'|'.$format;
        $key = hash('sha256',$quality===null ? $base : $base.'|'.$quality);
        return self::remember($key,$format,static function (string $path) use ($source,$width,$format,$quality): bool {
            $width = min($width,$source['width']);
            $height = max(1,(int)round($width*$source['height']/$source['width']));
            $original = self::decode($source,$width,$height);
            if (!$original) return false;
            $scaled = imagecreatetruecolor($width,$height);
            if (!$scaled) return false;
            imagealphablending($scaled,false);
            imagesavealpha($scaled,true);
            if (!imagecopyresampled($scaled,$original,0,0,0,0,$width,$height,imagesx($original),imagesy($original))) return false;
            return $format==='avif' ? @imageavif($scaled,$path,$quality ?? 52,8)
                : @imagewebp($scaled,$path,$quality ?? ($width<=32 ? 45 : 81));
        });
    }

    public static function coverPalette(array $source): ?string
    {
        $key = hash('sha256','cover-palette:1|'.$source['hash']);
        $path = self::remember($key,'lqip',static function (string $path) use ($source): bool {
            $original = self::decode($source,2,2);
            if (!$original) return false;
            $palette = self::palette($original);
            if (!$palette) return false;
            return @file_put_contents($path,$palette)===18;
        });
        $palette = $path ? @file_get_contents($path,false,null,0,19) : false;
        return is_string($palette) && preg_match('/^[a-f0-9]{18}$/D',$palette) ? $palette : null;
    }

    public static function palette(\GdImage $original): ?string
    {
        $sample = imagecreatetruecolor(2,2);
        imagealphablending($sample,false);
        if (!imagecopyresampled($sample,$original,0,0,0,0,2,2,imagesx($original),imagesy($original))) return null;
        $palette = '';
        foreach ([[0,0],[1,0],[1,1]] as [$x,$y]) {
            $palette .= sprintf('%06x',imagecolorat($sample,$x,$y) & 0xffffff);
        }
        return $palette;
    }

    public static function decode(array $source,int $width,int $height): ?\GdImage
    {
        if (!self::hasMemory($source,$width,$height)) return null;
        $bytes = @file_get_contents($source['path'],false,null,0,self::MAX_BYTES+1);
        if ($bytes===false || hash('sha256',$bytes)!==$source['hash']) return null;
        return @imagecreatefromstring($bytes) ?: null;
    }

    public static function remember(string $key,string $format,callable $render): ?string
    {
        $directory = self::directory();
        if (!$directory) return null;
        $file = $directory.'/'.$key.'.'.$format;
        if (is_file($file) && !is_link($file) && filesize($file)>0) return $file;

        // A fixed set of locks bounds parallel decoding and avoids unbounded lock files.
        $lockPath = $directory.'/'.substr($key,0,1).'.lock';
        if (is_link($lockPath)) return null;
        $lock = @fopen($lockPath,'c');
        if (!$lock) return null;
        $temporary = null;
        try {
            if (!flock($lock,LOCK_EX | LOCK_NB)) return null;
            clearstatcache(true,$file);
            if (is_file($file) && !is_link($file) && filesize($file)>0) return $file;
            $temporary = @tempnam($directory,'new-');
            if (!$temporary || dirname($temporary)!==$directory) return null;
            if (!$render($temporary) || !filesize($temporary) || !@rename($temporary,$file)) return null;
            $temporary = null;
            self::prune($directory,$file);
            return $file;
        } catch (\Throwable $error) {
            return null;
        } finally {
            if ($temporary && is_file($temporary)) @unlink($temporary);
            fclose($lock);
        }
    }

    private static function prune(string $directory, string $keep): void
    {
        $path = $directory.'/prune.lock';
        if (is_link($path)) return;
        $lock = @fopen($path,'c');
        if (!$lock) return;
        try {
            if (!flock($lock,LOCK_EX | LOCK_NB)) return;
            $files = [];
            $limit = time()-self::LIFETIME;
            foreach (new \DirectoryIterator($directory) as $file) {
                if (!$file->isFile() || $file->isLink() || !preg_match('/^[a-f0-9]{64}\.(webp|avif|png|lqip)$/D',$file->getFilename())) continue;
                $name = $file->getPathname();
                if ($name===$keep) continue;
                if ($file->getMTime()<$limit && @unlink($name)) continue;
                $files[] = [$name,$file->getMTime(),$file->getSize()];
            }
            usort($files,static fn($a,$b)=>$b[1]<=>$a[1]);
            $total = (int)filesize($keep);
            foreach ($files as $i=>[$name,,$size]) {
                $total += $size;
                if ($i>=511 || $total>self::MAX_CACHE) @unlink($name);
            }
        } catch (\RuntimeException $error) {
            // A concurrent cleanup may remove an entry while the directory is being read.
        } finally {
            fclose($lock);
        }
    }
}

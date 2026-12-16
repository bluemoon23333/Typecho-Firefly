<?php
namespace TypechoPlugin\FireflyCore\Module;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class OgArtwork
{
    public const WIDTH = 1200;
    public const HEIGHT = 630;
    public const FONT = __DIR__.'/../assets/NotoSansSC-share.ttf';
    public const ICON = __DIR__.'/../assets/firefly-icon.png';

    public static function available(): bool
    {
        return function_exists('imagepng') && function_exists('imagettftext') && is_readable(self::FONT);
    }

    public static function render(array $data, string $path): bool
    {
        $canvas = imagecreatetruecolor(self::WIDTH,self::HEIGHT);
        if (!$canvas) return false;
        $cover = $data['cover'] ? MediaCache::decode($data['cover'],self::WIDTH,self::HEIGHT) : null;
        if ($data['cover'] && !$cover) return false;
        $accent = self::color($canvas,$data['hue'],.88,.66);
        $background = self::color($canvas,$data['hue'],.15,.12);
        $dim = self::color($canvas,$data['hue'],.1,.75);
        $text = imagecolorallocate($canvas,244,247,246);
        imagefill($canvas,0,0,$background);
        if ($cover) self::crop($canvas,$cover,758,135,382,348);

        $icon = @imagecreatefrompng(self::ICON);
        if ($icon) {
            imagealphablending($canvas,true);
            imagecopyresampled($canvas,$icon,60,62,0,0,48,48,imagesx($icon),imagesy($icon));
        }
        self::text($canvas,self::lines($data['site'],27,1008,1)[0] ?? '',27,128,102,$dim);

        $titleSize = $cover ? 41 : 53;
        $width = $cover ? 600 : 1036;
        $title = self::lines($data['title'],$titleSize,$width,3);
        $description = self::lines($data['description'],23,$width,2);
        $lineHeight = $cover ? 65 : 79;
        $block = count($title)*$lineHeight + ($description ? 12+count($description)*38 : 0);
        $top = max(136,(int)round((self::HEIGHT-$block)/2));
        imagefilledrectangle($canvas,60,$top+7,69,$top+59,$accent);
        imagefilledellipse($canvas,65,$top+7,10,10,$accent);
        imagefilledellipse($canvas,65,$top+59,10,10,$accent);
        foreach ($title as $i=>$line) self::text($canvas,$line,$titleSize,95,$top+$lineHeight-11+$i*$lineHeight,$text);
        foreach ($description as $i=>$line) self::text($canvas,$line,23,95,$top+count($title)*$lineHeight+32+$i*38,$dim);

        $avatar = $data['avatar'] ? MediaCache::decode($data['avatar'],60,60) : null;
        if ($avatar) self::avatar($canvas,$avatar);
        $dateWidth = self::textWidth($data['date'],21);
        self::text($canvas,$data['date'],21,1140-$dateWidth,551,$dim);
        self::text($canvas,self::lines($data['author'],21,920-$dateWidth,1)[0] ?? '',21,$avatar ? 140 : 60,551,$text);
        return imagepng($canvas,$path,6);
    }

    private static function color(\GdImage $canvas,int $hue,float $sat,float $light): int
    {
        $chroma = (1-abs(2*$light-1))*$sat;
        $section = ($hue%360)/60;
        $middle = $chroma*(1-abs(fmod($section,2)-1));
        $rgb = [[$chroma,$middle,0],[$middle,$chroma,0],[0,$chroma,$middle],[0,$middle,$chroma],
            [$middle,0,$chroma],[$chroma,0,$middle]][(int)$section];
        return imagecolorallocate($canvas,...array_map(static fn($component)=>(int)round(255*($component+$light-$chroma/2)),$rgb));
    }

    private static function crop(\GdImage $target,\GdImage $source,int $x,int $y,int $width,int $height): void
    {
        $ratio = max($width/imagesx($source),$height/imagesy($source));
        $sampleWidth = min(imagesx($source),(int)round($width/$ratio));
        $sampleHeight = min(imagesy($source),(int)round($height/$ratio));
        imagecopyresampled($target,$source,$x,$y,intdiv(imagesx($source)-$sampleWidth,2),intdiv(imagesy($source)-$sampleHeight,2),
            $width,$height,$sampleWidth,$sampleHeight);
    }

    private static function avatar(\GdImage $target,\GdImage $image): void
    {
        $square = imagecreatetruecolor(60,60);
        if (!$square) return;
        self::crop($square,$image,0,0,60,60);
        for ($y=0; $y<60; $y++) {
            $left = (int)ceil(29.5-sqrt(900-($y-29.5)**2));
            imagecopy($target,$square,60+$left,510+$y,$left,$y,60-2*$left,1);
        }
    }

    private static function lines(string $value,int $size,int $maxWidth,int $limit): array
    {
        $value = trim(preg_replace('/\s+/u',' ',$value) ?? '');
        if ($value==='') return [];
        preg_match_all('/[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}]|[^\s\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}]+| /u',$value,$tokens);
        $lines = [];
        $line = '';
        foreach ($tokens[0] as $token) {
            $candidate = ltrim($line.$token);
            if (self::textWidth($candidate,$size)<=$maxWidth) {
                $line = $candidate;
                continue;
            }
            if ($line!=='') $lines[] = rtrim($line);
            $line = ltrim($token);
            if (self::textWidth($line,$size)>$maxWidth) {
                preg_match_all('/\X/u',$line,$parts);
                $line = '';
                foreach ($parts[0] as $letter) {
                    if ($line!=='' && self::textWidth($line.$letter,$size)>$maxWidth) {
                        $lines[] = $line;
                        $line = '';
                    }
                    $line .= $letter;
                    if (count($lines)>=$limit) break;
                }
            }
            if (count($lines)>=$limit) break;
        }
        if ($line!=='') $lines[] = rtrim($line);
        if (count($lines)<=$limit) return $lines;
        $lines = array_slice($lines,0,$limit);
        $last = $limit-1;
        while ($lines[$last]!=='' && self::textWidth($lines[$last].'…',$size)>$maxWidth) {
            $lines[$last] = preg_replace('/\X$/u','',$lines[$last]) ?? '';
        }
        $lines[$last] = rtrim($lines[$last]).'…';
        return $lines;
    }

    private static function textWidth(string $value,int $size): int
    {
        $box = imagettfbbox($size,0,self::FONT,$value);
        return $box ? max($box[0],$box[2],$box[4],$box[6])-min($box[0],$box[2],$box[4],$box[6]) : 0;
    }

    private static function text(\GdImage $canvas,string $value,int $size,int $x,int $baseline,int $color): void
    {
        if ($value!=='') imagettftext($canvas,$size,0,$x,$baseline,$color,self::FONT,$value);
    }
}

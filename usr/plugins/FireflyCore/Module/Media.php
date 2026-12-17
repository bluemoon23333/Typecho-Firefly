<?php
namespace TypechoPlugin\FireflyCore\Module;

use Typecho\Common;
use Typecho\Db;
use Typecho\Router;
use Typecho\Widget;
use Widget\Options;
use Widget\Upload;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class Media extends Widget
{
    public const ROUTE = 'firefly_core_media';
    public const PATH = '/firefly/media/';
    private const WIDTHS = [32,480,828,1280];

    public static function uploads(): ?array
    {
        $root = defined('__TYPECHO_UPLOAD_ROOT_DIR__') ? __TYPECHO_UPLOAD_ROOT_DIR__ : __TYPECHO_ROOT_DIR__;
        $base = realpath($root);
        $dir = defined('__TYPECHO_UPLOAD_DIR__') ? __TYPECHO_UPLOAD_DIR__ : Upload::UPLOAD_DIR;
        $uploads = $base ? realpath($base.'/'.ltrim($dir,'/\\')) : false;
        return $base && $uploads ? [$base,$uploads] : null;
    }

    private static function file($metadata): ?array
    {
        $data = json_decode((string)$metadata,true);
        $relative = $data['path'] ?? null;
        if (!is_string($relative) || $relative==='' || str_contains($relative,"\0")) return null;
        $paths = self::uploads();
        if (!$paths) return null;
        [$base,$uploads] = $paths;
        $path = realpath($base.'/'.ltrim($relative,'/\\'));
        if (!$path || !MediaCache::contains($uploads,$path) || !is_file($path)) return null;
        $file = MediaCache::source($path);
        if (!$file) return null;
        $file['url'] = Common::url($relative,defined('__TYPECHO_UPLOAD_URL__') ? __TYPECHO_UPLOAD_URL__ : Options::alloc()->siteUrl);
        return $file;
    }

    private static function publicEntry(array $row,bool $parent): bool
    {
        $key = $parent ? 'parent_' : '';
        if (!in_array($row[$key.'type'],['post','page'],true) || $row[$key.'status']!=='publish'
            || (string)$row[$key.'password']!=='' || (int)$row[$key.'created']>=Options::alloc()->time) return false;
        return $row[$key.'type']!=='page' || !in_array($row[$key.'template'],PageSettings::disabled(),true);
    }

    public static function coverFile(int $cid, int $entry): ?array
    {
        $db = Db::get();
        $row = $db->fetchRow($db->select('a.parent','a.text','p.type','p.status','p.password','p.created','p.template',
            ['owner.type'=>'parent_type','owner.status'=>'parent_status','owner.password'=>'parent_password',
             'owner.created'=>'parent_created','owner.template'=>'parent_template'])
            ->from('table.fields AS f')->join('table.contents AS p','f.cid = p.cid')
            ->join('table.contents AS a','a.cid = '.(int)$cid)->join('table.contents AS owner','a.parent = owner.cid',Db::LEFT_JOIN)
            ->where('a.type = ?','attachment')->where('f.cid = ?',$entry)
            ->where('f.name = ?','ff_cover')->where('f.str_value = ?','attachment:'.$cid)->limit(1));
        if (!$row || !self::publicEntry($row,false) || ((int)$row['parent']!==0 && !self::publicEntry($row,true))) return null;
        return self::file($row['text']);
    }

    public static function describe(int $cid, int $entry, string $original): ?array
    {
        if (!self::enabled() || !self::formatsAvailable() || !MediaCache::directory()) return null;
        $file = self::coverFile($cid,$entry);
        if (!$file || $file['url']!==$original || $file['width']<=32) return null;
        $route = Router::url(self::ROUTE,[],Options::alloc()->index);
        if ($route==='#') return null;
        $url = static fn($width,$format)=>$route.'?'.http_build_query([
            'cid'=>$cid,'entry'=>$entry,'width'=>$width,'format'=>$format,'v'=>$file['hash'],
        ],'','&',PHP_QUERY_RFC3986);
        $sources = [];
        foreach (self::formats() as $format) {
            $widths = [];
            foreach ([480,828,1280] as $width) {
                $actual = min($width,$file['width']);
                $widths[$actual] ??= $url($width,$format).' '.$actual.'w';
            }
            $sources[$format] = implode(', ',$widths);
        }
        $previewFormat = self::previewFormat();
        return ['width'=>$file['width'],'height'=>$file['height'],'sources'=>$sources,'preview'=>$url(32,$previewFormat),
            'palette'=>MediaCache::coverPalette($file)];
    }

    private static function formatsAvailable(): bool
    {
        return function_exists('imagecreatefromstring') && self::formats()!==[];
    }

    public static function formats(): array
    {
        $available = MediaCache::formats();
        $selection = Options::alloc()->ffMediaFormat;
        return in_array($selection,['avif','webp'],true) ? array_values(array_intersect($available,[$selection])) : $available;
    }

    private static function previewFormat(): string
    {
        $formats = self::formats();
        return in_array('webp',$formats,true) ? 'webp' : 'avif';
    }

    public static function quality(string $format): ?int
    {
        $options = Options::alloc();
        $value = $options->{'ffMedia'.ucfirst($format).'Quality'};
        $quality = filter_var($value ?? ($format==='master' ? null : $options->ffMediaQuality),FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100]]);
        return $quality===false ? null : $quality;
    }

    private static function enabled(): bool
    {
        $options = Options::alloc();
        return $options->theme==='firefly' && $options->ffMediaVariants!=='off';
    }

    public static function warm($attachment): void
    {
        if (MediaLibrary::enabled()) {
            MediaLibrary::upload($attachment);
            return;
        }
        if (self::enabled() && $attachment->attachment) {
            $metadata = json_encode($attachment->attachment->toArray(),JSON_INVALID_UTF8_SUBSTITUTE);
            if ($metadata!==false) self::warmFile($metadata);
        }
    }

    private static function warmFile(string $metadata): bool
    {
        if (!self::formatsAvailable() || !MediaCache::directory()) return false;
        $file = self::file($metadata);
        if (!$file) return false;
        $format = self::previewFormat();
        MediaCache::coverPalette($file);
        MediaCache::variant($file,32,$format);
        return MediaCache::variant($file,828,$format,self::quality($format))!==null;
    }

    public static function warmBatch(int $after, int $limit): array
    {
        $db = Db::get();
        $rows = $db->fetchAll($db->select('cid','text')->from('table.contents')->where('type = ?','attachment')
            ->where('cid > ?',$after)->order('cid',Db::SORT_ASC)->limit($limit));
        $generated = 0;
        foreach ($rows as $row) {
            $after = (int)$row['cid'];
            if (self::warmFile((string)$row['text'])) $generated++;
        }
        return ['processed'=>count($rows),'ready'=>$generated,'after'=>$after,'next'=>count($rows)===$limit];
    }

    public function respond(): void
    {
        $this->response->setHeader('Cache-Control','no-store')->setHeader('X-Content-Type-Options','nosniff');
        $head = ($_SERVER['REQUEST_METHOD'] ?? '')==='HEAD';
        if (!$head && !$this->request->isGet()) {
            $this->response->setStatus(405)->setHeader('Allow','GET, HEAD');
            return;
        }
        $cid = filter_var($this->request->get('cid'),FILTER_VALIDATE_INT);
        $entry = filter_var($this->request->get('entry'),FILTER_VALIDATE_INT);
        $width = filter_var($this->request->get('width'),FILTER_VALIDATE_INT);
        $format = $this->request->get('format');
        $version = $this->request->get('v');
        if (!self::enabled() || !$cid || !$entry || $cid<1 || $entry<1
            || !in_array($width,self::WIDTHS,true) || !in_array($format,['avif','webp'],true)
            || !is_string($version) || !preg_match('/^[a-f0-9]{64}$/D',$version)) {
            $this->response->setStatus(404);
            return;
        }
        $file = self::coverFile($cid,$entry);
        if (!$file || !hash_equals($file['hash'],$version)) {
            $this->response->setStatus(404);
            return;
        }
        $variant = in_array($format,self::formats(),true) ? MediaCache::variant($file,$width,$format,$width===32 ? null : self::quality($format)) : null;
        if (!$variant) {
            if ($width===32) $this->response->setStatus(404);
            else $this->response->setStatus(302)->setHeader('Location',$file['url']);
            return;
        }
        $body = @fopen($variant,'rb');
        if (!$body) {
            $this->response->setStatus(404);
            return;
        }
        try {
            $this->response->setHeader('Content-Type','image/'.$format)->setHeader('Content-Length',(string)fstat($body)['size']);
            if (!$head) fpassthru($body);
        } finally {
            fclose($body);
        }
    }
}

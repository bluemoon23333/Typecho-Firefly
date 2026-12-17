<?php
namespace TypechoPlugin\FireflyCore\Module;

use Typecho\Common;
use Typecho\Config;
use Typecho\Db;
use Widget\Options;
use Widget\Upload;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

/** One custom field per attachment. int_value indexes the original upload path. */
final class MediaLibrary
{
    private const FIELD = 'ff_picture_v1';
    private const SUFFIX = '.ff.webp';

    public static function enabled(): bool
    {
        $options = Options::alloc();
        return $options->theme==='firefly' && $options->ffMediaLibrary==='on'
            && ($options->routingTable[MediaAdmin::ROUTE]['widget'] ?? '')===MediaAdmin::class;
    }

    private static function key(string $path): int
    {
        return crc32($path) & 0x7fffffff;
    }

    private static function url(string $path): string
    {
        return Common::url($path,Options::alloc()->siteUrl);
    }

    private static function local(array $data): ?string
    {
        $path = $data['path'] ?? '';
        if (!is_string($path) || !preg_match('~^/?[\pL\pN_/.-]+\.(?:jpg|jpeg|png|webp|avif)$~iuD',$path)
            || preg_match('~(?:^|/)\.|//~',$path) || !in_array(strtolower((string)($data['type'] ?? '')),['jpg','jpeg','png','webp','avif'],true)
            || Upload::attachmentHandle(new Config($data))!==self::url($path)
            || (isset($data['url']) && $data['url']!==self::url($path) && $data['url']!==$path)) return null;
        $roots = Media::uploads();
        if (!$roots) return null;
        [$base,$uploads] = $roots;
        $file = $base.'/'.ltrim($path,'/');
        $real = realpath($file);
        if (!$real || !is_file($real) || !MediaCache::contains($uploads,$real)
            || str_replace('\\','/',$real)!==str_replace('\\','/',$file)) return null;
        return $real;
    }

    private static function query()
    {
        return Db::get()->select('a.cid','a.text','a.title','f.str_value')
            ->from('table.contents AS a')->join('table.fields AS f',"a.cid = f.cid AND f.name = '".self::FIELD."'",Db::LEFT_JOIN)
            ->where('a.type = ?','attachment');
    }

    private static function read(array $row): array
    {
        $data = json_decode($row['text'] ?? '',true);
        $data = is_array($data) ? $data : [];
        $record = json_decode($row['str_value'] ?? '',true);
        if (!is_array($record) || ($record['path'] ?? '')!==($data['path'] ?? null)) $record = [];
        return [$data,$record,self::local($data)];
    }

    private static function files(int $cid, string $path, array $record): array
    {
        $files = [];
        foreach ($record['variants'] ?? [] as $variant) {
            $suffix = $variant['suffix'];
            if (preg_match('/^\.ff-'.$cid.'-[a-f0-9]{16}-\d{1,5}\.(webp|avif)$/D',$suffix)) $files[] = $path.$suffix;
        }
        return $files;
    }

    private static function complete(array $record, string $file, int $cid): bool
    {
        if (empty($record['width']) || !empty($record['pending']) || !empty($record['error'])
            || $record['recipe']!==MediaEncoder::recipe($record['width'])
            || $record['bytes']!==filesize($file) || $record['mtime']!==filemtime($file)) return false;
        foreach (self::files($cid,$file,$record) as $i=>$variant) {
            if (!is_file($variant) || filesize($variant)!==$record['variants'][$i]['bytes']) return false;
        }
        return true;
    }

    public static function status(array $row): array
    {
        [$data,$record,$file] = self::read($row);
        $cid = (int)$row['cid'];
        $result = ['cid'=>$cid,'name'=>(string)($data['name'] ?? $row['title']),'title'=>$row['title'],'variants'=>[]];
        if (!$file) return $result+['state'=>'skip','message'=>'非本地静态图片或文件缺失'];
        $result['url'] = self::url($data['path']);
        $result['bytes'] = filesize($file);
        if (isset($record['width'])) {
            $result['master'] = [$record['width'],$record['height'],$record['quality']];
            foreach ($record['variants'] as $variant) {
                $variant['exists'] = is_file($file.$variant['suffix']) && filesize($file.$variant['suffix'])===$variant['bytes'];
                $variant['url'] = $result['url'].$variant['suffix'];
                $result['variants'][] = $variant;
            }
        }
        if (isset($record['error'])) return $result+['state'=>$record['state'],'message'=>$record['error']];
        if (!$record) return $result+['state'=>'pending','message'=>'未预生成'];
        if (!empty($record['pending'])) return $result+['state'=>'error','message'=>'主图已替换，旧文件未清理'];
        if (!self::complete($record,$file,$cid)) return $result+['state'=>'pending','message'=>'设置已更改或文件待更新'];
        return $result+['state'=>'ready','message'=>'已就绪'];
    }

    public static function rows(array $ids): array
    {
        return Db::get()->fetchAll(self::query()->where('a.cid IN ?',$ids));
    }

    private static function store(int $cid, array $record, bool $exists): void
    {
        $db = Db::get();
        $payload = ['int_value'=>self::key($record['origin']),'str_value'=>json_encode($record,JSON_THROW_ON_ERROR)];
        $db->query($exists ? $db->update('table.fields')->rows($payload)->where('cid = ?',$cid)->where('name = ?',self::FIELD)
            : $db->insert('table.fields')->rows($payload+['cid'=>$cid,'name'=>self::FIELD,'type'=>'str']));
    }

    public static function upload($widget): void
    {
        $cid = (int)$widget->cid;
        try {
            self::process($cid);
        } catch (\Throwable $e) {
            error_log('FireflyCore: cannot prepare upload '.$cid);
        } finally {
            // Upload returns this cached Config to the editor after the plugin hook.
            $row = self::rows([$cid])[0] ?? null;
            if ($row && ($meta = json_decode($row['text'],true)) && $meta['path']!==$widget->attachment->path) {
                $meta['isImage'] = true;
                $meta['url'] = self::url($meta['path']);
                $widget->attachment = new Config($meta);
            }
        }
    }

    public static function process(int $cid, bool $force = false): array
    {
        if ($cid<1 || !self::enabled()) throw new \RuntimeException('附件不存在或功能未开启');
        $directory = MediaCache::directory();
        if (!$directory) throw new \RuntimeException('请配置可写的站外媒体缓存目录');
        $lock = @fopen($directory.'/library-'.($cid%64).'.lock','c');
        if (!$lock || !flock($lock,LOCK_EX|LOCK_NB)) throw new \RuntimeException('文件正在处理中');
        $row = self::rows([$cid])[0] ?? null;
        if (!$row) throw new \RuntimeException('附件不存在');
        [$data,$old,$file] = self::read($row);
        if (!$file) return self::status($row);
        $created = [];
        $committed = false;
        try {
            if (!empty($old['pending'])) {
                self::retire($cid,$old,$file);
            } elseif ($force || !self::complete($old,$file,$cid) || hash_file('sha256',$file)!==$old['hash']) {
                [$record,$changes,$master] = self::generate($cid,$data,$old,$file,$created);
                self::publish($row,$record,$changes);
                $committed = true;
                foreach (self::files($cid,$file,$old) as $obsolete) @unlink($obsolete);
                if ($changes) self::retire($cid,$record,$master);
            }
        } catch (\Throwable $e) {
            if ($committed) {
                error_log('FireflyCore: pending cleanup for attachment '.$cid);
            } else {
                foreach ($created as $path) @unlink($path);
                if (get_class($e)!==\RuntimeException::class && !$e instanceof \DomainException) error_log('FireflyCore media: '.$e->getMessage());
                $message = get_class($e)===\RuntimeException::class || $e instanceof \DomainException ? $e->getMessage() : '生成失败，请检查服务器日志';
                $old['origin'] ??= json_decode($row['text'],true)['path'];
                $old['path'] ??= $old['origin'];
                $old['error'] = $message;
                $old['state'] = $e instanceof \DomainException ? 'skip' : 'error';
                self::store($cid,$old,$row['str_value']!==null);
            }
        } finally {
            if (is_resource($lock)) fclose($lock);
        }
        return self::status(self::rows([$cid])[0]);
    }

    private static function generate(int $cid,array $data,array $old,string $file,array &$created): array
    {
        $info = MediaEncoder::inspect($file);
        $type = strtolower($data['type']);
        if ($info['mime']!=='image/'.($type==='jpg' ? 'jpeg' : $type)) {
            throw new \RuntimeException('文件内容与附件类型不符');
        }
        $hash = hash_file('sha256',$file);
        $image = MediaEncoder::decode($file,$info);
        $width = imagesx($image);
        $height = imagesy($image);
        $convert = $info[2]!==IMAGETYPE_WEBP;
        $path = $data['path'];
        $master = $file.($convert ? self::SUFFIX : '');
        $quality = $convert ? (Media::quality('master') ?? 92) : (($old['hash'] ?? '')===$hash ? $old['quality'] : null);
        $recipe = MediaEncoder::recipe($width);
        $palette = MediaCache::palette($image);
        $variants = [];
        $token = bin2hex(random_bytes(8));
        foreach ($recipe as $format=>$sizes) {
            foreach ($sizes as $size=>$q) {
                $suffix = '.ff-'.$cid.'-'.$token.'-'.$size.'.'.$format;
                $bytes = MediaEncoder::write($image,$size,$format,$q,$master.$suffix);
                $created[] = $master.$suffix;
                $variants[] = ['width'=>$size,'height'=>max(1,(int)round($height*$size/$width)),
                    'format'=>$format,'quality'=>$q,'bytes'=>$bytes,'suffix'=>$suffix];
            }
        }
        if ($convert) {
            $data['size'] = MediaEncoder::write($image,$width,'webp',$quality,$master);
            $created[] = $master;
            $data['path'] .= self::SUFFIX;
            $data['type'] = 'webp';
            $data['mime'] = 'image/webp';
            $data['name'] = pathinfo($data['name'],PATHINFO_FILENAME).'.webp';
            unset($data['url'],$data['isImage']);
        }
        unset($image);
        if (hash_file('sha256',$file)!==$hash) throw new \RuntimeException('附件已变化，请重试');
        $record = compact('width','height','quality','recipe','variants','palette')+[
            'origin'=>$old['origin'] ?? $path,'path'=>$data['path'],'hash'=>hash_file('sha256',$master),
            'mtime'=>filemtime($master),'bytes'=>filesize($master),'pending'=>$convert ? $hash : null];
        return [$record,$convert ? $data : null,$master];
    }

    private static function publish(array $row,array $record,?array $data): void
    {
        $db = Db::get();
        $cid = (int)$row['cid'];
        $db->query('BEGIN',Db::WRITE);
        try {
            self::store($cid,$record,$row['str_value']!==null);
            if ($data) {
                $changes = ['text'=>json_encode($data,JSON_THROW_ON_ERROR)];
                if ($row['title']===(json_decode($row['text'],true)['name'] ?? null)) $changes['title']=$data['name'];
                $changed = $db->query($db->update('table.contents')->rows($changes)
                    ->where('cid = ?',$cid)->where('type = ?','attachment')->where('text = ?',$row['text']));
                if (!$changed) throw new \RuntimeException('附件信息已更改，请重试');
            }
            $db->query('COMMIT',Db::WRITE);
        } catch (\Throwable $e) {
            $db->query('ROLLBACK',Db::WRITE);
            throw $e;
        }
    }

    private static function retire(int $cid,array $record,string $master): void
    {
        if ($record['path']!==$record['origin'].self::SUFFIX || hash_file('sha256',$master)!==$record['hash']) return;
        $current = self::rows([$cid])[0] ?? null;
        if (!$current) return;
        [, $live, $file] = self::read($current);
        if ($live!==$record || $file!==$master) return;
        $source = substr($master,0,-strlen(self::SUFFIX));
        if (is_file($source)) {
            if (is_link($source) || hash_file('sha256',$source)!==$record['pending']) return;
            $db = Db::get();
            $others = $db->fetchAll($db->select('text')->from('table.contents')->where('type = ?','attachment')
                ->where('cid <> ?',$cid)->where('text LIKE ?','%'.basename($source).'%'));
            foreach ($others as $row) {
                $path = json_decode($row['text'],true)['path'] ?? '';
                if (ltrim($path,'/')===ltrim($record['origin'],'/')) return;
            }
            if (!@unlink($source)) return;
        }
        $record['pending'] = null;
        self::store($cid,$record,true);
    }

    public static function deleted($cid): void
    {
        $db = Db::get();
        $row = $db->fetchRow($db->select('str_value')->from('table.fields')->where('cid = ?',(int)$cid)->where('name = ?',self::FIELD));
        $record = json_decode($row['str_value'] ?? '',true);
        if (!$record) return;
        $roots = Media::uploads();
        if ($roots) {
            $path = $roots[0].'/'.ltrim($record['path'],'/');
            $parent = realpath(dirname($path));
            if ($parent && MediaCache::contains($roots[1],$parent)) {
                foreach (self::files((int)$cid,$parent.'/'.basename($path),$record) as $variant) @unlink($variant);
            }
        }
        $db->query($db->delete('table.fields')->where('cid = ?',(int)$cid)->where('name = ?',self::FIELD));
    }

    /** Hosts that pass missing static files to Typecho can also serve old direct links. */
    public static function redirectLegacy(): void
    {
        if (!in_array($_SERVER['REQUEST_METHOD'] ?? '',['GET','HEAD'],true)) return;
        $url = parse_url($_SERVER['REQUEST_URI'] ?? '',PHP_URL_PATH);
        if (!$url || !preg_match('~\.(?:jpe?g|png|avif)$~iD',$url)) return;
        $target = self::pictures([$url])[$url]['url'] ?? null;
        if ($target && str_ends_with($target,self::SUFFIX)) {
            \Typecho\Response::getInstance()->setStatus(302)->setHeader('Location',$target)->respond();
        }
    }

    /** Batch resolve URLs. A hash match alone never authorizes a substitution. */
    public static function pictures(array $urls): array
    {
        $prefix = rtrim(Options::alloc()->siteUrl,'/').'/';
        $root = parse_url($prefix,PHP_URL_PATH);
        $requests = [];
        foreach ($urls as $url) {
            $base = preg_split('/[?#]/',$url,2)[0];
            if (str_starts_with($base,$prefix)) $base = $root.substr($base,strlen($prefix));
            if (!str_starts_with($base,$root) || str_starts_with($base,'//')) continue;
            $path = '/'.ltrim(rawurldecode(substr($base,strlen($root))),'/');
            $dir = defined('__TYPECHO_UPLOAD_DIR__') ? __TYPECHO_UPLOAD_DIR__ : Upload::UPLOAD_DIR;
            if (!str_starts_with($path,'/'.trim($dir,'/').'/')) continue;
            $requests[$path][] = $url;
        }
        if (!$requests) return [];
        $keys = [];
        foreach (array_keys($requests) as $path) {
            foreach ([$path,preg_replace('/\.ff\.webp$/D','',$path)] as $origin) {
                $keys[] = self::key($origin);
                $keys[] = self::key(ltrim($origin,'/'));
            }
        }
        $result = [];
        foreach (array_chunk(array_unique($keys),150) as $chunk) {
            foreach (Db::get()->fetchAll(self::query()->where('f.int_value IN ?',$chunk)) as $row) {
                [$data,$record,$file] = self::read($row);
                if (!$file || empty($record['width'])) continue;
                $master = self::url($data['path']);
                $sources = [];
                if (self::enabled() && $record['mtime']===filemtime($file) && $record['bytes']===filesize($file)
                    && empty($record['error'])) {
                    foreach ($record['variants'] as $variant) {
                        if (is_file($file.$variant['suffix']) && filesize($file.$variant['suffix'])===$variant['bytes']) {
                            $sources[$variant['format']][] = $master.$variant['suffix'].' '.$variant['width'].'w';
                        }
                    }
                    if (isset($sources['webp']) && MediaEncoder::includesMaster($record['width'])) {
                        $sources['webp'][] = $master.' '.$record['width'].'w';
                    }
                }
                $picture = ['url'=>$master,'sources'=>array_map(static fn($list)=>implode(', ',$list),$sources),
                    'width'=>$record['width'],'height'=>$record['height'],'palette'=>$record['palette'] ?? null];
                foreach ([$record['origin'],$record['path']] as $path) {
                    if ($path!==$record['path'] && is_file(substr($file,0,-strlen(self::SUFFIX)))) continue;
                    foreach ($requests['/'.ltrim($path,'/')] ?? [] as $url) {
                        $result[$url] = $picture;
                        $result[$url]['url'] .= substr($url,strcspn($url,'?#'));
                    }
                }
            }
        }
        return $result;
    }
}

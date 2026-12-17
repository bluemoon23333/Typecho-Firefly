<?php
namespace TypechoPlugin\FireflyCore\Module;

use Typecho\Common;
use Typecho\Db;
use Typecho\Router;
use Typecho\Widget;
use Widget\Options;
use Widget\Security;
use Widget\User;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class MediaAdmin extends Widget
{
    public const ROUTE = 'firefly_core_media_admin';
    public const PATH = '/firefly/media/admin/';

    public static function panel(): void
    {
        $page = basename($_SERVER['SCRIPT_NAME'] ?? '');
        $options = Options::alloc();
        if (!in_array($page,['manage-medias.php','media.php'],true) || $options->theme!=='firefly'
            || !User::alloc()->pass('administrator',true)) return;
        $issue = '';
        if (!function_exists('imagecreatefromstring') || !function_exists('imagewebp') || !Media::formats()) {
            $issue = '请为 PHP GD 启用 WebP 和所选格式的编码支持。';
        } elseif (!MediaCache::directory()) $issue = '请检查站外媒体缓存目录的写入权限。';
        $config = ['url'=>Router::url(self::ROUTE,[],$options->index),'token'=>Security::alloc()->getToken(self::PATH),'issue'=>$issue,
            'enabled'=>MediaLibrary::enabled(),'formats'=>Media::formats(),'quality'=>Media::quality('master') ?? 92,
            'webp'=>Media::quality('webp') ?? 82,'avif'=>Media::quality('avif') ?? 52,
            'widths'=>$options->ffMediaWidths ?: '480, 828, 1280, 1600'];
        $base = Common::url('FireflyCore/assets/',$options->pluginUrl);
        $asset = static fn($name)=>htmlspecialchars($base.$name.'?v='.filemtime(__DIR__.'/../assets/'.$name),ENT_QUOTES,'UTF-8');
        echo '<link rel="stylesheet" href="'.$asset('media.css').'">'
            .'<script type="application/json" id="ff-media-config">'.json_encode($config,JSON_HEX_TAG|JSON_INVALID_UTF8_SUBSTITUTE).'</script>'
            .'<script src="'.$asset('media.js').'" defer></script>';
    }

    public function respond(): void
    {
        $this->response->setHeader('Cache-Control','private, no-store');
        if (!$this->request->isPost() || Options::alloc()->theme!=='firefly' || !User::alloc()->pass('administrator',true)
            || !hash_equals(Security::alloc()->getToken(self::PATH),$this->request->getHeader('X-Firefly-Token',''))) {
            $this->response->setStatus(403)->throwJson(['error'=>'需要管理员权限，请刷新页面重试']);
        }
        $op = $this->request->get('op');
        $db = Db::get();
        try {
            if ($op==='status') {
                $ids = array_slice(array_filter(array_map('intval',explode(',',(string)$this->request->get('ids')))),0,100);
                $rows = $ids ? MediaLibrary::rows($ids) : [];
                $result = ['items'=>array_map([MediaLibrary::class,'status'],$rows)];
            } elseif (!MediaLibrary::enabled() || $this->request->get('confirm')!=='webp') {
                $result = ['error'=>'请在设置外观中开启附件图片预生成与替换并确认操作'];
            } elseif ($op==='batch') {
                $after = max(0,(int)$this->request->get('after'));
                $rows = $db->fetchAll($db->select('cid')->from('table.contents')->where('type = ?','attachment')
                    ->where('cid > ?',$after)->order('cid',Db::SORT_ASC)->limit(2));
                $result = ['more'=>count($rows)>1];
                if ($rows) $result['item'] = MediaLibrary::process((int)$rows[0]['cid']);
            } elseif ($op==='one') {
                $result = ['item'=>MediaLibrary::process((int)$this->request->get('cid'),true)];
            } else $result = ['error'=>'无效请求'];
        } catch (\Throwable $e) {
            error_log('FireflyCore media: '.$e->getMessage());
            $result = ['error'=>get_class($e)===\RuntimeException::class ? $e->getMessage() : '操作未完成，请查看 PHP 日志'];
        }
        $this->response->throwJson($result);
    }
}

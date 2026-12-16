<?php
namespace TypechoPlugin\FireflyCore\Module;

use FireflyTheme\Cover;
use FireflyTheme\ShareMetadata;
use Typecho\Router;
use Typecho\Widget;
use Widget\Contents\From;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class OgImage extends Widget
{
    public const ROUTE = 'firefly_core_og';
    public const PATH = '/firefly/og/';

    private static function available(): bool
    {
        $options = Options::alloc();
        return $options->theme==='firefly' && $options->ffOgImages==='on' && $options->ffShareMetadata!=='off'
            && OgArtwork::available() && MediaCache::directory()!==null;
    }

    private static function spec($post): ?array
    {
        if ($post->type!=='post' || !Cover::published($post)) return null;
        $settings = Options::alloc();
        $field = ff_field($post,'ff_cover');
        $cover = $settings->ffOgCover!=='off' && preg_match('/^attachment:([1-9][0-9]{0,9})$/D',$field,$match)
            ? Media::coverFile((int)$match[1],(int)$post->cid) : null;
        $avatar = MediaCache::source($settings->themeFile('firefly','assets/meadow.webp'));
        $data = [
            'title'=>self::plain((string)$post->title,240),
            'description'=>self::plain(ShareMetadata::description($post),300),
            'site'=>self::plain((string)$settings->title,100),
            'author'=>self::plain(ff_opt('ffProfile',(string)$post->author->screenName),80),
            'date'=>$post->date->format('M j, Y'),
            'hue'=>max(0,min(360,(int)ff_opt('ffHue','165'))),
            'cover'=>$cover,
            'avatar'=>$avatar,
        ];
        $hash = hash('sha256',json_encode(['og:1',(int)$post->cid,...$data],JSON_INVALID_UTF8_SUBSTITUTE));
        return [$hash,$data];
    }

    private static function plain(string $value,int $limit): string
    {
        return mb_substr(trim(preg_replace('/\s+/u',' ',html_entity_decode(strip_tags($value),ENT_QUOTES|ENT_HTML5,'UTF-8')) ?? ''),0,$limit);
    }

    public static function describe($post): ?string
    {
        if (!self::available()) return null;
        $route = Router::url(self::ROUTE,[],Options::alloc()->index);
        if ($route==='#' || !($spec = self::spec($post))) return null;
        return $route.'?'.http_build_query(['cid'=>(int)$post->cid,'v'=>$spec[0]],'','&',PHP_QUERY_RFC3986);
    }

    public function respond(): void
    {
        $this->response->setHeader('Cache-Control','no-store')->setHeader('X-Content-Type-Options','nosniff');
        $head = ($_SERVER['REQUEST_METHOD'] ?? '')==='HEAD';
        if (!$head && !$this->request->isGet()) {
            $this->response->setStatus(405)->setHeader('Allow','GET, HEAD');
            return;
        }
        $cid = filter_var($this->request->get('cid'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $version = $this->request->get('v');
        if (!self::available() || !$cid || !is_string($version) || !preg_match('/^[a-f0-9]{64}$/D',$version)) {
            $this->response->setStatus(404);
            return;
        }
        $theme = Options::alloc()->themeFile('firefly','inc/view.php');
        if (!is_file($theme)) {
            $this->response->setStatus(404);
            return;
        }
        require_once $theme;
        $post = From::allocWithAlias('ff-og-'.$cid,['cid'=>$cid]);
        $spec = $post->have() ? self::spec($post) : null;
        if (!$spec || !hash_equals($spec[0],$version)) {
            $this->response->setStatus(404);
            return;
        }
        $variant = MediaCache::remember($spec[0],'png',static fn($path)=>OgArtwork::render($spec[1],$path));
        $file = $variant ? @fopen($variant,'rb') : false;
        if (!$file) {
            $fallback = ShareMetadata::absolute(ff_url(ff_opt('ffShareDefaultImage')) ?: ff_asset('share-default.jpg'),Options::alloc()->siteUrl);
            $this->response->setStatus(302)->setHeader('Location',$fallback);
            return;
        }
        try {
            $this->response->setHeader('Content-Type','image/png')->setHeader('Content-Length',(string)fstat($file)['size']);
            if (!$head) fpassthru($file);
        } finally {
            fclose($file);
        }
    }
}

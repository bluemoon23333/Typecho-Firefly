<?php
namespace TypechoPlugin\FireflyCore;

use Typecho\Plugin\PluginInterface;
use Typecho\Router;
use Typecho\Widget\Helper\Form;
use Utils\Helper;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

/**
 * Typecho-Firefly 配套插件，提供即时搜索、文章置顶、评论点赞与头像、回复通知、媒体处理和站点清单。
 *
 * @package FireflyCore
 * @author polaris2333
 * @version 2.0.0
 * @link https://blog.polaris2333.top/
 */
class Plugin implements PluginInterface
{
    private const ROUTE = 'firefly_core_search';
    private const PATH = '/firefly/search/';
    private const SEARCH_SUBMIT = 'firefly_core_search_submit';

    private static function routes(): array
    {
        return [
            self::ROUTE=>[self::PATH,Module\Search::class],
            self::SEARCH_SUBMIT=>['/firefly/search/submit/',Module\Search::class],
            Module\CommentExtras::ROUTE=>[Module\CommentExtras::PATH,Module\CommentExtras::class],
            Module\Media::ROUTE=>[Module\Media::PATH,Module\Media::class],
            Module\MediaAdmin::ROUTE=>[Module\MediaAdmin::PATH,Module\MediaAdmin::class],
            Module\OgImage::ROUTE=>[Module\OgImage::PATH,Module\OgImage::class],
            Module\Repository::ROUTE=>[Module\Repository::PATH,Module\Repository::class],
        ];
    }

    public static function activate()
    {
        $routes = self::routes();
        foreach (Options::alloc()->routingTable as $name => $route) {
            if (isset($routes[$name]) || in_array($route['url'] ?? '',array_column($routes,0),true)) {
                throw new \Typecho\Plugin\Exception('FireflyCore 路由已被占用。');
            }
        }
        if (!Module\CommentExtras::install()) {
            unset($routes[Module\CommentExtras::ROUTE]);
        } else {
            \Widget\Feedback::pluginHandle()->finishComment_20 = [Module\CommentExtras::class,'submitted'];
            \Widget\Comments\Edit::pluginHandle()->finishDelete_20 = [Module\CommentExtras::class,'deleted'];
        }
        foreach ($routes as $name=>[$path,$widget]) {
            Helper::addRoute($name,$path,$widget,$name===self::SEARCH_SUBMIT ? 'submit' : 'respond','index');
        }
        foreach (Module\SiteFiles::ROUTES as $name=>[$path]) {
            if (!Module\SiteFiles::existing($name,$path)) Helper::addRoute($name,$path,Module\SiteFiles::class,'respond','index');
        }
        \Typecho\Plugin::factory('index.php')->begin_0 = [Module\NativeFeedback::class,'keepContentRouteAvailable'];
        \Typecho\Plugin::factory('index.php')->begin_5 = [Module\MediaLibrary::class,'redirectLegacy'];
        \Widget\Archive::pluginHandle()->indexHandle = [self::class, 'orderHome'];
        \Widget\Archive::pluginHandle()->singleHandle = [Module\PageSettings::class, 'guard'];
        \Widget\Contents\Page\Edit::pluginHandle()->write = [Module\PageSettings::class, 'validate'];
        \Typecho\Plugin::factory('admin/write-page.php')->bottom = [Module\PageSettings::class, 'editor'];
        \Widget\Feedback::pluginHandle()->finishComment = [Module\ReplyMail::class,'submitted'];
        \Widget\Comments\Edit::pluginHandle()->finishComment = [Module\ReplyMail::class,'submitted'];
        \Widget\Comments\Edit::pluginHandle()->mark = [Module\ReplyMail::class,'marked'];
        \Widget\Comments\Edit::pluginHandle()->finishDelete = [Module\ReplyMail::class,'deleted'];
        \Widget\Upload::pluginHandle()->upload = [Module\Media::class,'warm'];
        \Widget\Upload::pluginHandle()->modify = [Module\Media::class,'warm'];
        \Widget\Contents\Attachment\Edit::pluginHandle()->finishDelete = [Module\MediaLibrary::class,'deleted'];
        \Typecho\Plugin::factory('admin/footer.php')->begin = [Module\MediaAdmin::class,'panel'];
        \Widget\Base\Contents::pluginHandle()->contentEx = [Module\MediaMarkup::class,'aliases'];
    }

    public static function orderHome($archive, $select)
    {
        if (Options::alloc()->theme !== 'firefly' || $archive->is('feed')) return;
        $route = Router::$current ?? '';
        $home = $archive->is('index') && in_array($route,['index','index_page'],true);
        $posts = $archive->is('front') && in_array($route,['archive','archive_page'],true);
        if (!$home && !$posts) return;
        $select->join('table.fields AS ff_pin',
            "ff_pin.cid = table.contents.cid AND ff_pin.name = 'ff_pinned' AND ff_pin.str_value = '1'",
            \Typecho\Db::LEFT_JOIN)
            ->order('ff_pin.cid IS NOT NULL', \Typecho\Db::SORT_DESC)
            ->order('table.contents.created', \Typecho\Db::SORT_DESC)
            ->order('table.contents.cid', \Typecho\Db::SORT_DESC);
    }

    public static function orderTaxonomy($archive, $select): void
    {
        if ($archive->is('feed')) return;
        $select->order('table.contents.created', \Typecho\Db::SORT_DESC)
            ->order('table.contents.cid', \Typecho\Db::SORT_DESC);
    }

    public static function deactivate()
    {
        foreach (self::routes() as $name=>[,$widget]) {
            $route = Options::alloc()->routingTable[$name] ?? [];
            if (($route['widget'] ?? '')===$widget) Helper::removeRoute($name);
        }
        foreach (Module\SiteFiles::ROUTES as $name=>[$path]) {
            if (Module\SiteFiles::owns($name,$path)) Helper::removeRoute($name);
        }
    }

    public static function config(Form $form) {}
    public static function personalConfig(Form $form) {}

    public static function capabilities(): array
    {
        $capabilities = ['version'=>1, 'search'=>Router::url(self::ROUTE, [], Options::alloc()->index),
            'find'=>[Module\Search::class, 'findPublic'], 'pinned'=>true,'replyMail'=>Module\ReplyMail::enabled()];
        $route = Options::alloc()->routingTable[self::SEARCH_SUBMIT] ?? [];
        if (($route['widget'] ?? '')===Module\Search::class) {
            $capabilities['searchSubmit'] = Router::url(self::SEARCH_SUBMIT,[],Options::alloc()->index);
        }
        $route = Options::alloc()->routingTable[Module\Media::ROUTE] ?? [];
        if (($route['widget'] ?? '')===Module\Media::class) $capabilities['media'] = [Module\Media::class,'describe'];
        $capabilities['pictures'] = [Module\MediaLibrary::class,'pictures'];
        $capabilities['articlePictures'] = [Module\MediaMarkup::class,'render'];
        $route = Options::alloc()->routingTable[Module\OgImage::ROUTE] ?? [];
        if (($route['widget'] ?? '')===Module\OgImage::class) $capabilities['og'] = [Module\OgImage::class,'describe'];
        $route = Options::alloc()->routingTable[Module\Repository::ROUTE] ?? [];
        if (($route['widget'] ?? '')===Module\Repository::class) {
            $capabilities['repository'] = [Module\Repository::class,'describe'];
            $capabilities['repositoryProtected'] = $capabilities['repository'];
            $capabilities['repositorySnapshot'] = [Module\RepositoryCache::class,'snapshot'];
        }
        $route = Options::alloc()->routingTable[Module\CommentExtras::ROUTE] ?? [];
        if (($route['widget'] ?? '')===Module\CommentExtras::class) {
            $capabilities['commentExtras'] = [Module\CommentExtras::class,'forPage'];
        }
        $capabilities['sitemap'] = Module\SiteFiles::sitemapUrl();
        return $capabilities;
    }
}

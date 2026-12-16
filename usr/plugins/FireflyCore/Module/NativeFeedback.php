<?php
namespace TypechoPlugin\FireflyCore\Module;

use TypechoPlugin\FireflyCore\Plugin;
use Typecho\Request;
use Typecho\Router;
use Widget\Archive;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class NativeFeedback
{
    private const CORE_URL = '[permalink:string]/[type:alpha]';
    private const CORE_REGEX = '|^(.+)/([_0-9a-zA-Z-]+)[/]?$|';
    private const POST_REGEX = '~^(.+)/(comment|trackback)[/]?$~';

    public static function keepContentRouteAvailable(): void
    {
        $options = Options::alloc();
        if ($options->theme!=='firefly') return;
        // The existing front-controller hook also runs on upgraded, already active installations.
        Archive::pluginHandle()->categoryHandle = [Plugin::class,'orderTaxonomy'];
        Archive::pluginHandle()->tagHandle = [Plugin::class,'orderTaxonomy'];

        $request = Request::getInstance();
        if (!$request->isPost() || $request->is('protectPassword')) return;
        $path = $request->getPathInfo() ?? '';
        if (!preg_match(self::POST_REGEX,$path,$submission)) return;
        $permalink = $submission[1];
        if (!preg_match(self::CORE_REGEX,$permalink)) return;

        $routes = $options->routingTable[0] ?? [];
        $feedback = $routes['feedback'] ?? [];
        if (($feedback['url'] ?? '')!==self::CORE_URL || ($feedback['regx'] ?? '')!==self::CORE_REGEX
            || ($feedback['widget'] ?? '')!=='\\Widget\\Feedback' || ($feedback['action'] ?? '')!=='action'
            || Router::get('feedback')!==$feedback) return;

        // Feedback matches the article URL again inside its action. The generic route
        // can match that URL as another feedback action and hide the real page route.
        // Exclude only this lookup path, including pages named "comment" or "trackback".
        $routes['feedback']['regx'] = self::excluding(self::CORE_REGEX,$permalink);

        // A rejected comment POST must not fall through to a child page named "comment".
        $pageRegex = $routes['page']['regx'] ?? '';
        if ($submission[2]==='comment' && $request->is('text') && str_starts_with($pageRegex,'|^')) {
            $routes['page']['regx'] = self::excluding($pageRegex,$path);
        }
        Router::setRoutes([$routes]);
    }

    private static function excluding(string $regex, string $path): string
    {
        return '|^(?!'.preg_quote(rtrim($path,'/'),'|').'[/]?$)'.substr($regex,2);
    }
}

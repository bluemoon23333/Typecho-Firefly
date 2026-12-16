<?php
namespace FireflyTheme;

use Typecho\Request;
use Typecho\Response;
use Typecho\Cookie;
use Widget\Options;
use Widget\User;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class PageNavigation
{
    public static function enabled($archive): bool
    {
        if (ff_opt('ffPageNavigation','on')!=='on' || $archive->is('preview') || $archive->is('archive','404')
            || ($archive->is('single') && !Cover::published($archive))) return false;
        $request = Request::getInstance();
        return $request->isGet() && !$request->get('replyTo') && !$request->get('preview');
    }

    public static function protectResponse($archive): void
    {
        $privateSingle = $archive->is('single') && ($archive->allow('comment')
            || (string)$archive->password !== '' || (int)Cookie::get('__typecho_unapproved_comment',0) > 0);
        if (Request::getInstance()->getHeader('X-Requested-With')==='swup'
            || $archive->is('preview') || User::alloc()->hasLogin() || $privateSingle) {
            Response::getInstance()->setHeader('Cache-Control','private, no-store');
        }
    }

    public static function revision(): string
    {
        $options = Options::alloc();
        return hash('sha256',json_encode([SiteChrome::version(),$options->{'theme:firefly'},$options->siteUrl,$options->title,
            $options->description,$options->commentsThreaded,$options->commentsAntiSpam],JSON_INVALID_UTF8_SUBSTITUTE));
    }
}

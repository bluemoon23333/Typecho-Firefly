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
            || (int)$archive->commentsNum > 0 || (string)$archive->password !== '' || (int)Cookie::get('__typecho_unapproved_comment',0) > 0);
        if (Request::getInstance()->getHeader('X-Requested-With')==='swup'
            || $archive->is('preview') || User::alloc()->hasLogin() || $privateSingle) {
            Response::getInstance()->setHeader('Cache-Control','private, no-store');
        }
    }

    // The Obsidian media gallery owns only its page container. Pin the renderer,
    // allowing its JSON list to change without trusting other inline scripts.
    public static function mediaGallery(string $html): bool
    {
        if (!str_contains($html,'id="media-gallery-app"') || substr_count(strtolower($html),'<script')!==1
            || !preg_match('~<script>(.*?)</script>~s',$html,$script)) return false;
        $source = trim(str_replace(["\r\n","\r"],"\n",$script[1]));
        if (!preg_match('/var MEDIA_DATA = (\[.*\]);/',$source,$match,PREG_OFFSET_CAPTURE)) return false;
        [$data,$offset] = $match[1];
        return is_array(json_decode($data))
            && hash('sha256',substr_replace($source,'[]',$offset,strlen($data)))==='27064cb1ed629280571f18ba4185a5c9105a1af617f3c7ab81dd7eede22e35af';
    }

    public static function revision(): string
    {
        $options = Options::alloc();
        return hash('sha256',json_encode([SiteChrome::version(),$options->{'theme:firefly'},$options->siteUrl,$options->title,
            $options->description,$options->commentsThreaded,$options->commentsAntiSpam],JSON_INVALID_UTF8_SUBSTITUTE));
    }
}

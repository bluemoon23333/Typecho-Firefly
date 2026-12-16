<?php
namespace FireflyTheme;

use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class CommentAvatars
{
    // Shared by the settings form, picker and comment submission hook.
    public const FIELDS = [
        'ffCommentAvatarCount'=>[6,1,12,'随机头像 · 每批数量','每次只请求一次地址列表。'],
        'ffCommentAvatarSize'=>[96,32,512,'随机头像 · 图片宽度（像素）','控制下载图片的分辨率，不改变评论区头像的显示大小。'],
        'ffCommentAvatarCooldown'=>[30,5,3600,'随机头像 · 换一批冷却（秒）','再次打开面板会复用候选地址，缓存 30 分钟。'],
    ];

    public static function valid(string $key, $value): bool
    {
        [, $min, $max] = self::FIELDS[$key];
        return filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]])!==false;
    }

    public static function value(string $key): int
    {
        $value = Options::alloc()->{$key};
        return self::valid($key,$value) ? (int)$value : self::FIELDS[$key][0];
    }

    public static function enabled(): bool
    {
        return Options::alloc()->ffCommentRandomAvatar!=='off';
    }
}

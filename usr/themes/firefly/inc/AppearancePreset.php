<?php
namespace FireflyTheme;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

require_once __DIR__.'/ThemeSettings.php';

final class AppearancePreset
{
    public const SUBMIT = 'ffApplyAppearancePreset';
    public const MOBILE_ART = 'preset-meadow.webp';
    public const SAMPLE_AUDIO = 'preset-morning.wav';
    public const SAMPLE_NAME = '晨光';
    public const ANNOUNCEMENT = '欢迎来到我的博客！这是一则示例公告。';
    public const CHOICES = [
        'profile'=>'ffPresetChooseProfile',
        'announcement'=>'ffPresetChooseAnnouncement',
        'wallpaper'=>'ffPresetChooseWallpaper',
        'music'=>'ffPresetChooseMusic',
    ];

    public static function groups(array $saved): array
    {
        $text = static fn($key) => trim((string)($saved[$key] ?? ''));
        $hasWalls = $text('ffBannerImage')!=='' || $text('ffMobileImage')!==''
            || $text('ffDesktopSlides')!=='' || $text('ffMobileSlides')!=='';
        $hasMusic = $text('ffMusicSource')==='meting' || $text('ffMusicPlaylist')!=='';
        $notice = ['ffNotice'=>self::ANNOUNCEMENT,'ffNoticeAbout'=>'on','ffNoticeDismiss'=>'on'];
        if ($text('ffNoticeLinkLabel')==='') $notice['ffNoticeLinkLabel'] = '了解更多';
        return [
            'profile'=>[
                'label'=>'资料卡',
                'current'=>$text('ffProfilePreset')==='on' ? '已启用资料卡预设' : '使用本站资料与当前订阅入口',
                'proposed'=>'保留本站身份、签名和已配置的链接。头像留空时使用示例图，链接留空时显示本站 RSS 与 Atom 图标。',
                'changes'=>$text('ffProfilePreset')==='on' ? [] : ['ffProfilePreset'=>'on'],
            ],
            'announcement'=>[
                'label'=>'公告',
                'current'=>$text('ffNotice')==='' ? '未填写公告' : '已填写公告，保留原有内容',
                'proposed'=>self::ANNOUNCEMENT.' 访客可关闭；没有自定义链接时，跟随本站绑定的公开关于页。',
                'changes'=>$text('ffNotice')!=='' ? [] : $notice,
            ],
            'wallpaper'=>[
                'label'=>'壁纸',
                'current'=>$hasWalls ? '已有主图或补充壁纸，沿用本站壁纸'
                    : ($text('ffPresetWallpaper')==='on' ? '已启用内置壁纸组合' : '手机沿用桌面默认图'),
                'proposed'=>'桌面保留内置花田照片，手机使用竖版示例图。保留当前壁纸模式。',
                'changes'=>$hasWalls || $text('ffPresetWallpaper')==='on' ? [] : ['ffPresetWallpaper'=>'on'],
            ],
            'music'=>[
                'label'=>'本地歌单',
                'current'=>$hasMusic ? '已有歌单、空数组或 Meting 设置，沿用本站选择'
                    : ($text('ffPresetTrack')==='on' ? '已启用本地示例曲' : '本地歌单为空'),
                'proposed'=>'添加可试听的示例曲《'.self::SAMPLE_NAME.'》。保留播放器位置开关。',
                'changes'=>$hasMusic || $text('ffPresetTrack')==='on' ? [] : ['ffPresetTrack'=>'on'],
            ],
        ];
    }

    public static function fingerprint(array $saved): string
    {
        return hash('sha256',json_encode($saved,JSON_THROW_ON_ERROR));
    }

    public static function apply(string $fingerprint, array $selected): ?array
    {
        return ThemeSettings::updateLocked(static function (array &$saved) use ($fingerprint,$selected): ?array {
            if (!hash_equals(self::fingerprint($saved),$fingerprint)) return null;
            $groups = self::groups($saved);
            $applied = [];
            foreach ($selected as $id) {
                $changes = $groups[$id]['changes'] ?? [];
                if (!$changes) continue;
                $saved = array_replace($saved,$changes);
                $applied[] = $groups[$id]['label'];
            }
            return $applied;
        });
    }
}

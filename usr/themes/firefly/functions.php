<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

require_once __DIR__ . '/inc/view.php';

use FireflyTheme\AppearancePreset;
use FireflyTheme\CommentAvatars;
use FireflyTheme\NavigationSetup;
use FireflyTheme\ThemeSettings;
use Typecho\Widget\Helper\Form\Element\Select;
use Typecho\Widget\Helper\Form\Element\Checkbox;
use Typecho\Widget\Helper\Form\Element\Text;
use Typecho\Widget\Helper\Form\Element\Textarea;
use Typecho\Widget\Helper\Layout;

function ff_select(string $name, array $choices, string $default, string $label, ?string $description = null): Select
{
    $input = new Select($name, $choices, $default, $label, $description);
    return $input->addRule('required', '请选择有效选项')->addRule('enum', '请选择有效选项', array_keys($choices));
}

function themeConfig($form)
{
    $request = \Typecho\Request::getInstance();
    $showPreviews = \Widget\Options::alloc()->theme==='firefly' && !$request->isPost();
    if ($showPreviews) {
        $saved = ThemeSettings::saved();
        $pages = array_map(static fn($page)=>$page['title'],\FireflyTheme\Navigation::publicPages());
        $data = json_encode(['pages'=>$pages,'automatic'=>\FireflyTheme\Navigation::automatic()],
            JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        $form->addItem((new Layout('div'))->html('<link rel="stylesheet" href="'.ff_e(ff_asset('admin.css')).'">'
            .'<script type="application/json" id="ff-editor-data">'.$data.'</script>'
            .'<script defer src="'.ff_e(ff_asset('settings.js').'?v='.filemtime(__DIR__.'/assets/settings.js')).'"></script>'));
        require_once __DIR__.'/inc/NavigationSetup.php';
        $plan = NavigationSetup::plan($saved);
        ob_start();
        require __DIR__.'/partials/admin-navigation-setup.php';
        $form->addItem((new Layout('div'))->html(ob_get_clean()));
        ob_start();
        require __DIR__.'/partials/admin-appearance-preset.php';
        $form->addItem((new Layout('div'))->html(ob_get_clean()));
    }
    $form->addInput(ff_select('ffLocale', ff_languages(), 'zh_CN', '界面语言'));
    $form->addInput(ff_select('ffMode', ['system' => '跟随系统', 'light' => '亮色', 'dark' => '暗色'], 'system', '默认显示模式'));
    $hue = new Text('ffHue', null, '165', '主题色相', '0 至 360');
    $hue->addRule(static fn($value) => filter_var($value, FILTER_VALIDATE_INT) !== false && $value >= 0 && $value <= 360, '请输入 0 至 360 的整数');
    $form->addInput($hue);
    $access = ['on'=>'允许','off'=>'关闭'];
    $form->addInput(ff_select('ffModeAccess',$access,ff_opt('ffSettings') === 'off' ? 'off' : 'on','访客切换明暗模式'));
    $form->addInput(ff_select('ffSettings',$access,'off','访客外观面板'));
    $form->addInput(ff_select('ffHueAccess',$access,'on','外观面板 · 调整色相'));
    $form->addInput(ff_select('ffLayoutAccess',$access,'on','外观面板 · 切换文章布局'));
    $form->addInput(ff_select('ffCardBorderAccess',$access,'on','外观面板 · 卡片边框和阴影'));
    $form->addInput(ff_select('ffCardColorAccess',$access,'on','外观面板 · 卡片跟随主题色'));
    $form->addInput(ff_select('ffWallpaperAccess',$access,'off','外观面板 · 切换壁纸模式'));
    $form->addInput(ff_select('ffFullscreenAccess',$access,'off','外观面板 · 切换全屏布局'));
    $form->addInput(ff_select('ffSakuraAccess',$access,'off','外观面板 · 切换樱花特效'));
    foreach ([
        'ffWavesAccess'=>'水波纹','ffGradientAccess'=>'边缘渐变','ffBannerTextAccess'=>'横幅标题',
        'ffCarouselAccess'=>'壁纸轮播','ffWallpaperOpacityAccess'=>'壁纸透明度',
        'ffWallpaperBlurAccess'=>'壁纸模糊','ffCardOpacityAccess'=>'卡片不透明度',
    ] as $key=>$label) $form->addInput(ff_select($key,$access,'off','外观面板 · '.$label));
    $toggle = ['off'=>'关闭','on'=>'开启'];
    $form->addInput(ff_select('ffSakura',$toggle,'off','樱花特效'));
    $sakuraCount = new Text('ffSakuraCount',null,'21','樱花数量','1 至 60。手机最多绘制 24 片。');
    $sakuraCount->addRule('required','请填写数量')->addRule(
        static fn($value)=>filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>60]])!==false,
        '请输入 1 至 60 的整数'
    );
    $form->addInput($sakuraCount);
    $petals = new Textarea('ffSakuraOptions',null,'','樱花动画参数 JSON','例如 {"size":[0.5,1.1],"opacity":[0.3,0.9],"limitTimes":2}。还支持 horizontal、vertical、rotation、fadeSpeed 和 zIndex。');
    $petals->addRule(static fn($value)=>\FireflyTheme\Petals::options($value)!==null,'请输入有效的樱花动画参数。');
    $form->addInput($petals);
    $form->addInput(ff_select('ffCardBorder',$toggle,'off','卡片边框和阴影'));
    $form->addInput(ff_select('ffCardColor',$toggle,'off','卡片跟随主题色'));
    $form->addInput(ff_select('ffWallpaper', ['banner'=>'横幅','overlay'=>'透明背景','fullscreen'=>'全屏首屏','none'=>'纯色'], 'banner', '壁纸模式'));
    $form->addInput(ff_select('ffPresetWallpaper',$toggle,'off','内置手机示例壁纸','仅在桌面和手机均未配置壁纸时使用。'));
    $form->addInput(ff_select('ffFullscreenLayout',['classic'=>'经典全屏','hero'=>'固定首屏'],
        \FireflyTheme\Wallpaper::fullscreenLayout(),'全屏壁纸布局'));
    $form->addInput(ff_select('ffFullscreenPosts',$toggle,'off','全屏最新文章叠卡',
        '仅在首页使用「全屏首屏」壁纸时显示最近 5 篇公开文章。鼠标横向移动或在卡片上左右滑动可切换，点击打开文章。'));
    $form->addInput(ff_select('ffWallpaperCarousel',$toggle,'off','壁纸轮播','在横幅和全屏中使用。访客可暂停轮播。'));
    $form->addInput(ff_select('ffWallpaperEffect',['fade'=>'淡入淡出','zoom'=>'缩放','slide'=>'滑动','kenburns'=>'缓慢缩放'],
        'zoom','壁纸轮播过渡'));
    $form->addInput(ff_select('ffWallpaperVideo',$toggle,'off','背景视频','访客可从导航栏手动播放。'));
    $videos = new Textarea('ffWallpaperVideos',null,'','背景视频列表','每行一个 HTTP(S) 视频地址或站内绝对路径，最多 11 条。建议使用 MP4 或 WebM。');
    $videos->addRule(static fn($value)=>\FireflyTheme\Wallpaper::playlist($value)!==null,'请输入有效的视频地址，每行一个，最多 11 条。');
    $form->addInput($videos);
    $form->addInput(ff_select('ffWallpaperVideoOrder',['order'=>'顺序循环','random'=>'随机切换'],'order','背景视频播放顺序'));
    foreach (['ffDesktopSlides'=>'桌面补充壁纸','ffMobileSlides'=>'手机补充壁纸'] as $key=>$label) {
        $list = new Textarea($key,null,'',$label,'每行一个 HTTP(S) 图片地址或站内绝对路径，最多 11 行。单张壁纸设为首张，手机未配置时沿用桌面列表。');
        $list->addRule(static fn($value)=>\FireflyTheme\Wallpaper::playlist($value) !== null,'请输入有效图片地址，每行一个，最多 11 行。');
        $form->addInput($list);
    }
    foreach ([
        'ffWallpaperSeconds'=>['轮播间隔（秒）',5,2,60],
        'ffWallpaperOpacity'=>['透明背景壁纸不透明度（%）',80,0,100],
        'ffWallpaperBlur'=>['壁纸模糊（px）',10,0,30],
        'ffWallpaperCardOpacity'=>['透明模式卡片不透明度（%）',60,0,100],
        'ffWallpaperDim'=>['横幅与全屏遮罩（%）',20,0,90],
        'ffGradientHeight'=>['壁纸渐变高度（%）',10,1,60],
        'ffBannerNavBlur'=>['横幅导航模糊度（px）',12,0,40],
        'ffFullscreenNavBlur'=>['全屏导航模糊度（px）',12,0,40],
        'ffBannerTitleSize'=>['横幅桌面标题字号（px）',48,20,96],
        'ffBannerSubSize'=>['横幅桌面副标题字号（px）',24,12,64],
        'ffSearchOpacity'=>['搜索框底色不透明度（%）',13,0,100],
        'ffPageWidth'=>['站点最大宽度（rem）',100,48,160],
    ] as $key=>[$label,$default,$minimum,$maximum]) {
        $input = new Text($key,null,(string)$default,$label,"$minimum 至 $maximum");
        $input->addRule('required','请填写数值')->addRule(
            static fn($value)=>filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>$minimum,'max_range'=>$maximum]]) !== false,
            "请输入 $minimum 至 $maximum 的整数"
        );
        $form->addInput($input);
    }
    $form->addInput(ff_select('ffWaves', ['on'=>'开启','off'=>'使用渐变'], 'on', '横幅底部水波'));
    $form->addInput(ff_select('ffGradient',$toggle,'on','壁纸边缘渐变'));
    $inherit = ['inherit'=>'跟随桌面','on'=>'开启','off'=>'关闭'];
    $form->addInput(ff_select('ffMobileWaves',$inherit,'inherit','手机横幅水波'));
    $form->addInput(ff_select('ffMobileGradient',$inherit,'inherit','手机壁纸边缘渐变'));
    $form->addInput(ff_select('ffFullscreenBlurDesktop',$toggle,'on','桌面全屏壁纸滚动模糊'));
    $form->addInput(ff_select('ffFullscreenBlurMobile',$toggle,'on','手机全屏壁纸滚动模糊'));
    foreach (['ffBanner'=>'横幅','ffFullscreen'=>'全屏'] as $key=>$label) {
        $position = new Text($key.'Position',null,$key==='ffBanner'?'0% 20%':'center',$label.'图片位置','例如 left top、50% 20% 或 center。');
        $position->addRule(static fn($value)=>\FireflyTheme\Wallpaper::position($value)!==null,'请输入有效的图片位置。');
        $form->addInput($position);
        $form->addInput(ff_select($key.'NavGlass',['semi'=>'半透明','semifull'=>'随滚动变化','none'=>'不透明'],
            $key==='ffBanner'?'semi':'semifull',$label.'导航透明方式'));
    }
    $form->addInput(ff_select('ffBannerText',$toggle,'on','首页横幅标题和副标题'));
    foreach (['ffBannerImage'=>'桌面壁纸', 'ffMobileImage'=>'手机壁纸', 'ffAvatar'=>'资料卡头像','ffLogo'=>'导航 Logo（亮色）','ffLogoDark'=>'导航 Logo（暗色）',
        'ffFavicon'=>'站点标签页图标','ffFaviconDark'=>'偏好暗色时的站点标签页图标'] as $key => $name) {
        $input = new Text($key, null, '', $name, '填写 HTTP(S) 图片地址或站内绝对路径。');
        $input->addRule(static fn($value) => ff_url($value) !== '', '请输入有效的图片地址');
        $form->addInput($input);
    }
    $form->addInput(ff_select('ffNavbarMode',['dynamic'=>'下滑隐藏，上滑显示','fixed'=>'固定显示','static'=>'随内容滚动'],'dynamic','导航栏滚动方式'));
    $form->addInput(new Text('ffNavbarTitle',null,'','导航栏标题','留空使用站名。'));
    $form->addInput(new Text('ffSiteSubtitle',null,'','站点副标题','显示在首页浏览器标题中。'));
    $form->addInput(new Text('ffSiteKeywords',null,'','站点关键词','显示在首页 keywords 元标签中。'));
    $navbarIcon = new Text('ffNavbarIcon',null,'','导航 Logo 图标','填入 Iconify 名称以使用图标，例如 material-symbols:home-pin-outline。留空沿用现有图片 Logo。');
    $navbarIcon->addRule(static fn($value)=>is_string($value) && strlen($value)<=128,'图标名称最多 128 字节。');
    $form->addInput($navbarIcon);
    $form->addInput(ff_select('ffNavbarWidth',['content'=>'内容宽度','full'=>'全宽'],'content','导航栏宽度'));
    $form->addInput(ff_select('ffNavbarAlign',['center'=>'居中','left'=>'靠左'],'center','桌面导航对齐'));
    $form->addInput(ff_select('ffNavbarTint',$toggle,'off','导航栏标题与图标跟随主题色'));
    $fonts = \FireflyTheme\SiteChrome::FONTS;
    $form->addInput(ff_select('ffCustomFonts',$toggle,'on','加载主题字体'));
    $form->addInput(ff_select('ffBodyFont',$fonts,'system','页面字体'));
    foreach (['ffBannerTitleFont'=>['横幅标题','zen'],'ffBannerSubFont'=>['横幅副标题','inter'],
        'ffNavFont'=>['导航站名','inherit'],'ffCodeFont'=>['代码','jetbrains']] as $key=>[$label,$default]) {
        $form->addInput(ff_select($key,['inherit'=>'跟随页面默认字体']+$fonts,$default,$label.'字体'));
    }
    $form->addInput(ff_select('ffNavbarSearch',['popover'=>'搜索按钮','inline'=>'常显输入框'],'inline','桌面导航搜索入口','小屏继续使用搜索按钮。'));
    foreach (['ffSearchColor'=>['亮色','#14293d'],'ffSearchDarkColor'=>['暗色','#ffffff']] as $key=>[$mode,$default]) {
        $color = new Text($key,null,$default,"搜索框底色 · $mode",'使用 #RRGGBB 格式。');
        $color->addRule('required','请选择颜色')->addRule(static fn($v)=>is_string($v) && preg_match('/^#[a-f0-9]{6}$/iD',$v)===1,'请输入六位十六进制颜色。');
        $form->addInput($color);
    }
    $form->addInput(ff_select('ffCoverInPost',$toggle,'on','文章详情封面'));
    $form->addInput(ff_select('ffCoverWallpaper',$toggle,'off','详情封面替换壁纸',
        '文章和独立页面开启详情封面后可使用。封面仅在壁纸显示，正文不重复放图。没有封面时沿用站点壁纸，单篇可在自定义字段中覆盖。'));
    $form->addInput(ff_select('ffCoverOverlay',['off'=>'正文内显示','on'=>'叠加到封面','wallpaper'=>'融入壁纸'],
        'off','文章标题与元信息布局','「融入壁纸」扩展文章顶部区域，显示标题、摘要和阅读信息。可单独使用站点壁纸，也可配合「详情封面替换壁纸」。'));
    $form->addInput(ff_select('ffPostLeadAlign',['left'=>'左对齐','center'=>'居中'],
        'left','壁纸标题与摘要对齐方式','只在文章标题显示于壁纸上时生效。分类、阅读信息和标签跟随标题对齐。'));
    $form->addInput(ff_select('ffCoverLoading',$toggle,'off','封面加载提示'));
    $form->addInput(ff_select('ffMediaVariants',$toggle,'on','附件封面缩略图与低清预览','启用 FireflyCore 并配置本地图像处理后生效。'));
    $form->addInput(ff_select('ffMediaLibrary',$toggle,'off','附件图片预生成与替换',
        '需启用新版 FireflyCore。开启后上传时生成各档图片，校验通过后以原尺寸 WebP 替换源文件并删除旧文件。已有 WebP 主图保持不变。旧直链需另配服务器回退，请先备份。历史附件到「管理 → 文件」处理。'));
    $form->addInput(ff_select('ffMediaFormat',['auto'=>'自动选择','webp'=>'WebP','avif'=>'AVIF'],'auto','附件缩略图格式',
        '自动生成服务器支持的两种格式。原尺寸主图始终使用 WebP。更改后可在文件管理中更新历史附件。'));
    $widths = new Text('ffMediaWidths',null,'480, 828, 1280, 1600','预生成宽度档位',
        '每个宽度代表一档，填写 1 至 8 个不同的 64–4096 像素整数，用逗号分隔。等比缩放，不放大小图。');
    $widths->addRule('required','请至少填写一档宽度。')->addRule(static function ($value) {
        $list = preg_split('/[\s,，]+/u',trim((string)$value));
        if (!$list || count($list)>8 || count(array_unique($list))!==count($list)) return false;
        foreach ($list as $width) {
            if (!preg_match('/^[1-9]\d{1,3}$/D',$width) || $width<64 || $width>4096) return false;
        }
        return true;
    },'请填写 1 至 8 个不同的 64–4096 像素整数。');
    $form->addInput($widths);
    foreach (['Webp'=>['WebP 缩略图质量',82],'Avif'=>['AVIF 缩略图质量',52],'Master'=>['原尺寸 WebP 质量',92]] as $key=>[$label,$default]) {
        $quality = new Text('ffMedia'.$key.'Quality',null,(string)$default,$label,
            '填写 1 至 100。'.($key==='Master'?'仅用于首次转换非 WebP 源文件，调整后不重复压缩已转换的主图。':'调整后可批量更新预生成图片。'));
        $quality->addRule('required','请填写图片质量。')->addRule(static fn($value)=>filter_var($value,FILTER_VALIDATE_INT,
            ['options'=>['min_range'=>1,'max_range'=>100]])!==false,'请输入 1 至 100 的整数。');
        $form->addInput($quality);
    }
    $form->addInput(ff_select('ffCoverRandom',$toggle,'off','允许文章使用随机封面'));
    $form->addInput(ff_select('ffCoverSeed',$toggle,'off','随机封面使用文章种子',
        '仅对旧版 api 动态封面生效。在图源后附加与文章缩略名相关的 v 参数。固定封面不受影响。'));
    $coverSources = new Textarea('ffCoverSources',null,'','随机封面来源','每行一个图源，最多 8 条。可填 https://t.alcy.cc/pc、固定图片地址或站内图片路径。编辑时随机选一个，读取成功后保存图片直链。旧版 api 仍按顺序尝试。');
    $coverSources->addRule(static fn($value)=>\FireflyTheme\Cover::urls($value)!==null,'请输入有效的图片地址，每行一个。');
    $form->addInput($coverSources);
    foreach (['ffCoverFallback'=>'封面加载失败时的图片','ffShareDefaultImage'=>'默认分享图'] as $key=>$label) {
        $image = new Text($key,null,'',$label,'留空使用主题附带的图片。填写 HTTP(S) 地址或站内绝对路径。');
        $image->addRule(static fn($value)=>ff_url($value)!=='','请输入有效的图片地址');
        $form->addInput($image);
    }
    $form->addInput(ff_select('ffShareMetadata',$toggle,'on','Firefly 分享元数据','由其他 SEO 插件输出时，可关闭此项。'));
    $form->addInput(ff_select('ffOgImages',$toggle,'off','动态文章分享图','启用 FireflyCore 后，公开文章使用带标题的 1200×630 分享图。'));
    $form->addInput(ff_select('ffOgCover',$toggle,'on','动态分享图附带封面','文章使用本地附件封面时，可把封面放在图中。'));
    $form->addInput(ff_select('ffSharePoster',$toggle,'on','文章分享海报'));
    $form->addInput(ff_select('ffRepositoryCards',$toggle,'on','GitHub 仓库卡片','由 FireflyCore 查询公开仓库数据，关闭后显示普通链接。'));
    $form->addInput(ff_select('ffSitemap',$toggle,'on','生成 sitemap.xml'));
    $form->addInput(ff_select('ffRobots',$toggle,'on','生成 robots.txt'));
    $form->addInput(ff_select('ffLlms',$toggle,'on','生成 llms.txt'));
    $playlist = new Textarea('ffMusicPlaylist',null,'','本地音乐歌单 JSON',
        '填写数组，每首包含 name、url，可附 artist、cover 和 lrc。lrc 支持时间轴文本或 LRC 文件地址。留空关闭播放器。');
    $playlist->addRule(static fn($value)=>\FireflyTheme\Music::parse($value)!==null,'请输入有效的音乐歌单。音频、封面和 LRC 文件使用 HTTP(S) 或站内绝对路径。');
    $form->addInput($playlist);
    $form->addInput(ff_select('ffMusicSource',['local'=>'本地歌单','meting'=>'Meting'],'local','音乐歌单来源'));
    $form->addInput(ff_select('ffPresetTrack',$toggle,'off','本地示例曲','在本地歌单未填写时使用。填入空数组 [] 可明确保持空歌单。'));
    $form->addInput(ff_select('ffMetingServer',\FireflyTheme\Music::METING_SERVERS,'netease','Meting 音乐平台'));
    $form->addInput(ff_select('ffMetingType',\FireflyTheme\Music::METING_TYPES,'playlist','Meting 资源类型'));
    $metingId = new Text('ffMetingId',null,'','Meting 资源 ID 或搜索词','在选择 Meting 时填写。');
    $metingId->addRule(static fn($value)=>mb_strlen((string)$value)<=200,'请输入 200 字以内的资源 ID 或搜索词。');
    $form->addInput($metingId);
    $metingApi = new Text('ffMetingApi',null,\FireflyTheme\Music::METING_API,'Meting API 地址模板','支持 :server、:type、:id、:auth 和 :r。浏览器直接访问配置的服务。');
    $metingApi->addRule([\FireflyTheme\Music::class,'metingTemplate'],'请输入 HTTP(S) 或站内绝对路径的模板。');
    $form->addInput($metingApi);
    $metingFallback = new Textarea('ffMetingFallbackApis',null,\FireflyTheme\Music::METING_FALLBACKS,'Meting 备用 API','按顺序使用，每行一个地址模板，最多四个。清空即可关闭。');
    $metingFallback->addRule(static fn($value)=>\FireflyTheme\Music::metingFallbacks($value)!==null,'请输入有效的备用 API 地址模板。');
    $form->addInput($metingFallback);
    $publicAuth = new Text('ffMetingPublicAuth',null,'','Meting 公开授权值','只发送到主 API，可在浏览器中看到。需要保密的密钥请由自托管服务维护。');
    $publicAuth->addRule(static fn($value)=>mb_strlen((string)$value)<=256,'请输入 256 字以内的授权值。');
    $form->addInput($publicAuth);
    $form->addInput(ff_select('ffMusicNavbar',$toggle,'on','在导航栏显示音乐播放器'));
    $form->addInput(ff_select('ffMusicSidebar',$toggle,'on','在侧栏显示音乐组件'));
    $form->addInput(ff_select('ffMusicLyrics',$toggle,'off','在播放器中显示歌词'));
    $form->addInput(ff_select('ffMusicFloating',$toggle,'on','播放时显示底部浮动歌词'));
    $form->addInput(ff_select('ffMusicMode',['list'=>'列表循环','one'=>'单曲循环','random'=>'随机播放'],'list','音乐播放方式'));
    $form->addInput(ff_select('ffPageNavigation',$toggle,'on','跨页过渡与连续播放','开启后，公开页面使用局部导航，音乐可在兼容的页面间继续播放。'));
    $form->addInput(ff_select('ffAnalytics',$toggle,'on','访客统计','填写统计服务标识后生效。'));
    $form->addInput(ff_select('ffAnalyticsAsk',$toggle,'on','统计前询问访客','关闭后隐藏统计设置并在符合条件的公开页面自动加载服务，含已开启的会话回放。请按站点隐私要求选择。'));
    foreach (['ffAnalyticsGa'=>'GA4 衡量 ID','ffAnalyticsClarity'=>'Clarity 项目 ID','ffAnalyticsUmami'=>'Umami 网站 ID',
        'ffAnalyticsLa'=>'51LA 统计 ID','ffAnalyticsLaCk'=>'51LA 数据分离标识'] as $key=>$label) {
        $field = new Text($key,null,'',$label);
        $field->addRule(static fn($value)=>trim((string)$value)==='' || \FireflyTheme\Analytics::id($key,$value)!=='','请输入有效的统计标识。');
        $form->addInput($field);
    }
    foreach (['ffAnalyticsUmamiScript'=>'Umami 统计脚本地址','ffAnalyticsUmamiRecorder'=>'Umami 回放脚本地址',
        'ffAnalyticsLaScript'=>'51LA SDK 地址'] as $key=>$label) {
        $field = new Text($key,null,\FireflyTheme\Analytics::URLS[$key],$label,'留空使用默认地址。可填写 HTTP(S) 或站内绝对路径。');
        $field->addRule(static fn($value)=>trim((string)$value)==='' || \FireflyTheme\Analytics::url($value)!=='','请输入有效的脚本地址。');
        $form->addInput($field);
    }
    $form->addInput(ff_select('ffAnalyticsUmamiOutbound',$toggle,'on','Umami 出站链接'));
    $form->addInput(ff_select('ffAnalyticsUmamiVitals',$toggle,'off','Umami 性能指标（需 3.2 或以上版本）'));
    $form->addInput(ff_select('ffAnalyticsUmamiReplay',$toggle,'off','Umami 会话回放'));
    $form->addInput(ff_select('ffAnalyticsUmamiMask',['strict'=>'遮罩页面文字','moderate'=>'遮罩表单输入'],'strict','Umami 回放遮罩'));
    $sample = new Text('ffAnalyticsUmamiSample',null,'15','Umami 回放采样率（%）');
    $sample->addRule(static fn($value)=>filter_var($value,FILTER_VALIDATE_INT)!==false && $value>=0 && $value<=100,'请输入 0 至 100 的整数。');
    $form->addInput($sample);
    $duration = new Text('ffAnalyticsUmamiDuration',null,'300000','Umami 回放最长时长（毫秒）');
    $duration->addRule(static fn($value)=>filter_var($value,FILTER_VALIDATE_INT)!==false && $value>=1000 && $value<=3600000,'请输入 1,000 至 3,600,000 的整数。');
    $form->addInput($duration);
    $excluded = new Text('ffAnalyticsUmamiBlock',null,'','Umami 额外屏蔽选择器','可填写 CSS 选择器。评论区始终屏蔽。');
    $excluded->addRule(static fn($value)=>mb_strlen((string)$value)<=240,'请将选择器控制在 240 字符以内。');
    $form->addInput($excluded);
    $form->addInput(ff_select('ffAnalyticsLaEvents',$toggle,'off','51LA 事件分析'));
    $form->addInput(ff_select('ffAnalyticsLaRecord',$toggle,'off','51LA 会话录屏'));
    $volume = new Text('ffMusicVolume',null,'70','音乐初始音量（%）','0 至 100');
    $volume->addRule(static fn($value)=>filter_var($value,FILTER_VALIDATE_INT)!==false && $value>=0 && $value<=100,'请输入 0 至 100 的整数。');
    $form->addInput($volume);
    $menu = new Textarea('ffNavItems',null,'','导航栏目','留空按下方的页面绑定分组。主页始终保留。可指定页面 CID 或链接，支持一级子菜单和可选 icon 属性。'
        .' <button type="button" data-nav-import>导入 JSON</button> <button type="button" data-nav-export>导出 JSON</button>'
        .' <input type="file" accept=".json,application/json" data-nav-file hidden><span role="status" data-nav-status></span>'
        .'<script defer src="'.ff_e(ff_asset('nav-editor.js')).'?v=1.0.1"></script>');
    $menu->addRule(static fn($value)=>\FireflyTheme\Navigation::parse($value) !== null,'请输入有效的 version 1 导航配置。');
    $form->addInput($menu);
    $form->addInput(ff_select('ffNavSourceLinks',$toggle,'off','导航栏的 Firefly 项目链接',
        '自动分组时可显示 GitHub、Gitee 和 Firefly 文档，使用自定义菜单时按栏目配置显示。'));
    foreach (\FireflyTheme\Navigation::ROLES as $role=>[$template]) {
        $key = \FireflyTheme\Navigation::bindingOption($role);
        $selected = (int)ff_opt($key,'0');
        $choices = [0=>'自动识别已发布的 '.$template.' 模板页'];
        foreach (\FireflyTheme\Navigation::publicPages() as $id=>$page) {
            if (\FireflyTheme\Navigation::canBind($role,$page)) {
                $choices[$id] = ff_e($page['title']).' (#'.$id.')';
            }
        }
        if ($selected > 0 && !isset($choices[$selected])) {
            $choices[$selected] = '原绑定当前不可用 (#'.$selected.')';
        }
        $destination = \FireflyTheme\Navigation::page($role);
        $hint = $destination ? '当前目标：'.ff_e($destination['title']) : '当前没有公开目标。请在独立页面中选择相应模板并发布，或在这里绑定已有页面。';
        if ($role==='rss') $hint .= ' 发布「RSS 订阅」模板页后，默认横幅、资料卡和页脚的 RSS 入口会打开此页。阅读器仍使用 Typecho 的订阅源。';
        $form->addInput(ff_select($key,$choices,'0','Firefly 页面绑定 · '.ff_t($role),$hint));
    }
    $form->addInput(new Text('ffBannerTitle', null, '', '横幅标题', '留空时显示站名。'));
    $form->addInput(new Text('ffBannerSub', null, '', '横幅副标题', '留空时显示站点描述。'));
    $subtitles = new Textarea('ffBannerSubtitles',null,'','横幅副标题列表','每行一条，最多 12 条，每条最多 160 个字符。填写后使用该列表。');
    $subtitles->addRule(static fn($value)=>\FireflyTheme\Wallpaper::subtitleLines($value)!==null,'最多填写 12 条副标题，每条最多 160 个字符。');
    $form->addInput($subtitles);
    $form->addInput(ff_select('ffBannerLinksEnabled',$toggle,'on','首页横幅链接'));
    $bannerLinks = new Textarea('ffBannerLinks',null,'','横幅链接','留空显示原有 RSS 入口。最多 8 项，图标可填写原版 Iconify 名称，例如 mdi:rss，或 link、github、email、favorite、rss。未找到图标时显示通用链接图标。'
        .' 支持仅填链接与图标。');
    $bannerLinks->addRule(static fn($value)=>\FireflyTheme\Wallpaper::iconLinks($value)!==null,'请输入有效的横幅链接数组。');
    $form->addInput($bannerLinks);
    $form->addInput(ff_select('ffBannerPostInfo',['description'=>'文章摘要','meta'=>'日期、字数和阅读时长'],'description','文章横幅信息'));
    $form->addInput(ff_select('ffMaskEmail',$toggle,'on','邮箱链接混淆','在首页横幅和 Markdown 正文中点击后还原邮箱。关闭时使用原始邮件链接。'));
    $form->addInput(ff_select('ffBannerTypewriter',$toggle,'off','横幅副标题打字效果','关闭后，每次载入随机显示列表中的一条。'));
    $form->addInput(ff_select('ffBannerTypeControls',$toggle,'on','多条副标题 · 显示播放与暂停按钮'));
    foreach ([
        'ffBannerTypeSpeed'=>['打字间隔（毫秒）',100,20,1000],
        'ffBannerDeleteSpeed'=>['删除间隔（毫秒）',50,20,1000],
        'ffBannerTypePause'=>['完整显示时长（毫秒）',2000,250,10000],
    ] as $key=>[$label,$default,$minimum,$maximum]) {
        $input = new Text($key,null,(string)$default,$label,"$minimum 至 $maximum");
        $input->addRule('required','请填写数值')->addRule(
            static fn($value)=>filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>$minimum,'max_range'=>$maximum]])!==false,
            "请输入 $minimum 至 $maximum 的整数"
        );
        $form->addInput($input);
    }
    $form->addInput(new Text('ffProfile', null, '', '资料卡名称', '留空时显示站名。'));
    $form->addInput(ff_select('ffProfilePreset',$toggle,'off','Firefly 资料卡预设','添加本站 RSS 和 Atom 图标；未配置头像时使用内置示例图。'));
    $form->addInput(new Textarea('ffProfileBio',null,'','资料卡个人签名','留空沿用站点描述。'));
    $social = new Textarea('ffProfileLinks',null,'','资料卡链接','最多 8 项，留空使用默认链接。');
    $social->addRule(static fn($value)=>\FireflyTheme\Wallpaper::iconLinks($value)!==null,'请输入有效的资料卡链接数组。');
    $form->addInput($social);
    $form->addInput(new Textarea('ffNotice', null, '', '侧栏公告', '留空隐藏此卡片。'));
    $form->addInput(new Text('ffNoticeTitle',null,'','侧栏公告 · 标题','留空使用界面的公告名称。'));
    $form->addInput(ff_select('ffNoticeLinkEnabled',$toggle,'on','侧栏公告 · 显示链接','关闭时保留已填写的地址和链接名称。'));
    $form->addInput(new Text('ffNoticeLinkLabel',null,'','侧栏公告 · 链接名称'));
    $form->addInput(ff_select('ffNoticeDismiss',$toggle,'off','侧栏公告 · 访客可关闭','仅在当前页面生效，刷新后恢复。'));
    $form->addInput(ff_select('ffNoticeAbout',$toggle,'off','侧栏公告 · 缺省链接跟随关于页','自定义公告地址优先。关于页未公开时隐藏这条链接。'));
    $form->addInput(new Text('ffSiteLicenseName',null,'','站点信息 · 许可名称','留空时沿用已启用的文章默认许可证名称和地址。'));
    $form->addInput(ff_select('ffArticleLicense',$toggle,'on','显示文章许可证','关闭后同时隐藏文章底部的原文链接。编辑器内填写的资料会保留。'));
    $form->addInput(new Text('ffArticleLicenseName',null,'','文章默认许可证名称','留空使用文章自己的许可设置。'));
    $form->addInput(new Text('ffArticleLicenseIcon',null,'','文章许可证图标','支持 Iconify 名称，留空按许可证名称匹配。'));
    $form->addInput(ff_select('ffNoticeExternal',$toggle,'off','公告链接在新窗口打开'));
    foreach (['ffNoticeLink'=>'侧栏公告 · 链接地址','ffSiteLicenseUrl'=>'站点信息 · 许可地址','ffArticleLicenseUrl'=>'文章默认许可证地址'] as $key=>$label) {
        $input = new Text($key,null,'',$label,'填写 HTTP(S) 地址或站内绝对路径。');
        $input->addRule(static fn($value)=>ff_url($value)!=='','请输入有效的链接地址');
        $form->addInput($input);
    }
    $form->addInput(ff_select('ffFooter',$toggle,'on','站点页脚'));
    $form->addInput(new Text('ffFooterOwner',null,'','页脚署名','留空使用资料卡名称或站名。'));
    $form->addInput(new Textarea('ffFooterNote',null,'','页脚说明','显示为纯文字，可换行。'));
    $form->addInput(new Textarea('ffFooterMarkup',null,'','页脚格式化说明','支持 HTML 标题、段落、列表、图片和说明内链接。页脚链接会单独显示在说明与版权行之间。'));
    $form->addInput(new Text('ffFooterSeparator',null,'','页脚链接分隔符','例如 | 或 · 。留空时只使用间距。'));
    $links = new Textarea('ffFooterLinks',null,'','页脚链接','每行填写 名称 | 地址 | 可选图标，最多 12 条。图标支持图片地址、站内路径或 Iconify 名称。');
    $links->addRule(static fn($value)=>\FireflyTheme\SiteChrome::links($value)!==null,'请输入有效的页脚链接，每行使用 名称 | 地址。');
    $form->addInput($links);
    $form->addInput(ff_select('ffFooterFeeds',$toggle,'on','页脚订阅链接'));
    $form->addInput(ff_select('ffFloatingControls',$toggle,'on','悬浮按钮'));
    $form->addInput(ff_select('ffFloatingToc',$toggle,'on','悬浮文章目录','当前页没有可见的侧栏目录时显示。'));
    $form->addInput(ff_select('ffFloatingReader',$toggle,'on','悬浮沉浸阅读按钮','显示在桌面文章页。'));
    $form->addInput(ff_select('ffCategoryBar',$toggle,'on','分类导航栏'));
    $form->addInput(ff_select('ffCategoryArchive',$toggle,'on','分类导航栏 · 显示归档按钮'));
    $form->addInput(ff_select('ffCategoryShape',['rectangle'=>'圆角矩形','pill'=>'胶囊'],'rectangle','分类导航按钮形状'));
    $form->addInput(ff_select('ffTagShape',['pill'=>'主题色胶囊','pill-gray'=>'灰色胶囊','rectangle'=>'圆角矩形'],'pill','全站标签按钮样式'));
    $form->addInput(ff_select('ffArchiveCompact',$toggle,'on','归档页精简侧栏','隐藏分类、标签和日历组件，减少短列表下面的留白。'));
    $archiveSize = new Text('ffArchivePageSize',null,'30','归档每页文章数','1 至 100，填 0 时跟随 Typecho 阅读设置。');
    $archiveSize->addRule(static fn($value)=>filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>100]])!==false,'请输入 0 至 100 的整数');
    $form->addInput($archiveSize);
    $form->addInput(ff_select('ffFoldArchive',$toggle,'off','默认折叠归档较早年份'));
    $form->addInput(ff_select('ffSidebar', ['both'=>'双侧','left'=>'左侧','right'=>'右侧','none'=>'关闭'], 'both', '侧栏布局'));
    $form->addInput(ff_select('ffTabletSidebar',['left'=>'左侧','right'=>'右侧'],'left','双侧栏的平板优先位置'));
    $form->addInput(ff_select('ffSidebarOnPost',$toggle,'on','文章页侧栏','关闭后同时隐藏普通阅读中的文章目录。'));
    $form->addInput(ff_select('ffMobileSidebar',['inherit'=>'跟随侧栏设置','on'=>'独立显示','off'=>'关闭'],
        'inherit','手机底部组件','新启用主题时默认独立显示，手机端按各底部组件的页面设置显示。'));
    $emptyWidth = new Text('ffSidebarEmptyWidth',null,'60','无桌面侧栏时的正文宽度（%）','45 至 100。侧栏布局设为关闭时正文铺满。');
    $emptyWidth->addRule('required','请填写宽度')->addRule(
        static fn($value)=>filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>45,'max_range'=>100]])!==false,
        '请输入 45 至 100 的整数'
    );
    $form->addInput($emptyWidth);
    $sidebar = new Textarea('ffSidebarItems',null,'','侧栏组件配置','留空使用默认组件。广告可以设置图文、链接、显示次数与截止日期，每侧最多 4 个。导入或编辑后请保存外观设置。'
        .'<script type="application/json" id="ff-sidebar-defaults">'.json_encode(\FireflyTheme\Sidebar::defaults(),JSON_HEX_TAG|JSON_THROW_ON_ERROR).'</script>'
        .'<script defer src="'.ff_e(ff_asset('sidebar-editor.js')).'"></script>');
    $sidebar->addRule(static fn($value)=>$value===null || $value==='' || \FireflyTheme\Sidebar::parse($value)!==null,'请输入有效的 version 1 侧栏配置。');
    $form->addInput($sidebar);
    $form->addInput(ff_select('ffCalendarHeatmap',$toggle,'on','日历近一年热力图'));
    $startDate = new Text('ffSiteStarted',null,'','站点开始日期','填写 YYYY-MM-DD，按该日 UTC 零点起算。留空时从最早一篇公开文章的发布时间起算。');
    $startDate->addRule(static fn($value)=>is_string($value) && \FireflyTheme\ArticleActivity::validDay($value),'请输入有效日期。');
    $form->addInput($startDate);
    $form->addInput(ff_select('ffStatsTotalWords',$toggle,'off','站点统计 · 总字数','启用后按公开文章正文计算字符数。'));
    $layouts = ['list'=>'列表','grid'=>'网格'];
    $form->addInput(ff_select('ffLayout', $layouts, 'list', '桌面文章布局'));
    $form->addInput(ff_select('ffMobileLayout', $layouts, 'grid', '手机文章布局'));
    $form->addInput(ff_select('ffGridMasonry',$toggle,'off','网格瀑布流','只在网格布局且可容纳多列时按最短列排列。'));
    $column = new Text('ffGridWidth',null,'320','网格最小列宽','160 至 800 像素。空间不足时使用单列。');
    $column->addRule('required','请填写最小列宽')->addRule(
        static fn($value)=>filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>160,'max_range'=>800]]) !== false,
        '请输入 160 至 800 的整数'
    );
    $form->addInput($column);
    $form->addInput(ff_select('ffGridCoverFull',$toggle,'off','网格封面贴边'));
    $form->addInput(ff_select('ffCoverPosition',['left'=>'左侧','right'=>'右侧'],'right','列表封面位置'));
    $form->addInput(ff_select('ffTagsPosition',['bottom'=>'卡片底部','meta'=>'标题下方'],'bottom','列表标签位置'));
    $form->addInput(ff_select('ffTagsStyle',['chip'=>'胶囊','text'=>'文字'],'chip','列表底部标签样式'));
    foreach (['ffCardPublished'=>'日期','ffCardCategory'=>'分类','ffCardTags'=>'标签'] as $key=>$label) {
        $form->addInput(ff_select($key,['on'=>'显示','off'=>'隐藏'],'on','列表元信息 · '.$label));
    }
    foreach (['ffCardWords'=>'字数','ffCardMinutes'=>'阅读时间'] as $key=>$label) {
        $form->addInput(ff_select($key,$toggle,'off','列表元信息 · '.$label));
    }
    foreach (['ffStatsDate'=>'日期','ffStatsWords'=>'字数','ffStatsMinutes'=>'阅读时间','ffStatsIcons'=>'图标'] as $key=>$label) {
        $form->addInput(ff_select($key,$toggle,'on','卡片底部统计 · '.$label,'底部不显示标签时生效。'));
    }
    foreach (['ffTagCount'=>['3','列表标签数量'],'ffDescriptionLines'=>['2','列表摘要行数']] as $key=>[$default,$label]) {
        $number = new Text($key,null,$default,$label,'0 表示不限制');
        $number->addRule('required','请填写数量')->addRule('regexp','请输入 0 至 99 的整数','/^\d{1,2}$/');
        $form->addInput($number);
    }
    $form->addInput(ff_select('ffToc', ['on'=>'开启','off'=>'关闭'], 'on', '正文目录'));
    $form->addInput(ff_select('ffImmersive',$toggle,'on','桌面沉浸阅读'));
    $form->addInput(ff_select('ffImmersiveDefault',$toggle,'off','进入文章时默认开启沉浸阅读'));
    $form->addInput(ff_select('ffImmersiveToc', ['left'=>'左侧','right'=>'右侧','off'=>'关闭'], 'left', '桌面沉浸阅读目录'));
    $form->addInput(ff_select('ffCodeFolding',$toggle,'on','代码折叠'));
    $form->addInput(ff_select('ffCodeFoldDefault',$toggle,'on','默认折叠超长代码'));
    $form->addInput(ff_select('ffCodeLanguageBadge',$toggle,'on','代码语言徽章'));
    $form->addInput(ff_select('ffCodeLanguageLogo',$toggle,'off','代码语言图标'));
    $logoColor = new Text('ffCodeLanguageLogoColor',null,'mono','代码语言图标颜色','支持 mono、original、theme 或 #RRGGBB。');
    $logoColor->addRule('regexp','请输入有效颜色。','/^(?:mono|original|theme|#[a-fA-F0-9]{6})$/D');
    $form->addInput($logoColor);
    $form->addInput(new Text('ffCodeLanguageLogoExclude',null,'','不显示语言图标的语言','以空格或逗号分隔，例如 php, sql。'));
    foreach (['ffCodeFoldThreshold'=>['长代码折叠阈值',15], 'ffCodeFoldPreview'=>['长代码预览行数',8]] as $key=>[$label,$default]) {
        $input = new Text($key,null,(string)$default,$label,'1 至 500 行。');
        $input->addRule('required','请填写行数')->addRule(static fn($value)=>filter_var($value,FILTER_VALIDATE_INT,
            ['options'=>['min_range'=>1,'max_range'=>500]])!==false,'请输入 1 至 500 的整数。');
        $form->addInput($input);
    }
    require_once __DIR__.'/inc/ImageGrid.php';
    $form->addInput(new Text('ffImageDomains', null, \FireflyTheme\ImageReferrer::DEFAULT_DOMAINS, '图片免来源域名', '多个域名用空格分隔，支持 * 通配符。适用于封面、正文、壁纸等图片。留空可关闭。'));
    $form->addInput(ff_select('ffLastModified', ['on'=>'开启','off'=>'关闭'], 'on', '文章过期提醒'));
    $days = new Text('ffOutdatedDays', null, '30', '过期提醒天数', '从最后修改时间起算，达到该天数就显示。0 表示当天也显示更新日期。');
    $days->addRule('regexp','请输入非负整数','/^\d{1,6}$/');
    $form->addInput($days);
    foreach (['ffPostNavigation'=>'文章上下篇导航','ffRelatedPosts'=>'相关文章','ffRandomPosts'=>'随机文章'] as $key=>$label) {
        $form->addInput(ff_select($key, ['on'=>'开启','off'=>'关闭'], 'on', $label));
    }
    $form->addInput(ff_select('ffCallouts', ['github'=>'GitHub','obsidian'=>'Obsidian','vitepress'=>'VitePress','docusaurus'=>'Docusaurus'], 'github', '正文提醒框样式'));
    $form->addInput(ff_select('ffPythonAdmonitions', ['off'=>'关闭','on'=>'开启'], 'off', 'Python-Markdown 提醒框'));
    require_once __DIR__.'/inc/Diagrams.php';
    $light = ['editor','gruvbox','ayu','brutalist','spotless','ghibli','paper-cut','carbon-copy','pop-art'];
    $dark = ['editor','gruvbox','ayu','one-dark','cyberpunk'];
    $form->addInput(ff_select('ffDiagramLight', array_combine($light,$light), 'editor', 'Mermaid 浅色主题'));
    $form->addInput(ff_select('ffDiagramDark', array_combine($dark,$dark), 'editor', 'Mermaid 深色主题'));
    $server = new Text('ffPlantServer', null, '', 'PlantUML 服务地址', '填写 HTTP(S) 服务根地址，例如 https://uml.example.org/plantuml。跨域服务需允许 CORS。');
    $server->addRule(static fn($value)=>\FireflyTheme\Diagrams::endpoint($value) !== '', '请输入有效的 HTTP(S) 服务根地址');
    $form->addInput($server);
    $form->addInput(ff_select('ffPlantScope', ['off'=>'仅显示源码','public'=>'允许向此服务发送已公开、无密码的文章和页面中的图表'], 'off', 'PlantUML 发送范围'));
    foreach (['ffPlantLight'=>['default','浅色'], 'ffPlantDark'=>['cyborg','深色']] as $key=>[$default,$label]) {
        $choices = ['default'=>'服务默认','cyborg'=>'cyborg','materia'=>'materia','plain'=>'plain','bluegray'=>'bluegray'];
        $form->addInput(ff_select($key, $choices, $default, 'PlantUML '.$label.'主题'));
    }
    foreach (['ffFriendsPage'=>'友情链接','ffSponsorPage'=>'打赏支持','ffGuestbookPage'=>'留言板'] as $key=>$label) {
        $form->addInput(ff_select($key,['on'=>'启用','off'=>'关闭'],'on',$label.'页面'));
    }
    $sponsor = new Text('ffSponsorCid', null, '', '文章打赏按钮绑定的页面 CID', '选择已发布且使用打赏模板的页面。留空隐藏按钮。');
    $sponsor->addRule('regexp','请输入正整数','/^[1-9][0-9]{0,9}$/');
    $form->addInput($sponsor);
    $defaultAvatar = new Text('ffCommentAvatar',null,'','默认评论头像','填写站内绝对路径（如 /usr/uploads/avatar.webp）或 HTTP(S) 图片地址。用于未选头像的评论，留空时使用已启用的 Gravatar，否则显示昵称首字。');
    $defaultAvatar->addRule(static fn($value)=>trim((string)$value)==='' || ff_url($value)!=='','请输入有效的头像地址');
    $form->addInput($defaultAvatar);
    $form->addInput(ff_select('ffCommentRandomAvatar',$toggle,'on','启用随机评论头像',
        '需要 FireflyCore。访客打开头像面板时从栗次元获取图片地址。关闭后仍可使用默认头像和昵称首字，已发表的评论不受影响。'
        .'<a href="https://github.com/bluemoon23333/Typecho-Firefly/blob/main/docs/comments.md" target="_blank" rel="noopener noreferrer">Typecho 评论设置建议 ↗</a>'));
    foreach (CommentAvatars::FIELDS as $key=>[$default,$min,$max,$label,$help]) {
        $field = new Text($key,null,(string)$default,$label,"{$min} 至 {$max}，默认 {$default}。".$help);
        $field->input->setAttribute('type','number')->setAttribute('min',(string)$min)->setAttribute('max',(string)$max);
        $field->addRule('required','请输入数值')->addRule(static fn($value)=>CommentAvatars::valid($key,$value),"请输入 {$min} 至 {$max} 的整数");
        $form->addInput($field);
    }
    $form->addInput(ff_select('ffCommentReplyMail',$toggle,'off','评论回复邮件','需要重新启用新版 FireflyCore，配置下方发件邮箱和服务器 PHP mail()。仅通知主动订阅的评论者，收到已公开的直接回复时发送。'));
    $sender = new Text('ffCommentMailFrom',null,'','回复通知 · 发件邮箱','例如 noreply@example.org。使用邮件服务器允许的地址，留空不发送。');
    $sender->addRule(static fn($v)=>is_string($v) && filter_var($v,FILTER_VALIDATE_EMAIL)!==false,'请填写有效的发件邮箱。');
    $form->addInput($sender);
    $form->addInput(ff_select('ffAjaxComments', ['on'=>'开启','off'=>'使用原生提交'], 'on', '无刷新评论', '需要独立验证脚本的评论插件可使用原生提交。'));
}

function themeConfigHandle(array $settings, bool $initialize): void
{
    require_once __DIR__.'/inc/NavigationSetup.php';
    $request = \Typecho\Request::getInstance();
    $confirmation = $request->get(NavigationSetup::SUBMIT);
    $selected = array_keys(array_filter(AppearancePreset::CHOICES,
        static fn($name)=>$request->get($name)==='1'));
    if ($initialize || !$request->isPost() || ($confirmation === null && !$selected)) {
        if ($initialize) $settings['ffMobileSidebar'] = 'on';
        ThemeSettings::save($settings,$initialize);
        return;
    }
    $author = \Widget\User::alloc();
    $author->pass('administrator');
    $notice = \Widget\Notice::alloc();
    try {
        if ($confirmation !== null && $selected) {
            $notice->set('请分别应用外观预设和导航页面初始化。','notice');
        } elseif ($selected) {
            $preset = $request->get(AppearancePreset::SUBMIT);
            $result = is_string($preset) ? AppearancePreset::apply($preset,$selected) : null;
            if ($result === null) $notice->set('设置已变更，请查看更新后的预览。','notice');
            elseif (!$result) $notice->set('请选择要应用的预设项目。','notice');
            else $notice->set('已应用预设：'.implode('、',$result).'。','success');
        } else {
            $result = is_string($confirmation) ? NavigationSetup::apply($confirmation,(int)$author->uid) : null;
            if ($result === null) $notice->set('页面或绑定已变更，请查看更新后的预览。','notice');
            else $notice->set('页面初始化完成。新建 '.$result['created'].' 个页面，绑定 '.$result['reused'].' 个已有页面。','success');
        }
    } catch (\Throwable $error) {
        error_log('Firefly theme setup: '.$error->getMessage());
        $notice->set('应用失败。请查看当前预览后重试。','error');
    }
    \Typecho\Response::getInstance()->setStatus(302)
        ->setHeader('Location',\Typecho\Common::safeUrl(\Typecho\Common::url('options-theme.php',\Widget\Options::alloc()->adminUrl)))
        ->respond();
}

function ff_common_fields($layout)
{
    $cover = new Text('ff_cover',null,'','封面图片','填写 HTTP(S) 地址、站内绝对路径或 attachment:附件编号。随机封面会填入固定图片链接，保存后生效。');
    if (ff_opt('ffCoverRandom','off')==='on') {
        $sources = \FireflyTheme\Cover::urls(ff_opt('ffCoverSources')) ?? [];
        $cover->input->setAttribute('data-cover-sources',ff_e(json_encode($sources,JSON_THROW_ON_ERROR)));
    }
    $layout->addItem($cover);
    $layout->addItem(new Select('ff_cover_in_post',['inherit'=>'跟随主题','on'=>'开启','off'=>'关闭'],'inherit','详情页显示封面'));
    $layout->addItem(new Select('ff_cover_wallpaper',['inherit'=>'跟随主题','on'=>'开启','off'=>'关闭'],'inherit','详情封面替换壁纸',
        '仅在本页显示封面且已设置封面图片时生效。'));
    $layout->addItem(new Text('ff_seo_description', null, '', '搜索引擎描述'));
    $layout->addItem(new Text('ff_lang', null, '', '内容语言', '例如 zh-CN、en'));
    $layout->addItem(new Select('ff_toc', ['inherit'=>'跟随主题','on'=>'开启','off'=>'关闭'], 'inherit', '正文目录'));
}

function ff_editor_assets(bool $page = false): string
{
    $url = static fn($name) => ff_e(ff_asset($name).'?v='.filemtime(__DIR__.'/assets/'.$name));
    $html = '<link rel="stylesheet" href="'.$url('admin.css').'"><script defer src="'.$url('post-fields.js').'"></script>';
    $html .= '<script defer src="'.$url('cover-editor.js').'"></script>';
    if ($page) $html .= '<script defer src="'.$url('page-editor.js').'"></script>';
    return $html;
}

function themePostFields($layout)
{
    $layout->addItem(new Select('ff_outdated', ['inherit'=>'跟随主题','on'=>'开启','off'=>'关闭'], 'inherit', '文章过期提醒',
        ff_editor_assets()));
    ff_common_fields($layout);
    $pin = new Checkbox('ff_pinned', ['1'=>'首页置顶'], null, '置顶', '启用 FireflyCore 后在文章列表分页前排序，包括静态首页另设的文章列表。');
    $pin->input->setAttribute('name','ff_pinned');
    $layout->addItem($pin);
    $layout->addItem(new Text('ff_series', null, '', '所属系列'));
    $layout->addItem(new Text('ff_wiki_path', null, '', 'Wiki 原文路径', '可选，填写相对文章根目录的路径，例如 guide/field-notes.md。'));
    $layout->addItem(new Text('ff_series_order', null, '', '系列顺序', '从小到大排列，0 有效。留空时排在有序号的文章之后。'));
    $layout->addItem(new Textarea('ff_excerpt', null, '', '卡片摘要', '留空时提取 more 分隔前的文本或正文首段。'));
    $layout->addItem(new Text('ff_tag_order', null, '', '标签显示顺序', '按名称填写已关联的标签，用逗号分隔。未列出的标签按原生顺序排在后面。'));
    $layout->addItem(new Text('ff_source_url', null, '', '原文链接'));
    $layout->addItem(new Text('ff_license_name', null, '', '许可名称'));
    $layout->addItem(new Text('ff_license_url', null, '', '许可链接'));
}

function themePageFields($layout)
{
    ff_common_fields($layout);
    $layout->addItem(new Text('ff_directory_description', null, '', '页面简介', '显示在标题下方，留空使用默认说明。'));
    $layout->addItem(new Textarea('ff_page_data',null,'','页面数据 JSON',ff_editor_assets(true)));
}

function themeInit($archive)
{
    if ($archive->is('feed') && !$archive->is('single')) {
        // Strip terminal controls from native RSS and Atom HTML before Typecho serializes it as XML.
        \Widget\Base\Contents::pluginHandle()->contentEx_99 = static fn(?string $html): ?string =>
            $html===null ? null : \FireflyTheme\Ansi::plain($html);
    }
    if (!$archive->is('single')) return;
    if ($archive->is('page') && in_array($archive->template,\FireflyTheme\Pages::disabled(),true)) {
        throw new \Typecho\Widget\Exception('页面已关闭',404);
    }
    if (!\FireflyTheme\Cover::published($archive)) {
        $archive->setArchiveDescription((string) \Widget\Options::alloc()->description);
        $archive->setArchiveKeywords('');
    } else {
        if ($archive->is('page') && !$archive->is('index')) {
            $heading = \FireflyTheme\Navigation::pageHeading($archive);
            if ($heading!==$archive->title) $archive->setArchiveTitle($heading);
        }
        $archive->setArchiveDescription(\FireflyTheme\ShareMetadata::description($archive));
    }
}

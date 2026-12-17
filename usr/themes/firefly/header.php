<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;
require_once __DIR__.'/inc/view.php';
use FireflyTheme\Wallpaper;
use FireflyTheme\Music;
use FireflyTheme\Navigation;
use FireflyTheme\Pages;
use FireflyTheme\PageNavigation;
use FireflyTheme\ImageReferrer;
$home = $this->is('index') && !$this->is('single') && $this->request->filter('int')->get('page',1)<=1;
$site = $this->options;
$wall = ff_opt('ffWallpaper','banner');
$fullscreen = Wallpaper::fullscreenLayout();
$classic = $wall==='fullscreen' && $fullscreen==='classic';
$pref = ff_opt('ffSettings','off') === 'on';
$allowHue = $pref && ff_opt('ffHueAccess','on') === 'on';
$allowLayout = $pref && ff_opt('ffLayoutAccess','on') === 'on';
$allowBorder = $pref && ff_opt('ffCardBorderAccess','on') === 'on';
$allowColor = $pref && ff_opt('ffCardColorAccess','on') === 'on';
$allowWall = Wallpaper::visitorCan('ffWallpaperAccess');
$allowFullscreen = Wallpaper::visitorCan('ffFullscreenAccess');
$allowSakura = Wallpaper::visitorCan('ffSakuraAccess');
$sakura = ff_opt('ffSakura','off') === 'on';
$hasWall = $wall!=='none' || $allowWall;
$wallPreferences = Wallpaper::preferences();
$hasWallPreferences = in_array(true,array_column($wallPreferences,'allowed'),true);
$allowMode = ff_opt('ffModeAccess',ff_opt('ffSettings') === 'off' ? 'off' : 'on') === 'on';
$bundle = ff_build();
$title = $this->getArchiveTitle();
$partial = PageNavigation::enabled($this);
PageNavigation::protectResponse($this);
$headerOptions = $partial ? ['commentReply'=>'','antiSpam'=>''] : [];
if (\FireflyTheme\ShareMetadata::indexable($this) && ($directoryDescription = Pages::directoryDescription($this)) !== null) {
    $headerOptions['description'] = ff_e(ff_field($this,'ff_seo_description') ?: $directoryDescription);
}
$keywords = trim(ff_opt('ffSiteKeywords'));
if ($home && $keywords!=='') $headerOptions['keywords'] = ff_e($keywords);
// A subscription page advertises the site's articles, not its own comments.
$feedPage = $this->is('page') && !$this->hidden && in_array($this->template,['rss.php','atom.php'],true);
if ($feedPage) $headerOptions += ['rss2'=>'','rss1'=>'','atom'=>''];
$headerOptions = http_build_query($headerOptions);
$noSocial = $headerOptions==='' ? 'social=0' : 'social=0&'.$headerOptions;
$subtitle = trim(ff_opt('ffSiteSubtitle'));
$favicon = ff_url(ff_opt('ffFavicon')) ?: ff_asset('firefly-32.png');
$darkFavicon = ff_url(ff_opt('ffFaviconDark'));
$touchIcon = $favicon;
$touchIsPng = str_ends_with(strtolower((string)parse_url($touchIcon,PHP_URL_PATH)),'.png');
if (!$touchIsPng && str_ends_with(strtolower((string)parse_url($darkFavicon,PHP_URL_PATH)),'.png')) {
    $touchIcon = $darkFavicon;
    $touchIsPng = true;
}
$presentation = '';
foreach (['ffSearchColor'=>'search-fill','ffSearchDarkColor'=>'search-dark-fill'] as $key=>$variable) {
    $color = trim(ff_opt($key));
    if (preg_match('/^#[a-f0-9]{6}$/iD',$color)) $presentation .= ';--'.$variable.':'.$color;
}
foreach ([
    'search-opacity'=>['ffSearchOpacity',13,0,100,'%'], 'page-width'=>['ffPageWidth',100,48,160,'rem'], 'wall-dim'=>['ffWallpaperDim',20,0,90,'%'],
    'gradient-height'=>['ffGradientHeight',10,1,60,'%'], 'banner-nav-blur'=>['ffBannerNavBlur',12,0,40,'px'],
    'fullscreen-nav-blur'=>['ffFullscreenNavBlur',12,0,40,'px'], 'banner-title-size'=>['ffBannerTitleSize',48,20,96,'px'],
    'banner-sub-size'=>['ffBannerSubSize',24,12,64,'px'],
] as $variable=>[$option,$default,$min,$max,$unit]) $presentation .= ';--'.$variable.':'.Wallpaper::number($option,$default,$min,$max).$unit;
$presentation .= ';--banner-position:'.(Wallpaper::position(ff_opt('ffBannerPosition')) ?? '0% 20%');
$presentation .= ';--fullscreen-position:'.(Wallpaper::position(ff_opt('ffFullscreenPosition')) ?? 'center');
$presentation .= \FireflyTheme\SiteChrome::fontStyles();
?>
<!doctype html>
<html lang="<?= ff_e(str_replace('_','-',ff_locale())) ?>" class="<?= ff_opt('ffMode','system') === 'dark' ? 'dark' : '' ?>" data-mode="<?= ff_e(ff_opt('ffMode','system')) ?>"
      data-wall="<?= ff_e($wall) ?>" data-fullscreen="<?= $fullscreen ?>" data-allow-mode="<?= (int)$allowMode ?>" data-allow-hue="<?= (int)$allowHue ?>" data-allow-layout="<?= (int)$allowLayout ?>"
      data-layout="<?= ff_e(ff_opt('ffLayout','list')) ?>" data-mobile="<?= ff_e(ff_opt('ffMobileLayout','grid')) ?>"
      data-tag-shape="<?= ff_e(ff_opt('ffTagShape','pill')) ?>"
      data-border="<?= ff_opt('ffCardBorder','off')==='on' ? 'on' : 'off' ?>" data-color="<?= ff_opt('ffCardColor','off')==='on' ? 'on' : 'off' ?>"
      data-allow-border="<?= (int)$allowBorder ?>" data-allow-color="<?= (int)$allowColor ?>"
      data-allow-wall="<?= (int)$allowWall ?>" data-allow-fullscreen="<?= (int)$allowFullscreen ?>"
      data-allow-sakura="<?= (int)$allowSakura ?>" data-sakura="<?= $sakura ? 'on' : 'off' ?>"
      data-mobile-waves="<?= ff_e(ff_opt('ffMobileWaves','inherit')) ?>" data-mobile-gradient="<?= ff_e(ff_opt('ffMobileGradient','inherit')) ?>"
      data-desktop-blur-ramp="<?= ff_e(ff_opt('ffFullscreenBlurDesktop','on')) ?>" data-mobile-blur-ramp="<?= ff_e(ff_opt('ffFullscreenBlurMobile','on')) ?>"
      data-wall-preferences="<?= ff_e(json_encode($wallPreferences,JSON_THROW_ON_ERROR)) ?>"
      <?php foreach ($wallPreferences as $key=>$setting): if ($setting['range']===null): ?>
      data-<?= strtolower(preg_replace('/[A-Z]/','-$0',$key)) ?>="<?= ff_e($setting['value']) ?>"
      <?php endif; endforeach; ?>
      data-hue="<?= max(0,min(360,(int)ff_opt('ffHue','165'))) ?>"
      style="--hue:<?= max(0,min(360,(int)ff_opt('ffHue','165'))) ?>;--wall-opacity:<?= Wallpaper::number('ffWallpaperOpacity',80,0,100) ?>%;--wall-blur:<?= Wallpaper::number('ffWallpaperBlur',10,0,30) ?>px;--wall-card-opacity:<?= Wallpaper::number('ffWallpaperCardOpacity',60,0,100) ?>%<?= ff_e($presentation) ?>">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<?php if ($imageDomains = ImageReferrer::domains()): ?>
<meta name="ff-image-referrer-domains" content="<?= ff_e(json_encode($imageDomains,JSON_INVALID_UTF8_SUBSTITUTE)) ?>">
<?php endif; ?>
<meta name="theme-color" content="hsl(<?= max(0,min(360,(int)ff_opt('ffHue','165'))) ?> 12% <?= ff_opt('ffMode','system') === 'dark' ? '10%' : '96%' ?>)">
<title><?= ff_e(($title ? $title . ' · ' : '') . $site->title . ($home && $subtitle!=='' ? ' · '.$subtitle : '')) ?></title>
<link rel="icon" href="<?= ff_e($favicon) ?>">
<?php if ($darkFavicon!==''): ?><link rel="icon" media="(prefers-color-scheme: dark)" href="<?= ff_e($darkFavicon) ?>"><?php endif; ?>
<link rel="apple-touch-icon" href="<?= ff_e($touchIcon) ?>"<?= $touchIsPng ? ' type="image/png"' : '' ?>>
<script data-ff-appearance><?php readfile(__DIR__ . '/assets/appearance.js'); ?></script>
<script data-ff-chrome-init>
(() => {
    const route = () => location.pathname + location.search;
    const rendered = route();
    const restore = () => { if (route() !== rendered) location.reload(); };
    window.addEventListener('popstate', restore);
    window.addEventListener('firefly:navigation-ready', () => window.removeEventListener('popstate', restore), {once: true});
})();
</script>
<?php if (ff_opt('ffCustomFonts','on')==='on'): ?><link rel="stylesheet" href="<?= ff_e(ff_asset('fonts/fonts.css')) ?>"><?php endif; ?>
<?php foreach ($bundle['css'] as $css): ?><link rel="stylesheet" href="<?= ff_e(ff_asset('build/'.$css)) ?>"><?php endforeach ?>
<script data-ff-chrome-init>window.fireflyAppearance?.syncBrowserColor();</script>
<script type="module" data-ff-main src="<?= ff_e(ff_asset('build/'.$bundle['file'])) ?>"></script>
<?php if ($partial): ?><meta data-ff-page-head="start" content=""><?php endif; ?>
<?php if (\FireflyTheme\Analytics::eligible($this)): ?><meta data-ff-analytics-page content="public"><?php endif; ?>
<?php if ($this->is('single') && !$this->hidden && $this->isMarkdown && preg_match('~\[!|:::|!!!|\?\?\?~',(string)$this->text)):
    require_once __DIR__.'/inc/Callouts.php'; ?>
<link rel="stylesheet" href="<?= ff_e(ff_asset('callouts/'.\FireflyTheme\Callouts::theme().'.css')) ?>">
<?php endif; ?>
<?php if (!\FireflyTheme\ShareMetadata::indexable($this)):
    $this->header($noSocial); ?>
<meta name="robots" content="noindex,follow">
<?php elseif (ff_opt('ffShareMetadata','on')==='on'):
    ob_start();
    try {
        $this->header($noSocial);
        $nativeHead = ob_get_contents();
    } finally {
        ob_end_flush();
    }
    if (!preg_match('~<link\b[^>]*\srel\s*=\s*(?:"canonical"|\x27canonical\x27|canonical(?=[\s>]))~i',$nativeHead)): ?>
<link rel="canonical" href="<?= ff_e(\FireflyTheme\ShareMetadata::canonical($this)) ?>">
<?php endif;
    $existingSchemas = \FireflyTheme\ShareMetadata::existingSchemas($nativeHead);
    $existingSchemaTypes = \FireflyTheme\ShareMetadata::existingTypes($existingSchemas);
    require __DIR__.'/partials/share-metadata.php';
else: $this->header($headerOptions); endif; ?>
<?php if ($feedPage): ?>
<link rel="alternate" type="application/rss+xml" title="<?= ff_e($site->title) ?> RSS 2.0" href="<?= ff_e($site->feedUrl) ?>">
<link rel="alternate" type="application/atom+xml" title="<?= ff_e($site->title) ?> Atom" href="<?= ff_e($site->feedAtomUrl) ?>">
<?php endif; ?>
<?php if ($partial): ?><meta data-ff-page-head="end" content=""><?php endif; ?>
</head>
<body id="ff-page-top" tabindex="-1" class="<?= $home ? 'is-home' : 'is-inner' ?>" data-sidebar="<?= ff_e(ff_opt('ffSidebar','both')) ?>"
      data-tablet-sidebar="<?= ff_opt('ffTabletSidebar','left')==='right' ? 'right' : 'left' ?>"
      style="--sidebar-empty-width:<?= max(45,min(100,(int)ff_opt('ffSidebarEmptyWidth','60'))) ?>%">
<?php if ($partial): ?>
<div data-ff-route-progress aria-hidden="true"></div>
<div id="ff-page-shell" data-ff-navigation="<?= ff_e(PageNavigation::revision()) ?>"
     data-ff-index="<?= ff_e($site->index) ?>" data-ff-admin="<?= ff_e($site->adminUrl) ?>"
     data-ff-home-layout="<?= str_starts_with((string)$site->frontPage,'page:') ? '0' : '1' ?>">
<?php endif; ?>
<a class="skip" href="#content-column"><?= ff_e(ff_t('skipToMainContent')) ?></a>
<header class="navbar" data-scroll="<?= ff_e(ff_opt('ffNavbarMode','dynamic')) ?>"
        data-banner-glass="<?= ff_e(ff_opt('ffBannerNavGlass','semi')) ?>" data-fullscreen-glass="<?= ff_e(ff_opt('ffFullscreenNavGlass','semifull')) ?>"
        data-nav-width="<?= ff_e(ff_opt('ffNavbarWidth','content')) ?>" data-nav-align="<?= ff_e(ff_opt('ffNavbarAlign','center')) ?>"
        data-nav-tint="<?= ff_opt('ffNavbarTint','off')==='on' ? 'on' : 'off' ?>">
<?php $logo = ff_url(ff_opt('ffLogo')); $darkLogo = ff_url(ff_opt('ffLogoDark')) ?: ($logo ?: ff_asset('firefly-dark.png'));
$logo = $logo ?: ff_asset('firefly-light.png');
$logoIcon = trim(ff_opt('ffNavbarIcon'));
$navTitle = trim(ff_opt('ffNavbarTitle')) ?: $site->title; ?>
<a class="brand" href="<?= ff_e($site->siteUrl) ?>"><?php if ($logoIcon!==''): ?><?= \FireflyTheme\BannerIcons::render($logoIcon) ?>
<?php else: ?><img class="brand-light"<?= ImageReferrer::attribute($logo) ?> src="<?= ff_e($logo) ?>" alt=""><img class="brand-dark"<?= ImageReferrer::attribute($darkLogo) ?> src="<?= ff_e($darkLogo) ?>" alt=""><?php endif; ?><span><?= ff_e($navTitle) ?></span></a>
<details class="pages-menu" open><summary aria-label="<?= ff_e(ff_t('navLinks')) ?>"><?= ff_layout_icon('menu') ?></summary><nav aria-label="<?= ff_e(ff_t('navLinks')) ?>">
<?php foreach (Navigation::items($this) as $index=>$item): ?>
<?php if (isset($item['children'])): ?>
<details class="nav-group"><summary aria-controls="ff-nav-group-<?= (int)$index ?>"><?= Navigation::icon($item) ?><span class="nav-label"><?= ff_e($item['name']) ?></span>
<span class="nav-desktop-arrow" aria-hidden="true"><?= \FireflyTheme\BannerIcons::render('material-symbols:keyboard-arrow-down-rounded') ?></span></summary>
<div id="ff-nav-group-<?= (int)$index ?>" class="nav-submenu">
<?php endif; ?>
<?php foreach ($item['children'] ?? [$item] as $link): ?>
<a href="<?= ff_e($link['url']) ?>"<?= !empty($link['current']) ? ' aria-current="page"' : '' ?><?= !empty($link['external']) ? ' target="_blank" rel="noopener"' : '' ?>><?= Navigation::icon($link) ?><span class="nav-label"><?= ff_e($link['name']) ?></span>
<?php if (!empty($link['external'])): ?><span class="nav-source-external" aria-hidden="true"><?= \FireflyTheme\BannerIcons::render('fa7-solid:arrow-up-right-from-square') ?></span>
<?php elseif (!isset($item['children'])): ?><span class="nav-drawer-link-arrow" aria-hidden="true"><?= \FireflyTheme\BannerIcons::render('material-symbols:chevron-right-rounded') ?></span><?php endif; ?></a>
<?php endforeach; if (isset($item['children'])): ?></div></details><?php endif; endforeach; ?></nav>
<dialog class="mobile-nav" aria-label="<?= ff_e(ff_t('navLinks')) ?>"><div class="drawer-heading"><strong><?= ff_e($navTitle) ?></strong>
<button type="button" aria-label="<?= ff_e(ff_t('announcementClose')) ?>"><?= \FireflyTheme\BannerIcons::render('material-symbols:close-rounded') ?></button></div></dialog></details>
<script data-ff-chrome-init>if (innerWidth < 1024) document.currentScript.previousElementSibling.open = false;</script>
<div class="nav-tools">
<?php $inlineSearch = ff_opt('ffNavbarSearch','inline')==='inline'; if ($inlineSearch): ?>
<div class="nav-search-inline"><?php $this->need('partials/search-form.php'); ?></div>
<?php endif; ?>
<details class="popover nav-search-popover<?= $inlineSearch ? ' nav-search-compact' : '' ?>"><summary aria-label="<?= ff_e(ff_t('search')) ?>"><?= ff_layout_icon('search') ?></summary><div class="panel">
<?php $this->need('partials/search-form.php'); ?></div></details>
<?php if (ff_opt('ffMusicNavbar','on')==='on'): ?>
<details class="popover ff-music-popover"<?= $partial ? ' data-swup-persist="ff-navbar-music"' : '' ?>><summary aria-label="<?= ff_e(ff_t('music')) ?>"><?= ff_layout_icon('musicNote') ?></summary>
<div class="panel"><?php if (Music::enabled('Navbar')): $musicPlacement = 'navbar'; require __DIR__.'/partials/music-view.php'; else: ?>
<p role="status"><?= ff_e(ff_t('musicNoSongs')) ?></p>
<?php endif; ?></div></details>
<?php endif; ?>
<?php if ($hasWall && Wallpaper::videos()) $this->need('partials/wallpaper-controls.php'); ?>
<?php require __DIR__.'/partials/appearance-panel.php'; ?>
<?php if ($allowMode): 
$modeIcons = ['light'=>'wb-sunny-outline-rounded','dark'=>'dark-mode-outline-rounded','system'=>'brightness-auto-outline-rounded'];
$modeIcon = static fn($mode)=>\FireflyTheme\BannerIcons::render('material-symbols:'.$modeIcons[$mode]);
?><div class="mode-switch" hidden>
<button type="button" class="mode-trigger" aria-expanded="false" aria-controls="ff-mode-options" aria-label="<?= ff_e(ff_t('lightMode').' / '.ff_t('darkMode')) ?>"><span class="mode-light"><?= $modeIcon('light') ?></span><span class="mode-dark"><?= $modeIcon('dark') ?></span></button>
<div id="ff-mode-options" class="panel mode-options" role="group" aria-label="<?= ff_e(ff_t('settingsTabAppearance')) ?>" inert>
<?php foreach ($modeIcons as $mode=>$icon): ?><button type="button" data-scheme-choice="<?= $mode ?>" aria-pressed="false"><?= $modeIcon($mode) ?><?= ff_e(ff_t($mode.'Mode')) ?></button><?php endforeach ?>
</div></div><?php endif; ?>
</div></header>
<?php if ($sakura || $allowSakura): $petals = \FireflyTheme\Petals::options(ff_opt('ffSakuraOptions')) ?? \FireflyTheme\Petals::options(''); ?>
<div data-sakura-effect data-swup-persist="ff-sakura" data-petal-src="<?= ff_e(ff_asset('sakura.png')) ?>" data-petal-count="<?= Wallpaper::number('ffSakuraCount',21,1,60) ?>"
     data-petal-options="<?= ff_e(json_encode($petals,JSON_THROW_ON_ERROR)) ?>" style="z-index:<?= $petals['zIndex'] ?>" aria-hidden="true"></div>
<?php endif; ?>
<?php $wallHeading = \FireflyTheme\Cover::wallHeading($this);
if ($wallHeading) $this->need('partials/post-lead.php');
elseif ($hasWall) $this->need('partials/wallpaper.php'); ?>
<?php if ($home && ($allowWall || in_array($wall,['banner','fullscreen'],true))): ?>
<?php $showStack = ($wall==='fullscreen' || $allowWall) && ff_opt('ffFullscreenPosts','off')==='on'; ?>
<section class="hero">
<?php if ($showStack): ?><div class="hero-feature"><?php endif; ?>
<div class="hero-text">
<h1><?= ff_e(ff_opt('ffBannerTitle',$site->title)) ?></h1>
<?php $this->need('partials/banner-subtitle.php'); ?>
<?php if (ff_opt('ffBannerLinksEnabled','on')==='on') $this->need('partials/banner-links.php'); ?>
</div>
<?php if ($showStack): $this->need('partials/post-stack.php'); ?></div><?php endif; ?>
<?php if (ff_opt('ffWallpaperCarousel','off')==='on' || Wallpaper::visitorCan('ffCarouselAccess')): ?>
<div class="wall-controls" data-wall-controls hidden role="group" aria-label="<?= ff_e(ff_t('wallpaperCarousel')) ?>">
<button type="button" data-wall-prev aria-label="<?= ff_e(ff_t('dynamicPreviousImage')) ?>">‹</button>
<button type="button" data-wall-pause data-play="<?= ff_e(ff_t('musicPlay')) ?>" data-pause="<?= ff_e(ff_t('musicPause')) ?>"><?= ff_e(ff_t('musicPause')) ?></button>
<button type="button" data-wall-next aria-label="<?= ff_e(ff_t('dynamicNextImage')) ?>">›</button></div>
<?php endif; if ($allowWall || $wall==='fullscreen'): ?>
<a class="hero-down" href="#main-grid" aria-label="<?= ff_e(ff_t('postList')) ?>"><?= \FireflyTheme\BannerIcons::render('material-symbols:keyboard-arrow-down-rounded') ?></a>
<?php endif; ?></section>
<?php endif; ?>
<?php if (!$home && !$wallHeading && ($allowWall || $wall==='banner' || $classic || ($allowFullscreen && $wall==='fullscreen'))):
    if ($this->is('post')) {
        if (\FireflyTheme\Cover::published($this)) $this->need('partials/banner-post.php');
    } elseif (!$this->hidden && $title !== null && $title !== '') {
        $bannerTitle = $this->is('archive','404') ? ff_t('notFound') : $title;
        if ($this->is('page') && $this->template==='timeline.php') {
            require_once __DIR__.'/inc/Timeline.php';
            $bannerTitle = \FireflyTheme\Timeline::bannerTitle($this->request,$bannerTitle);
        } ?>
        <div class="inner-hero banner-page-title" aria-hidden="true"><strong><?= ff_e($bannerTitle) ?></strong></div>
    <?php }
endif; ?>
<div id="main-grid"><main id="content-column" tabindex="-1">
<?php if (ff_opt('ffCategoryBar','on')==='on' && !$this->is('404')) $this->need('partials/category-bar.php'); ?>
<?php if ($partial): ?><div id="ff-route-content"><?php endif; ?>

<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

use FireflyTheme\Wallpaper;
use FireflyTheme\ImageReferrer;

$mode = ff_opt('ffWallpaper','banner');
$carousel = ff_opt('ffWallpaperCarousel','off') === 'on';
$hasCarousel = $carousel || Wallpaper::visitorCan('ffCarouselAccess');
$switchable = Wallpaper::visitorCan('ffWallpaperAccess');
$hasClassicLayout = $mode==='fullscreen' && (Wallpaper::fullscreenLayout()==='classic' || Wallpaper::visitorCan('ffFullscreenAccess'));
$images = Wallpaper::images();
$cover = \FireflyTheme\Cover::detail($this,asWallpaper:true);
$fallback = ff_asset('meadow.webp');
$desktop = $images['desktop'][0];
$mobile = $images['mobile'][0];
$multiple = count($images['desktop'])>1 || count($images['mobile'])>1;
$effect = ff_opt('ffWallpaperEffect','zoom');
$initialLoading = $switchable || $cover ? ' loading="lazy"' : '';
$picture = static function (string $desktop,string $mobile) use ($initialLoading): void {
    $desktopPolicy = ImageReferrer::attribute($desktop);
    $mobilePolicy = ImageReferrer::attribute($mobile);
    ?>
<?php if ($desktopPolicy !== $mobilePolicy): ?>
<div class="wall-layer is-active">
<picture class="wall-layer"><source media="(width &lt; 1024px)" srcset="<?= ff_e($mobile) ?>">
<img data-wall-mobile-image<?= $mobilePolicy ?> alt="" fetchpriority="high"<?= $initialLoading ?>></picture>
<picture class="wall-layer"><source media="(min-width:1024px)" srcset="<?= ff_e($desktop) ?>">
<img data-wall-desktop-image<?= $desktopPolicy ?> alt="" fetchpriority="high"<?= $initialLoading ?>></picture>
</div>
<?php else: ?><picture class="wall-layer is-active">
<?php if ($mobile !== $desktop): ?><source media="(width &lt; 1024px)" srcset="<?= ff_e($mobile) ?>"><?php endif; ?>
<img<?= $desktopPolicy ?> src="<?= ff_e($desktop) ?>" alt="" fetchpriority="high"<?= $initialLoading ?>></picture>
<?php endif;
};
?>
<div class="wallpaper" aria-hidden="true" data-wallpaper data-wall-effect="<?= ff_e($effect) ?>"
     data-wall-desktop="<?= ff_e(json_encode($images['desktop'], JSON_INVALID_UTF8_SUBSTITUTE)) ?>"
     data-wall-mobile="<?= ff_e(json_encode($images['mobile'], JSON_INVALID_UTF8_SUBSTITUTE)) ?>"
     data-wall-initial-desktop="<?= ff_e($desktop) ?>" data-wall-initial-mobile="<?= ff_e($mobile) ?>"
     data-wall-fallback="<?= ff_e($fallback) ?>" data-wall-interval="<?= $hasCarousel ? Wallpaper::number('ffWallpaperSeconds',5,2,60)*1000 : 0 ?>">
<div class="wallpaper-images" data-swup-persist="ff-wallpaper-images">
<?php if (!$multiple): $picture($desktop,$mobile); else:
    $randomDesktop = $images['desktop'][array_rand($images['desktop'])];
    $randomMobile = $images['mobile'][array_rand($images['mobile'])];
    ?>
<template data-wall-start="desktop" data-desktop="<?= ff_e($randomDesktop) ?>" data-mobile="<?= ff_e($mobile) ?>"><?php $picture($randomDesktop,$mobile); ?></template>
<template data-wall-start="mobile" data-desktop="<?= ff_e($desktop) ?>" data-mobile="<?= ff_e($randomMobile) ?>"><?php $picture($desktop,$randomMobile); ?></template>
<noscript><?php $picture($desktop,$mobile); ?></noscript>
<script data-ff-chrome-init>
(() => {
    const script = document.currentScript;
    const layers = script.parentElement;
    const wall = layers.closest('[data-wallpaper]');
    const device = matchMedia('(min-width:1024px)').matches ? 'desktop' : 'mobile';
    const initial = layers.querySelector(`template[data-wall-start="${device}"]`);
    wall.dataset.wallInitialDesktop = initial.dataset.desktop;
    wall.dataset.wallInitialMobile = initial.dataset.mobile;
    layers.prepend(initial.content);
    for (const node of layers.querySelectorAll('template,noscript')) node.remove();
    script.remove();
})();
</script>
<?php endif; ?>
</div>
<?php if ($cover): ?>
<div class="wallpaper-cover">
<img<?= ImageReferrer::attribute($cover[0]) ?> src="<?= ff_e($cover[0]) ?>" alt="" fetchpriority="high"<?= $switchable ? ' loading="lazy"' : '' ?>
     data-wall-cover="<?= ff_e(json_encode(array_slice($cover,1),JSON_INVALID_UTF8_SUBSTITUTE)) ?>">
</div>
<?php endif; ?>
<?php if ($videos = Wallpaper::videos()): ?>
<video class="wallpaper-video" data-wall-video="<?= ff_e(json_encode($videos,JSON_INVALID_UTF8_SUBSTITUTE)) ?>"
       data-video-order="<?= ff_opt('ffWallpaperVideoOrder','order')==='random' ? 'random' : 'order' ?>"
       muted playsinline preload="none"></video>
<?php endif; ?>
<?php if ((ff_opt('ffWaves','on')==='on' || ff_opt('ffMobileWaves')==='on' || Wallpaper::visitorCan('ffWavesAccess'))
    && ($switchable || $mode==='banner' || $hasClassicLayout)): ?>
<div class="wallpaper-waves">
<svg class="waves-preview" viewBox="0 24 150 28" preserveAspectRatio="none" shape-rendering="geometricPrecision" aria-hidden="true">
<defs><path id="ff-wall-wave" d="M-160 44c30 0 58-18 88-18s 58 18 88 18 58-18 88-18 58 18 88 18 v48h-352z"/></defs>
<use href="#ff-wall-wave" x="-42" y="0" opacity=".25"/>
<use href="#ff-wall-wave" x="2.641" y="3" opacity=".5"/>
<use href="#ff-wall-wave" x="48.944" y="5" opacity=".65"/>
<use href="#ff-wall-wave" x="92.468" y="7" opacity=".75"/>
</svg>
<canvas data-waves></canvas>
</div><?php endif; ?>
<?php if ($switchable || $hasClassicLayout): ?>
<span class="inner-wall-cue"><?= \FireflyTheme\BannerIcons::render('material-symbols:keyboard-arrow-down-rounded') ?></span>
<?php endif; ?></div>

<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

use FireflyTheme\BannerIcons;
use FireflyTheme\Wallpaper;

$tabs = array_filter([
    'appearance'=>[$allowHue || $allowLayout || $allowBorder || $allowColor,'settingsTabAppearance','material-symbols:palette'],
    'wallpaper'=>[$allowWall || $allowFullscreen || $hasWallPreferences,'settingsTabWallpaper','material-symbols:wallpaper'],
    'effects'=>[$allowSakura,'settingsTabEffects','mdi:flower-poppy'],
],static fn($item)=>$item[0]);
if (!$tabs) return;

$icon = static fn($name)=>BannerIcons::render('material-symbols:'.$name);
$heading = static function(string $key,string $label): void {
    $name = ff_t($label);
    ?><div class="appearance-section-heading"><strong class="appearance-section-name"><?= ff_e($name) ?></strong>
    <button type="button" class="appearance-reset" data-reset="<?= $key ?>" disabled
            aria-label="<?= ff_e(ff_t('reset').' · '.$name) ?>" title="<?= ff_e(ff_t('reset')) ?>">
        <?= BannerIcons::render('fa7-solid:arrow-rotate-left') ?>
    </button>
    <?php if ($key==='hue'): ?><output aria-hidden="true" data-hue-value></output><?php endif; ?>
    </div><?php
};
$choice = static function(string $key,string $label,array $options) use ($heading,$icon): void {
    ?><section class="appearance-choice-group" data-appearance-section="<?= $key ?>">
    <?php $heading($key,$label); ?>
    <div class="appearance-choices" role="group" aria-label="<?= ff_e(ff_t($label)) ?>">
    <?php foreach ($options as $value=>[$text,$symbol]): ?>
    <button type="button" data-pref="<?= $key ?>" data-value="<?= $value ?>" aria-pressed="false"><?= $icon($symbol) ?><?= ff_e(ff_t($text)) ?></button>
    <?php endforeach; ?>
    </div></section><?php
};
$switch = static function(string $key,string $label,string $symbol) use ($icon): void {
    ?><label class="appearance-toggle"><?= $icon($symbol) ?><span><?= ff_e(ff_t($label)) ?></span>
    <input type="checkbox" role="switch" data-pref="<?= $key ?>" aria-label="<?= ff_e(ff_t($label)) ?>"></label><?php
};
$wallFields = array_filter(Wallpaper::VISITOR_OPTIONS,static fn($key)=>$wallPreferences[$key]['allowed'],ARRAY_FILTER_USE_KEY);
$bannerFields = array_filter($wallFields,static fn($field)=>$field[4]===null);
$overlayFields = array_diff_key($wallFields,$bannerFields);
?>
<details class="popover appearance" hidden>
<summary aria-label="<?= ff_e(ff_t('settingsTabAppearance')) ?>"><?= ff_layout_icon('appearance') ?></summary>
<div class="panel">
<?php if (count($tabs)>1): ?><div class="appearance-tabs" role="group" aria-label="<?= ff_e(ff_t('settingsTabAppearance')) ?>">
<?php foreach ($tabs as $key=>[, $label,$symbol]): ?>
<button type="button" data-appearance-tab="<?= $key ?>" aria-pressed="false"><?= BannerIcons::render($symbol) ?><?= ff_e(ff_t($label)) ?></button>
<?php endforeach; ?>
</div><?php endif; ?>
<?php if (isset($tabs['appearance'])): ?><div data-appearance-pane="appearance">
<?php if ($allowHue): ?>
<section class="appearance-hue"><?php $heading('hue','themeColor'); ?>
<div class="appearance-hue-track">
    <input type="range" min="0" max="360" step="5" data-pref="hue" aria-label="<?= ff_e(ff_t('themeColor')) ?>">
</div></section>
<?php endif;
if ($allowLayout) $choice('layout','postListLayout',[
    'list'=>['postListLayoutList','menu'], 'grid'=>['postListLayoutGrid','grid-view'],
]);
if ($allowBorder || $allowColor): ?>
<section class="appearance-card-group"><?php $heading('cards','cardSettings');
if ($allowBorder) $switch('border','cardBorder','border-outer-rounded');
if ($allowColor) $switch('color','cardFollowTheme','palette'); ?>
</section><?php endif; ?>
</div><?php endif; ?>
<?php if (isset($tabs['wallpaper'])): ?><div data-appearance-pane="wallpaper">
<?php if ($allowWall) $choice('wall','wallpaperMode',[
    'banner'=>['wallpaperBannerMode','image-outline'], 'fullscreen'=>['wallpaperFullscreenMode','wallpaper'],
    'overlay'=>['wallpaperOverlayMode','full-coverage-outline-rounded'], 'none'=>['wallpaperNoneMode','hide-image-outline'],
]);
if ($allowFullscreen) $choice('fullscreen','fullscreenLayout',[
    'classic'=>['fullscreenClassicLayout','view-day-outline'], 'hero'=>['fullscreenHeroLayout','desktop-landscape-outline-rounded'],
]);
if ($overlayFields): ?><section data-appearance-section="overlay"><?php $heading('overlay','overlaySettings'); ?>
<?php foreach ($overlayFields as $key=>[, , $label, , $range,$scope]): ?>
<label class="appearance-range" data-wall-scope="<?= $scope ?>">
<span><?= ff_e(ff_t($label)) ?></span>
<output aria-hidden="true" data-wall-unit="<?= $key==='wallBlur' ? 'px' : '%' ?>"></output>
<input type="range" min="<?= $range[0] ?>" max="<?= $range[1] ?>" data-pref="<?= $key ?>" aria-label="<?= ff_e(ff_t($label)) ?>">
</label><?php endforeach; ?>
</section><?php endif;
if ($bannerFields): ?><section data-appearance-section="banner"><?php $heading('banner','wallpaperSettings');
    $symbols = ['bannerText'=>'titlecase-rounded','carousel'=>'view-carousel-outline','waves'=>'airwave-rounded','gradient'=>'gradient'];
    foreach ($symbols as $key=>$symbol) {
        if (isset($bannerFields[$key])) $switch($key,$bannerFields[$key][2],$symbol);
    }
?></section><?php endif; ?>
</div><?php endif; ?>
<?php if (isset($tabs['effects'])): ?><div data-appearance-pane="effects">
<section><?php $heading('sakura','sakuraEffect'); $switch('sakura','sakuraEffect','local-florist-outline'); ?></section>
</div><?php endif; ?>
</div></details>

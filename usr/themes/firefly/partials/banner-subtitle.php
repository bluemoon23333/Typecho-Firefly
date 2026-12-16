<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

use FireflyTheme\Wallpaper;

$lines = Wallpaper::subtitleLines(ff_opt('ffBannerSubtitles')) ?: [ff_opt('ffBannerSub',(string)$this->options->description)];
$animate = ff_opt('ffBannerTypewriter','off')==='on' && $lines[0]!=='';
if (!$animate): ?>
<p><?= ff_e($lines[array_rand($lines)]) ?></p>
<?php else: ?>
<div class="banner-subtitle-row" data-banner-typewriter
     data-speed="<?= Wallpaper::number('ffBannerTypeSpeed',100,20,1000) ?>"
     data-delete-speed="<?= Wallpaper::number('ffBannerDeleteSpeed',50,20,1000) ?>"
     data-pause-time="<?= Wallpaper::number('ffBannerTypePause',2000,250,10000) ?>">
<p class="banner-subtitle">
<span class="banner-subtitle-static"><?= ff_e($lines[0]) ?></span>
<span class="banner-subtitle-sizing" aria-hidden="true" hidden><?php foreach ($lines as $line): ?><span><?= ff_e($line) ?></span><?php endforeach; ?></span>
<span data-banner-output aria-hidden="true" hidden></span>
</p>
<?php if (count($lines)>1 && ff_opt('ffBannerTypeControls','on')==='on'): $pause = ff_e(ff_t('typewriterPause')); ?>
<button type="button" data-banner-toggle aria-label="<?= $pause ?>" title="<?= $pause ?>"
        data-play="<?= ff_e(ff_t('typewriterPlay')) ?>" data-pause="<?= $pause ?>" hidden><?= ff_layout_icon('wallPause') ?><?= ff_layout_icon('wallPlay') ?></button>
<?php endif; ?>
</div>
<?php endif; ?>

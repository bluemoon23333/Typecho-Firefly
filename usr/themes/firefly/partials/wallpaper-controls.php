<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;
$multiple = count(\FireflyTheme\Wallpaper::videos())>1;
$play = ff_e(ff_t('videoPlay'));
?>
<div class="wall-video-controls" data-video-controls role="group" aria-label="<?= $play ?>" hidden>
<button type="button" data-video-toggle data-play="<?= $play ?>" data-pause="<?= ff_e(ff_t('videoPause')) ?>"
        aria-label="<?= $play ?>" title="<?= $play ?>"><?= ff_layout_icon('wallPlay') ?><?= ff_layout_icon('wallPause') ?></button>
<?php if ($multiple): ?>
<button type="button" data-video-prev title="<?= ff_e(ff_t('videoPrev')) ?>" aria-label="<?= ff_e(ff_t('videoPrev')) ?>" hidden><?= ff_layout_icon('wallPrev') ?></button>
<button type="button" data-video-next title="<?= ff_e(ff_t('videoNext')) ?>" aria-label="<?= ff_e(ff_t('videoNext')) ?>" hidden><?= ff_layout_icon('wallNext') ?></button>
<?php endif; ?>
<span class="wall-video-status" data-video-status role="status" data-error="<?= ff_e(ff_t('videoLoadError')) ?>"></span>
</div>

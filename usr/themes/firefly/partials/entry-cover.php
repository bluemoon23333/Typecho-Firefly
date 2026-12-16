<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

use FireflyTheme\BannerIcons;
use FireflyTheme\Cover;

[$words,$minutes] = ff_reading_stats($this);
?>
<div class="entry-cover-hero">
<?= Cover::image($cover,'entry-cover','eager',$this) ?>
<div class="entry-cover-stats">
<span><?= ff_layout_icon('words') ?><?= $words ?> <?= ff_e(ff_plural($words,'wordCount','wordsCount','wordsCountMany')) ?></span>
<span><?= ff_layout_icon('minutes') ?><?= $minutes ?> <?= ff_e(ff_plural($minutes,'minuteCount','minutesCount','minutesCountMany')) ?></span>
<?php if ((string)$this->password !== ''): ?><span><?= BannerIcons::render('material-symbols:lock-outline') ?><?= ff_e(ff_t('postPasswordProtected')) ?></span><?php endif; ?>
</div>
<div class="entry-cover-heading">
<h1><?= ff_e($this->title) ?></h1>
<?php require __DIR__.'/meta.php'; ?>
</div>
</div>

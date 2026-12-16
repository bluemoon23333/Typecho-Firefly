<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;
$metadata = ff_opt('ffBannerPostInfo','description')==='meta';
?>
<div class="inner-hero">
<strong class="banner-post-title"><?= ff_e($this->title) ?></strong>
<?php if ($metadata): [$words,$minutes] = ff_reading_stats($this); ?>
<div class="banner-post-meta">
<span><?= ff_layout_icon('date') ?><?= ff_e(ff_t('publishedAt')) ?> <time datetime="<?= ff_e($this->date->format('c')) ?>"><?= ff_e($this->date->format('Y-m-d')) ?></time></span>
<?php if ($this->modified > $this->created): $updated = new \Typecho\Date($this->modified); ?>
<span><?= ff_layout_icon('bannerUpdate') ?><?= ff_e(ff_t('updatedAt')) ?> <time datetime="<?= ff_e($updated->format('c')) ?>"><?= ff_e($updated->format('Y-m-d')) ?></time></span>
<?php endif; ?>
<span><?= ff_layout_icon('words') ?><?= $words ?> <?= ff_e(ff_plural($words,'wordCount','wordsCount','wordsCountMany')) ?></span>
<span><?= ff_layout_icon('minutes') ?><?= $minutes ?> <?= ff_e(ff_plural($minutes,'minuteCount','minutesCount','minutesCountMany')) ?> · <?= ff_e(ff_t('readTime')) ?></span>
</div>
<?php elseif (($description = ff_excerpt($this))!==''): ?>
<div class="banner-post-divider"></div>
<div class="banner-post-description"><?= ff_layout_icon('bannerQuote') ?><p><?= ff_e($description) ?></p><?= ff_layout_icon('bannerQuote') ?></div>
<?php endif; ?>
</div>

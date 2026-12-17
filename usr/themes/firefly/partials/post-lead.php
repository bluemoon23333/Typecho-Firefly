<?php
if (!defined('__TYPECHO_ROOT_DIR__') || $this->hidden) return;

use FireflyTheme\Navigation;

[$words,$minutes] = ff_reading_stats($this);
$summary = ff_excerpt($this,140);
$categories = $this->categories;
$tags = ff_post_tags($this);
$lang = ff_field($this,'ff_lang');
?>
<header class="post-lead" data-align="<?= ff_opt('ffPostLeadAlign','left')==='center' ? 'center' : 'left' ?>"<?= $lang!=='' ? ' lang="'.ff_e($lang).'"' : '' ?>>
<?php $this->need('partials/wallpaper.php'); ?>
<div class="post-lead-grid">
<div class="post-lead-inner">
<nav class="post-lead-path" aria-label="<?= ff_e(ff_t('categories')) ?>">
<a href="<?= ff_e($this->options->siteUrl) ?>"><?= ff_layout_icon('home') ?><?= ff_e(ff_t('home')) ?></a>
<span aria-hidden="true">/</span>
<?php foreach ($categories as $category): ?>
<a href="<?= ff_e($category['permalink']) ?>"><?= ff_e($category['name']) ?></a>
<?php endforeach; ?>
<?php if (!$categories): if ($url = Navigation::uncategorizedUrl()): ?>
<a href="<?= ff_e($url) ?>"><?= ff_e(ff_t('uncategorized')) ?></a>
<?php else: ?><span><?= ff_e(ff_t('uncategorized')) ?></span><?php endif; endif; ?>
</nav>
<h1><?= ff_e($this->title) ?></h1>
<?php if ($summary!==''): ?><p><?= ff_e($summary) ?></p><?php endif; ?>
<div class="post-lead-meta">
<span><?= \FireflyTheme\BannerIcons::render('material-symbols:person-rounded') ?><?= ff_e($this->author->screenName) ?></span>
<span title="<?= ff_e(ff_t('publishedAt')) ?>"><?= ff_layout_icon('date') ?><time datetime="<?= ff_e($this->date->format('c')) ?>"><?= ff_e($this->date->format('Y-m-d')) ?></time></span>
<?php if ($this->modified > $this->created): $updated = new \Typecho\Date($this->modified); ?>
<span title="<?= ff_e(ff_t('updatedAt')) ?>"><?= ff_layout_icon('bannerUpdate') ?><time datetime="<?= ff_e($updated->format('c')) ?>"><?= ff_e($updated->format('Y-m-d')) ?></time></span>
<?php endif; ?>
<span><?= ff_layout_icon('words') ?><?= $words ?> <?= ff_e(ff_plural($words,'wordCount','wordsCount','wordsCountMany')) ?></span>
<span><?= ff_layout_icon('minutes') ?><?= $minutes ?> <?= ff_e(ff_plural($minutes,'minuteCount','minutesCount','minutesCountMany')) ?></span>
<?php if ((string)$this->password!==''): ?><span><?= \FireflyTheme\BannerIcons::render('material-symbols:lock-outline') ?><?= ff_e(ff_t('postPasswordProtected')) ?></span><?php endif; ?>
</div>
<?php if ($tags): ?>
<div class="post-lead-tags">
<nav class="post-tag-scroll" aria-label="<?= ff_e(ff_t('tags')) ?>">
<?php foreach ($tags as $tag): ?><a href="<?= ff_e($tag['permalink']) ?>">#<?= ff_e($tag['name']) ?></a><?php endforeach; ?>
</nav>
</div>
<?php endif; ?>
</div>
</div>
</header>

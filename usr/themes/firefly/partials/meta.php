<?php
if (!defined('__TYPECHO_ROOT_DIR__') || $this->hidden) return;

use FireflyTheme\BannerIcons;
use FireflyTheme\Navigation;

$updated = $this->modified && $this->modified !== $this->created ? new \Typecho\Date($this->modified) : null;
$categories = $this->categories;
$tags = ff_post_tags($this);
$uncategorized = $categories ? '' : Navigation::uncategorizedUrl();
?>
<div class="<?= $coverOverlay ? 'entry-cover-meta' : 'meta entry-meta' ?>">
<span class="entry-meta-group"><span class="entry-meta-icon"><?= BannerIcons::render('material-symbols:calendar-today-outline-rounded') ?></span><time datetime="<?= ff_e($this->date->format('c')) ?>"><?= ff_e($this->date->format('Y-m-d')) ?></time></span>
<?php if ($updated): ?>
<span class="entry-meta-group"><span class="entry-meta-icon"><?= BannerIcons::render('material-symbols:edit-calendar-outline-rounded') ?></span><time datetime="<?= ff_e($updated->format('c')) ?>"><?= ff_e($updated->format('Y-m-d')) ?></time></span>
<?php endif; ?>
<div class="entry-meta-group"><span class="entry-meta-icon"><?= BannerIcons::render('material-symbols:book-2-outline-rounded') ?></span>
<?php foreach ($categories as $index=>$category): ?>
<?php if ($index): ?><span class="entry-meta-separator" aria-hidden="true">/</span><?php endif; ?>
<a href="<?= ff_e($category['permalink']) ?>"><?= ff_e($category['name']) ?></a>
<?php endforeach; ?>
<?php if ($uncategorized): ?><a href="<?= ff_e($uncategorized) ?>"><?= ff_e(ff_t('uncategorized')) ?></a>
<?php elseif (!$categories): ?><span><?= ff_e(ff_t('uncategorized')) ?></span><?php endif; ?>
</div>
<div class="entry-meta-group entry-meta-tags"><span class="entry-meta-icon"><?= BannerIcons::render('material-symbols:tag-rounded') ?></span>
<?php foreach ($tags as $index=>$tag): ?>
<?php if ($index): ?><span class="entry-meta-separator" aria-hidden="true">/</span><?php endif; ?>
<a href="<?= ff_e($tag['permalink']) ?>"><?= ff_e($tag['name']) ?></a>
<?php endforeach; ?>
<?php if (!$tags): ?><span><?= ff_e(ff_t('noTags')) ?></span><?php endif; ?>
</div>
</div>

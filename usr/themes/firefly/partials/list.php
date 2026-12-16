<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;
require_once __DIR__.'/../inc/ListTaxonomy.php';
$position = ff_opt('ffTagsPosition','bottom');
$showTags = ff_opt('ffCardTags','on') === 'on';
$showDate = ff_opt('ffCardPublished','on') === 'on';
$showCategory = ff_opt('ffCardCategory','on') === 'on';
$showWords = ff_opt('ffCardWords','off') === 'on';
$showMinutes = ff_opt('ffCardMinutes','off') === 'on';
$bottomTags = $showTags && $position === 'bottom';
$statsDate = !$bottomTags && ff_opt('ffStatsDate','on') === 'on';
$statsWords = !$bottomTags && ff_opt('ffStatsWords','on') === 'on';
$statsMinutes = !$bottomTags && ff_opt('ffStatsMinutes','on') === 'on';
$statsIcons = ff_opt('ffStatsIcons','on') === 'on';
$needsWords = $showWords || $statsWords;
$needsMinutes = $showMinutes || $statsMinutes;
$tagLimit = max(0,(int)ff_opt('ffTagCount','3'));
$tagStyle = ff_opt('ffTagsStyle','chip');
$tagClass = $tagStyle==='chip' ? ' class="taxonomy-chip"' : '';
$lines = max(0,(int)ff_opt('ffDescriptionLines','2'));
$column = max(160,min(800,(int)ff_opt('ffGridWidth','320')));
$fields = ff_list_fields($this);
$routeParams = \Typecho\Router::get('post')['params'] ?? [];
$categoryLinks = $showCategory || array_intersect(['category','directory'], $routeParams);
$taxonomies = \FireflyTheme\ListTaxonomy::load(array_keys($fields),$categoryLinks,$showTags);
$uncategorized = $showCategory ? \FireflyTheme\Navigation::uncategorizedUrl() : '';
$arrow = '<svg viewBox="0 0 24 24" focusable="false" aria-hidden="true"><use href="'.ff_e(ff_asset('discovery.svg')).'#chevron-right-rounded"></use></svg>';
?>
<?php if (!$this->is('index')): ?><h1 class="card-base list-heading"><?= ff_e($this->getArchiveTitle()) ?></h1>
<?php elseif (($page = $this->getCurrentPage()) > 1): ?><h1 class="sr-only"><?= ff_e(ff_t('home').' · '.$page) ?></h1><?php endif; ?>
<div class="posts" data-cover="<?= ff_e(ff_opt('ffCoverPosition','right')) ?>" data-tag-style="<?= ff_e($tagStyle) ?>"
     <?= ff_opt('ffGridMasonry','off') === 'on' ? 'data-masonry="'.$column.'"' : '' ?>
     <?= ff_opt('ffGridCoverFull','off') === 'on' ? 'data-cover-full' : '' ?>
     style="--description-lines:<?= $lines ?: 'none' ?>;--post-min-width:<?= $column ?>px">
<?php if ($this->have()): while ($row = $this->next()):
    $cid = (int)$this->cid;
    if (isset($fields[$cid]) && !array_key_exists('#fields',$row)) $this->fields = $fields[$cid];
    foreach ($taxonomies[$cid] ?? [] as $property => $terms) {
        if (!array_key_exists('#'.$property,$row)) $this->{$property} = $terms;
    }
    $cover = \FireflyTheme\Cover::sources($this);
    $tags = $showTags ? ff_post_tags($this) : [];
    $shown = $tagLimit ? array_slice($tags,0,$tagLimit) : $tags;
    $hiddenTags = $bottomTags && $tagLimit && count($tags)>$tagLimit ? array_slice($tags,$tagLimit) : [];
    $excerpt = ff_excerpt($this, null);
    $passwordProtected = (string)$this->password !== '';
    $nativeNavigation = $passwordProtected ? ' data-no-swup' : '';
    if (!$this->hidden && ($showDate || $statsDate)) {
        $date = $this->date->format('Y-m-d');
        $dateTime = $this->date->format('c');
    }
    if (!$this->hidden && ($needsWords || $needsMinutes)) {
        [$words,$minutes] = ff_reading_stats($this);
        if ($needsWords) $length = $words.' '.ff_plural($words,'wordCount','wordsCount','wordsCountMany');
        if ($needsMinutes) $reading = $minutes.' '.ff_plural($minutes,'minuteCount','minutesCount','minutesCountMany');
    }
?>
<article class="card-base post-card-wrapper">
<div class="post-card-content"><h2><a href="<?= ff_e($this->permalink) ?>"<?= $nativeNavigation ?>><?= ff_e($this->title) ?><?php if ($passwordProtected): ?>
<?= \FireflyTheme\BannerIcons::render('material-symbols:lock-outline') ?><?php endif; ?></a></h2>
<?php if (!$this->hidden): ?><div class="card-header-meta meta">
<?php if (ff_field($this,'ff_pinned') === '1' && !empty(ff_capabilities()['pinned'])): ?><span class="post-card-pin"><?= \FireflyTheme\BannerIcons::render('material-symbols:pinboard') ?><span><?= ff_e(ff_t('pinned')) ?></span></span><?php endif; ?>
<?php if ($showDate): ?><span><?= ff_layout_icon('date') ?><time datetime="<?= ff_e($dateTime) ?>"><?= ff_e($date) ?></time></span><?php endif; ?>
<?php if ($showCategory): ?><span><?= ff_layout_icon('category') ?>
<?php foreach ($this->categories as $cat): ?><a href="<?= ff_e($cat['permalink']) ?>"><?= ff_e($cat['name']) ?></a><?php endforeach; ?>
<?php if (!$this->categories): ?>
<?php if ($uncategorized): ?><a href="<?= ff_e($uncategorized) ?>"><?= ff_e(ff_t('uncategorized')) ?></a>
<?php else: ?><?= ff_e(ff_t('uncategorized')) ?><?php endif; ?>
<?php endif; ?></span><?php endif; ?>
<?php if ($showTags && $position === 'meta'): ?><span class="post-card-meta-tags"><?= ff_layout_icon('tag') ?>
<?php foreach ($shown as $index=>$tag): ?>
<?php if ($index): ?><span class="post-card-meta-divider" aria-hidden="true">/</span><?php endif; ?>
<a href="<?= ff_e($tag['permalink']) ?>"><?= ff_e($tag['name']) ?></a>
<?php endforeach; ?>
<?php if (!$shown): ?><span><?= ff_e(ff_t('noTags')) ?></span><?php endif; ?></span><?php endif; ?>
<?php if ($showWords): ?><span><?= ff_layout_icon('words').' '.ff_e($length) ?></span><?php endif; ?>
<?php if ($showMinutes): ?><span><?= ff_layout_icon('minutes').' '.ff_e($reading) ?></span><?php endif; ?>
</div><?php endif; ?>
<p<?= !$this->hidden && $excerpt !== '' ? ' title="'.ff_e($excerpt).'"' : '' ?>><?= ff_e($excerpt) ?></p>
<?php if (!$this->hidden && $bottomTags): ?>
<?php if ($shown): ?><div class="post-card-bottom-tags">
<?php foreach ($shown as $tag): ?><a<?= $tagClass ?> href="<?= ff_e($tag['permalink']) ?>">#<?= ff_e($tag['name']) ?></a><?php endforeach; ?>
<?php if ($hiddenTags): ?><span<?= $tagClass ?> title="<?= ff_e('#'.implode(' #',array_column($hiddenTags,'name'))) ?>">+<?= count($hiddenTags) ?></span><?php endif; ?></div><?php endif; ?>
<?php elseif (!$this->hidden && ($statsDate || $statsWords || $statsMinutes)): ?>
<div class="card-stats">
<?php if ($statsDate): ?><span><?= $statsIcons ? ff_layout_icon('date') : ff_e(ff_t('publishedAt')) ?><time datetime="<?= ff_e($dateTime) ?>"><?= ff_e($date) ?></time></span><?php endif; ?>
<?php if ($statsWords): ?><span><?= $statsIcons ? ff_layout_icon('words') : '' ?><?= ff_e($length) ?></span><?php endif; ?>
<?php if ($statsMinutes): ?><span><?= $statsIcons ? ff_layout_icon('minutes') : '' ?><?= ff_e($reading) ?></span><?php endif; ?>
</div>
<?php endif; ?></div>
<?php if ($cover): ?><a class="post-cover" href="<?= ff_e($this->permalink) ?>"<?= $nativeNavigation ?> tabindex="-1" aria-hidden="true"><?= \FireflyTheme\Cover::image($cover,'','lazy',$this) ?><span class="post-cover-arrow"><?= $arrow ?></span></a>
<?php else: ?><a class="enter-post" href="<?= ff_e($this->permalink) ?>"<?= $nativeNavigation ?> tabindex="-1" aria-hidden="true"><?= $arrow ?></a><?php endif; ?>
</article>
<?php endwhile; else: ?><p class="card-base empty"><?= ff_e(ff_t('searchNoResults')) ?></p><?php endif; ?></div>
<?php
// Typecho copies the ordered list query for its aggregate pagination count.
if ($this->have()) $this->getCountSql()?->cleanAttribute('order');
?>
<?php if ($this->have() && $this->getTotalPage()>1): ?>
<div data-page-jump role="navigation" aria-label="<?= ff_e(ff_t('postList')) ?>"
     data-label="<?= ff_e(ff_t('paginationJump')) ?>" data-page-label="<?= ff_e(ff_t('paginationPage')) ?>"
     data-prev="<?= ff_e(ff_t('paginationPrev')) ?>" data-next="<?= ff_e(ff_t('paginationNext')) ?>"
     data-first="<?= ff_e($this->getArchiveUrl() ?: $this->options->siteUrl) ?>" data-pages="<?= $this->getTotalPage() ?>" data-icons="<?= ff_e(ff_asset('discovery.svg')) ?>">
<?php $this->pageNav(ff_e(ff_t('paginationPrev')),ff_e(ff_t('paginationNext')),2,'…'); ?>
</div>
<?php endif; ?>

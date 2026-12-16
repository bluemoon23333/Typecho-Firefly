<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

use FireflyTheme\Sidebar;
use FireflyTheme\Navigation;
use FireflyTheme\BannerIcons;

$labels = ['profile'=>'author','announcement'=>'announcement','categories'=>'categories','tags'=>'tags',
    'stats'=>'siteStats','siteInfo'=>'siteInfo','calendar'=>'calendar','toc'=>'tableOfContents','music'=>'music'];
foreach (Sidebar::stacks($this) as $side=>$stacks): ?>
<aside class="sidebar <?= $side ?>" aria-label="<?= ff_e(ff_t('sidebar')) ?>">
<?php foreach (['top','sticky'] as $position): if (empty($stacks[$position])) continue; ?>
<div class="sidebar-stack sidebar-<?= $position ?>">
<?php foreach ($stacks[$position] as $component):
    $type = $component['type'];
    $showTitle = $component['showTitle'] ?? true;
    if ($type==='advertisement') {
        require __DIR__.'/advertisement.php';
        continue;
    }
    $label = $type==='announcement' ? ff_opt('ffNoticeTitle',ff_t('announcement')) : ff_t($labels[$type]);
    if ($type==='toc'):
        $toc = Sidebar::toc(); ?>
<nav class="card-base widget toc-side" data-widget="toc" data-toc aria-label="<?= ff_e($label) ?>">
<?php if ($showTitle): ?><h2><?= ff_e($label) ?></h2><?php endif; ?>
<?php if ($toc===''): ?><p data-toc-empty><?= ff_e(ff_t('tocEmpty')) ?></p><?php else: ?><?= $toc ?><?php endif; ?></nav>
<?php elseif ($type==='profile'): require __DIR__.'/profile.php'; ?>
<?php else: ?>
<section class="card-base widget" data-widget="<?= ff_e($type) ?>" aria-label="<?= ff_e($label) ?>"<?= in_array($type,['categories','tags'],true) && !class_exists(\Collator::class) ? ' data-sidebar-sort' : '' ?>>
<?php if ($showTitle): ?><h2><?= ff_e($label) ?></h2><?php endif; ?>
<?php if ($type==='announcement'):
    $noticeUrl = '';
    if (ff_opt('ffNoticeLinkEnabled','on')==='on') {
        $noticeUrl = ff_url(ff_opt('ffNoticeLink'));
        if ($noticeUrl==='' && ff_opt('ffNoticeAbout','off')==='on') $noticeUrl = Navigation::aboutUrl();
    }
    $dismiss = ff_opt('ffNoticeDismiss','off')==='on'; ?>
<p class="announcement-copy"><?= nl2br(ff_e(ff_opt('ffNotice'))) ?></p>
<?php if ($noticeUrl || $dismiss): ?><div class="announcement-actions">
<?php if ($noticeUrl): ?><a class="chip announcement-link" href="<?= ff_e($noticeUrl) ?>"<?= ff_opt('ffNoticeExternal','off')==='on' ? ' target="_blank" rel="noopener noreferrer"' : '' ?>><?= ff_e(ff_opt('ffNoticeLinkLabel',ff_t('announcementMore'))) ?></a><?php endif; ?>
<?php if ($dismiss): $close = ff_e(ff_t('announcementClose')); ?>
<button type="button" class="announcement-close" data-dismiss-announcement="<?= ff_e($side) ?>" title="<?= ff_e($close) ?>" aria-label="<?= ff_e($close) ?>" hidden><?= \FireflyTheme\BannerIcons::render('fa7-solid:xmark') ?></button>
<?php endif; ?>
</div><?php endif; ?>
<?php elseif ($type==='categories'):
    $terms = Sidebar::orderedTerms('categories');
    $limit = $component['collapseThreshold'] ?? 5;
    $listId = 'category-widget-list-'.$side; ?>
<div class="category-widget-list" id="<?= ff_e($listId) ?>">
<?php foreach ($terms as $item): $title = trim($item['title']); ?>
<a class="category-widget-link" href="<?= ff_e($item['url']) ?>">
<span class="category-widget-name"><?= ff_e($title) ?></span><small><?= $item['count'] ?></small>
</a>
<?php endforeach; ?>
</div>
<?php if ($limit>0 && count($terms)>$limit): ?>
<button class="taxonomy-index-link category-widget-toggle" type="button" aria-expanded="false" aria-controls="<?= ff_e($listId) ?>" hidden>
<span class="category-widget-more"><?= BannerIcons::render('material-symbols:more-horiz') ?><?= ff_e(ff_t('more')) ?></span>
<span class="category-widget-less"><?= BannerIcons::render('material-symbols:keyboard-arrow-up-rounded') ?><?= ff_e(ff_t('collapse')) ?></span>
</button>
<?php endif; ?>
<?php elseif ($type==='tags'):
    $terms = Sidebar::orderedTerms('tags');
    $limit = $component['collapseThreshold'] ?? 10;
    $folded = $limit>0 && count($terms)>$limit;
    $tagIndex = $folded ? Navigation::page('tags') : null;
    $renderTerms = static function(array $items): void { ?>
<div class="chips taxonomy-tags">
<?php foreach ($items as $item): $title = trim($item['title']); ?><a class="chip taxonomy-chip" href="<?= ff_e($item['url']) ?>" title="<?= ff_e($title) ?>"><?= ff_e($title) ?></a><?php endforeach; ?></div>
<?php };
    if ($tagIndex): ?>
<div class="taxonomy-preview">
<?php $renderTerms($terms); ?></div>
<a class="taxonomy-index-link" href="<?= ff_e($tagIndex['permalink']) ?>"><span><?= BannerIcons::render('material-symbols:more-horiz') ?><?= ff_e(ff_t('more')) ?></span></a>
<?php else:
    $renderTerms($folded ? array_slice($terms,0,$limit) : $terms);
    if ($folded): ?>
<details class="taxonomy-more"><summary><?= ff_e(ff_t('allTags')) ?></summary>
<?php $renderTerms(array_slice($terms,$limit)); ?></details><?php endif; ?>
<?php endif; ?>
<?php elseif ($type==='stats'): require __DIR__.'/site-stats.php'; ?>
<?php elseif ($type==='music'): $musicPlacement = $side; require __DIR__.'/music-view.php'; ?>
<?php elseif ($type==='calendar'): require __DIR__.'/calendar.php'; ?>
<?php elseif ($type==='siteInfo'): require __DIR__.'/site-info.php'; ?>
<?php endif; ?></section>
<?php endif; endforeach; ?>
</div><?php endforeach; ?></aside><?php endforeach; ?>

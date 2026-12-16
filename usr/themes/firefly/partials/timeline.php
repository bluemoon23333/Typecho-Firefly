<?php
if (!defined('__TYPECHO_ROOT_DIR__') || ($this->is('single') && $this->hidden)) return;
require_once dirname(__DIR__) . '/inc/Timeline.php';
require_once dirname(__DIR__) . '/inc/ListTaxonomy.php';
$filters = \FireflyTheme\Timeline::filters($this->request);
['category'=>$category,'tag'=>$tag,'uncategorized'=>$uncategorized] = $filters;
$rows = \FireflyTheme\Timeline::alloc($filters + ['number'=>(int)$this->request->filter('int')->get('ffP',1)]);
$number = $rows->page;
$baseUrl = $this->is('single') ? $this->permalink : $this->options->siteUrl;
$query = ['ffCategory'=>$uncategorized ? ['none',...$category] : $category,'ffTag'=>$tag];
$link = fn($p) => $baseUrl . '?' . http_build_query($query + ['ffP'=>$p]);
$categories = ff_taxonomy('categories');
$tags = ff_taxonomy('tags');
$summaries = [];
if ($tag) $summaries[] = ['tags',implode(' / ',\FireflyTheme\Timeline::labels('tags',$tag))];
if ($category) $summaries[] = ['categories',implode(' / ',\FireflyTheme\Timeline::labels('categories',$category))];
if ($uncategorized) $summaries[] = ['categories',ff_t('uncategorized')];
$entries = $rows->toArray(['cid']);
$taxonomies = \FireflyTheme\ListTaxonomy::load(array_map('intval',array_column($entries,'cid')),true,true);
$foldYears = ff_opt('ffFoldArchive','off')==='on';
?>
<section class="card-base entry archive-panel" aria-labelledby="ff-archive-title">
<h1 class="sr-only" id="ff-archive-title"><?= ff_e($this->is('single') ? \FireflyTheme\Navigation::pageHeading($this) : ff_t('archive')) ?></h1>
<details class="timeline-filter-tools">
<summary><?= \FireflyTheme\BannerIcons::render('material-symbols:filter-list-rounded') ?><?= ff_e(ff_t('archiveFilter')) ?>
<?= \FireflyTheme\BannerIcons::render('material-symbols:keyboard-arrow-down-rounded') ?></summary>
<form class="timeline-filter" method="get" action="<?= ff_e($baseUrl) ?>">
<?php foreach (['categories'=>[$categories,'ffCategory[]',$category],'tags'=>[$tags,'ffTag[]',$tag]] as $key=>[$terms,$name,$selected]): ?>
<?php if (!$terms && $key==='tags') continue; ?>
<fieldset><legend><?= ff_e(ff_t($key)) ?></legend><div>
<?php if ($key==='categories'): ?>
<label><input type="checkbox" name="ffCategory[]" value="none" <?= $uncategorized?'checked':'' ?>><span><?= ff_e(ff_t('uncategorized')) ?></span></label>
<?php endif; ?>
<?php foreach ($terms as $term): ?>
<label><input type="checkbox" name="<?= $name ?>" value="<?= (int)$term['mid'] ?>" <?= in_array((int)$term['mid'],$selected,true)?'checked':'' ?>><span><?= ff_e($term['title']) ?></span></label>
<?php endforeach; ?>
</div></fieldset>
<?php endforeach; ?>
<div><a href="<?= ff_e($baseUrl) ?>"><?= ff_e(ff_t('reset')) ?></a>
<button type="submit"><?= ff_e(ff_t('search')) ?></button></div>
</form>
</details>
<?php if ($summaries):
    [$primary,$values] = $summaries[0];
    $index = \FireflyTheme\Navigation::page($primary);
    $secondary = array_map(static fn(array $summary) => ff_t($summary[0]).': '.$summary[1],array_slice($summaries,1)); ?>
<div class="timeline-filter-summary">
    <div class="timeline-filter-label">
        <?php if ($index): ?><a href="<?= ff_e($index['permalink']) ?>"><?= ff_e(ff_t($primary)) ?></a>
        <?php else: ?><span><?= ff_e(ff_t($primary)) ?></span><?php endif; ?>
        <span class="timeline-filter-divider" aria-hidden="true">/</span>
        <strong data-timeline-filter-values><?= ff_e($values) ?></strong>
        <?php if ($secondary): ?><span class="timeline-filter-secondary">· <?= ff_e(implode(' · ',$secondary)) ?></span><?php endif; ?>
    </div>
    <span class="timeline-filter-count"><span data-timeline-filter-total><?= $rows->matches ?></span> <?= ff_e(ff_t($rows->matches === 1 ? 'postCount' : 'postsCount')) ?></span>
</div>
<?php endif; ?>
<div class="timeline-list" data-total="<?= $rows->matches ?>">
<?php $year = null; while ($row = $rows->next()):
    foreach ($taxonomies[(int)$rows->cid] ?? [] as $property=>$terms) {
        if (!array_key_exists('#'.$property,$row)) $rows->{$property} = $terms;
    }
    $current = $rows->date->format('Y');
    if ($year!==$current):
        $count = $rows->yearCounts[$current]; ?>
        <?php if ($year!==null): ?></ol></details><?php endif; ?>
        <details<?= $year===null || !$foldYears ? ' open' : '' ?>>
        <summary><span class="timeline-year"><?= ff_e($current) ?></span><span class="timeline-year-marker" aria-hidden="true"></span>
        <span class="timeline-year-count"><span><?= $count ?></span> <span><?= ff_e(ff_t($count === 1 ? 'postCount' : 'postsCount')) ?></span>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" aria-hidden="true"><path d="M6 9l6 6 6-6" stroke-linecap="round" stroke-linejoin="round"/></svg></span></summary><ol>
    <?php $year = $current; endif; ?>
    <li><a class="timeline-post" href="<?= ff_e($rows->permalink) ?>" aria-label="<?= ff_e($rows->title) ?>">
        <time datetime="<?= ff_e($rows->date->format('c')) ?>"><?= ff_e($rows->date->format('m-d')) ?></time>
        <span class="timeline-post-marker" aria-hidden="true"></span>
        <span class="timeline-post-name"><?php if ($rows->categories): ?><small><?= ff_e($rows->categories[0]['name']) ?></small><?php endif; ?>
            <span><?= ff_e($rows->title) ?></span></span>
        <span class="timeline-post-tags"><?= $rows->tags ? ff_e('#'.implode(' #',array_column($rows->tags,'name'))) : '' ?></span>
    </a></li>
<?php endwhile; if ($year!==null): ?></ol></details><?php elseif (!$summaries): ?><p><?= ff_e(ff_t('searchNoResults')) ?></p><?php endif; ?></div>
<?php if ($rows->pages > 1): ?><nav class="page-navigator archive-pages" aria-label="<?= ff_e(ff_t('archive')) ?>"><?php if ($number>1): ?><a rel="prev" href="<?= ff_e($link($number-1)) ?>"><?= ff_e(ff_t('paginationPrev')) ?></a><?php endif; ?>
<span aria-current="page"><?= $number ?> / <?= max(1,$rows->pages) ?></span>
<?php if ($number<$rows->pages): ?><a rel="next" href="<?= ff_e($link($number+1)) ?>"><?= ff_e(ff_t('paginationNext')) ?></a><?php endif; ?></nav><?php endif; ?>
</section>

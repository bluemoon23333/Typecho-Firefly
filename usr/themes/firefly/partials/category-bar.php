<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

use FireflyTheme\ArticleActivity;
use FireflyTheme\BannerIcons;
use FireflyTheme\Navigation;
use FireflyTheme\Sidebar;
use FireflyTheme\Timeline;

$primary = $this->is('post') && !$this->hidden ? (int)($this->categories[0]['mid'] ?? 0) : 0;
$homeCurrent = $this->is('index') && $this->request->filter('int')->get('page',1)<=1;
$archive = Navigation::page('archive');
$index = Navigation::page('categories');
$categories = Sidebar::orderedTerms('categories');
$archiveCurrent = $archive && Navigation::isCurrent($this,$archive);
$archiveCategories = [];
$archiveFiltered = false;
if ($archiveCurrent) {
    require_once dirname(__DIR__).'/inc/Timeline.php';
    $filters = Timeline::filters($this->request);
    $archiveCategories = $filters['category'];
    $archiveFiltered = $archiveCategories || $filters['tag'] || $filters['uncategorized'];
}
?>
<nav class="category-bar card-base" data-category-shape="<?= ff_e(ff_opt('ffCategoryShape','rectangle')) ?>" aria-label="<?= ff_e(ff_t('categories')) ?>">
<a class="category-home" href="<?= ff_e($this->options->siteUrl) ?>" aria-label="<?= ff_e(ff_t('home')) ?>"<?= $homeCurrent ? ' aria-current="page"' : '' ?>><?= BannerIcons::render('material-symbols:home') ?></a>
<?php if ($archive && ff_opt('ffCategoryArchive','on')==='on'): ?>
<a class="category-archive" href="<?= ff_e($archive['permalink']) ?>"<?= $archiveCurrent && !$archiveFiltered ? ' aria-current="page"' : '' ?>><span><?= ff_e(ff_t('archive')) ?></span> <small><?= ArticleActivity::postCount() ?></small></a>
<?php endif; ?>
<?php if ($categories): ?><div class="category-divider" aria-hidden="true"></div><?php endif; ?>
<div class="category-scroll-area">
<div class="category-scroll"<?= $categories ? ' tabindex="0"' : '' ?> role="group" aria-label="<?= ff_e(ff_t('categories')) ?>">
<?php foreach ($categories as $cat):
    $filtered = in_array($cat['mid'],$archiveCategories,true);
    $state = match (true) {
        $this->is('category',$cat['slug']) => ' aria-current="page"',
        $filtered && count($archiveCategories)===1 => ' aria-current="true"',
        $filtered => ' data-category-filter',
        $cat['mid']===$primary => ' data-post-category',
        default => '',
    }; ?>
<a href="<?= ff_e($cat['url']) ?>"<?= $state ?>><?= ff_e($cat['title']) ?> <small><?= $cat['count'] ?></small></a>
<?php endforeach; ?>
</div>
</div>
<?php if ($index): ?>
<?php if ($categories): ?><div class="category-divider category-more-divider" aria-hidden="true"></div><?php endif; ?>
<a class="category-more" href="<?= ff_e($index['permalink']) ?>"<?= Navigation::isCurrent($this,$index) ? ' aria-current="page"' : '' ?> aria-label="<?= ff_e(ff_t('more').' · '.ff_t('categories')) ?>"><span><?= ff_e(ff_t('more')) ?></span><?= BannerIcons::render('fa7-solid:chevron-right') ?></a>
<?php endif; ?>
</nav>

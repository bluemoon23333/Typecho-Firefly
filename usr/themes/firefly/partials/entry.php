<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;
require_once __DIR__.'/../inc/Reading.php';
use FireflyTheme\BannerIcons;

$coverMode = ff_field($this,'ff_cover_in_post');
$cover = $coverMode==='on' || ($coverMode!=='off' && ff_opt('ffCoverInPost','on')==='on')
    ? \FireflyTheme\Cover::sources($this,false,true) : [];
$coverOverlay = $cover && $this->is('post') && ff_opt('ffCoverOverlay','off')==='on';
$immersive = !$this->hidden && ff_opt('ffImmersive','on')==='on';
$showToc = \FireflyTheme\Sidebar::tocEnabled($this);
$lang = ff_field($this, 'ff_lang');
$directory = !$this->hidden && $this->is('page') && in_array($this->template,['friends.php','sponsor.php','guestbook.php'],true);
$guestbook = $directory && $this->template === 'guestbook.php';
$hasDirectoryData = $directory && $this->template !== 'guestbook.php';
$directoryData = [];
$directoryError = '';
if ($hasDirectoryData) {
    try {
        $directoryData = \FireflyTheme\Pages::read($this->template,ff_field($this,'ff_page_data'));
    } catch (InvalidArgumentException $error) {
        if ($this->user->pass('editor',true)) $directoryError = $error->getMessage();
    }
}
$standalonePanel = !$this->hidden && $this->is('page') && in_array($this->template,['rss.php','atom.php','timeline.php','series.php'],true);
$taxonomy = !$this->hidden && $this->is('page') && in_array($this->template,['categories.php','tags.php'],true);
$licenseEnabled = ff_opt('ffArticleLicense','on')==='on';
$source = $licenseEnabled || !$this->is('post') ? ff_url(ff_field($this,'ff_source_url')) : '';
$license = $licenseEnabled ? ff_field($this,'ff_license_name') : '';
$licenseUrl = $license!=='' ? ff_url(ff_field($this,'ff_license_url')) : '';
$individualLicense = $license!=='';
if ($licenseEnabled && !$individualLicense && $this->is('post') && !$this->hidden) {
    [$license,$licenseUrl] = \FireflyTheme\SiteChrome::defaultArticleLicense();
}
$hasEntry = !$standalonePanel || trim((string)$this->text) !== '' || $cover || $source || $license;
?>
<?php if ($hasEntry): ?>
<article class="<?= $taxonomy ? 'entry entry-taxonomy' : 'card-base entry' ?><?= $this->is('post') ? ' entry-post' : '' ?><?= $directory ? ' entry-directory' : ($this->template === 'about.php' ? ' entry-about' : '') ?><?= $guestbook ? ' entry-guestbook' : '' ?>"<?= $lang !== '' ? ' lang="'.ff_e($lang).'"' : '' ?>>
<div class="entry-inner">
<?php if ($coverOverlay): require __DIR__.'/entry-cover.php'; else: ?>
<?php if ($this->is('post') && !$this->hidden):
    [$words,$minutes] = ff_reading_stats($this); ?>
<small class="entry-stats byline">
<span><span class="entry-stat-icon"><?= BannerIcons::render('material-symbols:notes-rounded') ?></span><?= $words ?> <?= ff_e(ff_plural($words,'wordCount','wordsCount','wordsCountMany')) ?></span>
<span><span class="entry-stat-icon"><?= BannerIcons::render('material-symbols:schedule-outline-rounded') ?></span><?= $minutes ?> <?= ff_e(ff_plural($minutes,'minuteCount','minutesCount','minutesCountMany')) ?></span>
<?php if ((string)$this->password !== ''): ?>
<span><span class="entry-stat-icon"><?= BannerIcons::render('material-symbols:lock-outline') ?></span><?= ff_e(ff_t('postPasswordProtected')) ?></span>
<?php endif; ?>
</small>
<?php endif; ?><?php if ($directory): $this->need('partials/directory-heading.php');
elseif ($taxonomy):
    $tags = $this->template==='tags.php';
    $terms = \FireflyTheme\Sidebar::orderedTerms($tags ? 'tags' : 'categories');
    $total = $tags ? count($terms) : array_sum(array_column($terms,'count')); ?>
<header class="card-base taxonomy-header">
<h1><?= ff_e(\FireflyTheme\Navigation::pageHeading($this)) ?></h1>
<p class="taxonomy-summary"><?= ff_e(ff_t($tags ? 'allTags' : 'allCategories')) ?> · <?= $total ?> <?= ff_e(ff_t($tags ? 'tagsCount' : 'postsCount')) ?></p>
</header>
<?php
elseif (!$standalonePanel): ?><h1><?= ff_e(\FireflyTheme\Navigation::pageHeading($this)) ?></h1><?php endif; ?>
<?php endif; ?>
<?php if ($this->hidden): $this->content(); else: ?>
<?php if ($this->is('post') && !$coverOverlay):
    require __DIR__.'/meta.php';
    if (!$cover): ?><div class="entry-meta-divider" aria-hidden="true"></div><?php endif;
endif; ?>
<?php if ($this->is('post') && ff_field($this,'ff_series') !== '') $this->need('partials/series.php'); ?>
<?php if ($showToc && (!$this->is('post') || \FireflyTheme\Sidebar::articleSidebarEnabled())): ?><details class="toc-inline" hidden><summary><?= ff_e(ff_t('tableOfContents')) ?></summary><nav data-toc></nav></details><?php endif; ?>
<?= $coverOverlay ? '' : \FireflyTheme\Cover::image($cover,'entry-cover','eager',$this) ?>
<?php if ($hasDirectoryData):
    if ($directoryError !== '') echo '<p>'.ff_e($directoryError).'</p>';
    require __DIR__.'/directory.php';
endif;
$bodyHtml = \FireflyTheme\Reading::content($this);
if ($showToc) \FireflyTheme\Sidebar::collectToc($bodyHtml);
if ($hasDirectoryData && $this->template === 'friends.php' && trim($bodyHtml) !== ''): ?>
</div></article>
<article class="card-base entry friend-notes"<?= $lang !== '' ? ' lang="'.ff_e($lang).'"' : '' ?>><div class="entry-inner">
<?php endif; ?>
<div class="prose"<?= $this->is('page') && \FireflyTheme\PageNavigation::mediaGallery($bodyHtml) ? ' data-ff-gallery' : '' ?> data-read data-callouts="<?= ff_e(ff_opt('ffCallouts','github')) ?>" data-toc-enabled="<?= $showToc ? 1 : 0 ?>"
     data-immersive-default="<?= (int)($immersive && $this->is('post') && ff_opt('ffImmersiveDefault','off')==='on') ?>"
     data-code-fold="<?= (int)(ff_opt('ffCodeFolding','on')==='on') ?>" data-code-fold-default="<?= (int)(ff_opt('ffCodeFoldDefault','on')==='on') ?>"
     data-code-fold-threshold="<?= \FireflyTheme\Wallpaper::number('ffCodeFoldThreshold',15,1,500) ?>"
     data-code-fold-preview="<?= \FireflyTheme\Wallpaper::number('ffCodeFoldPreview',8,1,500) ?>"
     data-code-expanded="<?= ff_e(ff_t('codeCollapsibleExpanded')) ?>" data-code-collapsed="<?= ff_e(ff_t('codeCollapsibleCollapsed')) ?>"
     data-diagram-loading="<?= ff_e(ff_t('diagramLoading')) ?>"
     data-diagram-error="<?= ff_e(ff_t('diagramError')) ?>" data-mermaid-error="<?= ff_e(ff_t('mermaidError')) ?>"
     data-retry="<?= ff_e(ff_t('diagramRetry')) ?>"
     data-diagram-zoom-in="<?= ff_e(ff_t('diagramZoomIn')) ?>" data-diagram-zoom-out="<?= ff_e(ff_t('diagramZoomOut')) ?>"
     data-diagram-reset="<?= ff_e(ff_t('diagramReset')) ?>" data-diagram-fullscreen="<?= ff_e(ff_t('diagramFullscreen')) ?>"
     data-diagram-close="<?= ff_e(ff_t('announcementClose')) ?>"
     data-bundled="<?= ff_e(ff_t('diagramBundled')) ?>"
     data-mermaid-light="<?= ff_e(ff_opt('ffDiagramLight','editor')) ?>" data-mermaid-dark="<?= ff_e(ff_opt('ffDiagramDark','editor')) ?>"
     data-copy="<?= ff_e(ff_t('code')) ?>" data-copied="<?= ff_e(ff_t('copied')) ?>" data-copy-icons="<?= ff_e(ff_asset('layout.svg')) ?>"
     data-more="<?= ff_e(ff_t('codeCollapsibleShowMore')) ?>" data-less="<?= ff_e(ff_t('codeCollapsibleShowLess')) ?>" data-spoiler="<?= ff_e(ff_t('spoiler')) ?>"
     data-image="<?= ff_e(ff_t('viewImage')) ?>" data-close="<?= ff_e(ff_t('closeImage')) ?>" data-prev="<?= ff_e(ff_t('dynamicPreviousImage')) ?>" data-next="<?= ff_e(ff_t('dynamicNextImage')) ?>"
     data-image-icons="<?= ff_e(ff_asset('lightbox.svg')) ?>"
     data-image-tools="<?= ff_e(json_encode(array_map('ff_t',['diagramZoomIn','diagramZoomOut','imageActualSize','imageRotateLeft','imageRotateRight','imageFlipHorizontal','imageFlipVertical','imageThumbnails','imageSlideshow','imageToolsLabel','diagramFullscreen','imageLoadError']),JSON_THROW_ON_ERROR)) ?>"><?= $bodyHtml ?></div>
<?php if ($this->is('post')) $this->need('partials/post-actions.php'); ?>
<?php if ($this->is('page')): $this->need('partials/page-extra.php'); endif; ?>
<?php if ($source || $license): ?><div class="attribution<?= $license!=='' ? ' license-card' : '' ?>">
<?php if ($license!==''): ?>
<strong><?= ff_e($this->title) ?></strong>
<a class="license-source" href="<?= ff_e($source ?: $this->permalink) ?>"<?= $source ? ' rel="external"' : '' ?>><?= ff_e($source ?: rawurldecode($this->permalink)) ?></a>
<dl><div><dt><?= ff_e(ff_t('author')) ?></dt><dd><?= ff_e($this->author->screenName) ?></dd></div>
<div><dt><?= ff_e(ff_t('publishedAt')) ?></dt><dd><?= ff_e($this->date->format('Y-m-d')) ?></dd></div>
<div><dt><?= ff_e(ff_t('license')) ?></dt><dd class="article-license"><?php if ($licenseUrl): ?><a href="<?= ff_e($licenseUrl) ?>" target="_blank" rel="license noopener"><?= ff_e($license) ?></a><?php else: ?><?= ff_e($license) ?><?php endif; ?></dd></div></dl>
<span class="license-watermark"><?= \FireflyTheme\BannerIcons::render($individualLicense ? \FireflyTheme\SiteChrome::licenseIcon($license) : ff_opt('ffArticleLicenseIcon',\FireflyTheme\SiteChrome::licenseIcon($license))) ?></span>
<?php else: ?>
<?php if ($source): ?><a href="<?= ff_e($source) ?>" rel="external"><?= ff_e(ff_t('source')) ?> ↗</a><?php endif; ?>
<?php endif; ?></div><?php endif; ?>
<?php endif; ?>
</div></article><?php endif; ?>
<?php if ($hasDirectoryData && $this->template === 'sponsor.php' && ($directoryData['showSponsorsList']??true)) require __DIR__.'/sponsor-list.php'; ?>
<?php if ($this->is('post') && !$this->hidden):
    $reminder = ff_field($this,'ff_outdated');
    $changed = $this->modified ?: $this->created;
    $age = (int)floor(($this->options->time - $changed) / 86400);
    if (($reminder === 'on' || ($reminder !== 'off' && ff_opt('ffLastModified','on') === 'on'))
        && $age >= max(0,(int)ff_opt('ffOutdatedDays','30'))): ?>
<aside class="card-base ff-outdated"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="<?= ff_e(ff_asset('discovery.svg')) ?>#history-rounded"></use></svg><div><?= ff_e(ff_t('lastModifiedPrefix')) ?><time datetime="<?= ff_e((new \Typecho\Date($changed))->format('c')) ?>"><?= ff_e((new \Typecho\Date($changed))->format('Y-m-d')) ?></time><?php if ($age > 0): ?>
，<?= ff_e(ff_days($age,'lastModifiedDaysAgo')) ?><p><?= ff_e(ff_t('lastModifiedOutdated')) ?></p><?php endif; ?></div></aside>
<?php endif; endif; ?>
<?php if ($this->is('post') && !$this->hidden && $this->type === 'post' && $this->status === 'publish'
    && (string)$this->password === '' && $this->created < $this->options->time) $this->need('partials/post-discovery.php'); ?>
<?php if (!$this->hidden && !$taxonomy && !($this->is('page') && in_array($this->template,['timeline.php','series.php'],true))): $this->need('comments.php'); endif; ?>

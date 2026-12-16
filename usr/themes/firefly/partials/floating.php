<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

use FireflyTheme\BannerIcons;

$post = $this->is('post') && !$this->hidden;
$toc = $post && \FireflyTheme\Sidebar::articleSidebarEnabled()
    && ff_opt('ffFloatingToc','on')==='on' && \FireflyTheme\Sidebar::tocEnabled($this);
$reader = $post && ff_opt('ffImmersive','on')==='on' && ff_opt('ffFloatingReader','on')==='on';
$home = $this->is('index') && $this->request->filter('int')->get('page',1)<=1;
$links = [];
if (\FireflyTheme\SiteChrome::$commentsAvailable) $links['jumpToComments'] = ['#comments','mingcute:comment-line','comments'];
if (!$home) $links['backToHome'] = [$this->options->siteUrl,'material-symbols:home-outline-rounded',''];
$links['backToTop'] = ['#ff-page-top','material-symbols:keyboard-arrow-up-rounded','top'];
$tocIcon = 'material-symbols:format-list-bulleted';
$closeIcon = 'material-symbols:close';
?>
<div class="floating-controls">
<?php if ($toc): $label = ff_e(ff_t('tableOfContents')); ?>
<details class="floating-toc" data-floating-toc hidden>
<summary class="float-button" title="<?= $label ?>" aria-label="<?= $label ?>"><?= BannerIcons::render($tocIcon) ?><?= BannerIcons::render($closeIcon) ?></summary>
<nav id="ff-floating-toc" class="card-base floating-toc-panel" aria-label="<?= $label ?>" data-toc hidden>
<p data-toc-empty><?= ff_e(ff_t('tocEmpty')) ?></p>
</nav>
</details>
<?php endif; ?>
<?php if ($reader): $label = ff_e(ff_t('immersiveReading')); ?>
<button type="button" class="float-button" data-floating-immersive aria-pressed="false"
        data-enter="<?= $label ?>" data-exit="<?= ff_e(ff_t('exitImmersiveReading')) ?>" title="<?= $label ?>" aria-label="<?= $label ?>" hidden><?= BannerIcons::render('material-symbols:auto-stories') ?><?= BannerIcons::render('material-symbols:logout') ?></button>
<?php if (ff_opt('ffImmersiveToc','left')!=='off' && \FireflyTheme\Sidebar::tocEnabled($this)): $label = ff_e(ff_t('tableOfContents')); ?>
<button type="button" class="float-button" data-reading-toc aria-expanded="false" aria-controls="ff-reader-directory"
        data-expand="<?= ff_e(ff_t('tocExpand')) ?>" data-collapse="<?= ff_e(ff_t('tocCollapse')) ?>"
        title="<?= $label ?>" aria-label="<?= $label ?>" hidden><?= BannerIcons::render($tocIcon) ?><?= BannerIcons::render($closeIcon) ?></button>
<?php endif; ?>
<?php endif; ?>
<?php foreach ($links as $key=>[$url,$icon,$target]): $label = ff_e(ff_t($key)); ?>
<a class="float-button" href="<?= ff_e($url) ?>"<?= $target!=='' ? ' data-float-jump="'.$target.'"' : '' ?>
   title="<?= $label ?>" aria-label="<?= $label ?>"><?= BannerIcons::render($icon) ?></a>
<?php endforeach; ?>
</div>

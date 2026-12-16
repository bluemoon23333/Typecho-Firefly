<?php if (!defined('__TYPECHO_ROOT_DIR__')) exit;
$partial = \FireflyTheme\PageNavigation::enabled($this);
if ($partial): ?></div><?php endif; ?>
</main>
<?php $this->need('partials/sidebar.php'); ?>
<?php if ($this->is('post') && \FireflyTheme\Sidebar::tocEnabled($this) && ff_opt('ffImmersive','on')==='on' && ($position = ff_opt('ffImmersiveToc','left')) !== 'off'): ?>
<nav id="ff-reader-directory" class="card-base immersive-toc" data-position="<?= ff_e($position) ?>" data-toc hidden aria-label="<?= ff_e(ff_t('tableOfContents')) ?>">
<div class="reader-toc-heading"><h2><?= ff_e(ff_t('tableOfContents')) ?></h2><button type="button" data-close-reading-toc aria-label="<?= ff_e(ff_t('tocCollapse')) ?>"><?= ff_layout_icon('noticeClose') ?></button></div>
<p data-toc-empty><?= ff_e(ff_t('tocEmpty')) ?></p>
</nav>
<?php endif; ?>
</div>
<?php if (ff_opt('ffFooter','on')==='on'): $this->need('partials/site-footer.php'); endif; ?>
<?php if (ff_opt('ffFloatingControls','on')==='on'): $this->need('partials/floating.php'); endif; ?>
<?php if ($partial): ?></div><?php endif; ?>
<?php if (\FireflyTheme\Music::hasViews() || ($partial && (\FireflyTheme\Music::enabled('Navbar') || \FireflyTheme\Music::enabled('Sidebar')))) $this->need('partials/music-player.php'); ?>
<?php if (\FireflyTheme\Analytics::config()) $this->need('partials/analytics.php'); ?>
<?php $this->footer(); ?></body></html>

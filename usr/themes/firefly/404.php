<?php if (!defined('__TYPECHO_ROOT_DIR__')) exit;
use FireflyTheme\BannerIcons;

$this->need('header.php'); ?>
<section class="card-base not-found" aria-labelledby="not-found-title">
    <div class="not-found-code"><?= ff_e(ff_t('notFound')) ?></div>
    <div class="not-found-icon"><?= BannerIcons::render('material-symbols:error-outline') ?></div>
    <h1 id="not-found-title"><?= ff_e(ff_t('notFoundTitle')) ?></h1>
    <p><?= ff_e(ff_t('notFoundDescription')) ?></p>
    <a class="not-found-home" href="<?= ff_e($this->options->siteUrl) ?>"><?= BannerIcons::render('material-symbols:home') ?><?= ff_e(ff_t('backToHome')) ?></a>
    <span class="not-found-corner not-found-corner-start"><?= BannerIcons::render('material-symbols:sentiment-sad') ?></span>
    <span class="not-found-corner not-found-corner-end"><?= BannerIcons::render('material-symbols:search-off') ?></span>
</section>
<?php $this->need('footer.php'); ?>

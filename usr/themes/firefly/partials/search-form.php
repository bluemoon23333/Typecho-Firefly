<?php if (!defined('__TYPECHO_ROOT_DIR__')) exit;
$action = ff_capabilities()['searchSubmit'] ?? $this->options->siteUrl;
$dedicated = !empty($searchPageForm);
?>
<form class="site-search" method="post" action="<?= ff_e($action) ?>" role="search" data-empty="<?= ff_e(ff_t('searchNoResults')) ?>"
    data-loading="<?= ff_e(ff_t('searchLoading')) ?>" data-prompt="<?= ff_e(ff_t('searchTypeSomething')) ?>" data-error="<?= ff_e(ff_t('searchUnavailable')) ?>"
    data-more="<?= ff_e(ff_t('searchViewMore')) ?>" data-more-fallback="<?= ff_e(ff_t('more')) ?>" data-endpoint="<?= ff_e(ff_search_url()) ?>"<?= $dedicated ? ' data-search-page-form' : '' ?>>
<label><span class="sr-only"><?= ff_e(ff_t('search')) ?></span><span class="search-icon"><?= ff_layout_icon('search') ?></span><input name="s" type="search" value="<?= $dedicated ? ff_e($this->getArchiveSlug()) : '' ?>" placeholder="<?= ff_e(ff_t('search')) ?>" required maxlength="80" autocomplete="off"></label>
<button class="search-submit"><?= ff_e(ff_t('search')) ?></button><ul class="suggestions" aria-live="polite"></ul>
<?php if (!$dedicated && ff_search_url()): ?>
<template data-search-title-icon><?= \FireflyTheme\BannerIcons::render('fa7-solid:chevron-right') ?></template>
<template data-search-more-icon><?= \FireflyTheme\BannerIcons::render('fa7-solid:arrow-right') ?></template>
<?php endif; ?>
</form>

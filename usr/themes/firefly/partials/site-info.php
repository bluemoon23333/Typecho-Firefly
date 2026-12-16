<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

$siteUrl = ff_url($this->options->siteUrl);
$domain = \FireflyTheme\SiteChrome::domain($siteUrl);
$license = trim(ff_opt('ffSiteLicenseName'));
$licenseUrl = ff_url(ff_opt('ffSiteLicenseUrl'));
if ($license==='') [$license,$licenseUrl] = \FireflyTheme\SiteChrome::defaultArticleLicense();
$version = \FireflyTheme\SiteChrome::version();
$icon = static fn($name)=>\FireflyTheme\BannerIcons::render($name);
?>
<dl class="site-info-rows">
<div><dt><?= $icon('material-symbols:cloud-outline') ?><span><?= ff_e(ff_t('siteFramework')) ?></span></dt><dd>Typecho <?= ff_e(\Typecho\Common::VERSION) ?></dd></div>
<div><dt><?= $icon('mdi:clover') ?><span><?= ff_e(ff_t('themeVersion')) ?></span></dt>
<dd><a href="https://github.com/bluemoon23333/Typecho-Firefly" target="_blank" rel="noopener noreferrer">Typecho-Firefly <?= ff_e($version) ?></a></dd></div>
<div><dt><?= $icon('material-symbols:copyright-outline') ?><span><?= ff_e(ff_t('siteInfoLicense')) ?></span></dt>
<dd title="<?= ff_e($license) ?>"><?php if ($license!=='' && $licenseUrl): ?><a href="<?= ff_e($licenseUrl) ?>" rel="license"><?= ff_e($license) ?></a><?php else: ?><?= ff_e($license==='' ? '—' : $license) ?><?php endif; ?></dd></div>
</dl>
<?php if ($domain!==''): ?>
<details class="site-info-details" data-site-info-placement="<?= ff_e($side) ?>">
<summary><?= $icon('material-symbols:keyboard-arrow-down-rounded') ?><span class="site-info-expand"><?= ff_e(ff_t('siteInfoDetails')) ?></span><span class="site-info-collapse"><?= ff_e(ff_t('siteInfoDetailsCollapse')) ?></span></summary>
<dl class="site-info-grid">
<div><dt><?= $icon('material-symbols:language') ?><?= ff_e(ff_t('siteInfoDomain')) ?></dt><dd><a href="<?= ff_e($siteUrl) ?>"><?= ff_e($domain) ?></a></dd></div>
<div><dt><?= $icon('mdi:clover') ?>Typecho-Firefly</dt><dd><?= ff_e($version) ?></dd></div>
<div><dt><?= $icon('material-symbols:cloud-outline') ?>Typecho</dt><dd><?= ff_e(\Typecho\Common::VERSION) ?></dd></div>
</dl>
</details>
<?php endif; ?>

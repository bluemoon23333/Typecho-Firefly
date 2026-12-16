<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

$siteUrl = ff_url($this->options->siteUrl);
$domain = \FireflyTheme\SiteChrome::domain($siteUrl);
$license = trim(ff_opt('ffSiteLicenseName'));
$licenseUrl = ff_url(ff_opt('ffSiteLicenseUrl'));
if ($license==='') [$license,$licenseUrl] = \FireflyTheme\SiteChrome::defaultArticleLicense();
$started = trim(ff_opt('ffSiteStarted'));
if (!\FireflyTheme\ArticleActivity::validDay($started)) {
    $first = (int)\FireflyTheme\ArticleActivity::summary()['first'];
    $started = $first ? (new \Typecho\Date($first))->format('Y-m-d') : '—';
}
$arch = function_exists('php_uname') ? php_uname('m') : '';
$system = PHP_OS_FAMILY . (preg_match('/^[a-zA-Z0-9_-]{1,24}$/D',$arch) ? ' / '.$arch : '');
$version = \FireflyTheme\SiteChrome::version();
$icon = static fn($name)=>\FireflyTheme\BannerIcons::render($name);
?>
<dl class="site-info-rows">
<div><dt><?= $icon('material-symbols:cloud-outline') ?><span><?= ff_e(ff_t('siteFramework')) ?></span></dt><dd>Typecho <?= ff_e(\Typecho\Common::VERSION) ?></dd></div>
<div><dt><?= $icon('mdi:clover') ?><span><?= ff_e(ff_t('themeVersion')) ?></span></dt>
<dd><a href="https://github.com/bluemoon23333/Typecho-Firefly" target="_blank" rel="noopener noreferrer">Firefly-改 v<?= ff_e($version) ?></a></dd></div>
<div><dt><?= $icon('material-symbols:copyright-outline') ?><span><?= ff_e(ff_t('siteInfoLicense')) ?></span></dt>
<dd title="<?= ff_e($license) ?>"><?php if ($license!=='' && $licenseUrl): ?><a href="<?= ff_e($licenseUrl) ?>" rel="license"><?= ff_e($license) ?></a><?php else: ?><?= ff_e($license==='' ? '—' : $license) ?><?php endif; ?></dd></div>
</dl>
<?php if ($domain!==''): ?>
<details class="site-info-details" data-site-info-placement="<?= ff_e($side) ?>">
<summary><?= $icon('material-symbols:keyboard-arrow-down-rounded') ?><span class="site-info-expand"><?= ff_e(ff_t('siteInfoDetails')) ?></span><span class="site-info-collapse"><?= ff_e(ff_t('siteInfoDetailsCollapse')) ?></span></summary>
<dl class="site-info-grid">
<div><dt><?= $icon('material-symbols:language') ?><?= ff_e(ff_t('siteInfoDomain')) ?></dt><dd><a href="<?= ff_e($siteUrl) ?>"><?= ff_e($domain) ?></a></dd></div>
<div><dt><?= $icon('mdi:clover') ?>Firefly-改</dt><dd>v<?= ff_e($version) ?></dd></div>
<div><dt><?= $icon('material-symbols:cloud-outline') ?>Typecho</dt><dd><?= ff_e(\Typecho\Common::VERSION) ?></dd></div>
<div class="site-info-wide"><dt><?= $icon('material-symbols:calendar-month-outline') ?><?= ff_e(ff_t('siteCreated')) ?></dt><dd><?= ff_e($started) ?></dd></div>
<div class="site-info-wide"><dt><?= $icon('material-symbols:computer-outline') ?><?= ff_e(ff_t('siteSystem')) ?></dt><dd><?= ff_e($system) ?></dd></div>
</dl>
</details>
<?php endif; ?>

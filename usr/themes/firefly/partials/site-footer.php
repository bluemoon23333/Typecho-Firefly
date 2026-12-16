<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

$note = trim(ff_opt('ffFooterNote'));
$markup = trim(ff_opt('ffFooterMarkup'));
if ($markup!=='') {
    require_once dirname(__DIR__).'/inc/FooterMarkup.php';
    $markup = \FireflyTheme\FooterMarkup::render($markup);
}
$links = \FireflyTheme\SiteChrome::links(ff_opt('ffFooterLinks')) ?? [];
$owner = ff_opt('ffFooterOwner',ff_opt('ffProfile',$this->options->title));
$syndication = ff_opt('ffFooterFeeds','on')==='on'
    ? ['RSS'=>\FireflyTheme\Navigation::rssUrl(),'Atom'=>$this->options->feedAtomUrl] : [];
$sitemap = ff_capabilities()['sitemap'] ?? '';
if ($sitemap && !in_array($sitemap,array_column($links,'url'),true)) $syndication[ff_t('siteMap')] = $sitemap;
?>
<footer class="site-footer">
<div class="site-footer-content">
<?php if ($note!==''): ?><p class="site-footer-note"><?= nl2br(ff_e($note)) ?></p><?php endif; ?>
<?php if ($markup!==''): ?><div class="site-footer-note site-footer-markup"><?= $markup ?></div><?php endif; ?>
<?php if ($links): ?>
<div class="site-footer-row site-footer-links">
<?php $separator = trim(ff_opt('ffFooterSeparator')); foreach ($links as $index=>$link): ?>
<span class="footer-link-item"><?php if ($index && $separator!==''): ?><span aria-hidden="true" class="footer-separator"><?= ff_e($separator) ?></span><?php endif; ?>
<a href="<?= ff_e($link['url']) ?>">
<?php if (\FireflyTheme\Pages::url($link['icon'])): ?>
<img src="<?= ff_e($link['icon']) ?>" width="16" height="16" loading="lazy" alt="">
<?php elseif ($link['icon']!==''): ?><?= \FireflyTheme\BannerIcons::render($link['icon']) ?><?php endif; ?>
<?= ff_e($link['label']) ?></a></span>
<?php endforeach; ?>
</div>
<?php endif; ?>
<div class="site-footer-row">
<span>©</span>
<span><?= ff_e((new \Typecho\Date())->format('Y')) ?></span>
<span><?= ff_e($owner) ?>. All Rights Reserved.</span>
<?php foreach ($syndication as $label=>$url): ?>
<span class="site-footer-feed"><span aria-hidden="true">/</span><a href="<?= ff_e($url) ?>" target="_blank" rel="noopener noreferrer"><?= ff_e($label) ?></a></span>
<?php endforeach; ?>

</div>
<p class="site-footer-credits"><span><?= ff_e(ff_t('themeCredits')) ?></span>
<a href="https://typecho.org/" target="_blank" rel="noopener noreferrer">Typecho</a>
<span aria-hidden="true">&amp;</span>
<a href="https://github.com/CuteLeaf/Firefly" target="_blank" rel="noopener noreferrer">Firefly</a></p>
</div>
</footer>

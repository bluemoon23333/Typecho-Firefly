<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;
$config = trim(ff_opt('ffBannerLinks'));
$links = \FireflyTheme\Wallpaper::iconLinks($config);
if ($config==='' || $links===null): ?>
<a class="hero-feed" href="<?= ff_e(\FireflyTheme\Navigation::rssUrl()) ?>">RSS ↗</a>
<?php return; endif; ?>
<?php if (!$links) return; ?>
<div class="banner-links">
<?php foreach ($links as $link):
    $url = $link['url'];
    $external = strncasecmp($url,'http',4)===0;
    $email = ff_opt('ffMaskEmail','on')==='on' ? ff_mailto_address($url) : '';
    if ($url[0]==='/') $url = rtrim($this->options->siteUrl,'/').$url;
?>
<a class="banner-link<?= $link['showName'] ? ' banner-link-text' : '' ?>" href="<?= ff_e($email!=='' ? '#' : $url) ?>"
   aria-label="<?= ff_e($link['name']) ?>" title="<?= ff_e($link['name']) ?>"<?= $external ? ' target="_blank" rel="noopener"' : '' ?><?= $email!=='' ? ' data-ff-mail="'.ff_e(base64_encode($email)).'"' : '' ?>>
<?= \FireflyTheme\BannerIcons::render($link['icon']) ?><?php if ($link['showName']): ?><span><?= ff_e($link['name']) ?></span><?php endif; ?></a>
<?php endforeach; ?>
</div>

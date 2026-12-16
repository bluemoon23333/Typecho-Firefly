<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;
$preset = ff_opt('ffProfilePreset','off')==='on';
$about = \FireflyTheme\Navigation::aboutUrl();
$avatar = ff_url(ff_opt('ffAvatar'));
$avatarSize = '';
if ($avatar === '') {
    $avatar = ff_asset($preset ? \FireflyTheme\AppearancePreset::MOBILE_ART : 'meadow.webp');
    // Match the packaged image dimensions so the card is stable before the image arrives.
    $avatarSize = $preset ? ' width="1024" height="1536"' : ' width="2880" height="2046"';
}
$avatarPolicy = \FireflyTheme\ImageReferrer::attribute($avatar);
$bio = ff_opt('ffProfileBio',$this->options->description);
$source = trim(ff_opt('ffProfileLinks'));
$links = \FireflyTheme\Wallpaper::iconLinks($source);
$customCount = count($links ?? []);
if ($preset && ($source==='' || $links===null)) {
    $links = [];
    foreach (['RSS'=>[\FireflyTheme\Navigation::rssUrl(),'fa7-solid:rss'],
             'Atom'=>[$this->options->feedAtomUrl,'fa7-solid:atom']] as $name=>[$url,$icon]) {
        if ($url) {
            $links[] = ['name'=>$name,'url'=>$url,'icon'=>$icon,'showName'=>false,'feed'=>true];
        }
    }
}
?>
<section class="card-base profile" data-widget="profile" aria-label="<?= ff_e($label) ?>">
<?php if ($about!==''): ?><a class="profile-photo" href="<?= ff_e($about) ?>" aria-label="<?= ff_e(ff_t('about')) ?>"><?php endif; ?>
<img class="avatar"<?= $avatarPolicy ?> src="<?= ff_e($avatar) ?>" alt="" loading="eager" fetchpriority="high" decoding="async"<?= $avatarSize ?>>
<?php if ($about!==''): ?><span aria-hidden="true"><?= \FireflyTheme\BannerIcons::render('fa7-regular:address-card') ?></span></a><?php endif; ?>
<?php if ($showTitle): ?><h2><?= ff_e(ff_opt('ffProfile',$this->options->title)) ?></h2><?php endif; ?>
<?php if ($bio!==''): ?><p><?= nl2br(ff_e($bio)) ?></p><?php endif; ?>
<?php if (!$preset && ($source==='' || $links===null)): ?><a class="chip" href="<?= ff_e(\FireflyTheme\Navigation::rssUrl()) ?>">RSS ↗</a>
<?php elseif ($links): ?><div class="profile-links">
<?php foreach ($links as $link):
    $url = $link['url'];
    $mail = ff_opt('ffMaskEmail','on')==='on' ? ff_mailto_address($url) : '';
    $external = strncasecmp($url,'http',4)===0;
    if ($url[0]==='/') $url = rtrim($this->options->siteUrl,'/').$url;
    $withName = $link['showName'] || (empty($link['feed']) && $customCount===1); ?>
<a class="chip profile-link<?= $withName ? ' profile-link-text' : '' ?>" aria-label="<?= ff_e($link['name']) ?>"
   href="<?= ff_e($mail!=='' ? '#' : $url) ?>" rel="me<?= $external ? ' noopener' : '' ?>"<?= $external ? ' target="_blank"' : '' ?>
   <?= $mail!=='' ? 'data-ff-mail="'.ff_e(base64_encode($mail)).'"' : '' ?>>
<?= \FireflyTheme\BannerIcons::render($link['icon']) ?><?php if ($withName): ?><span><?= ff_e($link['name']) ?></span><?php endif; ?></a>
<?php endforeach; ?></div><?php endif; ?></section>

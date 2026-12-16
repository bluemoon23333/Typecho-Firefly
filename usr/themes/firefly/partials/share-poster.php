<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

$label = ff_t('shareArticle');
$url = ff_url($this->permalink);
if ($url==='') return;
$images = \FireflyTheme\Cover::sources($this,true);
$poster = [
    'title'=>(string)$this->title,
    'description'=>\FireflyTheme\ShareMetadata::description($this),
    'author'=>(string)$this->author->screenName,
    'date'=>$this->date->format('Y.m.d'),
    'site'=>(string)$this->options->title,
    'url'=>$url,
    'cover'=>$images[0] ?? '',
    'logo'=>ff_url(ff_opt('ffLogo')) ?: ff_asset('firefly-light.png'),
    'avatar'=>ff_url(ff_opt('ffAvatar')) ?: ff_asset(ff_opt('ffProfilePreset','off')==='on' ? \FireflyTheme\AppearancePreset::MOBILE_ART : 'meadow.webp'),
    'authorLabel'=>ff_t('author'),
    'scanLabel'=>ff_t('scanToRead'),
];
?>
<div class="share-article" data-share-article="<?= ff_e(json_encode($poster,JSON_INVALID_UTF8_SUBSTITUTE)) ?>">
<button type="button" data-share-open hidden><?= \FireflyTheme\BannerIcons::render('material-symbols:share') ?><?= ff_e($label) ?></button>
<dialog class="card-base share-dialog" aria-label="<?= ff_e($label) ?>" data-share-dialog>
<form method="dialog" class="share-dialog-close">
<button type="submit" aria-label="<?= ff_e(ff_t('announcementClose')) ?>" autofocus><?= ff_layout_icon('noticeClose') ?></button>
</form>
<div class="share-poster-preview">
<img data-share-preview alt="<?= ff_e(ff_t('savePoster')) ?>" hidden>
<div class="share-poster-progress" data-share-progress hidden role="status">
<span aria-hidden="true"></span><?= ff_e(ff_t('generatingPoster')) ?>
</div>
<p data-share-status role="status" data-error="<?= ff_e(ff_t('posterError')) ?>"></p>
</div>
<div class="share-poster-actions">
<button type="button" data-share-copy data-copied="<?= ff_e(ff_t('copied')) ?>" data-manual="<?= ff_e(ff_t('shareCopyManual')) ?>">
<span><?= \FireflyTheme\BannerIcons::render('material-symbols:link') ?><?= ff_e(ff_t('copyLink')) ?></span>
<span hidden><?= \FireflyTheme\BannerIcons::render('material-symbols:check') ?><?= ff_e(ff_t('copied')) ?></span></button>
<button type="button" data-share-download disabled><?= \FireflyTheme\BannerIcons::render('material-symbols:download') ?><?= ff_e(ff_t('savePoster')) ?></button>
</div>
<input class="share-copy-input" data-share-link type="url" readonly value="<?= ff_e($url) ?>" aria-label="<?= ff_e(ff_t('copyLink')) ?>" hidden>
</dialog>
</div>

<?php
if (!defined('__TYPECHO_ROOT_DIR__') || $this->hidden) return;
$type = $this->template === 'atom.php' ? 'atom' : 'rss';
$url = $type === 'atom' ? $this->options->feedAtomUrl : $this->options->feedUrl;
?>
<div class="ff-feed-page">
    <header class="card-base ff-feed-hero">
        <span class="ff-feed-icon"><?= ff_layout_icon('rss-feed') ?></span>
        <h1><?= ff_e(\FireflyTheme\Navigation::pageHeading($this)) ?></h1>
        <p><?= ff_e(ff_t($type.'Subtitle')) ?></p>
    </header>
    <section class="card-base ff-feed-subscribe" aria-labelledby="ff-feed-link-title">
        <div class="ff-feed-link-heading">
            <span class="ff-feed-icon"><?= ff_layout_icon('link') ?></span>
            <div><h2 id="ff-feed-link-title"><?= ff_e(ff_t($type.'Link')) ?></h2>
            <p><?= ff_e(ff_t($type.'CopyToReader')) ?></p></div>
        </div>
        <div class="ff-feed-copy" data-feed-copy>
            <a href="<?= ff_e($url) ?>" target="_blank" rel="noopener noreferrer"><code><?= preg_replace('~^(https?://[^/]+)~i','$1<wbr>',ff_e($url)) ?></code></a>
            <button type="button" class="ff-page-primary" data-success="<?= ff_e(ff_t('copied')) ?>" data-copy-link="<?= ff_e($url) ?>" hidden><?= ff_e(ff_t('rssCopyLink')) ?></button>
            <span role="status" data-copy-status data-copied="<?= ff_e(ff_t($type.'Copied')) ?>" data-failed="<?= ff_e(ff_t('rssCopyFailed')) ?>"></span>
        </div>
    </section>
    <?php $this->need('partials/feed-preview.php'); ?>
    <?php if ($type === 'rss'): ?><section class="card-base ff-feed-help">
        <h2><?= ff_layout_icon('help-outline') ?><?= ff_e(ff_t('rssWhatIsRSS')) ?></h2>
        <p><?= ff_e(ff_t('rssWhatIsRSSDescription')) ?></p>
        <ul><?php foreach ([1,2,3,4] as $index): ?><li><?= ff_e(ff_t('rssBenefit'.$index)) ?></li><?php endforeach; ?></ul>
        <p><?= ff_e(ff_t('rssHowToUse')) ?></p>
    </section><?php endif; ?>
</div>

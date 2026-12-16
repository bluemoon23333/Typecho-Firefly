<?php
if (!defined('__TYPECHO_ROOT_DIR__') || $this->hidden) return;

use FireflyTheme\BannerIcons;
use FireflyTheme\Cover;
use FireflyTheme\Pages;
use Widget\Contents\From;

$share = ff_opt('ffSharePoster','on')==='on' && Cover::published($this) && ff_url($this->permalink)!=='';
$sponsorUrl = '';
$cid = (int)ff_opt('ffSponsorCid');
if ($cid && !in_array('sponsor.php',Pages::disabled(),true)) {
    $sponsor = From::allocWithAlias('ff-sponsor-'.$cid,['cid'=>$cid]);
    if ($sponsor->have() && $sponsor->type==='page' && $sponsor->template==='sponsor.php' && $sponsor->status==='publish'
        && $sponsor->created < $this->options->time && (string)$sponsor->password==='') {
        $sponsorUrl = $sponsor->permalink;
    }
}
if (!$share && $sponsorUrl==='') return;
?>
<section class="post-action-card" aria-labelledby="ff-post-action-title">
    <div class="post-action-heading">
        <span class="post-action-icon" aria-hidden="true"><?= BannerIcons::render('material-symbols:'.($sponsorUrl!=='' ? 'favorite' : 'share')) ?></span>
        <div>
            <h2 id="ff-post-action-title"><?= ff_e(ff_t($sponsorUrl!=='' ? 'sponsorButton' : 'shareOnSocial')) ?></h2>
            <p><?= ff_e(ff_t($sponsorUrl!=='' ? 'sponsorButtonText' : 'shareOnSocialDescription')) ?></p>
        </div>
    </div>
    <div class="post-action-controls">
        <?php if ($share) $this->need('partials/share-poster.php'); ?>
        <?php if ($sponsorUrl!==''): ?>
        <a class="sponsor-action post-action-sponsor" href="<?= ff_e($sponsorUrl) ?>"><?= ff_e(ff_t('sponsor')) ?> <?= BannerIcons::render('fa7-solid:arrow-right') ?></a>
        <?php endif; ?>
    </div>
</section>

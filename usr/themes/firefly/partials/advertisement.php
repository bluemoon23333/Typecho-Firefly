<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

use FireflyTheme\Advertisement;

$ad = $component['ad'];
$label = trim($ad->title ?? '') ?: ff_t('advertisement');
$close = ff_e(ff_t('advertisementClose'));
$image = $ad->image ?? null;
$imageLink = ff_url($image->link ?? '');
$link = $ad->link ?? null;
$padding = Advertisement::style($ad);
?>
<section class="card-base widget advertisement" data-widget="advertisement" aria-label="<?= ff_e($label) ?>"
         data-ad="<?= ff_e(Advertisement::key($ad)) ?>" data-ad-limit="<?= $ad->displayCount ?? -1 ?>"<?= isset($ad->padding) ? '' : ' data-default-padding' ?>>
<?php if ($showTitle): ?><h2><?= ff_e($label) ?></h2><?php endif; ?>
<?php if ($ad->closable ?? false): ?>
<button type="button" class="ad-close" data-dismiss-ad title="<?= $close ?>" aria-label="<?= $close ?>" hidden><?= ff_layout_icon('noticeClose') ?></button>
<?php endif; ?>
<div class="advertisement-frame"><div class="advertisement-body" style="<?= ff_e($padding ?: 'padding:1rem') ?>">
<?php if ($image): ?>
<?php if ($imageLink!==''): ?><a class="advertisement-media" href="<?= ff_e($imageLink) ?>" rel="sponsored nofollow noopener noreferrer"<?= !empty($image->external) ? ' target="_blank"' : '' ?>><?php endif; ?>
<?php $imageUrl = ff_url($image->src); ?>
<img<?= \FireflyTheme\ImageReferrer::attribute($imageUrl) ?> src="<?= ff_e($imageUrl) ?>" alt="<?= ff_e($image->alt ?? ($imageLink!=='' ? $label : '')) ?>" loading="lazy" decoding="async">
<?php if ($imageLink!==''): ?></a><?php endif; ?>
<?php endif; ?>
<?php if (trim($ad->content ?? '')!==''): ?><p><?= nl2br(ff_e($ad->content)) ?></p><?php endif; ?>
<?php if ($link): ?>
<a class="chip advertisement-link" href="<?= ff_e(ff_url($link->url)) ?>" rel="sponsored nofollow noopener noreferrer"<?= !empty($link->external) ? ' target="_blank"' : '' ?>>
<?= ff_e($link->text) ?><?php if (!empty($link->external)): ?> <span aria-hidden="true">↗</span><?php endif; ?></a>
<?php endif; ?>
</div></div>
</section>

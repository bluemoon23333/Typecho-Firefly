<?php
if (!defined('__TYPECHO_ROOT_DIR__') || $this->hidden) return;
use FireflyTheme\BannerIcons;
use FireflyTheme\Pages;

$enabled = static fn(array $row) => $row['enabled'] ?? true;
if ($this->template==='friends.php'):
    $friends = Pages::orderedFriends($directoryData,(int)$this->cid,(int)$this->modified);
    $tags = [];
    foreach ($friends as $friend) foreach ($friend['tags'] ?? [] as $tag) if ($tag !== '') $tags[] = $tag;
    $tags = array_unique($tags);
    sort($tags,SORT_STRING);
?>
<section data-friends>
<?php if ($friends): ?><div class="friends-filter" hidden>
<label class="friends-search"><?= BannerIcons::render('material-symbols:search') ?><span class="sr-only"><?= ff_e(ff_t('searchFriends')) ?></span>
    <input type="search" placeholder="<?= ff_e(ff_t('searchFriends')) ?>"></label>
<div class="friend-tags" role="group" aria-label="<?= ff_e(ff_t('tags')) ?>">
    <button type="button" data-friend-tag="" aria-pressed="true"><?= ff_e(ff_t('all')) ?></button>
    <?php foreach ($tags as $tag): ?><button type="button" data-friend-tag="<?= ff_e($tag) ?>" aria-pressed="false"><?= ff_e($tag) ?></button><?php endforeach; ?>
</div></div><?php endif; ?>
<div class="friend-grid">
<?php foreach ($friends as $friend): $description = $friend['desc'] ?? ''; $avatar = $friend['imgurl'] ?? ''; ?>
<a class="friend-card" href="<?= ff_e($friend['siteurl']) ?>" target="_blank" rel="external noopener noreferrer" data-tags="<?= ff_e(json_encode($friend['tags']??[],JSON_UNESCAPED_UNICODE)) ?>">
<span class="friend-avatar" aria-hidden="true">
<img<?= \FireflyTheme\ImageReferrer::attribute($avatar) ?> src="<?= ff_e($avatar) ?>" alt="<?= ff_e($friend['title']) ?>" loading="lazy">
</span>
<span class="friend-content"><strong><?= ff_e($friend['title']) ?></strong>
<span class="friend-description" title="<?= ff_e($description) ?>"><?= ff_e($description) ?></span>
<?php if (!empty($friend['tags'])): ?><span class="friend-card-tags"><?php foreach (array_slice($friend['tags'],0,3) as $tag): ?><small><?= ff_e($tag) ?></small><?php endforeach; ?></span><?php endif; ?></span>
<span class="friend-arrow" aria-hidden="true"><?= BannerIcons::render('material-symbols:arrow-outward-rounded') ?></span></a>
<?php endforeach; ?></div>
<div class="friend-empty" data-empty<?= $friends ? ' role="status" hidden' : '' ?>>
    <?= BannerIcons::render('material-symbols:'.($friends ? 'search-off-rounded' : 'group-off-outline')) ?>
    <p><?= ff_e(ff_t($friends ? 'searchNoResults' : 'friendsEmpty')) ?></p>
</div></section>
<?php else: $methods = array_filter($directoryData['methods']??[],$enabled); ?>
<section class="sponsor-directory">
<?php if (($directoryData['usage']??'')!==''): ?><div class="sponsor-usage"><?= BannerIcons::render('material-symbols:info-outline') ?><p><?= ff_e($directoryData['usage']) ?></p></div><?php endif; ?>
<?php if ($methods): ?><h2 class="sr-only"><?= ff_e(ff_t('sponsorMethods')) ?></h2><div class="support-grid">
<?php foreach ($methods as $method): ?><div class="support-method"><h3><?php if (trim($method['icon']??'')!=='') echo BannerIcons::render(trim($method['icon'])); ?><?= ff_e($method['name']) ?></h3>
<?php if (($method['description']??'')!==''): ?><p><?= ff_e($method['description']) ?></p><?php endif; ?>
<?php if (!empty($method['qrCode'])): ?><div class="support-qr">
    <img loading="lazy"<?= \FireflyTheme\ImageReferrer::attribute($method['qrCode']) ?> src="<?= ff_e($method['qrCode']) ?>" alt="<?= ff_e($method['name'].' '.ff_t('scanToSponsor')) ?>" data-directory-image>
    <span class="sr-only" data-directory-fallback role="status" hidden><?= ff_e(ff_t('imageLoadError')) ?></span>
</div><?php endif; ?>
<?php if (!empty($method['link'])): ?><a class="sponsor-action" href="<?= ff_e($method['link']) ?>" target="_blank" rel="external noopener noreferrer"><?= ff_e(ff_t('sponsorGoTo')) ?> <?= BannerIcons::render('fa7-solid:arrow-up-right-from-square') ?></a><?php endif; ?>
</div><?php endforeach; ?></div><?php endif; ?>
</section>
<?php endif; ?>

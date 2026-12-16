<?php
if (!defined('__TYPECHO_ROOT_DIR__') || $this->hidden) return;
$supporters = array_filter($directoryData['sponsors']??[],static fn(array $row) => $row['enabled'] ?? true);
?>
<section class="card-base sponsor-list" aria-labelledby="ff-sponsor-list-title">
    <div class="sponsor-list-heading">
        <h2 id="ff-sponsor-list-title"><span class="sponsor-list-icon" aria-hidden="true"><?= \FireflyTheme\BannerIcons::render('material-symbols:emoji-people-rounded') ?></span><?= ff_e(ff_t('sponsorList')) ?></h2>
        <?php if ($supporters): ?><span><?= count($supporters) ?></span><?php endif; ?>
    </div>
    <?php if (!$supporters): ?><p><?= ff_e(ff_t('sponsorEmpty')) ?></p><?php else: ?><ul class="supporters">
    <?php foreach ($supporters as $person): ?><li><span class="supporter-avatar" aria-hidden="true">
    <?php if (!empty($person['avatar'])): ?><img loading="lazy"<?= \FireflyTheme\ImageReferrer::attribute($person['avatar']) ?> src="<?= ff_e($person['avatar']) ?>" alt="" data-directory-image><?php endif; ?>
    <span data-directory-fallback<?= !empty($person['avatar']) ? ' hidden' : '' ?>><?= ff_e(mb_substr(trim($person['name']),0,1)) ?></span></span>
    <div class="supporter-details">
        <div class="supporter-title"><strong><?= ff_e($person['name']) ?></strong><?php if (($person['amount']??'')!==''): ?><span><?= ff_e($person['amount']) ?></span><?php endif; ?></div>
        <?php if (($person['date']??'')!==''): $date = \FireflyTheme\Pages::sponsorDate($person['date']); ?>
        <small><?php if ($date): ?><time datetime="<?= ff_e($date['iso']) ?>"><?= ff_e($date['label']) ?></time><?php else: ?><?= ff_e($person['date']) ?><?php endif; ?></small>
        <?php endif; ?>
    </div></li><?php endforeach; ?>
    </ul><?php endif; ?>
</section>

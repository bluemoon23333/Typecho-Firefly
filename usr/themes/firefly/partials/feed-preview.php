<?php
if (!defined('__TYPECHO_ROOT_DIR__') || $this->hidden) return;
require_once __DIR__.'/../inc/PostDiscovery.php';
$recent = \FireflyTheme\PostDiscovery::feedPreview(); ?>
<section class="card-base ff-feed-preview"><h2><svg viewBox="0 0 24 24" aria-hidden="true"><use href="<?= ff_e(ff_asset('discovery.svg')) ?>#article"></use></svg><?= ff_e(ff_t('rssLatestPosts')) ?></h2>
<?php $shown = 0; while ($recent->next()):
    if ($recent->hidden) continue;
    ++$shown;
    $description = ff_excerpt($recent);
?>
    <article>
        <h3><a href="<?= ff_e($recent->permalink) ?>"><?= ff_e($recent->title) ?></a></h3>
        <?php if ($description !== ''): ?><p><?= ff_e($description) ?></p><?php endif; ?>
        <time datetime="<?= ff_e($recent->date->format('c')) ?>"><?= ff_e($recent->date->format('Y-m-d')) ?></time>
    </article>
<?php endwhile; ?>
<?php if (!$shown): ?><p><?= ff_e(ff_t('searchNoResults')) ?></p><?php endif; ?>
</section>

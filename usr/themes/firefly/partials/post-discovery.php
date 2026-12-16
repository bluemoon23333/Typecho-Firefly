<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;
$navigation = ff_opt('ffPostNavigation','on') === 'on';
$panels = ['related'=>ff_opt('ffRelatedPosts','on') === 'on', 'random'=>ff_opt('ffRandomPosts','on') === 'on'];
if (!$navigation && !$panels['related'] && !$panels['random']) return;
require_once __DIR__.'/../inc/PostDiscovery.php';
$posts = \FireflyTheme\PostDiscovery::forPost((int)$this->cid, $navigation, $panels['related'], $panels['random']);
$sprite = ff_e(ff_asset('discovery.svg'));
$icon = static function (string $name) use ($sprite): string {
    return '<svg aria-hidden="true" focusable="false" viewBox="0 0 24 24"><use href="'.$sprite.'#'.$name.'"></use></svg>';
};
?>
<?php if ($posts['navigation']): ?><nav class="post-neighbors" aria-label="<?= ff_e(ff_t('postList')) ?>">
<?php foreach ($posts['navigation'] as $side=>$card): ?>
<a class="card-base" href="<?= ff_e($card['url'] ?? $this->options->siteUrl) ?>">
<?php if ($side === 0) echo $icon('chevron-left-rounded'); ?>
<span><?= ff_e($card['title'] ?? ff_t('home')) ?></span>
<?php if ($side === 1) echo $icon('chevron-right-rounded'); ?>
</a><?php endforeach; ?></nav><?php endif; ?>
<?php if ($panels['related'] || $panels['random']): ?><div class="post-recommendations">
<?php foreach ($panels as $kind=>$enabled): if (!$enabled) continue; ?>
<section class="card-base" data-recommend="<?= $kind ?>" aria-labelledby="ff-<?= $kind ?>-title">
<header><?= $icon($kind === 'related' ? 'signpost' : 'recommend') ?>
<h2 id="ff-<?= $kind ?>-title"><?= ff_e(ff_t($kind.'Posts')) ?></h2>
<small><?= ff_e(ff_t($kind === 'related' ? 'smartRecommend' : 'randomRecommend')) ?></small></header>
<?php foreach ($posts[$kind] as $index=>$card): ?>
<a class="recommend-row" href="<?= ff_e($card['url']) ?>">
<b class="recommend-number" aria-hidden="true"><?= $index+1 ?></b>
<span class="recommend-text"><strong><?= ff_e($card['title']) ?></strong><span class="recommend-meta">
<?php if ($card['category'] !== ''): ?><span><?= ff_e($card['category']) ?></span><?php endif; ?>
<span><?= ff_e($card['description']) ?></span></span></span><?= $icon('chevron-right-rounded') ?></a>
<?php endforeach; if (!$posts[$kind]): ?>
<div class="recommend-empty"><p><?= $icon('article-outline') ?><?= ff_e(ff_t($kind === 'related' ? 'noRelatedPosts' : 'noRandomPosts')) ?></p></div>
<?php endif; ?></section><?php endforeach; ?></div><?php endif; ?>

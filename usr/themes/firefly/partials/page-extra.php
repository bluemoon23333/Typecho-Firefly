<?php
if (!defined('__TYPECHO_ROOT_DIR__') || $this->hidden) return;
$template = $this->template;
if (!in_array($template,['tags.php','categories.php'],true)) return;
$tags = $template==='tags.php';
$terms = \FireflyTheme\Sidebar::orderedTerms($tags ? 'tags' : 'categories');
$sortInBrowser = !class_exists(\Collator::class);
$icon = static fn($name)=>\FireflyTheme\BannerIcons::render('material-symbols:'.$name);
?>
<?php if ($tags): ?>
<div class="card-base chips taxonomy-tags taxonomy-tag-cloud"<?= $terms && $sortInBrowser ? ' data-taxonomy-sort="tags"' : '' ?>>
<?php foreach ($terms as $term): ?>
<a class="chip taxonomy-chip" href="<?= ff_e($term['url']) ?>"><span><?= ff_e(trim($term['title'])) ?></span><small><?= $term['count'] ?></small></a>
<?php endforeach; ?></div>
<?php else: ?>
<div class="taxonomy-grid"<?= $terms && $sortInBrowser ? ' data-taxonomy-sort="categories"' : '' ?>>
<?php foreach ($terms as $term): ?>
<a href="<?= ff_e($term['url']) ?>">
<span class="taxonomy-folder"><?= $icon('folder-open') ?></span><span class="taxonomy-term"><strong><?= ff_e($term['title']) ?></strong>
<small><?= $term['count'] ?> <?= ff_e(ff_t('postsCount')) ?></small></span><?= $icon('chevron-right-rounded') ?>
</a>
<?php endforeach; ?>
</div>
<?php endif; ?>
<?php if (!$terms): ?>
<p class="card-base taxonomy-empty"><?= $icon($tags ? 'tag-rounded' : 'folder-off') ?> <?= ff_e(ff_t('taxonomyEmpty')) ?></p>
<?php elseif ($tags):
usort($terms,static fn($left,$right)=>$right['count'] <=> $left['count']);
$maximum = max(1,$terms[0]['count']); ?>
<section class="card-base taxonomy-ranking"><h2>Top 10</h2>
<ol><?php foreach (array_slice($terms,0,10) as $position=>$term): ?>
<li><a href="<?= ff_e($term['url']) ?>"><span><?= $position+1 ?></span><span>
<span class="taxonomy-ranking-label"><span>#<?= ff_e(trim($term['title'])) ?></span><small><span><?= $term['count'] ?></span> <?= ff_e(ff_t('postsCount')) ?></small></span>
<span class="taxonomy-ranking-track" aria-hidden="true"><span style="width:<?= 100*$term['count']/$maximum ?>%"></span></span>
</span></a></li>
<?php endforeach; ?></ol></section>
<?php endif; ?>

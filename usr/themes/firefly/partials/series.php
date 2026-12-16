<?php
if (!defined('__TYPECHO_ROOT_DIR__') || $this->hidden) return;
require_once dirname(__DIR__) . '/inc/series.php';
$single = $this->is('post');
$groups = ff_series($single ? ff_field($this,'ff_series') : null);
if ($single && !$groups) return;
?>
<section class="series-list <?= $single ? 'series-inline' : 'series-index' ?>"<?= $single ? ' aria-label="'.ff_e(ff_t('seriesPartOf')).'"' : ' aria-labelledby="series-heading"' ?>>
<?php if (!$single): ?>
<header class="card-base series-heading">
    <h1 id="series-heading"><?= ff_e(\FireflyTheme\Navigation::pageHeading($this)) ?></h1>
    <p><?= ff_e(ff_t('allSeries')) ?> · <?= array_sum(array_map('count',$groups)) ?> <?= ff_e(ff_t('postsCount')) ?></p>
</header>
<?php endif; ?>
<?php if (!$groups): ?>
<div class="card-base series-empty"><?= ff_layout_icon('seriesLayers') ?><p><?= ff_e(ff_t('noSeries')) ?></p></div>
<?php else: ?>
<div class="series-groups">
<?php foreach ($groups as $name => $items): ?>
<details<?= $single ? '' : ' class="card-base" name="ff-series-index"' ?>>
    <summary>
        <?php if ($single): ?>
        <?= ff_layout_icon('seriesItems') ?>
        <strong><?= ff_e(ff_t('seriesPartOf').'：'.$name) ?></strong>
        <small><?= count($items) ?></small>
        <?php else: ?>
        <span class="series-layer"><?= ff_layout_icon('seriesLayers') ?></span>
        <span class="series-label"><strong><?= ff_e($name) ?></strong><small><?= count($items) ?> <?= ff_e(ff_t('postsCount')) ?></small></span>
        <?php endif; ?>
        <span class="series-chevron"><?= ff_layout_icon('seriesDown') ?></span>
    </summary>
    <div class="series-content"><ol>
        <?php foreach ($items as $index => $entry):
            $part = ff_e(str_replace('{n}',(string)($index+1),ff_t('seriesPart')));
            $current = $single && $entry['cid'] === (int)$this->cid;
        ?>
        <li>
            <?php if ($current): ?><div class="series-row">
            <?php else: ?><a class="series-row" href="<?= ff_e($entry['url']) ?>" title="<?= $part ?>"><?php endif; ?>
                <span class="series-number" aria-hidden="true"><?= $index+1 ?></span>
                <span class="series-title"><?= ff_e($entry['title']) ?></span>
                <?php if ($current): ?><span class="series-current" aria-current="page" title="<?= $part ?>"><?= ff_e(ff_t('seriesThisArticle')) ?></span>
            </div><?php else: ?><?= ff_layout_icon('seriesNext') ?></a><?php endif; ?>
        </li>
        <?php endforeach; ?>
    </ol></div>
</details>
<?php endforeach; ?>
</div>
<?php endif; ?>
</section>

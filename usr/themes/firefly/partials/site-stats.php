<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

use FireflyTheme\BannerIcons;
use FireflyTheme\Sidebar;

$icons = [
    'siteStatsPostCount'=>'material-symbols:article-outline',
    'siteStatsCategoryCount'=>'material-symbols:folder-outline',
    'siteStatsTagCount'=>'material-symbols:label-outline',
    'siteStatsTotalWords'=>'material-symbols:text-ad-outline-rounded',
    'siteStatsRunningDays'=>'material-symbols:calendar-clock-outline',
    'siteStatsLastUpdate'=>'mingcute:heartbeat-line',
];
$dayKeys = ['siteStatsRunningDays'=>'siteStatsDays','siteStatsLastUpdate'=>'siteStatsDaysAgo'];
?>
<dl class="sidebar-stats">
<?php foreach (Sidebar::stats() as $key=>$value):
    $duration = is_int($value) && isset($dayKeys[$key]);
    [$before,$after] = $duration ? explode('{days}',ff_day_pattern($value,$dayKeys[$key]),2) : ['','']; ?>
<div>
<dt><?= BannerIcons::render($icons[$key]) ?><span><?= ff_e(ff_t($key)) ?></span></dt>
<dd data-stat="<?= ff_e($key) ?>"><?php if ($before!==''): ?><span class="site-stat-unit"><?= ff_e($before) ?></span><?php endif; ?><strong><?= ff_e($value) ?></strong><?php if ($after!==''): ?><span class="site-stat-unit"><?= ff_e($after) ?></span><?php endif; ?></dd>
</div>
<?php endforeach; ?>
</dl>

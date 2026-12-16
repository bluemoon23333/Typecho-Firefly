<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

use FireflyTheme\BannerIcons;
use FireflyTheme\Calendar;
use Typecho\Router;

$cal = Calendar::current($this->request);
$month = $cal->month;
$key = $month->format('Y-m');
$year = $month->format('Y');
$heatmap = ff_opt('ffCalendarHeatmap','on')==='on';
$step = $cal->monthsView ? 'year' : 'month';
$prev = $month->modify('-1 '.$step);
$next = $month->modify('+1 '.$step);
$label = $cal->heading();
$showReset = $cal->monthsView || $cal->yearsView || $month != $cal->present;
$link = static fn(string $when='',bool $months=false,bool $years=false)=>ff_e($cal->link($side,$when,$months,$years));
?>
<div class="ff-calendar" id="ff-calendar-<?= $side ?>" data-calendar="<?= $side ?>" data-month="<?= ff_e($key) ?>" tabindex="-1" aria-label="<?= ff_e(ff_t('calendar')) ?>">
<div class="calendar-toolbar">
<?php if (!$cal->yearsView && $prev->format('Y')>='1900'): ?>
<a href="<?= $link($prev->format('Y-m'),$cal->monthsView) ?>" data-cal-action="prev" aria-label="<?= ff_e(ff_t('paginationPrev')) ?>"><?= BannerIcons::render('fa7-solid:chevron-left') ?></a>
<?php else: ?><span aria-hidden="true"></span><?php endif; ?>
<?php if ($cal->yearsView): ?><span class="calendar-heading" tabindex="-1"><?= ff_e($label) ?></span>
<?php else: ?><a href="<?= $link($key,!$cal->monthsView,$cal->monthsView) ?>" data-cal-action="heading" class="calendar-heading"
   aria-label="<?= ff_e($label.' · '.ff_t($cal->monthsView ? 'calendarChooseYear' : 'calendarChooseMonth')) ?>"><?= ff_e($label) ?></a><?php endif; ?>
<div class="calendar-toolbar-actions">
<?php if ($showReset): ?>
<a href="<?= $link() ?>" data-cal-action="today" aria-label="<?= ff_e(ff_t('today')) ?>"><?= BannerIcons::render('fa7-solid:arrow-rotate-left') ?></a>
<?php endif; ?>
<?php if (!$cal->yearsView && (int)$next->format('Y')<=9999): ?>
<a href="<?= $link($next->format('Y-m'),$cal->monthsView) ?>" data-cal-action="next" aria-label="<?= ff_e(ff_t('paginationNext')) ?>"><?= BannerIcons::render('fa7-solid:chevron-right') ?></a>
<?php else: ?><span aria-hidden="true"></span><?php endif; ?>
</div>
</div>
<?php if ($cal->yearsView): ?>
<div class="calendar-picker calendar-years">
<?php foreach ($cal->availableYears() as $available): ?>
<a href="<?= $link($available.'-'.$month->format('m'),true) ?>" data-has-post="1" data-cal-action="year-<?= (int)$available ?>"<?= (int)$year===$available ? ' aria-current="date"' : '' ?>><?= (int)$available ?></a>
<?php endforeach; ?>
</div>
<?php elseif ($cal->monthsView): $activity = $cal->heatmap($cal->counts(true)); ?>
<div class="calendar-picker">
<?php foreach (Calendar::MONTHS as $index=>$name): $value = sprintf('%s-%02d',$year,$index+1); ?>
<a href="<?= $link($value) ?>" data-cal-action="month-<?= ff_e($value) ?>" data-has-post="<?= (int)(array_sum($activity[$value])>0) ?>"<?= $key===$value ? ' aria-current="date"' : '' ?>><?= ff_e(ff_t('calendar'.$name)) ?></a>
<?php endforeach; ?>
</div>
<?php else: $counts = $cal->counts($heatmap); ?>
<div class="calendar-weekdays" aria-hidden="true"><?php foreach (Calendar::DAYS as $day): ?><span><?= ff_e(ff_t('calendar'.$day)) ?></span><?php endforeach; ?></div>
<div class="calendar-days">
<?php for ($blank=0;$blank<(int)$month->format('w');$blank++): ?><span aria-hidden="true"></span><?php endfor; ?>
<?php for ($day=1;$day<=(int)$month->format('t');$day++):
    $date = sprintf('%s-%02d',$key,$day);
    $count = $counts[$date] ?? 0;
    $selected = $date===$cal->selected;
?>
<?php if ($count): ?>
<a href="<?= $link($selected ? $key : $date) ?>" data-cal-action="<?= ff_e($date) ?>" data-date="<?= ff_e($date) ?>" data-count="<?= $count ?>"
   class="<?= $date===$cal->today ? 'calendar-today' : '' ?>"<?= $selected ? ' aria-current="date"' : '' ?>
   aria-label="<?= ff_e($date.' · '.ff_t('siteStatsPostCount').' '.$count) ?>"><?= $day ?><?php if ($count>1): ?><small><?= $count ?></small><?php endif; ?></a>
<?php else: ?>
<span data-date="<?= ff_e($date) ?>" data-count="0"<?= $date===$cal->today ? ' class="calendar-today"' : '' ?>><?= $day ?></span>
<?php endif; ?>
<?php endfor; ?>
</div>
<?php if ($heatmap): $columns = $cal->heatmap($counts); ?>
<div class="calendar-heatmap" role="group" aria-label="<?= ff_e(ff_t('calendar').' · '.$year) ?>">
<?php foreach (array_keys($columns) as $value): ?>
<span class="calendar-heat-month" aria-hidden="true"><?= (int)substr($value,5,2) ?></span>
<?php endforeach; ?>
<?php for ($week=0;$week<4;$week++): foreach ($columns as $value=>$bins):
    $tooltip = strtr(ff_t('calendarHeatmapWeek'),['{month}'=>(string)(int)substr($value,5,2),'{week}'=>(string)($week+1),'{count}'=>(string)$bins[$week]]);
    $accessibleLabel = $value.' · '.$tooltip;
?>
<a class="calendar-heat-cell" href="<?= $link($value) ?>" data-cal-action="heat-<?= ff_e($value) ?>-<?= $week+1 ?>" data-month="<?= ff_e($value) ?>" data-week="<?= $week+1 ?>"
   data-count="<?= $bins[$week] ?>" data-level="<?= min($bins[$week],4) ?>" data-heat-tip="<?= ff_e($tooltip) ?>"
   title="<?= ff_e($accessibleLabel) ?>" aria-label="<?= ff_e($accessibleLabel) ?>" tabindex="<?= $week===0 ? 0 : -1 ?>"></a>
<?php endforeach; endfor; ?>
</div>
<?php endif; ?>
<?php $items = $cal->posts();
$visibleCount = $cal->selected!=='' ? ($counts[$cal->selected] ?? 0)
    : array_sum(array_filter($counts,static fn($date)=>str_starts_with($date,$key.'-'),ARRAY_FILTER_USE_KEY)); ?>
<?php if ($items): ?>
<ul class="calendar-posts">
<?php foreach ($items as $item): ?>
<li><a href="<?= ff_e($item['url']) ?>"><span><?= ff_e($item['title']) ?></span><time datetime="<?= ff_e($item['day']) ?>"><?= (int)substr($item['day'],5,2) ?>-<?= (int)substr($item['day'],8,2) ?></time></a></li>
<?php endforeach; ?></ul>
<?php if ($visibleCount>Calendar::LIMIT):
    $params = ['year'=>$year,'month'=>$month->format('m')];
    if ($cal->selected!=='') $params['day']=substr($cal->selected,8,2);
    $more = Router::url($cal->selected==='' ? 'archive_month' : 'archive_day',$params,$this->options->index);
?>
<a class="calendar-more" href="<?= ff_e($more) ?>"><?= ff_e(ff_t('calendarMore')) ?></a>
<?php endif; ?>
<?php endif; ?>
<?php endif; ?>
</div>

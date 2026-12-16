<?php
namespace FireflyTheme;

use DateTimeImmutable;
use Typecho\Db;
use Widget\Contents\From;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class Calendar
{
    public const MONTHS = ['January','February','March','April','May','June','July','August','September','October','November','December'];
    public const DAYS = ['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];
    public const LIMIT = 24;

    public readonly DateTimeImmutable $month;
    public readonly DateTimeImmutable $yearStart;
    public readonly DateTimeImmutable $present;
    public readonly string $today;
    public readonly string $selected;
    public readonly bool $monthsView;
    public readonly bool $yearsView;
    private string $path;
    private array $query;
    private array $counts = [];
    private ?array $posts = null;

    public static function current($request): self
    {
        static $calendar;
        return $calendar ??= new self($request);
    }

    public function __construct($request)
    {
        $this->today = ArticleActivity::day(Options::alloc()->time);
        $this->present = ArticleActivity::civil(substr($this->today,0,7).'-01');
        $candidate = $request->get('ffCal');
        $view = $request->get('ffCalView');
        if ($candidate===null && $view===null && $request->getHeader('X-Requested-With')==='swup') {
            // The shared sidebar keeps its selection on partial visits without altering the page URL.
            $candidate = $request->getHeader('X-Firefly-Calendar-Date');
            $view = $request->getHeader('X-Firefly-Calendar-View');
        }
        $candidate = is_string($candidate) ? $candidate : '';
        $day = strlen($candidate)===7 ? $candidate.'-01' : $candidate;
        $chosen = ArticleActivity::validDay($day) && $day>='1900-01-01';
        $this->month = $chosen ? ArticleActivity::civil(substr($day,0,7).'-01') : $this->present;
        $this->yearStart = $this->month->setDate((int)$this->month->format('Y'),1,1);
        $this->monthsView = $view==='months';
        $this->yearsView = $view==='years';
        $this->selected = $chosen && strlen($candidate)===10 && !$this->monthsView && !$this->yearsView
            && isset($this->counts(ff_opt('ffCalendarHeatmap','on')==='on')[$day]) ? $day : '';

        $uri = parse_url($request->getRequestUri() ?? '/');
        $path = $uri['path'] ?? '/';
        $this->path = str_starts_with($path,'/') && !str_starts_with($path,'//') ? $path : '/';
        parse_str($uri['query'] ?? '',$query);
        unset($query['ffCal'],$query['ffCalView']);
        $this->query = $query;
    }

    public function link(string $side,string $when='',bool $months=false,bool $years=false): string
    {
        $query = $this->query;
        if ($when!=='') $query['ffCal']=$when;
        if ($months) $query['ffCalView']='months';
        if ($years) $query['ffCalView']='years';
        return $this->path.($query ? '?'.http_build_query($query,'','&',PHP_QUERY_RFC3986) : '').'#ff-calendar-'.$side;
    }

    public static function monthName(DateTimeImmutable $date): string
    {
        return ff_t('calendar'.self::MONTHS[(int)$date->format('n')-1]);
    }

    public function heading(): string
    {
        $year = $this->month->format('Y');
        if ($this->yearsView) return ff_t('calendarYear');
        if ($this->monthsView) {
            return in_array(ff_locale(),['zh_CN','zh_TW','ja','ko'],true) ? $year.ff_t('calendarYear') : $year;
        }
        $month = self::monthName($this->month);
        return match (ff_locale()) {
            'zh_CN','zh_TW','ja'=>$year.'年'.$month,
            'ko'=>$year.'년 '.$month,
            default=>$month.' '.$year,
        };
    }

    public function availableYears(): array
    {
        $years = [];
        foreach (Db::get()->fetchAll(ArticleActivity::query(['created'])->group('created')) as $row) {
            $year = substr(ArticleActivity::day((int)$row['created']),0,4);
            if ($year>='1900') $years[$year] = true;
        }
        krsort($years,SORT_NUMERIC);
        return array_keys($years);
    }

    public function counts(bool $year): array
    {
        $key = (int)$year;
        if (isset($this->counts[$key])) return $this->counts[$key];
        $from = $year ? $this->yearStart : $this->month;
        $query = ArticleActivity::range(ArticleActivity::query(['table.contents.created',['COUNT(*)'=>'total']]),
            $from,$from->modify($year ? '+1 year' : '+1 month'))->group('table.contents.created');
        $counts = [];
        foreach (Db::get()->fetchAll($query) as $row) {
            $date = ArticleActivity::day((int)$row['created']);
            $counts[$date] = ($counts[$date] ?? 0)+(int)$row['total'];
        }
        return $this->counts[$key] = $counts;
    }

    public function heatmap(array $counts): array
    {
        $columns = [];
        $cursor = $this->yearStart;
        for ($i=0;$i<12;$i++,$cursor=$cursor->modify('+1 month')) {
            $columns[$cursor->format('Y-m')] = [0,0,0,0];
        }
        foreach ($counts as $date=>$count) {
            $month = substr($date,0,7);
            $columns[$month][min(3,intdiv((int)substr($date,8,2)-1,7))] += $count;
        }
        return $columns;
    }

    public function posts(): array
    {
        if ($this->posts!==null) return $this->posts;
        $start = $this->selected==='' ? $this->month : ArticleActivity::civil($this->selected);
        $end = $start->modify($this->selected==='' ? '+1 month' : '+1 day');
        $query = ArticleActivity::range(ArticleActivity::query(['table.contents.cid','table.contents.title','table.contents.slug',
            'table.contents.created','table.contents.modified','table.contents.type','table.contents.authorId',
            'table.contents.parent','table.contents.status']),$start,$end)
            ->order('table.contents.created',Db::SORT_DESC)->order('table.contents.cid',Db::SORT_DESC)->limit(self::LIMIT);
        $rows = From::allocWithAlias('firefly-calendar-window',['query'=>$query]);
        $posts = [];
        while ($rows->next()) {
            if (!$rows->hidden) $posts[] = ['title'=>$rows->title,'url'=>$rows->permalink,'day'=>ArticleActivity::day((int)$rows->created)];
        }
        return $this->posts = $posts;
    }
}

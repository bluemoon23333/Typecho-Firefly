<?php
namespace FireflyTheme;

use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

require_once __DIR__.'/HeadingMarkup.php';

final class Sidebar
{
    public const SIDES = ['left','right','mobile'];
    public const TYPES = ['profile','announcement','music','categories','tags','stats','siteInfo','calendar','toc','advertisement'];
    public const PAGES = ['home','post','page','index'];
    private static string $toc = '';

    public static function orderedTerms(string $type): array
    {
        static $terms = [];
        if (!isset($terms[$type])) {
            $items = ff_taxonomy($type);
            $keys = [];
            foreach ($items as $item) {
                $name = $type==='categories' ? trim($item['title']) : $item['title'];
                $name = mb_strtolower($name,'UTF-8');
                $keys[$item['mid']] = LocaleOrder::key($name);
            }
            usort($items,static function(array $first,array $second) use ($type,$keys): int {
                $byCount = $type==='categories' ? $second['count'] <=> $first['count'] : 0;
                return $byCount ?: strcmp($keys[$first['mid']],$keys[$second['mid']]);
            });
            $terms[$type] = $items;
        }
        return $terms[$type];
    }

    public static function defaults(): array
    {
        $common = [['type'=>'profile'],['type'=>'announcement'],['type'=>'music','showTitle'=>false],['type'=>'categories'],['type'=>'tags']];
        $left = $common;
        $left[3]['position'] = 'sticky';
        $left[4]['position'] = 'sticky';
        $nonPost = ['home','page','index'];
        return [
            'version'=>1,
            'left'=>$left,
            'right'=>[['type'=>'stats','pages'=>$nonPost],['type'=>'siteInfo','pages'=>$nonPost],
                ['type'=>'calendar','position'=>'sticky','pages'=>$nonPost,'showTitle'=>false],
                ['type'=>'toc','position'=>'sticky','pages'=>['post']]],
            'mobile'=>array_merge($common,[['type'=>'stats'],['type'=>'siteInfo']]),
        ];
    }

    public static function parse($raw): ?array
    {
        if (!is_string($raw) || strlen($raw)>16384) return null;
        $decoded = json_decode($raw,false,8);
        if (!is_object($decoded)) return null;
        $config = (array)$decoded;
        if (($config['version'] ?? null)!==1 || array_diff(array_keys($config),['version',...self::SIDES])) return null;
        foreach (self::SIDES as $side) {
            $list = $config[$side] ?? null;
            if (!is_array($list) || !array_is_list($list) || count($list)>count(self::TYPES)+3) return null;
            $seen = [];
            $ads = 0;
            foreach ($list as $index=>$row) {
                if (!is_object($row)) return null;
                $item = (array)$row;
                $type = $item['type'] ?? null;
                $extra = match ($type) {
                    'advertisement'=>['ad'], 'categories','tags'=>['collapseThreshold'], default=>[],
                };
                if (!in_array($type,self::TYPES,true)
                    || array_diff(array_keys($item),['type','position','pages','showTitle',...$extra])) return null;
                if (array_key_exists('collapseThreshold',$item) && (!is_int($item['collapseThreshold'])
                    || $item['collapseThreshold']<0 || $item['collapseThreshold']>100)) return null;
                if ($type==='advertisement') {
                    if (++$ads>4 || !Advertisement::valid($item['ad'] ?? null)) return null;
                    $identity = 'ad:'.Advertisement::key($item['ad']);
                } else {
                    $identity = $type;
                }
                if (isset($seen[$identity])) return null;
                $seen[$identity] = true;
                if (array_key_exists('position',$item) && ($side==='mobile' || !in_array($item['position'],['top','sticky'],true))) return null;
                if (array_key_exists('showTitle',$item) && !is_bool($item['showTitle'])) return null;
                if (array_key_exists('pages',$item)) {
                    $pages = $item['pages'];
                    if (!is_array($pages) || !array_is_list($pages) || count($pages)>count(self::PAGES)) return null;
                    foreach ($pages as $page) if (!in_array($page,self::PAGES,true)) return null;
                    if (count(array_unique($pages))!==count($pages)) return null;
                }
                $config[$side][$index] = $item;
            }
        }
        return $config;
    }

    public static function tocEnabled($entry): bool
    {
        if (!$entry->is('single') || $entry->hidden) return false;
        $override = ff_field($entry,'ff_toc');
        if ($override==='on') return true;
        if ($entry->is('page') && $entry->template==='about.php') return false;
        return $override!=='off' && ff_opt('ffToc','on')==='on';
    }

    public static function articleSidebarEnabled(): bool
    {
        return ff_opt('ffSidebarOnPost','on') !== 'off';
    }

    public static function collectToc(string $html): void
    {
        self::$toc = '';
        $headings = HeadingMarkup::directory($html);
        if (!$headings) return;
        $highest = min(array_column($headings,0));
        $chapter = 0;
        $items = '';
        foreach ($headings as [$level,$id,$title]) {
            $depth = $level-$highest;
            if ($depth>2) continue;
            $href = rawurlencode($id);
            $label = ff_e($title);
            $items .= '<li><a href="#'.ff_e($href).'" data-badge="'.($depth===0 ? ++$chapter : ($depth===1 ? '•' : '·'))
                .'" aria-label="'.$label.'" title="'.$label.'"><span>'.$label.'</span></a></li>';
        }
        if ($items!=='') self::$toc = '<ol data-sidebar-toc>'.$items.'</ol>';
    }

    public static function toc(): string
    {
        return self::$toc;
    }

    public static function stacks($entry): array
    {
        $mode = ff_opt('ffSidebar','both');
        $page = match (true) {
            $entry->is('post')=>'post',
            $entry->is('index') && !$entry->is('single')=>'home',
            $entry->is('page')=>'page',
            default=>'index',
        };
        $articleSidebar = $page!=='post' || self::articleSidebarEnabled();
        $desktop = $mode!=='none' && $articleSidebar;
        $sides = $desktop ? ($mode==='both' ? ['left','right'] : [$mode]) : [];
        $mobile = ff_opt('ffMobileSidebar','inherit');
        if ($mobile==='on' || ($mobile!=='off' && $desktop)) $sides[] = 'mobile';
        if (!$sides) return [];
        $config = self::parse(ff_opt('ffSidebarItems')) ?? self::defaults();
        $compact = ff_opt('ffArchiveCompact','on')==='on' && (($entry->is('page') && $entry->template==='timeline.php')
            || ($page==='home' && Options::alloc()->frontPage==='file:front.php'));
        $result = [];
        foreach ($sides as $side) {
            foreach ($config[$side] ?? [] as $item) {
                if (!in_array($page,$item['pages'] ?? self::PAGES,true)) continue;
                $type = $item['type'];
                if ($compact && in_array($type,['categories','tags','calendar'],true)) continue;
                $eligible = match ($type) {
                    'toc'=>$articleSidebar && self::tocEnabled($entry),
                    'announcement'=>ff_opt('ffNotice')!=='',
                    'music'=>Music::enabled('Sidebar'),
                    'advertisement'=>Advertisement::visible($item['ad']),
                    'categories','tags'=>(bool)ff_taxonomy($type),
                    default=>true,
                };
                if ($eligible) $result[$side][$item['position'] ?? 'top'][] = $item;
            }
        }
        return $result;
    }

    public static function stats(): array
    {
        static $stats;
        if ($stats!==null) return $stats;
        $row = ArticleActivity::summary();
        $postCount = (int)($row['total'] ?? 0);
        $categories = ff_taxonomy('categories');
        $categoryCount = count($categories);
        if ($postCount && !in_array(ff_t('uncategorized'),array_column($categories,'title'),true)) {
            $uncategorized = ArticleActivity::withoutCategory(ArticleActivity::query(['table.contents.cid']))->limit(1);
            if (\Typecho\Db::get()->fetchRow($uncategorized)) $categoryCount++;
        }
        $stats = [
            'siteStatsPostCount'=>$postCount,
            'siteStatsCategoryCount'=>$categoryCount,
            'siteStatsTagCount'=>count(ff_taxonomy('tags')),
        ];
        if (ff_opt('ffStatsTotalWords','off')==='on') $stats['siteStatsTotalWords'] = number_format(ArticleActivity::characters());
        $now = Options::alloc()->time;
        $start = ff_opt('ffSiteStarted');
        $startedAt = ArticleActivity::validDay($start)
            ? ArticleActivity::civil($start)->getTimestamp()
            : (empty($row['total']) ? null : (int)$row['first']);
        $stats['siteStatsRunningDays'] = $startedAt===null ? '—' : max(0,(int)ceil(($now-$startedAt)/86400));
        $activity = max((int)($row['updated'] ?? 0),(int)($row['latest'] ?? 0));
        $days = intdiv(abs($now-$activity),86400);
        $stats['siteStatsLastUpdate'] = empty($row['total']) ? '—' : ($days===0 ? ff_t('today') : $days);
        return $stats;
    }
}

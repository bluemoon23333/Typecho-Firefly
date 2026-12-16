<?php
namespace FireflyTheme;

use DateTimeImmutable;
use Typecho\Date;
use Typecho\Db;
use Widget\Base\Contents;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class Timeline extends Contents
{
    public int $matches = 0;
    public int $pages = 0;
    public int $page = 1;
    public array $yearCounts = [];

    public static function terms($input): array
    {
        $ids = [];
        foreach (array_slice((array)$input,0,50) as $value) {
            if (is_scalar($value) && ($id = filter_var($value,FILTER_VALIDATE_INT)) > 0) $ids[$id] = $id;
        }
        return array_values($ids);
    }

    public static function filters(\Typecho\Widget\Request $request): array
    {
        $input = $request->getArray('ffCategory');
        return [
            'category'=>self::terms($input),
            'tag'=>self::terms($request->getArray('ffTag')),
            'uncategorized'=>in_array('none',$input,true),
        ];
    }

    public static function labels(string $type, array $ids): array
    {
        if (!$ids) return [];
        $names = array_column(ff_taxonomy($type),'title','mid');
        $prefix = $type==='tags' ? '#' : '';
        return array_map(static fn($id)=>$prefix.($names[$id] ?? $id),$ids);
    }

    public static function bannerTitle(\Typecho\Widget\Request $request, string $title): string
    {
        $filters = self::filters($request);
        if ($filters['category']) return implode(' / ',self::labels('categories',$filters['category']));
        if ($filters['uncategorized']) return ff_t('uncategorized');
        if ($filters['tag']) return implode(' / ',self::labels('tags',$filters['tag']));
        return $title;
    }

    public function execute()
    {
        $query = $this->select('table.contents.cid','table.contents.slug','table.contents.title','table.contents.created',
            'table.contents.authorId','table.contents.type','table.contents.parent','table.contents.modified')
            ->where('table.contents.type = ?', 'post')->where('table.contents.status = ?', 'publish')
            ->where('table.contents.created < ?', Options::alloc()->time)->where('table.contents.password IS NULL OR table.contents.password = ?', '');
        $quote = fn($table) => $this->db->getAdapter()->quoteColumn($this->db->getPrefix().$table);
        if ($this->parameter->uncategorized) {
            ArticleActivity::withoutCategory($query);
        }
        foreach (['category','tag'] as $type) {
            $ids = self::terms($this->parameter->{$type});
            if (!$ids) continue;
            $alias = 'ff_filter_'.$type;
            $match = '(SELECT DISTINCT r.cid FROM '.$quote('relationships').' r JOIN '.$quote('metas')
                ." m ON m.mid=r.mid WHERE m.type='$type' AND m.mid IN (".implode(',',$ids).')) '.$alias;
            $query->join($match,$alias.'.cid = table.contents.cid');
        }
        $size = (int)ff_opt('ffArchivePageSize','30');
        $size = max(1,min(100,$size ?: (int)Options::alloc()->pageSize));
        $this->matches = $this->size(clone $query);
        $this->pages = (int)ceil($this->matches/$size);
        $this->page = max(1,min($this->pages,(int)$this->parameter->number));
        $pageQuery = (clone $query)->order('table.contents.created',Db::SORT_DESC)->order('table.contents.cid',Db::SORT_DESC)
            ->page($this->page,$size);
        $entries = $this->db->fetchAll($pageQuery,[$this,'push']);
        foreach ($entries as $entry) {
            $year = $entry['date']->format('Y');
            $this->yearCounts[$year] = ($this->yearCounts[$year] ?? 0) + 1;
        }
        if (!$this->yearCounts || $this->pages <= 1) return;

        // Only the first and last years on this page can have rows on another page.
        $splitYears = [];
        if ($this->page > 1) $splitYears[] = array_key_first($this->yearCounts);
        if ($this->page < $this->pages) $splitYears[] = array_key_last($this->yearCounts);
        $offset = Date::$timezoneOffset - Date::$serverTimezoneOffset;
        foreach (array_unique($splitYears) as $year) {
            $start = new DateTimeImmutable($year.'-01-01');
            $end = $start->modify('+1 year');
            $this->yearCounts[$year] = $this->size((clone $query)
                ->where('table.contents.created >= ?', $start->getTimestamp() - $offset)
                ->where('table.contents.created < ?', $end->getTimestamp() - $offset));
        }
    }
}

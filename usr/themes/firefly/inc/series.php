<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

use Typecho\Db;
use FireflyTheme\LocaleOrder;
use Widget\Options;
use Widget\Base\Contents;

function ff_series_name(string $name): string
{
    // Match the whitespace removed by String.prototype.trim() in Firefly.
    return preg_replace('/^[\p{Zs}\x{0009}-\x{000D}\x{2028}\x{2029}\x{FEFF}]+'
        .'|[\p{Zs}\x{0009}-\x{000D}\x{2028}\x{2029}\x{FEFF}]+$/uD','',$name) ?? trim($name);
}

final class FireflySeriesPosts extends Contents
{
    public function execute()
    {
        $query = $this->select('table.contents.cid','table.contents.type','table.contents.title',
            'table.contents.slug','table.contents.created','table.contents.modified','table.contents.authorId',
            'table.contents.parent','s.str_value AS seriesName','n.str_value AS seriesOrder')
            ->join('table.fields AS s',"s.cid = table.contents.cid AND s.name = 'ff_series'")
            ->join('table.fields AS n',"n.cid = table.contents.cid AND n.name = 'ff_series_order'",Db::LEFT_JOIN)
            ->where('table.contents.type = ?', 'post')->where('table.contents.status = ?', 'publish')
            ->where('table.contents.created < ?', Options::alloc()->time)
            ->where('table.contents.password IS NULL OR table.contents.password = ?', '');
        $only = $this->parameter->seriesName;
        foreach ($this->db->fetchAll($query) as $row) {
            // Normalize before filtering, independent of the database's collation.
            $name = ff_series_name((string)$row['seriesName']);
            if ($name === '' || ($only !== null && $only !== $name)) continue;
            $row['seriesName'] = $name;
            $this->push($row);
        }
    }
}

function ff_series(?string $only = null): array
{
    if ($only !== null) {
        $only = ff_series_name($only);
        if ($only === '') return [];
    }
    $rows = FireflySeriesPosts::allocWithAlias($only === null ? 'index' : md5($only), ['seriesName'=>$only]);
    $keys = [];
    $compare = static function (string $a,string $b) use (&$keys): int {
        return strcmp($keys[$a] ??= LocaleOrder::key($a),$keys[$b] ??= LocaleOrder::key($b));
    };
    $groups = [];
    while ($rows->next()) {
        $groups[$rows->seriesName][] = ['cid'=>(int)$rows->cid,'title'=>$rows->title,'url'=>$rows->permalink,
            'order'=>is_numeric($rows->seriesOrder) ? (float)$rows->seriesOrder : null,'created'=>(int)$rows->created];
    }
    foreach ($groups as &$items) {
        usort($items, static fn($a, $b) =>
            (($a['order'] === null) <=> ($b['order'] === null)) ?: ($a['order'] <=> $b['order'])
            ?: ($b['created'] <=> $a['created']) ?: $compare($a['title'],$b['title']) ?: ($a['cid'] <=> $b['cid']));
    }
    unset($items);
    uksort($groups, static fn($a,$b) => (count($groups[$b]) <=> count($groups[$a])) ?: $compare((string)$a,(string)$b));
    return $groups;
}

<?php
namespace FireflyTheme;

use Typecho\Db;
use Typecho\Plugin;
use Widget\Base\Metas;
use Widget\Metas\Category\Rows;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class ListTaxonomy
{
    public static function load(array $ids, bool $categories, bool $tags): array
    {
        if (!$ids || (!$categories && !$tags)) return [];

        // A filter can inspect the native Related widget and vary by CID.
        $handles = Plugin::export()['handles'] ?? [];
        if (!empty($handles['Widget_Abstract_Metas:filter']) || !empty($handles['Widget_Base_Metas:filter'])) return [];

        $db = Db::get();
        // The un-ordered native tag lookup follows the (cid, mid) key on MySQL.
        if (!str_contains(strtolower($db->getAdapterName()),'mysql')) return [];

        $types = [];
        if ($categories) $types['category'] = 'categories';
        if ($tags) $types['tag'] = 'tags';
        $lists = array_fill_keys($ids,array_fill_keys($types,[]));

        $categoryLinks = $categories ? array_column(Rows::allocWithAlias('firefly-list')
            ->toArray(['mid','name','slug','description','order','parent','count','permalink']),null,'mid') : [];
        $categoryPositions = array_flip(array_keys($categoryLinks));
        $tagLinks = [];
        $tagWidget = $tags ? Metas::allocWithAlias('firefly-list-tags') : null;

        foreach (array_chunk($ids,200) as $batch) {
            $rows = $db->fetchAll($db->select('r.cid','m.mid','m.type','m.name','m.slug','m.description','m.count')
                ->from('table.relationships AS r')->join('table.metas AS m','m.mid = r.mid')
                ->where('r.cid IN ?', $batch)->where('m.type IN ?', array_keys($types))
                ->order('r.cid')->order('r.mid'));
            foreach ($rows as $row) {
                $cid = (int)$row['cid'];
                $mid = (int)$row['mid'];
                if ($row['type'] === 'category') {
                    if (!isset($categoryLinks[$mid])) {
                        // Let Typecho handle categories absent from its traversable tree.
                        unset($lists[$cid]['categories']);
                    } elseif (isset($lists[$cid]['categories'])) {
                        $lists[$cid]['categories'][$mid] = $categoryLinks[$mid];
                    }
                    continue;
                }
                if (!isset($tagLinks[$mid])) {
                    $tagWidget->push($row);
                    $tagLinks[$mid] = $tagWidget->toColumn(['mid','name','slug','description','count','permalink']);
                }
                $lists[$cid]['tags'][] = $tagLinks[$mid];
            }
        }
        if ($categories) {
            foreach ($lists as &$list) {
                if (!isset($list['categories'])) continue;
                uksort($list['categories'],static fn($a,$b) => $categoryPositions[$a] <=> $categoryPositions[$b]);
                $list['categories'] = array_values($list['categories']);
            }
            unset($list);
        }
        return $lists;
    }
}

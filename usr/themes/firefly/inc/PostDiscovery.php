<?php
namespace FireflyTheme;

use Typecho\Db;
use Widget\Contents\From;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class PostDiscovery
{
    private static function posts(array $columns)
    {
        return Db::get()->select(...$columns)->from('table.contents')
            ->where('table.contents.type = ?', 'post')->where('table.contents.status = ?', 'publish')
            ->where('table.contents.created < ?', Options::alloc()->time)
            ->where('table.contents.password IS NULL OR table.contents.password = ?', '');
    }

    public static function feedPreview()
    {
        $query = self::posts(['table.contents.cid','table.contents.type','table.contents.slug','table.contents.title',
            'table.contents.created','table.contents.modified','table.contents.authorId','table.contents.parent','table.contents.status',
            'summary.str_value AS excerptText'])
            ->join('table.fields AS summary', "summary.cid = table.contents.cid AND summary.name = 'ff_excerpt'", Db::LEFT_JOIN)
            ->where('table.contents.allowFeed = ?', 1);
        if (!empty(ff_capabilities()['pinned'])) {
            $query->join('table.fields AS pin', "pin.cid = table.contents.cid AND pin.name = 'ff_pinned' AND pin.str_value = '1'", Db::LEFT_JOIN)
                ->order('pin.cid IS NOT NULL', Db::SORT_DESC);
        }
        $query->order('table.contents.created', Db::SORT_DESC)->order('table.contents.cid', Db::SORT_DESC)->limit(6);
        return From::allocWithAlias('firefly-feed-preview', ['query'=>$query]);
    }

    private static function words(string $title): array
    {
        $title = mb_strtolower($title, 'UTF-8');
        if (class_exists(\IntlBreakIterator::class)) {
            static $iterator;
            $iterator ??= \IntlBreakIterator::createWordInstance('zh');
            $iterator->setText($title);
            $tokens = [];
            foreach ($iterator->getPartsIterator() as $part) {
                if ($iterator->getRuleStatus() >= \IntlBreakIterator::WORD_NUMBER) $tokens[] = $part;
            }
        } else {
            preg_match_all('/\p{Han}|(?:(?!\p{Han})[\p{L}\p{M}\p{N}])+/u', $title, $matches);
            $tokens = $matches[0];
        }
        return array_fill_keys($tokens, true);
    }

    private static function similarity(array $a, array $b): float
    {
        $common = count(array_intersect_key($a, $b));
        return $common ? $common / (count($a) + count($b) - $common) : 0;
    }

    private static function related(array $candidates, array $current, int $now): array
    {
        $tags = $categories = [];
        $tax = self::posts(['table.contents.cid','m.mid','m.type'])
            ->join('table.relationships AS r', 'r.cid = table.contents.cid')
            ->join('table.metas AS m', 'm.mid = r.mid')->where('m.type IN ?', ['tag','category']);
        foreach (Db::get()->fetchAll($tax) as $row) {
            if ($row['type'] === 'tag') $tags[$row['cid']][$row['mid']] = true;
            else $categories[$row['cid']][$row['mid']] = true;
        }
        $cid = $current['cid'];
        $title = self::words($current['title']);
        // Equal scores keep a stable content order, independently of navigation pins.
        uasort($candidates, static fn($a,$b) => strcmp($a['slug'], $b['slug']) ?: ($a['cid'] <=> $b['cid']));
        $scores = $fill = $titleScores = [];
        foreach ($candidates as $id => $post) {
            $match = self::similarity($tags[$cid] ?? [], $tags[$id] ?? []);
            $base = 30 * exp(-log(2) * ($now - $post['created']) / (180 * 86400));
            if (array_intersect_key($categories[$cid] ?? [], $categories[$id] ?? [])) $base += 10;
            $titleScores[$id] = self::similarity($title, self::words($post['title']));
            if ($match > 0) $scores[$id] = $base + 100 * ($match + $titleScores[$id]);
            else $fill[$id] = $base;
        }
        arsort($scores, SORT_NUMERIC);
        // Upstream's stable second sort retains title similarity when both fallback scores tie.
        uksort($fill, static fn($a,$b) => ($fill[$b] <=> $fill[$a]) ?: ($titleScores[$b] <=> $titleScores[$a]));
        return array_slice(array_keys($scores + $fill), 0, 5);
    }

    public static function forPost(int $cid, bool $navigation, bool $related, bool $random): array
    {
        $result = ['navigation'=>[], 'related'=>[], 'random'=>[]];
        if (!$navigation && !$related && !$random) return $result;
        $columns = ['table.contents.cid'];
        if ($related || $random) array_push($columns, 'table.contents.title', 'table.contents.slug', 'table.contents.created');
        $query = self::posts($columns);
        if ($navigation && !empty(ff_capabilities()['pinned'])) {
            $query->join('table.fields AS pin', "pin.cid = table.contents.cid AND pin.name = 'ff_pinned' AND pin.str_value = '1'", Db::LEFT_JOIN)
                ->order('pin.cid IS NOT NULL', Db::SORT_DESC);
        }
        $query->order('table.contents.created', Db::SORT_DESC)->order('table.contents.cid', Db::SORT_DESC);
        $posts = array_column(Db::get()->fetchAll($query), null, 'cid');
        if (!isset($posts[$cid])) return $result;
        $ids = array_keys($posts);
        $position = array_search($cid, $ids, true);
        $neighbors = $navigation ? [$ids[$position - 1] ?? null, $ids[$position + 1] ?? null] : [];
        $current = $posts[$cid];
        unset($posts[$cid]);
        // Firefly also excludes related picks when only the random panel is visible.
        $ranked = $related || $random ? self::related($posts, $current, Options::alloc()->time) : [];
        $picked = [];
        if ($random) {
            $remaining = array_values(array_diff(array_keys($posts), $ranked));
            shuffle($remaining);
            $picked = array_slice($remaining, 0, 5);
        }
        $wanted = array_values(array_unique(array_filter(array_merge($neighbors, $related ? $ranked : [], $picked))));
        $cards = [];
        if ($wanted) {
            $query = self::posts(['table.contents.cid','table.contents.slug','table.contents.title','table.contents.created',
                'table.contents.type','table.contents.modified','table.contents.authorId','table.contents.parent',
                'table.contents.status','summary.str_value AS excerptText'])
                ->join('table.fields AS summary', "summary.cid = table.contents.cid AND summary.name = 'ff_excerpt'", Db::LEFT_JOIN)
                ->where('table.contents.cid IN ?', $wanted);
            $rows = From::allocWithAlias('firefly-discovery-'.$cid, ['query'=>$query]);
            while ($rows->next()) {
                if ($rows->hidden) continue;
                $excerpt = trim((string)$rows->excerptText);
                $cards[$rows->cid] = ['url'=>$rows->permalink, 'title'=>$rows->title,
                    'category'=>$rows->categories[0]['name'] ?? '',
                    'description'=>$excerpt !== '' ? $excerpt : $rows->date->format('Y-m-d')];
            }
        }
        foreach ($neighbors as $id) $result['navigation'][] = $cards[$id] ?? null;
        foreach ($ranked as $id) if ($related && isset($cards[$id])) $result['related'][] = $cards[$id];
        foreach ($picked as $id) if (isset($cards[$id])) $result['random'][] = $cards[$id];
        return $result;
    }
}

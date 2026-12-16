<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;
$query = (string) $this->getArchiveSlug();
$page = max(1, (int) $this->request->filter('int')->get('ffPage', 1));
$data = (ff_capabilities()['find'])($query, $page);
$url = $this->getArchiveUrl();
$link = static fn(int $number): string => ff_e($url.'?'.http_build_query(['ffQuery'=>$query,'ffPage'=>$number],'','&',PHP_QUERY_RFC3986));
$marked = static function(string $text,array $ranges): string {
    $html = '';
    $offset = 0;
    foreach ($ranges as [$start,$end]) {
        $html .= ff_e(mb_substr($text,$offset,$start-$offset)).'<mark>'.ff_e(mb_substr($text,$start,$end-$start)).'</mark>';
        $offset = $end;
    }
    return $html.ff_e(mb_substr($text,$offset));
};
?>
<div class="ff-search-results" data-search-results>
<?php foreach ($data['items'] as $item): ?>
<article class="card-base post-card-content ff-search-result"><a href="<?= ff_e($item['permalink']) ?>">
<h2><?= ff_e($item['title']) ?></h2>
<p><?= $marked($item['summary'],$item['summaryHighlights'] ?? []) ?></p></a></article><?php endforeach; ?>
<?php if (!$data['items']): ?><p class="card-base ff-search-message"><?= ff_e(ff_t($query !== '' ? 'searchNoResults' : 'searchTypeSomething')) ?></p><?php endif; ?>
<?php if ($page > 1 || $data['next']): ?>
<nav class="page-navigator">
<?php if ($page > 1): ?><a href="<?= $link($page-1) ?>"><?= ff_e(ff_t('paginationPrev')) ?></a><?php endif; ?>
<?php if ($data['next']): ?><a href="<?= $link($page+1) ?>"><?= ff_e(ff_t('paginationNext')) ?></a><?php endif; ?>
</nav>
<?php endif; ?>
</div>

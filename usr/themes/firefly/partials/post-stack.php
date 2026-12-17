<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

use FireflyTheme\ArticleActivity;
use FireflyTheme\Cover;
use FireflyTheme\ListTaxonomy;
use Typecho\Db;
use Widget\Base\Contents;

require_once __DIR__.'/../inc/ListTaxonomy.php';

// The homepage list can be pinned or paginated. Keep its cursor and order intact.
$query = ArticleActivity::query(['table.contents.cid','table.contents.title','table.contents.slug',
    'table.contents.created','table.contents.modified','table.contents.authorId','table.contents.parent',
    'table.contents.type','table.contents.status','table.contents.password','table.contents.template',
    'cover.str_value AS stack_cover'])
    ->join('table.fields AS cover',"cover.cid = table.contents.cid AND cover.name = 'ff_cover'",Db::LEFT_JOIN)
    ->order('table.contents.created',Db::SORT_DESC)->order('table.contents.cid',Db::SORT_DESC)->limit(5);
$rows = Db::get()->fetchAll($query);
if (!$rows) return;

$categories = ListTaxonomy::load(array_column($rows,'cid'),true,false);
$post = Contents::allocWithAlias('firefly-post-stack');
$fallback = ff_url(ff_opt('ffCoverFallback'));
?>
<nav class="post-stack" aria-label="<?= ff_e(ff_t('recentPosts')) ?>">
<?php foreach ($rows as $index=>$row):
    $filtered = $post->push($row);
    if (!isset($filtered['#fields'])) $post->fields = new \Typecho\Config(['ff_cover'=>$row['stack_cover']]);
    if (!isset($filtered['#categories']) && isset($categories[$post->cid]['categories'])) {
        $post->categories = $categories[$post->cid]['categories'];
    }
    $sources = Cover::sources($post);
    if (!$sources && $fallback!=='') $sources = [$fallback];
    $slot = $index - (count($rows)-1)/2;
?>
<a class="stack-card" href="<?= ff_e($post->permalink) ?>" style="--index:<?= $index ?>;--slot:<?= $slot ?>">
<span class="stack-art"><?= Cover::image($sources,'','lazy',$post) ?></span>
<span class="stack-info">
<span class="stack-meta"><span><?= ff_e($post->categories[0]['name'] ?? ff_t('uncategorized')) ?></span>
<time datetime="<?= ff_e($post->date->format('c')) ?>"><?= ff_e($post->date->format('Y.m.d')) ?></time></span>
<strong><?= ff_e($post->title) ?></strong>
</span>
<?php if (!$index): ?><span class="stack-latest"><?= ff_e(ff_t('latestPost')) ?></span><?php endif; ?>
</a>
<?php endforeach; ?>
</nav>

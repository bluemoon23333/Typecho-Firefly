<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

$data = \FireflyTheme\ShareMetadata::data($this);
if (!$data) return;
$preview = $data;
$preview['title'] = $title ? $title.' - '.$data['site_name']
    : $data['site_name'].($home && $subtitle!=='' ? ' - '.$subtitle : '');
$preview['description'] = $data['description'] ?: ($data['type']==='article' ? $data['title'] : $preview['title']);
if ($data['image']!=='') $preview['image:alt'] = $data['type']==='article' ? $data['title'] : $preview['title'];
if (!preg_match('~<meta\b[^>]*\sname\s*=\s*(?:"author"|\x27author\x27|author(?=[\s/>]))~i',$nativeHead)): ?>
<meta name="author" content="<?= ff_e(ff_opt('ffProfile',$data['site_name'])) ?>">
<?php endif;
foreach ($preview as $name=>$value):
    if ($value==='') continue;
    $tag = in_array($name,['published_time','modified_time'],true) ? 'article:'.$name : 'og:'.$name; ?>
<meta property="<?= ff_e($tag) ?>" content="<?= ff_e($value) ?>">
<?php endforeach; ?>
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:url" content="<?= ff_e($data['url']) ?>">
<?php foreach (['title','description','image','image:alt'] as $name): if (($preview[$name] ?? '')==='') continue; ?>
<meta name="twitter:<?= $name ?>" content="<?= ff_e($preview[$name]) ?>">
<?php endforeach; ?>
<?php
$siteUrl = $this->options->siteUrl;
$context = ['@context'=>'https://schema.org'];
$schemas = [];
if ($data['type']==='article') {
    $graph = \FireflyTheme\ShareMetadata::articleGraph($this,$data,$existingSchemas,$existingSchemaTypes);
    if ($graph) $schemas[] = $context + ['@graph'=>$graph];
} else {
    if (rtrim($data['url'],'/')===rtrim($siteUrl,'/') && !in_array('WebSite',$existingSchemaTypes,true)) {
        $person = \FireflyTheme\ShareMetadata::person($siteUrl,$data['site_name'],(string)$this->options->description);
        $author = in_array('Person',$existingSchemaTypes,true)
            ? ['@type'=>'Person','name'=>$person['name']] : ['@id'=>$person['@id']];
        $website = ['@type'=>'WebSite','@id'=>$siteUrl.'#website','url'=>$siteUrl,'name'=>$data['site_name'],
            'description'=>(string)$this->options->description,'inLanguage'=>str_replace('_','-',ff_locale()),
            'publisher'=>$author];
        $website['potentialAction'] = ['@type'=>'SearchAction','target'=>['@type'=>'EntryPoint',
            'urlTemplate'=>$siteUrl.'?s={search_term_string}'],'query-input'=>'required name=search_term_string'];
        $publisher = \FireflyTheme\ShareMetadata::publisher($siteUrl,$data['site_name']);
        $graph = array_values(array_filter([$website,$person,$publisher],static fn($node)=>!in_array($node['@type'],$existingSchemaTypes,true)));
        $schemas[] = $context + ['@graph'=>$graph];
    }
    if ($this->is('page') && ($about = \FireflyTheme\Navigation::page('about')) && (int)$about['cid']===(int)$this->cid) {
        $schemas[] = $context + ['@type'=>'ProfilePage','url'=>$data['url'],
            'mainEntity'=>\FireflyTheme\ShareMetadata::person($siteUrl,$data['site_name'],(string)$this->options->description)];
    }
}
foreach ($schemas as $node):
    if (isset($node['@type']) && in_array($node['@type'],$existingSchemaTypes,true)) continue; ?>
<script type="application/ld+json"><?= json_encode($node,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
<?php endforeach; ?>

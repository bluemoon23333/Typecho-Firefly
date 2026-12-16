<?php
namespace FireflyTheme;

use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class ShareMetadata
{
    public static function description($archive): string
    {
        $fallback = trim((string)Options::alloc()->description);
        if (!Cover::published($archive)) return $fallback;
        return ff_field($archive,'ff_seo_description') ?: (ff_excerpt($archive) ?: $fallback);
    }

    public static function absolute(string $url, string $base): string
    {
        if ($url==='' || $url[0]!=='/') return $url;
        $parts = parse_url($base);
        if (!isset($parts['scheme'],$parts['host'])) return '';
        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '').$url;
    }

    public static function canonical($archive): string
    {
        $siteUrl = (string)Options::alloc()->siteUrl;
        // A file-based homepage runs before Typecho initializes Archive::currentPage.
        $page = (int)$archive->request->filter('int')->get('page',1);
        if ($archive->is('index') && $page <= 1) return $siteUrl;
        if (!$archive->is('single') && $page > 1) {
            $path = parse_url((string)$archive->request->getRequestUri(),PHP_URL_PATH);
            if (is_string($path) && ($path = ff_url($path)) !== '') return self::absolute($path,$siteUrl);
        }
        return self::absolute(ff_url($archive->getArchiveUrl()) ?: $siteUrl,$siteUrl);
    }

    public static function existingSchemas(string $header): array
    {
        preg_match_all('~<script\b[^>]*\stype\s*=\s*([\x22\x27])application/ld\+json\1[^>]*>(.*?)</script\s*>~is',$header,$matches);
        $existing = [];
        foreach ($matches[2] as $script) {
            $data = json_decode($script,true);
            if (!is_array($data)) continue;
            $nodes = array_is_list($data) ? $data : [$data];
            if (isset($data['@graph']) && is_array($data['@graph'])) $nodes = array_merge($nodes,$data['@graph']);
            array_push($existing,...array_values(array_filter($nodes,'is_array')));
        }
        return $existing;
    }

    public static function existingTypes(array $nodes): array
    {
        $types = [];
        foreach ($nodes as $node) {
            foreach ((array)($node['@type'] ?? []) as $type) {
                if (is_string($type)) $types[] = preg_replace('~^https?://schema\.org/~i','',$type);
            }
        }
        return $types;
    }

    public static function person(string $siteUrl,string $name,string $description): array
    {
        $person = ['@type'=>'Person','@id'=>$siteUrl.'#author','name'=>ff_opt('ffProfile',$name),
            'url'=>self::absolute(Navigation::aboutUrl() ?: $siteUrl,$siteUrl),
            'description'=>ff_opt('ffProfileBio',$description),
            'image'=>self::absolute(ff_url(ff_opt('ffAvatar')) ?: ff_asset('meadow.webp'),$siteUrl)];
        $links = Wallpaper::iconLinks(ff_opt('ffProfileLinks')) ?? [];
        $sameAs = array_values(array_unique(array_filter(array_column($links,'url'),static fn($url)=>preg_match('~^https?://~i',$url))));
        if ($sameAs) $person['sameAs'] = $sameAs;
        return $person;
    }

    public static function publisher(string $siteUrl,string $name): array
    {
        $logo = self::absolute(ff_url(ff_opt('ffLogo')) ?: ff_asset('firefly-light.png'),$siteUrl);
        return ['@type'=>'Organization','@id'=>$siteUrl.'#organization','name'=>$name,'url'=>$siteUrl,
            'logo'=>['@type'=>'ImageObject','url'=>$logo,'contentUrl'=>$logo]];
    }

    public static function articleGraph($archive,array $data,array $existing,array $types): array
    {
        $siteUrl = (string)Options::alloc()->siteUrl;
        $category = $archive->categories[0] ?? null;
        $graph = [];
        if (!array_intersect(['Article','BlogPosting','NewsArticle'],$types)) {
            $description = $data['description'] ?: $data['title'];
            $lang = str_replace('_','-',ff_field($archive,'ff_lang'));
            $article = ['@type'=>'BlogPosting','headline'=>$data['title'],'description'=>$description,
                'url'=>$data['url'],'mainEntityOfPage'=>['@type'=>'WebPage','@id'=>$data['url']],
                'datePublished'=>$data['published_time'],'dateModified'=>$data['modified_time'],
                'inLanguage'=>preg_match('/^[a-z]{2,8}(?:-[a-z0-9]{1,8})*$/iD',$lang) ? $lang : str_replace('_','-',ff_locale())];
            if ($category) $article['articleSection'] = $category['name'];
            if ($tags = $archive->tags) $article['keywords'] = implode(', ',array_column($tags,'name'));
            if (($cover = Cover::sources($archive,true)[0] ?? '') !== '') {
                $image = self::absolute($cover,$siteUrl);
                $article['image'] = ['@type'=>'ImageObject','url'=>$image,'contentUrl'=>$image];
            }
            [$words] = ff_reading_stats($archive);
            if ($words > 0) $article['wordCount'] = $words;
            if ($author = self::articleAuthor($archive,$siteUrl,$data['site_name'])) {
                $article['author'] = self::reference($author,$existing,$graph);
            }
            $article['publisher'] = self::reference(self::publisher($siteUrl,$data['site_name']),$existing,$graph);
            array_unshift($graph,$article);
        }
        if (!in_array('BreadcrumbList',$types,true)) {
            $trail = [['name'=>ff_t('home'),'item'=>$siteUrl]];
            if ($category) $trail[] = ['name'=>$category['name'],'item'=>$category['permalink']];
            $trail[] = ['name'=>$data['title'],'item'=>$data['url']];
            $items = [];
            foreach ($trail as $index=>$node) $items[] = ['@type'=>'ListItem','position'=>$index+1] + $node;
            $graph[] = ['@type'=>'BreadcrumbList','itemListElement'=>$items];
        }
        return $graph;
    }

    private static function articleAuthor($archive,string $siteUrl,string $siteName): ?array
    {
        $author = $archive->author;
        if (!(int)$author->uid) return null;
        $about = Navigation::page('about');
        if ($about && (int)$about['authorId']===(int)$author->uid) {
            return self::person($siteUrl,$siteName,(string)Options::alloc()->description);
        }
        return ['@type'=>'Person','@id'=>$siteUrl.'#author-'.(int)$author->uid,
            'name'=>(string)$author->screenName,'url'=>self::absolute((string)$author->permalink,$siteUrl)];
    }

    private static function reference(array $entity,array $existing,array &$graph): array
    {
        foreach ($existing as $node) {
            if (($node['@id'] ?? null)===$entity['@id']) return ['@id'=>$entity['@id']];
        }
        $graph[] = $entity;
        return ['@id'=>$entity['@id']];
    }

    private static function ogLocale($archive): string
    {
        $language = $archive->is('post') ? ff_field($archive,'ff_lang') : '';
        return match (strtolower(str_replace('-','_',$language ?: ff_locale()))) {
            'zh_cn'=>'zh_CN', 'zh_tw'=>'zh_TW',
            'ja','ja_jp'=>'ja_JP', 'ko','ko_kr'=>'ko_KR',
            'ru','ru_ru'=>'ru_RU', 'es','es_es'=>'es_ES',
            default=>'en_US',
        };
    }

    public static function data($archive): ?array
    {
        if (!self::indexable($archive)) return null;
        $single = $archive->is('single');
        $site = Options::alloc();
        $title = $single ? (string)$archive->title : ((string)$archive->getArchiveTitle() ?: (string)$site->title);
        $directoryDescription = Pages::directoryDescription($archive);
        $image = ($single ? (Cover::sources($archive,true)[0] ?? '') : '')
            ?: (ff_url(ff_opt('ffShareDefaultImage')) ?: ff_asset('share-default.jpg'));
        $data = [
            'type'=>$single && $archive->type==='post' ? 'article' : 'website',
            'url'=>self::canonical($archive),
            'title'=>$title,
            'description'=>$directoryDescription !== null
                ? (ff_field($archive,'ff_seo_description') ?: $directoryDescription)
                : ($archive->getArchiveDescription() ?: (string)$site->description),
            'site_name'=>(string)$site->title,
            'locale'=>self::ogLocale($archive),
            'image'=>self::absolute($image,(string)$site->siteUrl),
        ];
        if ($data['type']==='article') {
            $provider = ff_capabilities()['og'] ?? null;
            if (is_callable($provider) && ($generated = $provider($archive))) {
                $data['image'] = $generated;
                $data['image:width'] = '1200';
                $data['image:height'] = '630';
            }
            $data['published_time'] = $archive->date->format('c');
            $data['modified_time'] = (new \Typecho\Date(max((int)$archive->modified,(int)$archive->created)))->format('c');
        }
        return $data;
    }

    public static function indexable($archive): bool
    {
        return !$archive->is('archive','404') && !$archive->is('search') && !$archive->is('preview')
            && (!$archive->is('single') || Cover::published($archive));
    }
}

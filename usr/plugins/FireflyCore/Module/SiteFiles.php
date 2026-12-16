<?php
namespace TypechoPlugin\FireflyCore\Module;

use Typecho\Common;
use Typecho\Db;
use Typecho\Db\Query;
use Typecho\Router;
use Typecho\Widget;
use Widget\Contents\From;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class SiteFiles extends Widget
{
    private const SITEMAP = 'firefly_core_sitemap';
    private const SECTION = 'firefly_core_sitemap_section';
    private const ROBOTS = 'firefly_core_robots';
    private const LLMS = 'firefly_core_llms';
    private const CHUNK = 1000;
    public const ROUTES = [
        self::SITEMAP => ['/sitemap.xml','ffSitemap'],
        self::SECTION => ['/sitemap-[kind:alpha]-[part:digital].xml','ffSitemap'],
        self::ROBOTS => ['/robots.txt','ffRobots'],
        self::LLMS => ['/llms.txt','ffLlms'],
    ];

    public static function owns(string $name, string $path): bool
    {
        $route = Options::alloc()->routingTable[$name] ?? [];
        return ($route['widget'] ?? '')===self::class && ($route['url'] ?? '')===$path && ($route['action'] ?? '')==='respond';
    }

    public static function existing(string $name, string $path): bool
    {
        $routes = Options::alloc()->routingTable;
        return isset($routes[$name]) || self::physical($path) || self::routeAt($path)!==null;
    }

    private static function routeAt(string $path): ?string
    {
        foreach (Options::alloc()->routingTable as $name=>$route) {
            if (is_string($name) && rtrim($route['url'] ?? '','/')===rtrim($path,'/')) return $name;
        }
        return null;
    }

    private static function physical(string $path): bool
    {
        return !str_contains($path,'[') && is_file(__TYPECHO_ROOT_DIR__.$path);
    }

    public static function sitemapUrl(): string
    {
        $options = Options::alloc();
        [$path] = self::ROUTES[self::SITEMAP];
        if (self::physical($path)) return Common::url($path,$options->siteUrl);
        $route = self::routeAt($path);
        if (!$route || ($options->ffSitemap==='off' && self::owns($route,$path))) return '';
        $url = Router::url($route,[],$options->index);
        return $url==='#' ? '' : $url;
    }

    public function respond(): void
    {
        $name = Router::$current;
        [$path,$option] = self::ROUTES[$name];
        $options = Options::alloc();
        $xml = $name===self::SITEMAP || $name===self::SECTION;
        $this->response->setHeader('Cache-Control','no-store')->setHeader('X-Content-Type-Options','nosniff')
            ->setCharset('UTF-8')->setContentType($xml ? 'application/xml' : 'text/plain');
        if ($options->theme!=='firefly' || $options->$option==='off'
            || ($name===self::SECTION && (!self::owns(self::SITEMAP,self::ROUTES[self::SITEMAP][0]) || self::physical(self::ROUTES[self::SITEMAP][0])))) {
            $this->response->setStatus(404);
            return;
        }
        $method = $this->request->getServer('REQUEST_METHOD');
        if ($method!=='GET' && $method!=='HEAD') {
            $this->response->setStatus(405)->setHeader('Allow','GET, HEAD');
            return;
        }
        if (self::physical($path)) {
            $target = Common::url($path,$options->siteUrl);
            if (parse_url($target,PHP_URL_PATH)!==parse_url($this->request->getRequestUrl(),PHP_URL_PATH)) {
                $this->response->setStatus(302)->setHeader('Location',$target);
            } elseif ($method==='GET') {
                readfile(__TYPECHO_ROOT_DIR__.$path);
            }
            return;
        }
        $body = match ($name) {
            self::SITEMAP => $this->request->get('kind')!==null || $this->request->get('part')!==null
                ? self::section($this->request->get('kind'),$this->request->get('part')) : self::sitemap(),
            self::SECTION => self::section($this->request->get('kind'),$this->request->get('part')),
            self::ROBOTS => self::robots(),
            self::LLMS => self::llms(),
        };
        if ($body===null) $this->response->setStatus(404);
        if ($method==='GET') echo $body;
    }

    private static function rows(string $kind, array $columns): Query
    {
        $select = Db::get()->select(...$columns)->from('table.contents')->where('type = ?',$kind)
            ->where('status = ?','publish')->where('created < ?',Options::alloc()->time)
            ->where('password IS NULL OR password = ?','');
        if ($kind==='page' && ($disabled = PageSettings::disabled())) $select->where('template IS NULL OR template NOT IN ?',$disabled);
        return $select;
    }

    private static function count(string $kind): int
    {
        return (int)Db::get()->fetchObject(self::rows($kind,[['COUNT(*)'=>'total']]))->total;
    }

    private static function entries(string $kind, int $limit, int $part = 1, bool $recent = false): \Generator
    {
        if ($limit<1) return;
        $query = self::rows($kind,['cid','title','slug','authorId','type','created','modified','password','status','parent','template','order']);
        if ($recent) $query->order('created',Db::SORT_DESC)->order('cid',Db::SORT_DESC);
        else $query->order('cid',Db::SORT_ASC);
        $entry = From::allocWithAlias("ff-site-files-$kind-$limit-$part-".(int)$recent,['query'=>$query->page($part,$limit)]);
        $options = Options::alloc();
        $front = (string)$options->frontPage;
        $disabled = $kind==='page' ? PageSettings::disabled() : [];
        while ($entry->next()) {
            if ($entry->type!==$kind || $entry->status!=='publish' || (string)$entry->password!=='' || (int)$entry->created >= $options->time
                || in_array($entry->template,$disabled,true)) continue;
            $url = 'page:'.$entry->cid===$front ? $options->siteUrl : $entry->permalink;
            if (!preg_match('~^https?://[^\s<>]+$~D',$url)
                || ($url!==$options->siteUrl && $url===rtrim($options->index,'/').'/')) continue;
            yield ['url'=>$url,'title'=>$entry->title,'time'=>max((int)$entry->created,(int)$entry->modified),
                'description'=>$recent ? (string)($entry->fields->ff_excerpt ?? '') : ''];
        }
    }

    private static function home(): array
    {
        $options = Options::alloc();
        return str_starts_with((string)$options->frontPage,'page:') ? [] : [
            ['url'=>$options->siteUrl,'title'=>$options->title,'time'=>null],
        ];
    }

    private static function sitemap(): string
    {
        $pages = self::count('page');
        $posts = self::count('post');
        if ($pages+$posts+1<=self::CHUNK) {
            return self::xml(array_merge(self::home(),
                iterator_to_array(self::entries('page',$pages),false),
                iterator_to_array(self::entries('post',$posts),false)));
        }
        $options = Options::alloc();
        $hasSection = self::owns(self::SECTION,self::ROUTES[self::SECTION][0]);
        $base = Router::url(self::SITEMAP,[],$options->index);
        $items = [];
        foreach (['page'=>$pages,'post'=>$posts] as $kind=>$count) {
            $parts = max($kind==='page' ? 1 : 0,(int)ceil($count/self::CHUNK));
            for ($part=1; $part<=$parts; $part++) {
                $params = ['kind'=>$kind,'part'=>$part];
                $items[] = ['url'=>$hasSection ? Router::url(self::SECTION,$params,$options->index) : $base.'?'.http_build_query($params,'','&')];
            }
        }
        return self::xml($items,true);
    }

    private static function section($kind, $part): ?string
    {
        $part = filter_var($part,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if (!$part || !in_array($kind,['page','post'],true)) return null;
        $count = self::count($kind);
        if ($part>max($kind==='page' ? 1 : 0,(int)ceil($count/self::CHUNK))) return null;
        return self::xml(array_merge($kind==='page' && $part===1 ? self::home() : [],
            iterator_to_array(self::entries($kind,self::CHUNK,$part),false)));
    }

    private static function xml(array $entries, bool $index = false): string
    {
        $tag = $index ? 'sitemap' : 'url';
        $root = $index ? 'sitemapindex' : 'urlset';
        $lines = ['<?xml version="1.0" encoding="UTF-8"?>','<'.$root.' xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'];
        $seen = [];
        foreach ($entries as $entry) {
            $url = $entry['url'];
            if ($url==='#' || isset($seen[$url])) continue;
            $seen[$url] = true;
            $date = !empty($entry['time']) ? '<lastmod>'.gmdate('c',$entry['time']).'</lastmod>' : '';
            $lines[] = '<'.$tag.'><loc>'.htmlspecialchars($url,ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8').'</loc>'.$date.'</'.$tag.'>';
        }
        $lines[] = '</'.$root.'>';
        return implode("\n",$lines)."\n";
    }

    private static function robots(): string
    {
        $options = Options::alloc();
        $lines = ['User-agent: *'];
        foreach ([$options->adminUrl,Common::url('/action/',$options->index)] as $url) {
            $path = parse_url($url,PHP_URL_PATH);
            if ($path && $path!=='/') $lines[] = 'Disallow: '.rtrim($path,'/').'/';
        }
        if ($url = self::sitemapUrl()) $lines[] = 'Sitemap: '.$url;
        return implode("\n",$lines)."\n";
    }

    private static function markdown(string $text): string
    {
        $plain = trim(preg_replace('/\s+/u',' ',strip_tags($text)) ?? '');
        return addcslashes($plain,'\\`*_{}[]<>');
    }

    private static function llms(): string
    {
        $options = Options::alloc();
        $lines = ['# '.self::markdown((string)$options->title)];
        if ($description = self::markdown((string)$options->description)) $lines[] = '> '.$description;
        $lines[] = '';
        $pages = array_merge(self::home(),iterator_to_array(self::entries('page',self::CHUNK),false));
        $posts = self::entries('post',20,1,true);
        foreach (['Key Pages'=>$pages,'Recent Posts'=>$posts] as $heading=>$list) {
            if ($heading==='Recent Posts') $lines[] = '';
            $lines[] = '## '.$heading;
            $seen = [];
            foreach ($list as $entry) {
                $url = $entry['url'];
                if (isset($seen[$url])) continue;
                $seen[$url] = true;
                $title = self::markdown($entry['title']) ?: $url;
                $description = self::markdown($entry['description'] ?? '');
                $lines[] = '- ['.$title.'](<'.$url.'>)'.($description!=='' ? ': '.$description : '');
            }
        }
        return "\xEF\xBB\xBF".implode("\n",$lines)."\n";
    }
}

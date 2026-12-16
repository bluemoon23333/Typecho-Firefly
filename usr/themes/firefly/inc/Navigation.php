<?php
namespace FireflyTheme;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class Navigation
{
    public const ROLES = [
        'archive'=>['timeline.php','navArticles','material-symbols:archive'],
        'categories'=>['categories.php','navArticles','material-symbols:folder-open-rounded'],
        'tags'=>['tags.php','navArticles','material-symbols:tag-rounded'],
        'series'=>['series.php','navArticles','material-symbols:layers'],
        'rss'=>['rss.php','navArticles','material-symbols:rss-feed'],
        'friends'=>['friends.php','navSocial','material-symbols:link-2-rounded'],
        'guestbook'=>['guestbook.php','navSocial','material-symbols:chat'],
        'sponsor'=>['sponsor.php','navAbout','material-symbols:favorite'],
        'about'=>['about.php','navAbout','material-symbols:person'],
    ];

    private const SOURCE_LINKS = [
        ['name'=>'GitHub','url'=>'https://github.com/CuteLeaf/Firefly','icon'=>'fa7-brands:github','external'=>true],
        ['name'=>'Gitee','url'=>'https://gitee.com/CuteLeaf/Firefly','icon'=>'fa7-brands:gitee','external'=>true],
        ['name'=>'Firefly文档','url'=>'https://docs-firefly.cuteleaf.cn','icon'=>'material-symbols:docs','external'=>true],
    ];

    public static function publicPages(): array
    {
        static $pages;
        if ($pages !== null) return $pages;
        $pages = [];
        $disabled = Pages::disabled();
        foreach (\Widget\Contents\Page\Rows::alloc()->toArray(['cid','title','slug','template','password','permalink','authorId']) as $page) {
            if ((string)$page['password'] !== '' || in_array($page['template'],$disabled,true)) continue;
            $pages[(int)$page['cid']] = $page;
        }
        return $pages;
    }

    public static function bindingOption(string $role): string
    {
        return 'ffPage'.ucfirst($role).'Cid';
    }

    public static function canBind(string $role, array $page): bool
    {
        return $page['template'] === self::ROLES[$role][0]
            || ($role === 'about' && empty($page['template']));
    }

    public static function page(string $role): ?array
    {
        if (in_array(self::ROLES[$role][0],Pages::disabled(),true)) return null;
        $pages = self::publicPages();
        $binding = (int)ff_opt(self::bindingOption($role),'0');
        if ($binding > 0) {
            $page = $pages[$binding] ?? null;
            return $page && self::canBind($role,$page) ? $page : null;
        }
        foreach ($pages as $page) {
            if ($page['template'] === self::ROLES[$role][0]) return $page;
        }
        return null;
    }

    public static function isCurrent($archive, array $page): bool
    {
        return $archive->is('page',$page['slug']);
    }

    public static function uncategorizedUrl(): string
    {
        $archive = self::page('archive');
        if (!$archive) return '';
        $url = $archive['permalink'];
        return $url.(str_contains($url,'?') ? '&' : '?').'ffCategory%5B%5D=none';
    }

    private static function defaultRole(string $title, string $slug, ?string $template): ?string
    {
        if (!preg_match('~^firefly-([a-z]+)(?:-\d+)?$~D',$slug,$match)) return null;
        $role = $match[1];
        if (!isset(self::ROLES[$role]) || self::ROLES[$role][0]!==$template) return null;
        // The initializer stores the title in the site's language at the time of creation.
        foreach (array_keys(ff_languages()) as $locale) {
            if ($title===ff_t($role,$locale)) return $role;
        }
        return null;
    }

    public static function pageHeading($archive): string
    {
        $title = (string)$archive->title;
        if (!$archive->is('page') || $archive->hidden) return $title;
        $role = self::defaultRole($title,(string)$archive->slug,$archive->template);
        if ($role===null) return $title;
        return ff_t($role==='sponsor' ? 'sponsorTitle' : $role);
    }

    public static function parse(string $json): ?array
    {
        if (strlen($json)>32768) return null;
        $config = json_decode($json,true,8);
        if (!is_array($config) || ($config['version'] ?? null) !== 1 || !self::validItems($config['items'] ?? null,true)) return null;
        return $config['items'];
    }

    private static function validItems($items,bool $allowGroups): bool
    {
        if (!is_array($items) || !array_is_list($items) || count($items)>50) return false;
        foreach ($items as $item) {
            if (!is_array($item)) return false;
            $name = $item['name'] ?? '';
            if (!is_string($name) || mb_strlen($name)>120) return false;
            if (array_key_exists('icon',$item) && (!is_string($item['icon']) || strlen($item['icon'])>128)) return false;
            if (isset($item['cid'])) {
                if (array_diff(array_keys($item),['name','cid','icon']) || !is_int($item['cid']) || $item['cid']<1) return false;
            } elseif (trim($name)==='') return false;
            elseif (isset($item['children'])) {
                if (!$allowGroups || array_diff(array_keys($item),['name','children','icon']) || !self::validItems($item['children'],false)) return false;
            } elseif (array_diff(array_keys($item),['name','url','icon']) || !is_string($item['url'] ?? null) || !Pages::url($item['url'])) return false;
        }
        return true;
    }

    public static function items($archive): array
    {
        $home = ['name'=>ff_t('home'),'url'=>ff_opt('siteUrl'),'layoutIcon'=>'home','current'=>$archive->is('index') && $archive->request->filter('int')->get('page',1)<=1];
        $pages = [];
        foreach (self::publicPages() as $id=>$page) {
            $role = self::defaultRole($page['title'],$page['slug'],$page['template']);
            $pages[$id] = ['name'=>$role===null ? $page['title'] : ff_t($role),
                'url'=>$page['permalink'],'current'=>self::isCurrent($archive,$page)];
        }
        $custom = self::parse(ff_opt('ffNavItems'));
        if ($custom !== null) {
            $current = self::urlIdentity($archive->request->getRequestUrl());
            $origin = self::urlIdentity($home['url'])['origin'] ?? null;
            return array_merge([$home],self::resolve($custom,$pages,$current,$origin));
        }
        return [$home,...self::automatic($pages)];
    }

    public static function automatic(?array $pages = null): array
    {
        $editor = $pages===null;
        $groups = $used = [];
        foreach (self::ROLES as $role=>[$template,$group,$icon]) {
            $page = self::page($role);
            if (!$page) continue;
            $id = (int)$page['cid'];
            $groups[$group][] = ($editor ? ['cid'=>$id] : $pages[$id]) + ['icon'=>$icon];
            $used[$id] = true;
        }
        foreach (self::publicPages() as $id=>$page) {
            if (!isset($used[$id]) && !in_array($page['template'],array_column(self::ROLES,0),true)) {
                $groups['other'][] = $editor ? ['cid'=>(int)$id] : $pages[$id];
            }
        }
        if (ff_opt('ffNavSourceLinks','off')==='on') $groups['navLinks'] = $editor
            ? array_map(static fn($item)=>array_diff_key($item,['external'=>true]),self::SOURCE_LINKS)
            : self::SOURCE_LINKS;
        $items = [];
        foreach (['navArticles','navSocial','navAbout','navLinks','other'] as $group) {
            if (!isset($groups[$group])) continue;
            $icon = $group==='navLinks' ? ['icon'=>'material-symbols:link'] : ['layoutIcon'=>$group];
            if ($editor && $group!=='navLinks') $icon = ['icon'=>match($group) {
                'navArticles'=>'material-symbols:article', 'navSocial'=>'material-symbols:group',
                'navAbout'=>'material-symbols:person',default=>'material-symbols:more-horiz',
            }];
            $items[] = ['name'=>ff_t($group),'children'=>$groups[$group]] + $icon;
        }
        return $items;
    }

    private static function urlIdentity(string $url): ?array
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower($parts['host'] ?? '');
        if ($host === '' || !in_array($scheme,['http','https'],true)) return null;

        // Typecho routes and archive filters can share a path and differ only by query.
        parse_str($parts['query'] ?? '',$query);
        ksort($query);
        return [
            'origin'=>[$scheme,$host,$parts['port'] ?? ($scheme === 'https' ? 443 : 80)],
            'path'=>rtrim(rawurldecode($parts['path'] ?? '/'),'/'),
            'query'=>$query,
        ];
    }

    private static function resolve(array $items,array $pages,?array $current,?array $origin): array
    {
        $result = [];
        foreach ($items as $item) {
            if (isset($item['cid'])) {
                if (!isset($pages[$item['cid']])) continue;
                $page = $pages[$item['cid']];
                if (trim($item['name'] ?? '') !== '') $page['name'] = $item['name'];
                $result[] = $page + array_intersect_key($item,['icon'=>true]);
            } elseif (isset($item['children'])) {
                $children = self::resolve($item['children'],$pages,$current,$origin);
                if ($children) $result[] = ['name'=>$item['name'],'children'=>$children] + array_intersect_key($item,['icon'=>true]);
            } else {
                $url = Pages::url($item['url']);
                $item['url'] = $url[0]==='/' ? rtrim(ff_opt('siteUrl'),'/').$url : $url;
                $target = self::urlIdentity($item['url']);
                $item['current'] = $current !== null && $target === $current;
                $item['external'] = $url[0]!=='/' && ($target['origin'] ?? null)!==$origin;
                $result[] = $item;
            }
        }
        return $result;
    }

    public static function icon(array $item): string
    {
        if (isset($item['layoutIcon'])) return ff_layout_icon($item['layoutIcon']);
        $icon = trim($item['icon'] ?? '');
        return $icon==='' ? '' : BannerIcons::render($icon);
    }

    public static function rssUrl(): string
    {
        return self::page('rss')['permalink'] ?? \Widget\Options::alloc()->feedUrl;
    }

    public static function aboutUrl(): string
    {
        return self::page('about')['permalink'] ?? '';
    }
}

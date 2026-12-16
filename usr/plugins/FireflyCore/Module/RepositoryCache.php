<?php
namespace TypechoPlugin\FireflyCore\Module;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class RepositoryCache
{
    private const SUCCESS_TTL = 3600;
    private const ERROR_TTL = 120;
    private const NOT_FOUND_TTL = 600;
    private const STALE_TTL = 604800;

    public static function snapshot(string $name): ?array
    {
        static $cache;
        if ($cache === null) {
            $directory = MediaCache::directory();
            $cache = $directory ? self::read($directory.'/repositories.json') : [];
        }
        return self::snapshotFrom($cache,strtolower($name));
    }

    private static function seeds(): array
    {
        // Firefly 6.17.0 src/constants/github-card-data.json (MIT).
        static $seeds;
        return $seeds ??= json_decode((string)file_get_contents(__DIR__.'/repository-snapshots.json'),true) ?? [];
    }

    private static function snapshotFrom(array $cache,string $name): ?array
    {
        if (!empty($cache['withdrawn'][$name])) return null;
        $data = $cache['items'][$name]['data'] ?? null;
        if (is_array($data)) return array_intersect_key($data,array_flip(['avatar','description','language','license']));
        $seed = self::seeds()[$name] ?? null;
        return $seed ? [
            'avatar'=>self::avatar($seed['avatarUrl']),
            'description'=>$seed['description'],
            'language'=>$seed['language'],
            'license'=>$seed['license'],
        ] : null;
    }

    public static function get(string $name): array
    {
        $directory = MediaCache::directory();
        if (!$directory) return self::fallback([],$name,time());
        $file = $directory.'/repositories.json';
        $cache = self::read($file);
        $now = time();
        if ($cached = self::recent($cache,$name,$now)) return $cached;
        $lockPath = $directory.'/repositories.lock';
        $lock = !is_link($lockPath) ? @fopen($lockPath,'c') : false;
        if (!$lock) return self::fallback($cache,$name,$now);
        try {
            if (!flock($lock,LOCK_EX | LOCK_NB)) return self::fallback($cache,$name,$now);
            $cache = self::read($file);
            if ($cached = self::recent($cache,$name,$now)) return $cached;
            $old = $cache['items'][$name] ?? [];
            [$code,$headers,$body] = RepositoryTransport::fetch($name,(string)($old['etag'] ?? ''));
            $now = time();
            $item = ['updated'=>$old['updated'] ?? 0,'expires'=>$now+self::ERROR_TTL,'state'=>'unavailable'];
            if ($code===200 && ($data = self::normal($name,$body))) {
                unset($cache['withdrawn'][$name]);
                $item = ['updated'=>$now,'expires'=>$now+self::SUCCESS_TTL,'state'=>'ready','data'=>$data,
                    'etag'=>RepositoryTransport::validEtag((string)($headers['etag'] ?? '')) ? $headers['etag'] : ''];
            } elseif ($code===304 && isset($old['data'])) {
                $item = [...$old,'updated'=>$now,'expires'=>$now+self::SUCCESS_TTL,'state'=>'ready'];
            } elseif (in_array($code,[301,302,404,410],true) || ($code===200 && is_array($body) && ($body['private'] ?? false))) {
                $item['expires'] = $now+self::NOT_FOUND_TTL;
                if (isset(self::seeds()[$name])) $cache['withdrawn'][$name] = true;
            } else {
                $item['state'] = 'fallback';
                if (isset($old['data'])) $item['data'] = $old['data'];
                if (isset($old['etag'])) $item['etag'] = $old['etag'];
                if ($code===429 || ($code===403 && (isset($headers['retry-after']) || ($headers['x-ratelimit-remaining'] ?? '')==='0'))) {
                    $next = max($now+60,$now+(int)($headers['retry-after'] ?? 0),(int)($headers['x-ratelimit-reset'] ?? 0));
                    $cache['pause'] = min($now+86400,$next);
                }
            }
            $cache['items'][$name] = $item;
            self::write($directory,$file,$cache,$now);
            return self::recent($cache,$name,$now) ?? self::fallback($cache,$name,$now);
        } finally {
            fclose($lock);
        }
    }

    private static function recent(array $cache,string $name,int $now): ?array
    {
        $item = $cache['items'][$name] ?? [];
        if (($item['expires'] ?? 0)>$now) {
            if (in_array($item['state'],['stale','fallback'],true)) return self::fallback($cache,$name,$now);
            return isset($item['data']) ? ['state'=>$item['state'],'data'=>$item['data']] : ['state'=>'unavailable'];
        }
        if (($cache['pause'] ?? 0)>$now) return self::fallback($cache,$name,$now);
        return null;
    }

    private static function fallback(array $cache,string $name,int $now): array
    {
        $item = $cache['items'][$name] ?? [];
        if (isset($item['data']) && ($item['updated'] ?? 0)>$now-self::STALE_TTL) {
            return ['state'=>'stale','data'=>$item['data']];
        }
        $snapshot = self::snapshotFrom($cache,$name);
        return $snapshot ? ['state'=>'snapshot','data'=>$snapshot] : ['state'=>'unavailable'];
    }

    private static function avatar($url): string
    {
        return is_string($url) && preg_match('~^https://avatars\.githubusercontent\.com/u/[0-9]+(?:\?v=[0-9]+)?$~D',$url)
            ? strtok($url,'?').'?s=64' : '';
    }

    private static function normal(string $name,$row): ?array
    {
        if (!is_array($row) || ($row['private'] ?? true)!==false || !is_string($row['full_name'] ?? null)
            || strtolower($row['full_name'])!==$name) return null;
        return [
            'avatar'=>self::avatar($row['owner']['avatar_url'] ?? ''),
            'description'=>self::paragraph(is_string($row['description'] ?? null) ? preg_replace('/:[a-z0-9_]+:/i','',$row['description']) : '',280),
            'language'=>self::paragraph($row['language'] ?? '',45),
            'license'=>self::paragraph($row['license']['spdx_id'] ?? '',60),
            'stars'=>max(0,(int)($row['stargazers_count'] ?? 0)),
            'forks'=>max(0,(int)($row['forks_count'] ?? 0)),
        ];
    }

    private static function paragraph($text,int $limit): string
    {
        return is_string($text) ? mb_substr(trim(preg_replace('/\s+/u',' ',$text) ?? ''),0,$limit) : '';
    }

    private static function read(string $file): array
    {
        if (is_link($file)) return ['items'=>[]];
        $data = json_decode((string)@file_get_contents($file,false,null,0,524288),true,16);
        if (!is_array($data) || !is_array($data['items'] ?? null)) return ['items'=>[]];
        if (!is_array($data['withdrawn'] ?? null)) unset($data['withdrawn']);
        // Older negative entries do not distinguish a withdrawal from a temporary failure.
        foreach (array_keys(self::seeds()) as $name) {
            if (($data['items'][$name]['state'] ?? null)==='unavailable') $data['withdrawn'][$name] = true;
        }
        return $data;
    }

    private static function write(string $directory,string $file,array $cache,int $now): void
    {
        $cache['items'] = array_filter($cache['items'],static fn($item)=>isset($item['data']) || $item['expires']>$now);
        uasort($cache['items'],static fn($a,$b)=>max($b['updated'],$b['expires'])<=>max($a['updated'],$a['expires']));
        $cache['items'] = array_slice($cache['items'],0,256,true);
        $temporary = @tempnam($directory,'repos-');
        if (!$temporary) return;
        try {
            if (dirname($temporary)===$directory && @file_put_contents($temporary,json_encode($cache,JSON_INVALID_UTF8_SUBSTITUTE))!==false) {
                @rename($temporary,$file);
            }
        } finally {
            if (is_file($temporary)) @unlink($temporary);
        }
    }
}

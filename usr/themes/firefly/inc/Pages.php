<?php
namespace FireflyTheme;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class Pages
{
    public const SWITCHES = ['friends.php'=>'ffFriendsPage','sponsor.php'=>'ffSponsorPage','guestbook.php'=>'ffGuestbookPage'];

    public static function directoryDescription($entry): ?string
    {
        if (!$entry->is('page') || $entry->hidden) return null;
        $key = match ($entry->template) {
            'friends.php' => 'friendsDescription',
            'sponsor.php' => 'sponsorDescription',
            'guestbook.php' => 'guestbookDescription',
            default => null,
        };
        if ($key === null) return null;
        $description = $entry->template === 'guestbook.php' ? '' : ff_field($entry,'ff_directory_description');
        return $description === '' ? ff_t($key) : $description;
    }

    public static function disabled(): array
    {
        $off = [];
        foreach (self::SWITCHES as $file=>$key) {
            if (Options::alloc()->{$key} === 'off') $off[] = $file;
        }
        return $off;
    }

    public static function read(string $template, string $json): array
    {
        $groups = match ($template) {
            'friends.php' => ['friends'=>['title','siteurl','imgurl','desc','tags','weight','enabled']],
            'sponsor.php' => ['methods'=>['name','link','qrCode','description','icon','enabled'],
                'sponsors'=>['name','avatar','amount','date','enabled']],
            default => [],
        };
        if (!$groups || $json === '') return [];
        if (strlen($json) > 131072) throw new InvalidArgumentException('页面数据超过 128 KiB');
        $data = json_decode($json, true, 8);
        if (!is_array($data) || ($data['version'] ?? null) !== 1) throw new InvalidArgumentException('页面 JSON 需要 version 为数字 1');
        $validKeys = array_merge(['version'], array_keys($groups), $template === 'friends.php' ? ['randomizeSort'] : ['usage','showSponsorsList']);
        if (array_diff(array_keys($data), $validKeys)) throw new InvalidArgumentException('页面 JSON 含有不属于当前模板的属性');
        foreach (['randomizeSort','showSponsorsList'] as $key) {
            if (array_key_exists($key,$data) && !is_bool($data[$key])) throw new InvalidArgumentException("$key 需要布尔值");
        }
        if (array_key_exists('usage',$data)) self::text($data['usage'],'usage',1000);
        foreach ($groups as $group=>$keys) {
            $rows = $data[$group] ?? [];
            if (!is_array($rows) || !array_is_list($rows) || count($rows)>300) throw new InvalidArgumentException("$group 需要最多 300 项的数组");
            foreach ($rows as $i=>$row) {
                $at = "$group [$i]";
                if (!is_array($row) || array_diff(array_keys($row),$keys)) throw new InvalidArgumentException("$at 含未知属性或格式错误");
                $name = $row[$group === 'friends' ? 'title' : 'name'] ?? '';
                self::text($name,$at,160);
                if (trim($name) === '') throw new InvalidArgumentException("$at 缺少名称");
                foreach ($row as $key=>$value) {
                    $field = "$at.$key";
                    if ($key==='enabled') {
                        if (!is_bool($value)) throw new InvalidArgumentException("$field 需要布尔值");
                    } elseif ($key==='weight') {
                        if (!is_int($value) || abs($value)>100000) throw new InvalidArgumentException("$field 需要 -100000 至 100000 的整数");
                    } elseif ($key==='tags') {
                        if (!is_array($value) || !array_is_list($value) || count($value)>16) throw new InvalidArgumentException("$field 需要最多 16 项的标签数组");
                        foreach ($value as $tag) self::text($tag,$field,64);
                    } elseif (in_array($key,['link','qrCode','imgurl','siteurl','avatar'],true)) {
                        self::text($value,$field,2048);
                        if ($value !== '' && !self::url($value)) throw new InvalidArgumentException("$field 需要 HTTP(S) 地址或站内绝对路径");
                    } else {
                        self::text($value,$field,1000);
                    }
                }
                if ($group==='friends' && empty($row['siteurl'])) throw new InvalidArgumentException("$at.siteurl 缺少站点地址");
                if ($group==='methods' && empty($row['link']) && empty($row['qrCode'])) throw new InvalidArgumentException("$at 需要 link 或 qrCode");
            }
        }
        return $data;
    }

    public static function url($input): string
    {
        $url = trim((string)$input);
        if ($url === '' || preg_match('~[\x00-\x20\x7f\\\\]~', $url)) return '';
        if ($url[0] === '/') return str_starts_with($url,'//') ? '' : $url;
        return in_array(strtolower((string)parse_url($url,PHP_URL_SCHEME)),['http','https'],true)
            && filter_var($url,FILTER_VALIDATE_URL) ? $url : '';
    }

    public static function orderedFriends(array $data, int $pageId, int $modified): array
    {
        $friends = array_values(array_filter($data['friends'] ?? [], static fn(array $friend) => $friend['enabled'] ?? true));
        if (count($friends) < 2) return $friends;

        if ($data['randomizeSort'] ?? false) {
            // Typecho publishes on save. Keep one permutation for this page revision across visitors.
            $seed = hash('sha256', $pageId.':'.$modified.':'.json_encode($friends, JSON_THROW_ON_ERROR));
            $ranks = array_map(static fn(int $index) => hash('sha256', $seed.':'.$index), array_keys($friends));
            array_multisort($ranks, SORT_STRING, $friends);
        } else {
            usort($friends, static fn(array $a, array $b) => ($b['weight'] ?? 0) <=> ($a['weight'] ?? 0));
        }
        return $friends;
    }

    public static function sponsorDate(string $value): ?array
    {
        $value = trim($value);
        if (preg_match('~^(\d{4})([-/])(\d{1,2})\2(\d{1,2})$~D',$value,$parts)) {
            [, $year, , $month, $day] = $parts;
        } elseif (preg_match('~^(\d{1,2})/(\d{1,2})/(\d{4})$~D',$value,$parts)) {
            [, $month, $day, $year] = $parts;
        } else return null;
        if (!checkdate((int)$month,(int)$day,(int)$year)) return null;

        $iso = sprintf('%04d-%02d-%02d',(int)$year,(int)$month,(int)$day);
        $date = new DateTimeImmutable($iso,new DateTimeZone('UTC'));
        $format = match (ff_locale()) {
            'zh_CN','zh_TW','ja' => 'Y/n/j',
            'ko' => 'Y. n. j.',
            'ru' => 'd.m.Y',
            'es' => 'j/n/Y',
            default => 'n/j/Y',
        };
        return ['iso'=>$iso,'label'=>$date->format($format)];
    }

    private static function text($value, string $field, int $limit): void
    {
        if (!is_string($value) || mb_strlen($value)>$limit) throw new InvalidArgumentException("$field 需要最多 $limit 字的文本");
    }
}

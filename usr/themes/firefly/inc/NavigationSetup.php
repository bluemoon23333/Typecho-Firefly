<?php
namespace FireflyTheme;

use Typecho\Db;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

require_once __DIR__.'/ThemeSettings.php';

final class NavigationSetup
{
    public const SUBMIT = 'ffInitializeNavigation';

    public static function plan(array $settings, bool $onWriter = false): array
    {
        $site = Options::alloc();
        $db = Db::get();
        $select = $db->select('cid','slug','title','template','status','password','created','type','order')
            ->from('table.contents')->where('type IN ? OR slug LIKE ?', ['page','page_draft'], 'firefly-%')
            ->order('order',Db::SORT_ASC)->order('cid',Db::SORT_ASC);
        $records = $db->fetchAll($onWriter ? $db->query($select->prepare((string)$select),Db::WRITE) : $select);
        $front = str_starts_with((string)$site->frontPage,'page:') ? (int)substr($site->frontPage,5) : 0;
        $published = array_values(array_filter($records,static fn($page)=>$page['type']==='page'
            && $page['status']==='publish' && (string)$page['password']==='' && (int)$page['created']<$site->time
            && (int)$page['cid']!==$front && (string)$page['slug']!==''));
        $ids = array_column($published,null,'cid');
        $slugs = array_fill_keys(array_map('strtolower',array_map('strval',array_column($records,'slug'))),true);
        $plan = [];
        foreach (Navigation::ROLES as $role=>[$template]) {
            $option = Navigation::bindingOption($role);
            $binding = (int)($settings[$option] ?? 0);
            $selected = $ids[$binding] ?? null;
            if (isset(Pages::SWITCHES[$template]) && ($settings[Pages::SWITCHES[$template]] ?? '')==='off') {
                $plan[$role] = ['status'=>'disabled'];
                continue;
            }
            if ($binding > 0) {
                $plan[$role] = $selected && Navigation::canBind($role,$selected)
                    ? self::existing('linked',$selected) : ['status'=>'unavailable','cid'=>$binding];
                continue;
            }
            $compatible = array_values(array_filter($published,static fn($page)=>$page['template']===$template));
            if ($compatible) {
                $plan[$role] = self::existing('linked',$compatible[0]);
                continue;
            }
            if ($role==='about') {
                $candidates = array_values(array_filter($records,static fn($page)=>empty($page['template'])
                    && in_array($page['type'],['page','page_draft'],true)
                    && in_array(strtolower((string)$page['slug']),['about','about-me'],true)));
                if ($candidates) {
                    $candidate = $ids[$candidates[0]['cid']] ?? null;
                    $plan[$role] = count($candidates)===1 && $candidate
                        ? self::existing('reuse',$candidate) : ['status'=>'choose'];
                    continue;
                }
            }
            $saved = array_values(array_filter($records,static fn($page)=>$page['template']===$template
                && in_array($page['type'],['page','page_draft'],true)));
            if ($saved) {
                $plan[$role] = self::existing('unavailable',$saved[0]);
                continue;
            }
            $base = 'firefly-'.$role;
            $slug = $base;
            for ($suffix=2; isset($slugs[$slug]); $suffix++) $slug = $base.'-'.$suffix;
            $plan[$role] = ['status'=>'create','title'=>ff_t($role),'slug'=>$slug,'template'=>$template];
        }
        return $plan;
    }

    private static function existing(string $status,array $page): array
    {
        return ['status'=>$status,'cid'=>(int)$page['cid'],'title'=>(string)$page['title'],'slug'=>(string)$page['slug']];
    }

    public static function fingerprint(array $plan): string
    {
        return hash('sha256',json_encode($plan,JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR));
    }

    public static function apply(string $fingerprint,int $author): ?array
    {
        return ThemeSettings::updateLocked(static function (array &$settings) use ($fingerprint,$author): ?array {
            $db = Db::get();
            $plan = self::plan($settings,true);
            if (!hash_equals(self::fingerprint($plan),$fingerprint)) return null;
            $now = Options::alloc()->time-1;
            $reused = $created = 0;
            foreach ($plan as $role=>$row) {
                if ($row['status']==='reuse') {
                    $settings[Navigation::bindingOption($role)] = (string)$row['cid'];
                    $reused++;
                }
                if ($row['status']==='create') {
                    $db->query($db->insert('table.contents')->rows([
                        'title'=>ff_e($row['title']),'slug'=>$row['slug'],'template'=>$row['template'],'text'=>'',
                        'type'=>'page','status'=>'publish','created'=>$now,'modified'=>$now,'authorId'=>$author,
                        'allowComment'=>$role==='guestbook' && Options::alloc()->defaultAllowComment ? 1 : 0,
                        'allowPing'=>0,'allowFeed'=>0,'parent'=>0,'order'=>0,
                    ]));
                    $created++;
                }
            }
            return ['created'=>$created,'reused'=>$reused];
        });
    }
}

<?php
namespace TypechoPlugin\FireflyCore\Module;

use Typecho\Db;
use Typecho\Cookie;
use Typecho\Router;
use Typecho\Widget;
use Widget\Options;
use Widget\User;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class Repository extends Widget
{
    public const ROUTE = 'firefly_core_repository';
    public const PATH = '/firefly/repository/';

    private static function signature(int $cid, string $name, string $digest, string $secret, string $password): string
    {
        $scope = 'firefly-repository:'.$cid.':'.$name.':'.$digest;
        if ($password !== '') $scope .= ':protected:'.$password;
        return hash_hmac('sha256',$scope,$secret);
    }

    public static function describe($entry): ?\Closure
    {
        $settings = Options::alloc();
        $route = Router::url(self::ROUTE,[],$settings->index);
        if ($route==='#' || !$settings->secret || $settings->ffRepositoryCards==='off'
            || $entry->hidden || $entry->is('preview') || $entry->status!=='publish'
            || (int)$entry->created >= $settings->time || !in_array($entry->type,['post','page'],true)
            || ($entry->type==='page' && in_array($entry->template,PageSettings::disabled(),true))) return null;
        $cid = (int)$entry->cid;
        $digest = hash('sha256',(string)$entry->text);
        $secret = (string)$settings->secret;
        $password = (string)$entry->password;
        return static function (string $repo) use ($route,$cid,$digest,$secret,$password): string {
            $name = strtolower($repo);
            $params = ['cid'=>$cid,'repo'=>$name,'v'=>self::signature($cid,$name,$digest,$secret,$password)];
            if ($password !== '') $params['access'] = 'protected';
            return $route.'?'.http_build_query($params,'','&',PHP_QUERY_RFC3986);
        };
    }

    public function respond(): void
    {
        $this->response->setHeader('Cache-Control','no-store')->setHeader('X-Content-Type-Options','nosniff');
        $settings = Options::alloc();
        if ($settings->theme!=='firefly' || !$settings->secret || $settings->ffRepositoryCards==='off') $this->unavailable();
        if (!$this->request->isGet()) {
            $this->response->setStatus(405)->setHeader('Allow','GET');
            $this->response->throwJson(['state'=>'unavailable']);
        }
        $cid = filter_var($this->request->get('cid'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $name = $this->request->get('repo');
        $version = $this->request->get('v');
        if (!$cid || !is_string($name) || !preg_match('~^[a-z0-9][a-z0-9-]{0,38}/[a-z0-9_.-]{1,100}$~D',$name)
            || in_array(basename($name),['.','..'],true) || !is_string($version) || !preg_match('/^[a-f0-9]{64}$/D',$version)) {
            $this->unavailable();
        }
        $db = Db::get();
        $row = $db->fetchRow($db->select('text','template','type','password','authorId')->from('table.contents')->where('cid = ?',$cid)
            ->where('type IN ?', ['post','page'])->where('status = ?','publish')->where('created < ?',$settings->time)
            ->limit(1));
        if (!$row || ($row['type']==='page' && in_array($row['template'],PageSettings::disabled(),true))) $this->unavailable();
        $raw = (string)$row['text'];
        $password = (string)$row['password'];
        if (!str_starts_with($raw,'<!--markdown-->')
            || !hash_equals(self::signature($cid,$name,hash('sha256',substr($raw,15)),(string)$settings->secret,$password),$version)) {
            $this->unavailable();
        }
        if ($password !== '') {
            // Match the cookie, author and editor access used by Typecho's native content view.
            if (Cookie::get('protectPassword_'.$cid) !== $password) {
                $user = User::alloc();
                if (!$user->hasLogin() || ((int)$user->uid !== (int)$row['authorId'] && !$user->pass('editor',true))) {
                    $this->unavailable();
                }
            }
            $this->response->setHeader('Cache-Control','private, no-store');
        }
        $this->response->throwJson(RepositoryCache::get($name));
    }

    private function unavailable(): never
    {
        $this->response->setStatus(404);
        $this->response->throwJson(['state'=>'unavailable']);
        exit;
    }
}

<?php
namespace TypechoPlugin\FireflyCore\Module;

use FireflyTheme\CommentAvatars;
use Typecho\Cookie;
use Typecho\Db;
use Typecho\Request;
use Typecho\Router;
use Typecho\Widget;
use Widget\Options;
use Widget\Security;
use Widget\User;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class CommentExtras extends Widget
{
    public const ROUTE = 'firefly_comment_like';
    public const PATH = '/firefly/comment/like/';
    private const TABLE = 'table.firefly_comment_extras';
    private const PICTURES = 'table.firefly_comment_avatars';
    // Read legacy icons on published comments only. New choices are pictures or initials.
    private const AVATARS = ['initial'=>'','fox'=>'🦊','cat'=>'🐱','panda'=>'🐼','rabbit'=>'🐰',
        'bear'=>'🐻','penguin'=>'🐧','whale'=>'🐳','frog'=>'🐸','flower'=>'🌸','moon'=>'🌙','planet'=>'🪐','star'=>'⭐'];

    // Each comment can have one avatar row and one row per voter. No native schema changes.
    public static function install(): bool
    {
        try {
            $db = Db::get();
            $table = $db->getAdapter()->quoteColumn($db->getPrefix().'firefly_comment_extras');
            $db->query("CREATE TABLE IF NOT EXISTS $table (coid BIGINT NOT NULL, actor VARCHAR(64) NOT NULL,
                avatar VARCHAR(16) NULL, PRIMARY KEY (coid,actor))",Db::WRITE);
            // Keep v1.0.2's short icon codes and voter rows untouched for rollbacks.
            $pictures = $db->getAdapter()->quoteColumn($db->getPrefix().'firefly_comment_avatars');
            $db->query("CREATE TABLE IF NOT EXISTS $pictures (coid BIGINT NOT NULL PRIMARY KEY,
                url VARCHAR(255) NOT NULL)",Db::WRITE);
            return true;
        } catch (\Throwable $e) {
            error_log('FireflyCore: comment extras unavailable. Check CREATE TABLE permission.');
            return false;
        }
    }

    private static function isPicture(string $url, ?int $width = null): bool
    {
        // Only accept stable URLs from the square avatar pool, never a redirect or arbitrary origin.
        return preg_match('~\Ahttps://t\.alcy\.cc/pic/tx/[A-Za-z0-9_-][A-Za-z0-9_.-]{0,159}\.webp\?w=([1-9][0-9]{1,2})\z~',$url,$match)
            && ($width===null || (int)$match[1]===$width);
    }

    public static function submitted($comment): void
    {
        if (Options::alloc()->theme!=='firefly' || $comment->type!=='comment') return;
        $avatar = Request::getInstance()->get('ff_avatar');
        if (!is_string($avatar) || $avatar==='') return;
        try {
            $db = Db::get();
            if ($avatar!=='initial') {
                $settings = Options::alloc()->themeFile('firefly','inc/CommentAvatars.php');
                if (!is_file($settings)) return;
                require_once $settings;
                if (!CommentAvatars::enabled() || !self::isPicture($avatar,CommentAvatars::value('ffCommentAvatarSize'))) return;
                $db->query($db->insert(self::PICTURES)->rows(['coid'=>(int)$comment->coid,'url'=>$avatar]));
                return;
            }
            $db->query($db->insert(self::TABLE)->rows(['coid'=>(int)$comment->coid,'actor'=>'avatar','avatar'=>$avatar]));
        } catch (\Throwable $e) {
            error_log('FireflyCore: cannot save comment avatar.');
        }
    }

    public static function deleted(array $row): void
    {
        try {
            $db = Db::get();
            $db->query($db->delete(self::TABLE)->where('coid = ?',(int)$row['coid']));
            $db->query($db->delete(self::PICTURES)->where('coid = ?',(int)$row['coid']));
        } catch (\Throwable $e) {
            error_log('FireflyCore: cannot remove comment extras.');
        }
    }

    private static function actor(bool $create): string
    {
        $user = User::alloc();
        if ($user->hasLogin()) {
            $key = 'user:'.$user->uid;
        } else {
            $key = Cookie::get('ff_voter','');
            if (!preg_match('/^[a-f0-9]{32}$/D',$key)) {
                if (!$create) return '';
                $key = bin2hex(random_bytes(16));
                Cookie::set('ff_voter',$key,time()+31536000);
            }
        }
        return hash_hmac('sha256','comment-like:'.$key,Options::alloc()->secret);
    }

    private static function token(int $cid): string
    {
        return Security::alloc()->getToken('firefly-like:'.$cid);
    }

    public static function forPage(int $cid): array
    {
        try {
            $db = Db::get();
            $table = $db->getAdapter()->quoteColumn($db->getPrefix().'firefly_comment_extras');
            $comments = $db->getAdapter()->quoteColumn($db->getPrefix().'comments');
            // The actor is a hex digest or empty. Only expose counts and the current visitor's state.
            $actor = self::actor(false);
            $rows = $db->fetchAll("SELECT x.coid, MAX(x.avatar) AS avatar, COUNT(*)-COUNT(x.avatar) AS likes,
                MAX(CASE WHEN x.actor='$actor' THEN 1 ELSE 0 END) AS liked
                FROM $table x INNER JOIN $comments c ON c.coid=x.coid WHERE c.cid=$cid GROUP BY x.coid");
            $items = array_column($rows,null,'coid');
            $pictures = $db->getAdapter()->quoteColumn($db->getPrefix().'firefly_comment_avatars');
            try {
                $photos = $db->fetchAll("SELECT a.coid, a.url FROM $pictures a
                    INNER JOIN $comments c ON c.coid=a.coid WHERE c.cid=$cid");
                foreach ($photos as $photo) {
                    if (self::isPicture($photo['url'])) $items[$photo['coid']]['picture'] = $photo['url'];
                }
            } catch (\Throwable $e) {
                // Existing installations keep their likes and icons until the plugin is reactivated.
                $photos = null;
            }
            return ['items'=>$items,'avatars'=>self::AVATARS,'pictures'=>$photos!==null,
                'url'=>Router::url(self::ROUTE,[],Options::alloc()->index),'token'=>self::token($cid)];
        } catch (\Throwable $e) {
            return [];
        }
    }

    public function respond()
    {
        $this->response->setHeader('Cache-Control','private, no-store');
        $cid = (int)$this->request->filter('int')->get('cid');
        $id = (int)$this->request->filter('int')->get('coid');
        $like = $this->request->get('like');
        $options = Options::alloc();
        if (!$this->request->isPost() || $options->theme!=='firefly' || $cid<1 || $id<1
            || !in_array($like,['0','1'],true)
            || !hash_equals(self::token($cid),$this->request->getHeader('X-Firefly-Token',''))) {
            $this->response->setStatus(403)->throwJson(['error'=>'invalid']);
        }
        if (!RateLimit::take('like')) $this->response->setStatus(429)->throwJson(['error'=>'busy']);
        $db = Db::get();
        $visible = $db->fetchRow($db->select('table.comments.coid','table.contents.template')->from('table.comments')
            ->join('table.contents','table.contents.cid = table.comments.cid')
            ->where('table.comments.coid = ?',$id)->where('table.comments.cid = ?',$cid)
            ->where('table.comments.status = ?','approved')->where('table.comments.type = ?','comment')
            ->where('table.contents.type IN ?', ['post','page'])->where('table.contents.status = ?','publish')
            ->where('table.contents.created < ?',$options->time)
            ->where('table.contents.password IS NULL OR table.contents.password = ?',''));
        if (!$visible || in_array($visible['template'],PageSettings::disabled(),true)) {
            $this->response->setStatus(404)->throwJson(['error'=>'unavailable']);
        }
        $actor = self::actor($like==='1');
        try {
            $where = static fn($query)=>$query->where('coid = ?',$id)->where('actor = ?',$actor);
            if ($like==='1') {
                $existing = $where($db->select('coid')->from(self::TABLE));
                if (!$db->fetchRow($existing)) {
                    try {
                        $db->query($db->insert(self::TABLE)->rows(['coid'=>$id,'actor'=>$actor]));
                    } catch (\Throwable $e) {
                        // A simultaneous request may have inserted the same unique pair.
                        if (!$db->fetchRow($existing)) throw $e;
                    }
                }
            } elseif ($actor!=='') {
                $db->query($where($db->delete(self::TABLE)));
            }
            $row = $db->fetchRow($db->select(['COUNT(*)'=>'likes'])->from(self::TABLE)
                ->where('coid = ?',$id)->where('avatar IS NULL'));
        } catch (\Throwable $e) {
            $this->response->setStatus(503)->throwJson(['error'=>'unavailable']);
        }
        $this->response->throwJson(['likes'=>(int)$row['likes'],'liked'=>$like==='1']);
    }
}

<?php
namespace TypechoPlugin\FireflyCore\Module;

use Typecho\Db;
use Typecho\Request;
use Widget\Base\Comments;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class ReplyMail
{
    private const TABLE = 'table.firefly_reply_flags';

    public static function enabled(): bool
    {
        $options = Options::alloc();
        return $options->theme==='firefly' && $options->ffCommentReplyMail==='on'
            && $options->commentsThreaded && function_exists('mail')
            && self::address((string)$options->ffCommentMailFrom);
    }

    private static function address(string $value): bool
    {
        return filter_var($value,FILTER_VALIDATE_EMAIL)!==false && !preg_match('/[\r\n,<>]/',$value);
    }

    // No copies of comment text or addresses. Independent flags let a reply also subscribe.
    private static function table(): Db
    {
        $db = Db::get();
        static $ready = false;
        if (!$ready) {
            $table = $db->getAdapter()->quoteColumn($db->getPrefix().'firefly_reply_flags');
            $db->query("CREATE TABLE IF NOT EXISTS $table (coid BIGINT NOT NULL, flag INTEGER NOT NULL,
                PRIMARY KEY (coid,flag))",Db::WRITE);
            $ready = true;
        }
        return $db;
    }

    public static function submitted($comment): void
    {
        if (!self::enabled() || $comment->type!=='comment') return;
        $id = (int)$comment->coid;
        try {
            if ($comment instanceof \Widget\Feedback && Request::getInstance()->get('ff_notify')==='1'
                && self::address((string)$comment->mail)) {
                $db = self::table();
                $db->query($db->insert(self::TABLE)->rows(['coid'=>$id,'flag'=>1]));
            }
            if ($comment->status==='approved' && $comment->parent) self::queue($id);
        } catch (\Throwable $e) {
            error_log('FireflyCore: cannot save comment notification preference.');
        }
    }

    public static function marked(array $row, $widget, string $status): void
    {
        // Typecho calls mark before it updates the row. Read the final status after the request.
        if ($status==='approved' && $row['status']!=='approved' && $row['parent'] && self::enabled()) {
            self::queue((int)$row['coid']);
        }
    }

    public static function deleted(array $row): void
    {
        if (!self::enabled()) return;
        try {
            $db = self::table();
            $db->query($db->delete(self::TABLE)->where('coid = ?',(int)$row['coid']));
        } catch (\Throwable $e) { error_log('FireflyCore: cannot clear notification flags.'); }
    }

    private static function queue(int $id): void
    {
        register_shutdown_function(static function () use ($id) {
            try { self::notify($id); }
            catch (\Throwable $e) { error_log('FireflyCore: reply notification failed for #'.$id); }
        });
    }

    private static function notify(int $id): void
    {
        $db = self::table();
        $approved = static fn($coid)=>$db->fetchRow($db->select()->from('table.comments')
            ->where('coid = ?',$coid)->where('status = ?','approved')->where('type = ?','comment'));
        $flag = static fn($coid,$flag)=>$db->fetchRow($db->select('coid')->from(self::TABLE)
            ->where('coid = ?',$coid)->where('flag = ?',$flag));
        $reply = $approved($id);
        if (!$reply || !$reply['parent'] || !$flag($reply['parent'],1) || $flag($id,2)) return;
        $parent = $approved($reply['parent']);
        if (!$parent || (int)$reply['cid']!==(int)$parent['cid']) return;
        $to = trim((string)$parent['mail']);
        if (!self::address($to) || strcasecmp($to,trim((string)$reply['mail']))===0
            || ($parent['authorId'] && $parent['authorId']==$reply['authorId'])) return;
        $entry = $db->fetchRow($db->select('status','password','created','type')->from('table.contents')
            ->where('cid = ?',$reply['cid']));
        if (!$entry || $entry['status']!=='publish' || (string)$entry['password']!==''
            || $entry['created']>=Options::alloc()->time || !in_array($entry['type'],['post','page'],true)) return;

        $comment = Comments::allocWithAlias('firefly-notify-'.$id);
        $comment->push($reply);
        $url = (string)$comment->permalink;
        if (!filter_var($url,FILTER_VALIDATE_URL) || !in_array(parse_url($url,PHP_URL_SCHEME),['https','http'],true)
            || parse_url($url,PHP_URL_HOST)!==parse_url(Options::alloc()->siteUrl,PHP_URL_HOST)) return;
        // The primary key also prevents two simultaneous approvals from sending twice.
        $db->query($db->insert(self::TABLE)->rows(['coid'=>$id,'flag'=>2]));
        $subject = '=?UTF-8?B?'.base64_encode('你的评论收到了新回复').'?=';
        $body = "你订阅的评论有一条新回复。\r\n\r\n查看回复：".$url."\r\n";
        $headers = ['From'=>(string)Options::alloc()->ffCommentMailFrom,'MIME-Version'=>'1.0',
            'Content-Type'=>'text/plain; charset=UTF-8','Content-Transfer-Encoding'=>'base64'];
        if (!@mail($to,$subject,chunk_split(base64_encode($body)),$headers)) {
            error_log('FireflyCore: PHP mail transport failed for #'.$id);
        }
    }
}

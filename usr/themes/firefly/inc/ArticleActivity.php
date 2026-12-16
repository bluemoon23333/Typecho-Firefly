<?php
namespace FireflyTheme;

use DateTimeImmutable;
use DateTimeZone;
use Typecho\Date;
use Typecho\Db;
use Typecho\Db\Query;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

require_once __DIR__.'/InlineCodeMarkup.php';

final class ArticleActivity
{
    public static function query(array $columns): Query
    {
        return Db::get()->select(...$columns)->from('table.contents')
            ->where('table.contents.type = ?', 'post')->where('table.contents.status = ?', 'publish')
            ->where('table.contents.created < ?', Options::alloc()->time)
            ->where('table.contents.password IS NULL OR table.contents.password = ?', '');
    }

    public static function withoutCategory(Query $query): Query
    {
        $db = Db::get();
        $quote = static fn(string $table): string => $db->getAdapter()->quoteColumn($db->getPrefix().$table);
        $classified = '(SELECT DISTINCT r.cid FROM '.$quote('relationships').' r JOIN '.$quote('metas')
            ." m ON m.mid=r.mid WHERE m.type='category') ff_classified";
        return $query->join($classified,'ff_classified.cid = table.contents.cid',Db::LEFT_JOIN)
            ->where('ff_classified.cid IS NULL');
    }

    public static function day(int $timestamp): string
    {
        return gmdate('Y-m-d',$timestamp+Date::$timezoneOffset);
    }

    public static function postCount(): int
    {
        return (int)self::summary()['total'];
    }

    public static function summary(): array
    {
        static $summary;
        return $summary ??= Db::get()->fetchRow(self::query([['COUNT(*)'=>'total'],['MAX(modified)'=>'updated'],
            ['MAX(created)'=>'latest'],['MIN(created)'=>'first']]));
    }

    public static function civil(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date,new DateTimeZone('UTC'));
    }

    public static function validDay(string $date): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$date,$m) && checkdate((int)$m[2],(int)$m[3],(int)$m[1]);
    }

    public static function range(Query $query, DateTimeImmutable $start, DateTimeImmutable $end): Query
    {
        return $query->where('table.contents.created >= ?', $start->getTimestamp()-Date::$timezoneOffset)
            ->where('table.contents.created < ?', $end->getTimestamp()-Date::$timezoneOffset);
    }

    public static function characters(): int
    {
        $db = Db::get();
        $result = $db->query(self::query(['table.contents.text']));
        $total = 0;
        while ($row = $db->fetchRow($result)) {
            $text = (string)$row['text'];
            $text = preg_replace('#^ {0,3}(\x60{3,}|~{3,})[^\r\n]*\R.*?(?:^ {0,3}\1[\x60~]*[ \t]*\r?$|\z)#ms','',$text) ?? $text;
            $text = preg_replace('~'.InlineCodeMarkup::SPAN.'|<(pre|code)\b[^>]*>.*?</\3>~is','',$text) ?? $text;
            $text = html_entity_decode(strip_tags($text),ENT_QUOTES|ENT_HTML5,'UTF-8');
            $total += (int)preg_match_all('/[\x{4e00}-\x{9fa5}A-Za-z]/u',$text);
        }
        return $total;
    }
}

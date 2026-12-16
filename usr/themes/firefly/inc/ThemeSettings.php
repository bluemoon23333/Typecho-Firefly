<?php
namespace FireflyTheme;

use Typecho\Db;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class ThemeSettings
{
    private static function row(Db $db): \Typecho\Db\Query
    {
        return $db->sql()->where('name = ?', 'theme:firefly')->where('user = ?', 0);
    }

    public static function saved(): array
    {
        $settings = json_decode((string)Options::alloc()->{'theme:firefly'},true);
        return is_array($settings) ? $settings : [];
    }

    public static function save(array $settings, bool $initialize): void
    {
        $db = Db::get();
        $json = json_encode($settings,JSON_THROW_ON_ERROR);
        if (!$initialize && $db->fetchRow(self::row($db)->select('name')->from('table.options'))) {
            $db->query(self::row($db)->update('table.options')->rows(['value'=>$json]));
        } else {
            $db->query($db->insert('table.options')->rows(['name'=>'theme:firefly','user'=>0,'value'=>$json]));
        }
    }

    public static function updateLocked(callable $update): ?array
    {
        $db = Db::get();
        $db->query('BEGIN',Db::WRITE);
        try {
            $lock = self::row($db)->update('table.options')
                ->expression('value',$db->getAdapter()->quoteColumn('value'),false);
            $db->query($lock);
            $read = self::row($db)->select('value')->from('table.options');
            $row = $db->fetchRow($db->query($read->prepare((string)$read),Db::WRITE));
            if (!$row) throw new \RuntimeException('Firefly theme settings are missing');
            $settings = $saved = json_decode($row['value'],true,512,JSON_THROW_ON_ERROR);
            $result = $update($settings);
            if ($result === null) {
                $db->query('ROLLBACK',Db::WRITE);
                return null;
            }
            if ($settings !== $saved) {
                $db->query(self::row($db)->update('table.options')
                    ->rows(['value'=>json_encode($settings,JSON_THROW_ON_ERROR)]));
            }
            $db->query('COMMIT',Db::WRITE);
            return $result;
        } catch (\Throwable $error) {
            $db->query('ROLLBACK',Db::WRITE);
            throw $error;
        }
    }
}

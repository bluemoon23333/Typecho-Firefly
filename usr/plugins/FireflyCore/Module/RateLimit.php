<?php
namespace TypechoPlugin\FireflyCore\Module;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class RateLimit
{
    // Fixed number of slots per installation. Concurrent requests share the same lock.
    public static function take(string $action): bool
    {
        $site = substr(hash('sha256', __TYPECHO_ROOT_DIR__), 0, 16);
        $bucket = substr(hash('sha256', $_SERVER['REMOTE_ADDR'] ?? 'local'), 0, 3);
        $file = @fopen(sys_get_temp_dir() . '/ff-'.$action.'-' . $site . '-' . $bucket, 'c+');
        if (!$file) return false;
        try {
            if (!flock($file, LOCK_EX)) return false;
            [$start, $count] = array_pad(explode(' ', stream_get_contents($file), 2), 2, 0);
            if ((int)$start < time() - 60) [$start, $count] = [time(), 0];
            if ((int)$count >= 60) return false;
            rewind($file);
            ftruncate($file, 0);
            return fwrite($file, $start . ' ' . ((int)$count + 1)) !== false;
        } finally {
            fclose($file);
        }
    }
}

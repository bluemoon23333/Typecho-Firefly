<?php
namespace TypechoPlugin\FireflyCore\Module;

use FireflyTheme\Pages;
use Typecho\Request;
use Typecho\Widget\Exception;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class PageSettings
{
    private static function available(): bool
    {
        $options = Options::alloc();
        if ($options->theme !== 'firefly') return false;
        $file = $options->themeFile('firefly','inc/Pages.php');
        if (!is_file($file)) return false;
        require_once $file;
        return true;
    }

    public static function validate(array $contents): array
    {
        if (!self::available()) return $contents;
        $fields = Request::getInstance()->get('fields',[]);
        $raw = $fields['ff_page_data'] ?? '';
        try {
            if (!is_string($raw)) throw new \InvalidArgumentException('页面数据需要 JSON 文本');
            Pages::read((string)($contents['template']??''),trim($raw));
        } catch (\InvalidArgumentException $error) {
            throw new Exception($error->getMessage(),400);
        }
        return $contents;
    }

    public static function disabled(): array
    {
        return self::available() ? Pages::disabled() : [];
    }

    public static function guard($archive): void
    {
        if ($archive->type==='page' && in_array($archive->template,self::disabled(),true)) {
            throw new Exception('页面已关闭',404);
        }
    }

    public static function editor(): void
    {
        // Older themes depend on this hook. New themes load the editor with their page fields.
        if (!self::available() || function_exists('ff_editor_assets')) return;
        $url = Options::alloc()->themeUrl('assets/page-editor.js','firefly');
        echo '<script defer src="'.htmlspecialchars($url,ENT_QUOTES,'UTF-8').'"></script>';
    }
}

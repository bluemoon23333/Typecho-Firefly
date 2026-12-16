<?php
namespace FireflyTheme;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class Diagrams
{
    public static function endpoint($value): string
    {
        $url = rtrim(trim((string)$value), '/');
        $parts = parse_url($url);
        if (!is_array($parts) || !in_array(strtolower($parts['scheme'] ?? ''), ['http','https'], true)
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment']) || !filter_var($url, FILTER_VALIDATE_URL)) return '';
        return $url;
    }

    public static function plantServer($entry): string
    {
        if ($entry->hidden || !in_array($entry->type, ['post','page'], true) || $entry->status !== 'publish'
            || (string)$entry->password !== '' || $entry->created >= \Widget\Options::alloc()->time
            || ff_opt('ffPlantScope','off') !== 'public') return '';
        return self::endpoint(ff_opt('ffPlantServer'));
    }

    private static function imageUrl(string $server, string $source): string
    {
        $compressed = gzdeflate($source, 9);
        $compressed .= str_repeat("\0", (3 - strlen($compressed) % 3) % 3);
        $encoded = strtr(base64_encode($compressed), 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/', '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz-_');
        return $server.'/svg/'.$encoded;
    }

    private static function themed(string $source, string $theme): string
    {
        if ($theme === 'default' || !preg_match('~^[a-zA-Z0-9_-]+$~D', $theme)
            || preg_match('~^\h*!theme\s+\S|^\h*skinparam\s+backgroundColor\b~im', $source)) return $source;
        $directive = '!theme '.$theme."\n";
        return preg_match('~^\h*@startuml[^\r\n]*(?:\r?\n|$)~', $source, $match)
            ? rtrim($match[0], "\r\n")."\n".$directive.substr($source, strlen($match[0]))
            : $directive.$source;
    }

    public static function frame(string $kind, string $source, string $server): string
    {
        $urls = '';
        if ($kind === 'plantuml' && $server !== '' && strlen($source) <= 65536 && function_exists('gzdeflate')) {
            $variants = [''=>$source];
            // The upstream C4 example imports this unpinned standard library by URL.
            // Self-hosted PlantUML usually ships the same library and can forbid network includes.
            $bundled = preg_replace('~^(\h*)!includeurl\h+https://raw\.githubusercontent\.com/plantuml-stdlib/C4-PlantUML/master/(C4_Container)\.puml\h*$~m', '$1!include <C4/$2>', $source);
            if ($bundled !== $source) $variants['-bundled'] = $bundled;
            foreach ($variants as $suffix=>$text) {
                $lightText = self::themed($text, ff_opt('ffPlantLight','default'));
                $darkText = self::themed($text, ff_opt('ffPlantDark','cyborg'));
                $light = self::imageUrl($server, $lightText);
                $urls .= ' data-light'.$suffix.'="'.ff_e($light).'" data-dark'.$suffix.'="'.ff_e($darkText === $lightText ? $light : self::imageUrl($server, $darkText)).'"';
            }
        }
        return '<section class="ff-diagram" data-kind="'.$kind.'"'.$urls.'><details open><summary>'
            .ff_e($kind === 'mermaid' ? 'Mermaid' : 'PlantUML').' · '.ff_e(ff_t('diagramSource'))
            .'</summary><pre><code>'.ff_e($source).'</code></pre></details></section>';
    }
}

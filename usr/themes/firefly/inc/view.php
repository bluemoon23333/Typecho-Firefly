<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

use Widget\Options;
require_once __DIR__.'/AppearancePreset.php';
require_once __DIR__.'/Pages.php';
require_once __DIR__.'/CommentAvatars.php';
require_once __DIR__.'/Music.php';
require_once __DIR__.'/Navigation.php';
require_once __DIR__.'/Wallpaper.php';
require_once __DIR__.'/BannerIcons.php';
require_once __DIR__.'/Petals.php';
require_once __DIR__.'/LocaleOrder.php';
require_once __DIR__.'/Sidebar.php';
require_once __DIR__.'/Advertisement.php';
require_once __DIR__.'/ArticleActivity.php';
require_once __DIR__.'/Calendar.php';
require_once __DIR__.'/SiteChrome.php';
require_once __DIR__.'/ImageReferrer.php';
require_once __DIR__.'/Cover.php';
require_once __DIR__.'/ShareMetadata.php';
require_once __DIR__.'/PageNavigation.php';
require_once __DIR__.'/Analytics.php';
require_once __DIR__.'/Ansi.php';

function ff_e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function ff_opt(string $key, string $fallback = '', bool $allowEmpty = false): string
{
    $options = Options::alloc();
    $value = $options->{$key};
    // Typecho 1.3 saves cleared theme text inputs as JSON null. An older installation
    // can lack the key entirely and should still inherit the new option's default.
    if ($allowEmpty && $value === null) {
        $saved = json_decode((string)$options->{'theme:'.$options->theme},true);
        if (is_array($saved) && array_key_exists($key,$saved)) return '';
    }
    return is_scalar($value) && ($allowEmpty || $value !== '') ? (string) $value : $fallback;
}

function ff_field($entry, string $key): string
{
    if ($entry->hidden) return '';
    $value = $entry->fields->{$key};
    return is_scalar($value) ? trim((string)$value) : '';
}

function ff_post_tags($entry): array
{
    if ($entry->hidden) return [];
    $tags = $entry->tags;
    if (count($tags) < 2 || ($order = ff_field($entry,'ff_tag_order')) === '') return $tags;

    $names = preg_split('~[,，\r\n]+~u', $order) ?: [];
    $positions = array_flip(array_unique(array_map('trim', $names)));
    // Stable sorting keeps the native order for tags outside the requested list.
    usort($tags, static fn(array $a, array $b): int =>
        ($positions[$a['name']] ?? PHP_INT_MAX) <=> ($positions[$b['name']] ?? PHP_INT_MAX));
    return $tags;
}

function ff_list_fields(\Widget\Archive $archive): array
{
    // Typecho rewinds the list when toArray finishes, so the template can still
    // iterate normally. Skip rows whose password the current visitor cannot read.
    $fields = [];
    foreach ($archive->toArray(['cid','hidden']) as $row) {
        if (!$row['hidden']) $fields[(int)$row['cid']] = [];
    }
    $db = \Typecho\Db::get();
    foreach (array_chunk(array_keys($fields),200) as $ids) {
        $rows = $db->fetchAll($db->select()->from('table.fields')->where('cid IN ?', $ids));
        foreach ($rows as $row) {
            $type = $row['type'];
            $fields[(int)$row['cid']][$row['name']] = $type === 'json'
                ? json_decode($row['str_value'],true) : $row[$type.'_value'];
        }
    }
    return array_map(static fn(array $values) => new \Typecho\Config($values),$fields);
}

function ff_languages(): array
{
    return ['zh_CN'=>'简体中文','zh_TW'=>'繁體中文','en'=>'English','ja'=>'日本語','ko'=>'한국어','ru'=>'Русский','es'=>'Español'];
}

function ff_locale(): string
{
    static $locale;
    if ($locale !== null) return $locale;
    $lang = ff_opt('ffLocale', 'zh_CN');
    return $locale = isset(ff_languages()[$lang]) ? $lang : 'zh_CN';
}

function ff_t(string $key, ?string $locale = null): string
{
    static $dictionary;
    $dictionary ??= require __DIR__ . '/languages.php';
    foreach ([$locale ?? ff_locale(),'zh_CN','en'] as $language) {
        $label = $dictionary[$language][$key] ?? '';
        if ($label !== '') return $label;
    }
    return $key;
}

function ff_plural(int $count, string $one, string $other, string $russianMany): string
{
    if (ff_locale() !== 'ru') return ff_t($count === 1 ? $one : $other);
    $last = $count % 10;
    $lastTwo = $count % 100;
    return ff_t(match (true) {
        $lastTwo >= 11 && $lastTwo <= 14 => $russianMany,
        $last === 1 => $one,
        $last >= 2 && $last <= 4 => $other,
        default => $russianMany,
    });
}

function ff_day_pattern(int $days, string $key): string
{
    return ff_locale() === 'ru' ? ff_plural($days,$key.'One',$key.'Few',$key) : ff_t($key);
}

function ff_days(int $days, string $key): string
{
    return str_replace('{days}',(string)$days,ff_day_pattern($days,$key));
}

function ff_url($input): string
{
    $url = \FireflyTheme\Pages::url($input);
    if (!preg_match('~\.(?:jpe?g|png|avif)(?:[?#]|$)~i',$url) || defined('__TYPECHO_ADMIN__')) return $url;
    $lookup = ff_capabilities()['pictures'] ?? null;
    return is_callable($lookup) ? ($lookup([$url])[$url]['url'] ?? $url) : $url;
}

function ff_mailto_address(string $url): string
{
    return strncasecmp($url,'mailto:',7)===0 && !preg_match('~[\x00-\x20\x7f]~',$url) ? substr($url,7) : '';
}

function ff_asset(string $name): string
{
    return \Typecho\Common::url('assets/' . $name, Options::alloc()->themeUrl);
}

function ff_build(): array
{
    static $entry;
    if ($entry === null) {
        $manifest = json_decode(file_get_contents(__DIR__ . '/../assets/build/manifest.json'), true);
        $entry = $manifest['frontend/main.js'];
    }
    return $entry;
}

function ff_layout_icon(string $id): string
{
    static $icons = [];
    return $icons[$id] ??= '<svg class="layout-icon" viewBox="0 0 24 24" aria-hidden="true"><use href="'.ff_e(ff_asset('layout.svg').'#'.$id).'"></use></svg>';
}

function ff_excerpt($entry, ?int $limit = 220): string
{
    if ($entry->hidden) return ff_t('passwordProtectedDesc');
    $explicit = ff_field($entry, 'ff_excerpt');
    if ($explicit !== '') return $explicit;
    $source = (string)$entry->text;
    $hasMore = str_contains($source, '<!--more-->');
    require_once __DIR__.'/ReadingStats.php';
    if ($entry->isMarkdown && !$hasMore && !\FireflyTheme\ReadingStats::hasMarkdownFilters(true)) {
        $text = \FireflyTheme\ReadingStats::firstParagraph($source);
    } else {
        $html = (string)$entry->excerpt;
        if (!$hasMore && preg_match('~<p\b[^>]*>(.*?)</p>~is', $html, $first)) $html = $first[1];
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    $text = trim(preg_replace('/\s+/u', ' ', \FireflyTheme\Ansi::plain($text)));
    return $limit === null ? $text : \Typecho\Common::subStr($text, 0, $limit, '…');
}

function ff_reading_stats($entry): array
{
    require_once __DIR__.'/ReadingStats.php';
    return \FireflyTheme\ReadingStats::forEntry($entry);
}

function ff_taxonomy(string $type): array
{
    static $cache = [];
    static $counts;
    if ($counts === null) {
        $db = \Typecho\Db::get();
        $query = $db->select('table.relationships.mid', ['COUNT(*)'=>'total'])->from('table.relationships')
            ->join('table.contents','table.contents.cid = table.relationships.cid')
            ->where('table.contents.type = ?', 'post')->where('table.contents.status = ?', 'publish')
            ->where('table.contents.created < ?', Options::alloc()->time)
            ->where('table.contents.password IS NULL OR table.contents.password = ?', '')
            ->group('table.relationships.mid');
        $counts = array_column($db->fetchAll($query), 'total', 'mid');
    }
    if (!isset($cache[$type])) {
        $rows = $type === 'categories' ? \Widget\Metas\Category\Rows::alloc() : \Widget\Metas\Tag\Cloud::alloc();
        $cache[$type] = [];
        while ($rows->next()) {
            if (!isset($counts[$rows->mid])) continue;
            $cache[$type][] = ['mid'=>(int)$rows->mid,'slug'=>$rows->slug,'title'=>$rows->name,'url'=>$rows->permalink,'count'=>(int)$counts[$rows->mid]];
        }
    }
    return $cache[$type];
}

function ff_capabilities(): array
{
    static $capabilities;
    if ($capabilities !== null) return $capabilities;
    $plugin = \TypechoPlugin\FireflyCore\Plugin::class;
    if (!isset(Options::alloc()->plugins['activated']['FireflyCore']) || !class_exists($plugin)
        || !is_callable([$plugin, 'capabilities'])) return $capabilities = [];
    $api = $plugin::capabilities();
    return $capabilities = ($api['version'] ?? null) === 1 ? $api : [];
}

function ff_search_url(): string
{
    return ff_capabilities()['search'] ?? '';
}

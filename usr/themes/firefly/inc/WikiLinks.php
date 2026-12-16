<?php
namespace FireflyTheme;

use Typecho\Db;
use Widget\Contents\From;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class WikiLinks
{
    private string $prefix;
    private array $tokens = [];
    private array $slugs = [];
    private array $posts = [];
    private array $entryPaths = [];
    private ?array $paths = null;

    public function __construct()
    {
        $this->prefix = 'FFWiki'.bin2hex(random_bytes(8)).'X';
    }

    public static function anchor(string $heading): string
    {
        $text = preg_replace('/[^\p{L}\p{N}\s_-]/u', '', mb_strtolower(trim($heading), 'UTF-8'));
        return preg_replace('/\s+/u', '-', $text) ?: ($text === '0' ? '0' : 'section');
    }

    private static function normalizePath(string $value): string
    {
        $path = str_replace('\\','/',trim($value));
        $path = preg_replace('~^\.?/|/+$~', '', $path);
        $path = preg_replace('~\.(?:md|mdx|markdown)$~i','',$path);
        $segments = array_values(array_filter(explode('/',$path),static fn($part)=>$part!==''));
        if (in_array('.',$segments,true) || in_array('..',$segments,true)) return '';
        if (($segments[0] ?? null)==='posts') array_shift($segments);
        return implode('/',$segments);
    }

    public function inline(string $text): string
    {
        return preg_replace_callback('~<(?:[^>"\']|"[^"]*"|\'[^\']*\')+>(*SKIP)(*F)|(?<!!)\[\[([^\[\]<>\r\n]{1,500})\]\]~u', function ($match) {
            $token = $this->prefix.count($this->tokens).'X';
            $source = str_replace($this->prefix.'SlashX','\\',$match[1]);
            $this->tokens[$token] = html_entity_decode($source, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            return $token;
        }, $text);
    }

    public function protectLinkLabels(string $line): string
    {
        if (!str_contains($line, '[[')) return $line;
        // HyperDown cannot read a Markdown link label that contains unescaped Wiki brackets.
        $pattern = <<<'REGEX'
~
  (\x60+).+?\1(*SKIP)(*F)
| <(?:"[^"]*"|'[^']*'|[^"'<>])*+>(*SKIP)(*F)
| (?<!\\)(!?\[)((?:\[\[[^\[\]<>\r\n]{1,500}\]\]|\\.|[^\[\]\\\r\n])++)(?=\](?:\(|\[[^\]\r\n]*\]))
~ux
REGEX;
        return preg_replace_callback($pattern, fn($match)=>$match[2].$this->inline($match[3]), $line) ?? $line;
    }

    public function protectPathSeparators(string $line): string
    {
        if (!str_contains($line,'\\')) return $line;
        // HyperDown holds backslash escapes until after the Wiki link parser runs.
        $pattern = <<<'REGEX'
~(\x60+).+?\1(*SKIP)(*F)|<(?:"[^"]*"|'[^']*'|[^"'<>])*+>(*SKIP)(*F)|(?<![!\\])\[\[([^\[\]<>#|\r\n]{1,500})([#|][^\[\]<>\r\n]{0,500})?\]\]~u
REGEX;
        return preg_replace_callback($pattern,
            fn($match)=>'[['.str_replace('\\',$this->prefix.'SlashX',$match[2]).($match[3] ?? '').']]', $line);
    }

    private function published()
    {
        return Db::get()->select('table.contents.cid')->from('table.contents')
            ->where('table.contents.type = ?', 'post')->where('table.contents.status = ?', 'publish')
            ->where('table.contents.password IS NULL OR table.contents.password = ?', '')
            ->where('table.contents.created < ?', Options::alloc()->time);
    }

    private function lookup(string $target)
    {
        if (array_key_exists($target, $this->posts)) return $this->posts[$target];
        $db = Db::get();
        $ids = $this->slugs[$target] ?? [];
        if (!$ids) {
            if ($this->paths === null) {
                $this->paths = ['exact'=>[], 'name'=>[]];
                $paths = $db->fetchAll($this->published()->select('table.contents.cid','p.str_value AS path')
                    ->join('table.fields AS p', 'p.cid = table.contents.cid')->where('p.name = ?', 'ff_wiki_path')
                    ->where('p.str_value <> ?', ''));
                foreach ($paths as $row) {
                    $path = self::normalizePath($row['path']);
                    if ($path === '') continue;
                    $this->entryPaths[$row['cid']] = $path;
                    $this->paths['exact'][$path][] = $row['cid'];
                    $this->paths['name'][basename($path)][] = $row['cid'];
                }
            }
            $ids = $this->paths['exact'][$target] ?? $this->paths['exact'][$target.'/index']
                ?? $this->paths['name'][$target] ?? [];
        }
        $entry = null;
        if (count($ids) === 1) {
            $row = From::allocWithAlias('ff-wiki-'.(int)$ids[0], ['cid'=>(int)$ids[0]]);
            if ($row->have() && $row->type === 'post' && $row->status === 'publish'
                && (string)$row->password === '' && $row->created < Options::alloc()->time) $entry = $row;
        }
        return $this->posts[$target] = $entry;
    }

    public function finish(string $html): string
    {
        if (!$this->tokens) return str_replace($this->prefix.'SlashX','\\',$html);
        $targets = [];
        foreach ($this->tokens as $source) {
            $target = self::normalizePath(preg_split('~[#|]~', $source, 2)[0]);
            if ($target !== '') {
                $targets[$target] = true;
                $targets[rawurlencode($target)] = true;
            }
        }
        foreach (array_chunk(array_keys($targets), 200) as $batch) {
            $query = $this->published()->select('table.contents.cid','table.contents.slug')->where('table.contents.slug IN ?', $batch);
            foreach (Db::get()->fetchAll($query) as $row) {
                foreach (array_unique([$row['slug'], rawurldecode($row['slug'])]) as $slug) $this->slugs[$slug][] = $row['cid'];
            }
        }
        $tokenPattern = $this->prefix.'\d+X';
        $protected = <<<'REGEX'
~<!--.*?-->|<(a|code|pre|script|style|textarea)(?=[\s/>])(?:"[^"]*"|'[^']*'|[^"'<>])*+>.*?</\1\s*>|<(?:"[^"]*"|'[^']*'|[^"'<>])*+>~is
REGEX;
        // Restore literal Wiki syntax inside existing links, code and HTML attributes.
        $html = preg_replace_callback($protected, fn($fragment)=>preg_replace_callback("~$tokenPattern~",
            fn($match)=>ff_e('[['.$this->tokens[$match[0]].']]'), $fragment[0]), $html) ?? $html;
        $html = preg_replace_callback("~<p>($tokenPattern)</p>|($tokenPattern)~", function ($match) {
            $standalone = !empty($match[1]);
            $source = $this->tokens[$standalone ? $match[1] : $match[2]];
            [$address, $alias] = array_pad(explode('|', $source, 2), 2, '');
            [$page, $section] = array_map('trim', array_pad(explode('#', $address, 2), 2, ''));
            $target = self::normalizePath($page);
            $alias = trim($alias);
            $entry = $target !== '' ? $this->lookup($target) : null;
            $path = $entry ? ($this->entryPaths[$entry->cid] ?? self::normalizePath(ff_field($entry,'ff_wiki_path'))) : '';
            if (in_array($alias,[trim($address),$target,basename($target),$path,basename($path)],true)) $alias = '';
            $url = $entry ? $entry->permalink : '';
            $anchor = $section !== '' ? '#'.rawurlencode(self::anchor($section)) : '';
            if ((!$entry && $page !== '') || (!$url && !$anchor)) {
                $link = ff_e('[['.$source.']]');
            } else {
                $label = ff_e($alias !== '' ? $alias : ($entry ? $entry->title.($section !== '' ? '#'.$section : '') : $section));
                if ($standalone && $entry && $anchor === '') return $this->card($entry, $label);
                $link = '<a class="ff-wiki-link" href="'.ff_e($url.$anchor).'">'.$label.'</a>';
            }
            return $standalone ? '<p>'.$link.'</p>' : $link;
        }, $html);
        return str_replace($this->prefix.'SlashX','\\',$html);
    }

    private function card($entry, string $label): string
    {
        $date = ff_e($entry->date->format('Y-m-d'));
        $meta = '<time class="wlc-date" datetime="'.$date.'">'.$date.'</time>';
        foreach ($entry->categories as $category) $meta .= '<span class="wlc-category">'.ff_e($category['name']).'</span>';
        $tags = '';
        foreach (ff_post_tags($entry) as $tag) $tags .= '<span class="wlc-tag">#'.ff_e($tag['name']).'</span>';
        if ($tags !== '') $meta .= '<span class="wlc-tags">'.$tags.'</span>';
        $cover = Cover::sources($entry);
        $image = $cover ? '<span class="wlc-cover">'.Cover::image($cover,'','lazy',$entry).'</span>' : '';
        $summary = ff_excerpt($entry);
        $description = $summary === '' ? '' : '<span class="wlc-description">'.ff_e($summary).'</span>';
        return '<a class="card-wiki-link ff-wiki-card" href="'.ff_e($entry->permalink).'"><span class="wlc-info"><strong class="wlc-title">'.$label
            .'</strong>'.$description.'<span class="wlc-meta">'.$meta
            .'</span></span>'.$image.'</a>';
    }
}

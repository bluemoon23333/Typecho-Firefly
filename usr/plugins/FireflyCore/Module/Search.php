<?php
namespace TypechoPlugin\FireflyCore\Module;

use Typecho\Db;
use Typecho\Db\Query;
use Typecho\Common;
use Typecho\Plugin;
use Typecho\Router;
use Typecho\Widget;
use Utils\Markdown;
use Widget\Contents\From;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

class Search extends Widget
{
    public const PAGE_SIZE = 10;
    public const MAX_PAGE = 1000;
    // Keep the same character ranges in PHP and the three SQL regular-expression engines.
    private const PREFIX_CHARS = "a-zA-Z0-9À-ÖØ-öø-ɏЀ-ԯḀ-ỿ\u{0300}-\u{036f}"
        ."\u{1100}-\u{11FF}\u{3131}-\u{318E}\u{A960}-\u{A97F}\u{AC00}-\u{D7A3}\u{D7B0}-\u{D7FF}";
    private const PREFIX_BOUNDARY = '(^|[^'.self::PREFIX_CHARS.'])';
    private const PREFIX_END = '($|[^'.self::PREFIX_CHARS.'])';
    private const PREFIX_TOKEN = '[\p{Latin}\p{Cyrillic}\p{Hangul}\p{Nd}][\p{Latin}\p{Cyrillic}\p{Hangul}\p{Nd}\p{M}]*';
    private const PHRASE_SPACE = "[[:space:]\u{3000}\u{00A0}]";
    private const PHRASE_SEPARATOR = "[[:space:]\u{3000}\u{00A0}\"`,.;:!?()]";
    private const PHRASE_SOURCE_MARKUP = '<(?:"[^"]*"|\'[^\']*\'|[^<>"\'])*>'
        .'|\]\([^)\r\n]*\)|\]\[[^\]\r\n]*\]|[*_\x7e]'
        .'|&(?:nbsp|ensp|emsp|thinsp|#0*(?:32|160)|#[xX]0*(?:20|[aA]0));';
    private const INLINE_WORD_MARKUP = '(?:'.self::PHRASE_SOURCE_MARKUP.'|\\[|\\x60)*';

    public function respond()
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        if (Options::alloc()->theme !== 'firefly') {
            $this->response->setStatus(404);
            $this->response->throwJson(['error'=>'inactive-theme']);
        }
        if (!$this->request->isGet()) {
            $this->response->setStatus(405)->setHeader('Allow','GET');
            $this->response->throwJson(['error'=>'method']);
        }
        $query = $this->request->get('q', '');
        $page = filter_var($this->request->get('page', 1), FILTER_VALIDATE_INT);
        if (!is_string($query) || mb_strlen($query) > 80 || !$page || $page < 1 || $page > self::MAX_PAGE) {
            $this->response->setStatus(400);
            $this->response->throwJson(['error'=>'input']);
        }
        if (!self::takeSlot()) {
            $this->response->setStatus(429)->setHeader('Retry-After','60');
            $this->response->throwJson(['error'=>'rate']);
        }
        $this->response->throwJson(self::findPublic(trim($query), $page));
    }

    public function submit()
    {
        $options = Options::alloc();
        if ($options->theme !== 'firefly') {
            $this->response->setStatus(404);
            $this->response->throwJson(['error'=>'inactive-theme']);
        }
        if (!$this->request->isPost()) {
            $this->response->setStatus(405)->setHeader('Allow','POST');
            $this->response->throwJson(['error'=>'method']);
        }
        $query = $this->request->get('s','');
        if (!is_string($query) || mb_strlen($query) > 80) {
            $this->response->setStatus(400);
            $this->response->throwJson(['error'=>'input']);
        }
        $query = trim($query);
        if ($query === '') $this->response->redirect($options->siteUrl);
        // Typecho's canonical search route removes spaces from the path.
        $slug = str_replace(' ','',Common::filterSearchQuery($query)) ?: 'query';
        if (!mb_check_encoding($slug,'UTF-8')) $slug = 'query';
        $url = Router::url('search',['keywords'=>urlencode($slug)],$options->index);
        if ($slug !== $query) {
            $url .= '?'.http_build_query(['ffQuery'=>$query],'','&',PHP_QUERY_RFC3986);
        }
        $this->response->redirect($url);
    }

    // Fixed number of slots per installation. Concurrent requests share the same lock.
    private static function takeSlot(): bool
    {
        $site = substr(hash('sha256', __TYPECHO_ROOT_DIR__), 0, 16);
        $bucket = substr(hash('sha256', $_SERVER['REMOTE_ADDR'] ?? 'local'), 0, 3);
        $file = @fopen(sys_get_temp_dir() . '/ff-search-' . $site . '-' . $bucket, 'c+');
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

    private static function words(string $query): array
    {
        $words = explode(' ',$query);
        $singleWord = count($words) === 1;
        $parts = [];
        foreach ($words as $word) {
            if (preg_match('/^(?=.*[\p{Hiragana}\p{Katakana}])[\p{Han}\p{Hiragana}\p{Katakana}ー々]+$/uD',$word)) {
                array_push($parts,...self::dictionaryWords($word,'ja'));
            } elseif ($singleWord && preg_match('/^\p{Han}{4,}$/uD',$word)) {
                $locale = Options::alloc()->ffLocale === 'ja' ? 'ja' : 'zh';
                array_push($parts,...self::dictionaryWords($word,$locale));
            } elseif (preg_match('/^(?=.*\p{Han})(?=.*\p{Latin})[\p{Han}\p{Latin}\p{Nd}]+$/uD',$word)) {
                preg_match_all('/\p{Han}+|[\p{Latin}\p{Nd}]+/u',$word,$matches);
                array_push($parts,...$matches[0]);
            } else {
                $parts[] = $word;
            }
        }
        return array_values(array_unique($parts));
    }

    private static function dictionaryWords(string $word, string $locale): array
    {
        if (class_exists(\IntlBreakIterator::class)) {
            $iterator = \IntlBreakIterator::createWordInstance($locale);
            if ($iterator && $iterator->setText($word)) return iterator_to_array($iterator->getPartsIterator(),false);
        }
        if ($locale !== 'ja') return [$word];
        // Preserve inflected forms such as 新しい and separate common particles between nouns.
        $separated = preg_replace('/(?<=[\p{Han}\p{Katakana}])([のをがにへともでや])(?=[\p{Han}\p{Katakana}])/u',' $1 ',$word);
        return preg_split('/ +|(?<=\p{Hiragana})(?=[\p{Han}\p{Katakana}])|(?<=\p{Katakana})(?=\p{Han})/u',
            $separated ?? $word, -1, PREG_SPLIT_NO_EMPTY) ?: [$word];
    }

    private static function normalizedPhrase(string $query): string
    {
        $query = preg_replace('/^\((.+)\)$/uD','$1',trim($query));
        // Keep punctuation inside technical literals such as a,b, file_name, and HTTP query strings.
        $separators = '[\s\p{Z}、，。．；：？！「」『』《》〈〉【】〔〕（）“”"`]'
            .'|[,;](?=[\s\p{Z}])|(?<=[\s\p{Z}])[,;]'
            .'|(?<=\p{Han})[,;](?=\p{Han})'
            .'|(?<=[\p{L}\p{Nd}])(?:[!:]|\?(?![\p{L}\p{Nd}_-]+=))(?=[\p{L}\p{Nd}\s\p{Z}]|$)'
            .'|(?<=[\p{L}\p{Nd}])\.(?=[\s\p{Z}]|$)';
        $phrase = trim((string)preg_replace('~(?:'.$separators.')+~u',' ',$query ?? ''));
        return preg_replace_callback('/\S+/u',static function (array $token): string {
            $word = $token[0];
            return preg_match('~^[\p{Latin}\p{Nd}]+(?:[./\p{Pd}][\p{Latin}\p{Nd}]+)+$~uD',$word)
                ? preg_replace('~[./\p{Pd}]~u',' ',$word) : $word;
        },$phrase) ?? '';
    }

    private static function registerSqliteFunction(Db $db, string $name, callable $function): bool
    {
        $connection = $db->selectDb(Db::READ);
        if ($connection instanceof \SQLite3 || $connection instanceof \Pdo\Sqlite) {
            return $connection->createFunction($name,$function,2);
        }
        // Typecho 1.3 opens SQLite through the base PDO class.
        return $connection instanceof \PDO && @$connection->sqliteCreateFunction($name,$function,2);
    }

    private static function registerSqliteUnicodeLookup(Db $db, string $query): bool
    {
        if (!preg_match('/(?=[^\x00-\x7F])[\p{Lu}\p{Ll}\p{Lt}]/u',$query)) return false;
        return self::registerSqliteFunction($db,'FF_TEXT_POSITION',static function (?string $text, string $word): ?int {
            if ($text === null) return null;
            $offset = mb_stripos($text,$word,0,'UTF-8');
            return $offset === false ? 0 : $offset+1;
        });
    }

    private static function positionLookup(Db $db, string $query): string
    {
        $adapter = strtolower($db->getAdapterName());
        return match (true) {
            str_contains($adapter,'sqlite') => self::registerSqliteUnicodeLookup($db,$query)
                ? 'FF_TEXT_POSITION(%1$s, %2$s)' : 'INSTR(LOWER(%1$s), LOWER(%2$s))',
            str_contains($adapter,'pgsql') => 'STRPOS(LOWER(%1$s), LOWER(%2$s))',
            // MySQL's LOCATE uses the column collation and treats wildcard characters literally.
            default => 'LOCATE(%2$s, %1$s)',
        };
    }

    private static function isPrefixWord(string $word): bool
    {
        return preg_match('/^'.self::PREFIX_TOKEN.'$/uD',$word) === 1;
    }

    private static function foldedWord(string $word): string
    {
        static $groups, $folds, $patterns = [];
        if (isset($patterns[$word])) return $patterns[$word];
        if ($groups === null) {
            $groups = $folds = [];
            $file = Options::alloc()->themeFile('firefly','assets/collation/compositions.json');
            $compositions = is_file($file) ? json_decode(file_get_contents($file),true) : [];
            foreach ($compositions ?? [] as $decomposed=>$composed) {
                if (!preg_match('/^([\p{Latin}\p{Cyrillic}])\p{M}+$/uD',$decomposed,$parts)) continue;
                $base = mb_strtolower($parts[1],'UTF-8');
                $letter = mb_strtolower($composed,'UTF-8');
                // Some uppercase letters lowercase to a base letter plus a mark.
                if (mb_strlen($letter,'UTF-8')!==1) $letter = $composed;
                $groups[$base][$letter] = $letter;
                $folds[$letter] = $base;
            }
        }
        $normalized = strtr(preg_replace('/\p{M}+/u','',mb_strtolower($word,'UTF-8')),$folds);
        $pattern = '';
        foreach (mb_str_split($normalized,1,'UTF-8') as $letter) {
            // PostgreSQL's C locale only folds ASCII case, so include both forms.
            $variants = [$letter=>true];
            foreach ([$letter,...array_values($groups[$letter] ?? [])] as $variant) {
                $variants[$variant] = true;
                $upper = mb_strtoupper($variant,'UTF-8');
                if (mb_strlen($upper,'UTF-8')===1) $variants[$upper] = true;
            }
            $pattern .= count($variants)===1 ? $letter : '['.implode('',array_keys($variants)).']';
            if (isset($groups[$letter])) $pattern .= "[\u{0300}-\u{036f}]*";
        }
        return $patterns[$word] = $pattern;
    }

    private static function prefixLookup(Db $db): ?string
    {
        $adapter = strtolower($db->getAdapterName());
        if (str_contains($adapter,'sqlite')) {
            $registered = self::registerSqliteFunction($db,'FF_WORD_PREFIX',
                static fn(?string $text,string $pattern): int => (int)preg_match('~'.$pattern.'~iu',$text ?? ''));
            return $registered ? 'FF_WORD_PREFIX(%1$s, %2$s)' : null;
        }
        if (str_contains($adapter,'pgsql')) return '(TEXTREGEXEQ(%1$s, %2$s)::int4)';
        // Parenthesize the pattern so Typecho does not quote REGEXP as a column name.
        return '(LOWER(%1$s) REGEXP(%2$s))';
    }

    private static function terms(string $lookup, array $words, ?string $prefix): array
    {
        return array_map(static function (string $word) use ($prefix,$lookup): array {
            if (!$prefix || !self::isPrefixWord($word)) return [$lookup,$word];
            $folded = self::foldedWord($word);
            $start = self::PREFIX_BOUNDARY.$folded;
            return [$prefix,$start,'^'.$folded.'$',$start.self::PREFIX_END];
        },$words);
    }

    private static function formattedWord(string $word): string
    {
        static $patterns = [];
        $characters = [];
        foreach (mb_str_split($word,1,'UTF-8') as $character) {
            if (!isset($patterns[$character])) {
                $span = [self::foldedWord($character)=>true];
                $forms = array_unique([$character,mb_strtolower($character,'UTF-8'),mb_strtoupper($character,'UTF-8')]);
                foreach ($forms as $form) {
                    if (mb_strlen($form,'UTF-8')!==1) continue;
                    $point = mb_ord($form,'UTF-8');
                    $hex = strtr(dechex($point),['a'=>'[aA]','b'=>'[bB]','c'=>'[cC]','d'=>'[dD]','e'=>'[eE]','f'=>'[fF]']);
                    $span['&#(?:0*'.$point.'|[xX]0*'.$hex.');'] = true;
                    $entity = htmlentities($form,ENT_QUOTES|ENT_HTML5,'UTF-8');
                    if ($entity!==$form) $span[$entity] = true;
                }
                $patterns[$character] = '(?:'.implode('|',array_keys($span)).')';
            }
            $characters[] = $patterns[$character];
        }
        return implode(self::INLINE_WORD_MARKUP,$characters);
    }

    private static function exactPhrasePattern(string $phrase): ?array
    {
        preg_match_all('/\p{Han}|'.self::PREFIX_TOKEN.'/u',$phrase,$matches);
        if (!$matches[0] || implode('',$matches[0])!==str_replace(' ','',$phrase)) return null;
        $pattern = '';
        $source = '';
        $encoded = '';
        $previousWord = false;
        foreach ($matches[0] as $token) {
            $word = self::isPrefixWord($token);
            if ($pattern !== '') {
                // Pagefind allows spacing in a Han phrase but stops at punctuation between Han characters.
                $separator = !$previousWord && !$word ? self::PHRASE_SPACE : self::PHRASE_SEPARATOR;
                $repetition = $previousWord && $word ? '+' : '*';
                $pattern .= $separator.$repetition;
                // Use formatting as a possible separator in source. Render each body hit before accepting it.
                $markup = self::PHRASE_SOURCE_MARKUP.(!$previousWord && !$word ? '|`' : '');
                $source .= '(?:'.$separator.'|'.$markup.')'.$repetition;
                $encoded .= '(?:'.$separator.'|'.$markup.')'.$repetition;
            }
            $literal = $word ? self::foldedWord($token) : $token;
            $pattern .= $literal;
            $source .= $literal;
            $encoded .= self::formattedWord($token);
            $previousWord = $word;
        }
        $start = self::isPrefixWord($matches[0][0]) ? '(?<!['.self::PREFIX_CHARS.'])' : '';
        $end = $previousWord ? '(?!['.self::PREFIX_CHARS.'])' : '';
        return [$start.$pattern.$end,'^'.$pattern.'$', $source!==$pattern ? $start.$source.$end : null,
            $start.$encoded.$end];
    }

    private static function rankedRows(Db $db, Query $base, string $lookup, array $terms, string $phrase, int $offset, int $limit): array
    {
        $pgsql = str_contains(strtolower($db->getAdapterName()),'pgsql');
        $titleHits = [];
        foreach ($terms as [$termLookup,$term]) {
            $position = sprintf($termLookup,'title',$base->quoteValue($term));
            $titleHits[] = $pgsql ? "LEAST(1, COALESCE($position, 0))" : "(COALESCE($position, 0) > 0)";
        }
        $complete = $base->quoteValue($phrase);
        $titlePhrase = sprintf($lookup,'title',$complete);
        $bodyPhrase = sprintf($lookup,'text',$complete);
        $base
            ->order("COALESCE($titlePhrase, 0) > 0 AND LENGTH(title) = LENGTH($complete)",Db::SORT_DESC)
            ->order("COALESCE($titlePhrase, 0) > 0",Db::SORT_DESC)
            ->order(implode(' + ',$titleHits),Db::SORT_DESC);
        self::rankPrefixWords($base,$terms,'title');
        self::rankPrefixWords($base,$terms,'text');
        $base->order("COALESCE($bodyPhrase, 0) > 0",Db::SORT_DESC);
        self::rankBodyRelevance($db,$base,$terms);
        return $db->fetchAll($base->order('created',Db::SORT_DESC)->order('cid',Db::SORT_DESC)
            ->offset($offset)->limit($limit));
    }

    private static function rankPrefixWords(Query $query, array $terms, string $column, bool $singleTerm = false): ?string
    {
        $wholeHits = $repetitions = $proximity = [];
        $token = '['.self::PREFIX_CHARS.']';
        foreach ($terms as $term) {
            if (!isset($term[3])) continue;
            [$lookup,$start,,$whole] = $term;
            $matches = static fn(string $pattern): string => 'COALESCE('.sprintf($lookup,$column,$query->quoteValue($pattern)).', 0)';
            $full = $matches($whole);
            $wholeHits[] = $full;
            if ($column==='title') {
                // Competing headings can contain two matching words. Keep them distinct from a single long word.
                $repetitions[] = $matches($start.$token.'*.*'.$start);
            }
            // Complete and missing words skip the suffix probes. For a prefix, the first satisfied bound wins.
            $near = ["1 - NULLIF($full, 0)"];
            if (!$singleTerm) $near[] = 'NULLIF('.$matches($start).', 1)';
            foreach ([1=>7,2=>6,3=>5,4=>4,5=>3,6=>2,8=>1] as $length=>$score) {
                $position = $matches($start.$token.'{1,'.$length.'}'.self::PREFIX_END);
                $near[] = "NULLIF($position * $score, 0)";
            }
            $proximity[] = 'COALESCE('.implode(', ',$near).', 0)';
        }
        if (!$wholeHits) return null;
        $wholeScore = implode(' + ',$wholeHits);
        $query->order($wholeScore,Db::SORT_DESC);
        if ($repetitions) $query->order(implode(' + ',$repetitions),Db::SORT_DESC);
        $query->order(implode(' + ',$proximity),Db::SORT_DESC);
        return $wholeScore;
    }

    private static function nativeBodyFrequency(Db $db): bool
    {
        if (!str_contains(strtolower($db->getAdapterName()),'mysql')) return false;
        $connection = $db->selectDb(Db::READ);
        $version = $connection instanceof \PDO ? (string)$connection->getAttribute(\PDO::ATTR_SERVER_VERSION)
            : ($connection instanceof \mysqli ? $connection->server_info : '');
        // MariaDB's REGEXP_INSTR does not take an occurrence argument.
        return !str_contains(strtolower($version),'mariadb') && version_compare($version,'8.0.4','>=');
    }

    private static function rankBodyRelevance(Db $db, Query $query, array $terms, bool $bodyOnly = false): void
    {
        $terms = array_filter($terms,static fn(array $term): bool => isset($term[3]));
        if (!$terms) return;
        $native = self::nativeBodyFrequency($db);
        $frequency = [];
        foreach ($terms as [$lookup,$start]) {
            $matches = static fn(string $pattern): string => 'COALESCE('.sprintf($lookup,'text',$query->quoteValue($pattern)).', 0)';
            // Leave separators unconsumed after a match so adjacent words can both count.
            $hit = $start.'['.self::PREFIX_CHARS.']*';
            $first = $bodyOnly ? '1' : $matches($start);
            if ($native) {
                $pattern = $query->quoteValue($hit);
                $two = "REGEXP_INSTR(text, $pattern, 1, 2) > 0";
                $three = "REGEXP_INSTR(text, $pattern, 1, 3) > 0";
                $frequency[] = "$first + IF($two, 1 + ($three), 0)";
            } else {
                $between = '[[:print:][:space:][:cntrl:]]*';
                $two = $matches($hit.$between.$hit);
                $three = $matches($hit.$between.$hit.$between.$hit);
                $frequency[] = "$first + $two + $three";
            }
        }
        $length = str_contains(strtolower($db->getAdapterName()),'sqlite') ? 'LENGTH(text)' : 'CHAR_LENGTH(text)';
        // Favor repeated hits in a focused passage without letting long lists of repeated words dominate.
        $query->order('('.implode(' + ',$frequency).") / (250.0 + $length)",Db::SORT_DESC);
    }

    private static function singleTermRows(Db $db, Query $base, array $term, string $word, int $offset, int $limit,
        string $bodyCondition, array $bodyArgs): array
    {
        [$lookup,$needle] = $term;
        $titlePosition = sprintf($lookup,'title','?');
        $titles = (clone $base)->where("$titlePosition > 0",$needle);
        $orderedTitles = clone $titles;
        $complete = isset($term[2]) ? sprintf($lookup,'title',$orderedTitles->quoteValue($term[2]))
            : 'LENGTH(title) = LENGTH('.$orderedTitles->quoteValue($word).')';
        $orderedTitles->order($complete,Db::SORT_DESC);
        $wholeTitle = self::rankPrefixWords($orderedTitles,[$term],'title',true);
        if ($wholeTitle !== null) {
            // Keep equally close prefix-only matches in content order across result pages.
            $orderedTitles->order("SUBSTR(slug, 1, LENGTH(slug) * (1 - $wholeTitle))",Db::SORT_ASC);
            // When several headings contain the same word, prefer articles focused on it.
            self::rankBodyRelevance($db,$orderedTitles,[$term]);
        }
        $rows = $db->fetchAll($orderedTitles
            ->order('created',Db::SORT_DESC)->order('cid',Db::SORT_DESC)->offset($offset)->limit($limit));
        if (count($rows) < $limit) {
            $titleCount = $offset && !$rows ? (int)$db->fetchObject((clone $titles)->select(['COUNT(*)'=>'total']))->total : $offset;
            $body = $base->where("$titlePosition = 0",$needle)->where($bodyCondition,...$bodyArgs);
            $wholeBody = self::rankPrefixWords($body,[$term],'text',true);
            self::rankBodyRelevance($db,$body,[$term],true);
            if ($wholeBody !== null) $body->order("SUBSTR(slug, 1, LENGTH(slug) * (1 - $wholeBody))",Db::SORT_ASC);
            $body->order('created',Db::SORT_DESC)->order('cid',Db::SORT_DESC)
                ->offset(max(0,$offset-$titleCount))->limit($limit-count($rows));
            $rows = array_merge($rows,$db->fetchAll($body));
        }
        return $rows;
    }

    private static function termPattern(string $word): string
    {
        return self::isPrefixWord($word)
            ? '(?<!['.self::PREFIX_CHARS.'])'.self::foldedWord($word).'['.self::PREFIX_CHARS.']*'
            : preg_quote($word,'~');
    }

    private static function visibleText(string $html): string
    {
        $html = preg_replace('~<(script|style|template)\b[^>]*>.*?</\1\s*>~is',' ',$html);
        // Pagefind joins adjacent table headers, including when Markdown puts each header on its own line.
        $html = preg_replace('~(?<=</th>)\s+(?=<th\b)~i','',$html);
        $html = preg_replace('~</(?:p|div|li|pre|h[1-6]|blockquote|section|td|tr)>|<br\b[^>]*>~i',' ',$html);
        return trim(preg_replace('/[\s\p{Z}]+/u',' ',html_entity_decode(strip_tags($html),ENT_QUOTES|ENT_HTML5,'UTF-8')));
    }

    private static function sourceMarkup(string $entityFilter): array
    {
        return [
            'REPLACE(text, ?, ?) LIKE ? OR text LIKE ? OR text LIKE ? OR LENGTH(REPLACE(text, ?, ?)) < LENGTH(text)'
                .' OR text LIKE ? OR text LIKE ? OR text LIKE ?',
            ['<!--markdown-->','','%<%','%[%','%*%','_','','%~%','%`%',$entityFilter],
        ];
    }

    private static function hasBodyFilters(): bool
    {
        $handles = Plugin::export()['handles'];
        foreach (['Widget_Abstract_Contents','Widget_Base_Contents'] as $widget) {
            foreach (['content','contentEx','markdown','autoP'] as $filter) {
                if (!empty($handles[$widget.':'.$filter])) return true;
            }
        }
        return false;
    }

    private static function renderSearchBody(int $cid, string $source, array $disabled, bool $filtered): string
    {
        if ($filtered) {
            $entry = self::publicEntry($cid,$disabled);
            $html = $entry ? (string)$entry->content : '';
            From::destroy('ff-public-'.$cid);
            return $html;
        }
        $marker = '<!--markdown-->';
        return str_starts_with($source,$marker) ? Markdown::convert(substr($source,strlen($marker))) : $source;
    }

    private static function reviewBodyMatches(Db $db, Query $matches, ?array $plain, array $terms, array $patterns,
        array $sources, array $disabled, string $entityFilter, bool $verifyPhrase, bool $filtered): array
    {
        $marker = '<!--markdown-->';
        $patterns = array_map(static fn(string $pattern): string => '~'.$pattern.'~iu',$patterns);
        $sourcePatterns = array_map(static fn(string $pattern): string => '~'.$pattern.'~iu',$sources);
        $markup = (clone $matches)->select('cid','title','text');
        if ($plain) {
            [$condition,$args] = $plain;
            $bindings = array_map([$markup,'quoteValue'],$args);
            $predicate = vsprintf(str_replace('?','%s',$condition),$bindings);
            // Compare with the plain query in the same database row and collation.
            $cast = str_contains(strtolower($db->getAdapterName()),'pgsql') ? '::int4' : '';
            $markup->select('cid','title','text',["($predicate)$cast"=>'plain_match']);
        }
        [$markupCondition,$markupArgs] = self::sourceMarkup($verifyPhrase ? '%&%' : $entityFilter);
        if (!$verifyPhrase) {
            $markupCondition .= ' OR text LIKE ?';
            $markupArgs[] = '%|%-%|%';
            if (array_filter($patterns,static fn(string $pattern): bool => preg_match($pattern,$marker) === 1)) {
                $markupCondition .= ' OR text LIKE ?';
                $markupArgs[] = '%'.$marker.'%';
            }
        }
        $markup->where($markupCondition,...$markupArgs);
        $missingTitle = [];
        foreach ($terms as [$lookup,$term]) {
            $position = sprintf($lookup,'title',$markup->quoteValue($term));
            $missingTitle[] = "COALESCE($position, 0) = 0";
        }
        $markup->where(implode(' OR ',$missingTitle))->order('cid',Db::SORT_ASC);
        $excluded = $additional = [];
        $last = 0;
        do {
            $rows = $db->fetchAll((clone $markup)->where('cid > ?',$last)->limit(100));
            foreach ($rows as $row) {
                ['cid'=>$cid,'title'=>$title,'text'=>$source] = $row;
                $last = (int)$cid;
                if ($plain && !(int)$row['plain_match']) $additional[] = $last;
                // Preserve matches understood only by the database collation.
                $bodyTerms = $verifyPhrase ? $patterns : array_filter($patterns, static fn(string $pattern,int $index): bool =>
                    preg_match($sourcePatterns[$index],$source) === 1 && preg_match($pattern,(string)$title) === 0,
                    ARRAY_FILTER_USE_BOTH);
                if (!$bodyTerms) continue;
                $visible = self::visibleText(self::renderSearchBody($last,$source,$disabled,$filtered));
                foreach ($bodyTerms as $pattern) {
                    $matched = preg_match($pattern,$visible);
                    if ($matched === 0 || ($verifyPhrase && $matched !== 1)) {
                        $excluded[] = $last;
                        break;
                    }
                }
            }
        } while (count($rows) === 100);
        return [$excluded,array_values(array_diff($additional,$excluded))];
    }

    private static function visibleBodyScore(string $body, string $title, array $patterns, array $words): float
    {
        $length = preg_match_all('~\p{Han}|(?:(?!\p{Han})[\p{L}\p{N}\p{M}])+~u',$title.' '.$body);
        // Use a word count for document length so markup and character references carry no cost.
        $lengthPenalty = 0.35 + 1.05 * $length / 100;
        $score = 0.0;
        foreach ($patterns as $i=>$pattern) {
            preg_match_all($pattern,$body,$hits);
            $lengthOfQuery = mb_strlen($words[$i]);
            foreach (array_count_values(array_map('mb_strtolower',$hits[0])) as $word=>$count) {
                $difference = abs(mb_strlen((string)$word)-$lengthOfQuery)+1;
                $frequency = $count * exp(exp(-($difference ** 2)/8)-1);
                $score += $frequency / ($lengthPenalty + $frequency);
            }
        }
        return $score;
    }

    private static function rankRenderedMatches(Db $db, Query $matches, array $patterns, array $words, bool $exact,
        array $disabled, bool $filtered, int $offset, int $limit): array
    {
        $patterns = array_map(static fn(string $pattern): string => '~'.$pattern.'~iu',$patterns);
        // Keep only the ranked window needed for the requested page, even on a large site.
        $best = new class extends \SplPriorityQueue {
            public function compare(mixed $left, mixed $right): int
            {
                return $right[0] <=> $left[0] ?: $right[1] <=> $left[1]
                    ?: strcmp($left[2],$right[2]) ?: $left[3] <=> $right[3];
            }
        };
        $scan = $matches->select('cid','slug','title','text')->order('cid',Db::SORT_ASC)->limit(100);
        $last = $total = 0;
        do {
            $rows = $db->fetchAll((clone $scan)->where('cid > ?',$last));
            foreach ($rows as ['cid'=>$cid,'slug'=>$slug,'title'=>$title,'text'=>$source]) {
                $last = (int)$cid;
                $titleMatches = 0;
                foreach ($patterns as $pattern) $titleMatches += (int)(preg_match($pattern,(string)$title) === 1);
                $score = 0.0;
                if (!$exact) {
                    $visible = self::visibleText(self::renderSearchBody($last,(string)$source,$disabled,$filtered));
                    $score = self::visibleBodyScore($visible,(string)$title,$patterns,$words);
                }
                $best->insert(['cid'=>$last],[$titleMatches,$score,(string)$slug,$last]);
                if ($best->count() > $offset + $limit) $best->extract();
                ++$total;
            }
        } while (count($rows) === 100);
        return [array_slice(array_reverse(iterator_to_array($best,false)),$offset,$limit),$total];
    }

    private static function publicEntry(int $cid, array $disabled): ?From
    {
        // From uses Typecho's directory/category/slug delegates for custom permalinks.
        $entry = From::allocWithAlias('ff-public-'.$cid,['cid'=>$cid]);
        if (!in_array($entry->type,['post','page'],true) || $entry->status !== 'publish'
            || (string)$entry->password !== '' || $entry->created >= Options::alloc()->time
            || ($entry->type === 'page' && in_array($entry->template,$disabled,true))) return null;
        return $entry;
    }

    private static function highlights(string $text,array $patterns): array
    {
        $ranges = [];
        foreach ($patterns as $pattern) {
            preg_match_all('~'.$pattern.'~iu',$text,$matches,PREG_OFFSET_CAPTURE);
            foreach ($matches[0] as [$match,$offset]) {
                $start = mb_strlen(substr($text,0,$offset));
                $ranges[] = [$start,$start+mb_strlen($match)];
            }
        }
        sort($ranges);
        $merged = [];
        foreach ($ranges as [$start,$end]) {
            $last = count($merged)-1;
            if ($last >= 0 && $start < $merged[$last][1]) $merged[$last][1] = max($merged[$last][1],$end);
            else $merged[] = [$start,$end];
        }
        return $merged;
    }

    private static function excerpt(string $title, string $body, array $patterns): string
    {
        $tokenLimit = 20;
        $text = $title === '' ? $body : trim($title.'. '.$body);
        $terms = implode('|',$patterns);
        $pattern = '~(?:'.$terms.')~iu';
        $offsets = [];
        if (class_exists(\IntlBreakIterator::class) && ($iterator = \IntlBreakIterator::createWordInstance())) {
            $iterator->setText($text);
            foreach ($iterator->getPartsIterator(\IntlPartsIterator::KEY_LEFT) as $offset=>$part) {
                if (trim($part) !== '') $offsets[] = $offset;
            }
        } else {
            preg_match_all('/\p{Han}|[^\p{Han}\p{P}\p{Z}\s]+|\p{P}/u',$text,$matches,PREG_OFFSET_CAPTURE);
            $offsets = array_column($matches[0],1);
        }
        if (count($offsets) <= $tokenLimit) return self::limitExcerpt($text,$pattern);

        preg_match_all($pattern,$text,$matches,PREG_OFFSET_CAPTURE);
        $weights = [];
        $token = 0;
        $titleEnd = strlen($title);
        foreach ($matches[0] as [,$offset]) {
            while (isset($offsets[$token+1]) && $offsets[$token+1] <= $offset) ++$token;
            // Firefly indexes the article heading with weight 10.
            $weights[$token] = ($weights[$token] ?? 0) + ($offset < $titleEnd ? 10 : 1);
        }
        $first = $weights ? self::mostRelevantWindow($weights,count($offsets),$tokenLimit) : 0;
        // Avoid starting a body excerpt with the separator added after the heading.
        if ($title !== '' && $offsets[$first] === $titleEnd) ++$first;
        $end = $offsets[$first+$tokenLimit] ?? strlen($text);
        return self::limitExcerpt(substr($text,$offsets[$first],$end-$offsets[$first]),$pattern);
    }

    private static function limitExcerpt(string $text, string $pattern): string
    {
        $limit = 128;
        if (mb_strlen($text) <= $limit) return $text;
        $excerpt = mb_substr($text,0,$limit);
        if (!preg_match($pattern,$excerpt) && preg_match($pattern,$text,$match,PREG_OFFSET_CAPTURE)) {
            $position = mb_strlen(substr($text,0,$match[0][1]));
            $excerpt = mb_substr($text,max(0,$position-36),$limit);
        }
        return rtrim($excerpt);
    }

    private static function mostRelevantWindow(array $weights, int $tokenCount, int $length): int
    {
        $score = 0;
        for ($i=0; $i<$length; ++$i) $score += $weights[$i] ?? 0;
        $best = $score;
        $first = $last = 0;
        for ($start=1; $start+$length<=$tokenCount; ++$start) {
            $score += ($weights[$start+$length-1] ?? 0) - ($weights[$start-1] ?? 0);
            if ($score > $best) {
                $best = $score;
                $first = $last = $start;
            } elseif ($score === $best && $start === $last + 1) {
                $last = $start;
            }
        }
        return intdiv($first+$last,2);
    }

    public static function findPublic(string $query, int $page): array
    {
        $empty = ['items'=>[], 'next'=>false, 'total'=>0];
        if ($query === '' || mb_strlen($query) > 80 || $page < 1 || $page > self::MAX_PAGE) return $empty;
        $exact = preg_match('/^\s*".+"\s*$/uD',$query) === 1;
        $phrase = self::normalizedPhrase($query);
        if ($phrase === '') return $empty;
        $words = $exact ? [$phrase] : self::words($phrase);
        $db = Db::get();
        $base = $db->select('cid')
            ->from('table.contents')->where('type IN ?', ['post','page'])
            ->where('status = ?', 'publish')->where('created < ?', Options::alloc()->time)
            ->where('password IS NULL OR password = ?', '');
        $disabled = PageSettings::disabled();
        if ($disabled) $base->where('type <> ? OR template IS NULL OR template NOT IN ?', 'page', $disabled);
        $matches = clone $base;
        $lookup = self::positionLookup($db,$query);
        $patterns = array_map([self::class,'termPattern'],$words);
        $titlePatterns = array_values(array_unique([self::termPattern($phrase),...$patterns]));
        $bodyPhrase = null;
        $formattedPatterns = [];
        // ASCII words can only need numeric references. Skip unrelated entities such as &amp;.
        $entityFilter = preg_match('/[^\x00-\x7f]/',$phrase) ? '%&%;%' : '%&#%;%';
        $regex = self::prefixLookup($db);
        if ($exact) {
            $parts = self::exactPhrasePattern($phrase);
            if ($parts && $regex) {
                [$pattern,$fullHeading,$bodyPhrase,$formattedPatterns[0]] = $parts;
                $titlePatterns = $patterns = [$pattern];
                $terms = [[$regex,$pattern,$fullHeading]];
            } else {
                $terms = [[$lookup,$phrase]];
            }
        } else {
            $terms = self::terms($lookup,$words,$regex);
            if ($regex) {
                foreach ($words as $index=>$word) {
                    if (self::isPrefixWord($word)) {
                        $formattedPatterns[$index] = self::PREFIX_BOUNDARY.self::formattedWord($word);
                    } elseif (preg_match('/^\p{Han}+$/uD',$word)) {
                        $formattedPatterns[$index] = self::formattedWord($word);
                    }
                }
            }
        }
        $sources = $patterns;
        $plainConditions = $plainArgs = $expandedConditions = $expandedArgs = [];
        [$markupCondition,$markupArgs] = self::sourceMarkup($entityFilter);
        foreach ($terms as $index=>[$termLookup,$term]) {
            $titlePosition = sprintf($termLookup,'title','?');
            $textPosition = sprintf($termLookup,'text','?');
            $bodyCondition = $plainBody = "$textPosition > 0";
            $bodyArgs = $plainBodyArgs = [$bodyPhrase ?? $term];
            $plainConditions[] = "($titlePosition > 0 OR $plainBody)";
            array_push($plainArgs,$term,...$plainBodyArgs);
            if (isset($formattedPatterns[$index])) {
                $formattedPosition = sprintf($regex,'text','?');
                $bodyCondition .= " OR (($markupCondition) AND $formattedPosition > 0)";
                $bodyArgs = [...$bodyArgs,...$markupArgs,$formattedPatterns[$index]];
                $sources[$index] = '(?:'.$patterns[$index].'|'.$formattedPatterns[$index].')';
            }
            $expandedConditions[] = "($titlePosition > 0 OR $bodyCondition)";
            array_push($expandedArgs,$term,...$bodyArgs);
        }
        $plainCondition = implode(' AND ',$plainConditions);
        $expandedCondition = implode(' AND ',$expandedConditions);
        $matches->where($expandedCondition,...$expandedArgs);
        $plain = $formattedPatterns ? [$plainCondition,$plainArgs] : null;
        $filtered = self::hasBodyFilters();
        [$excluded,$additional] = self::reviewBodyMatches($db,$matches,$plain,$terms,$patterns,$sources,$disabled,
            $entityFilter,$bodyPhrase !== null,$filtered);
        if ($excluded) $base->where('cid NOT IN ?',$excluded);
        $matches = (clone $base)->where($additional
            ? "($plainCondition) OR (cid IN ? AND ($expandedCondition))" : $plainCondition,
            ...($additional ? [...$plainArgs,$additional,...$expandedArgs] : $plainArgs));
        $offset = ($page - 1) * self::PAGE_SIZE;
        $limit = self::PAGE_SIZE + 1;
        if ($additional) {
            // Rank the confirmed set together when markup changes a match the SQL source ranking would see.
            [$rows,$total] = self::rankRenderedMatches($db,$matches,$patterns,$words,$exact,$disabled,$filtered,$offset,$limit);
        } else {
            $rows = count($words) === 1 ? self::singleTermRows($db,$base,$terms[0],$words[0],$offset,$limit,$plainBody,$plainBodyArgs)
                : self::rankedRows($db,clone $matches,$lookup,$terms,$phrase,$offset,$limit);
            $total = count($rows) === $limit || (!$rows && $offset)
                ? (int)$db->fetchObject($matches->select(['COUNT(*)'=>'total']))->total : $offset+count($rows);
        }
        $items = [];
        foreach (array_slice($rows, 0, self::PAGE_SIZE) as $row) {
            $entry = self::publicEntry((int)$row['cid'],$disabled);
            if (!$entry) continue;
            $text = self::visibleText((string)$entry->content);
            $title = (string)$entry->title;
            $summary = self::excerpt($title,$text,$patterns);
            $summaryHighlights = self::highlights($summary,$patterns);
            $items[] = ['title'=>$title, 'permalink'=>$entry->permalink,
                'summary'=>$summary, 'match'=>$summaryHighlights[0][0] ?? null,
                'titleHighlights'=>self::highlights($title,$titlePatterns),
                'summaryHighlights'=>$summaryHighlights];
        }
        return ['items'=>$items, 'next'=>count($rows) > self::PAGE_SIZE && $page < self::MAX_PAGE, 'total'=>$total];
    }
}

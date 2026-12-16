<?php
namespace FireflyTheme;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class PackageCommands
{
    private const MANAGERS = ['pnpm','yarn','bun'];
    private const ADD_FLAGS = [
        '-D'=>['-D','-D','-D'], '--save-dev'=>['--save-dev','--dev','--dev'],
        '-E'=>['-E','-E','-E'], '--save-exact'=>['--save-exact','--exact','--exact'],
        '-O'=>['-O','-O','--optional'], '--save-optional'=>['--save-optional','--optional','--optional'],
    ];

    // Recognize quoted words and shell separators. Other shell constructs use their original listing.
    private const TOKENS = <<<'REGEX'
~\G(?:
    (?<separator>\n|&&|\|\||[;|])
  | (?<comment>\#[^\n]*)
  | [\t ]+
  | (?<word>(?:
        '[^'\n]*'
      | "(?:\\[^\n]|(?!\$\()[^"\\`\n])*"
      | \\[^\n]
      | [^\s'"\\`;&|<>(){}]+
    )+)
)~x
REGEX;

    public static function variants(string $source): array
    {
        if (!str_contains($source,'npm') && !str_contains($source,'npx')) return [];
        if (!preg_match_all(self::TOKENS,$source,$tokens,PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL)) return [];
        [$last,$offset] = end($tokens)[0];
        if ($offset+strlen($last)!==strlen($source)) return [];

        $words = $edits = [];
        foreach ($tokens as $token) {
            if ($token['word'][0]!==null) $words[] = $token['word'];
            elseif ($token['separator'][0]!==null || $token['comment'][0]!==null) {
                array_push($edits,...self::command($words));
                $words = [];
            }
        }
        array_push($edits,...self::command($words));
        if (!$edits) return [];

        $variants = ['npm'=>$source];
        foreach (self::MANAGERS as $index=>$manager) {
            $text = '';
            $cursor = 0;
            foreach ($edits as [$start,$end,$replacements]) {
                $text .= substr($source,$cursor,$start-$cursor).$replacements[$index];
                $cursor = $end;
            }
            $variants[$manager] = $text.substr($source,$cursor);
        }
        return $variants;
    }

    private static function command(array $words): array
    {
        if (count($words)<2) return [];
        [[$program,$start],[$verb,$verbStart]] = $words;
        $end = $verbStart+strlen($verb);
        if ($program==='npx' && !self::flag($verb)) {
            return [[$start,$start+3,['pnpm dlx','yarn dlx','bunx']]];
        }
        if ($program!=='npm') return [];
        $arguments = array_slice($words,2);

        if ($verb==='ci' && !$arguments) {
            return [[$start,$end,['pnpm install --frozen-lockfile','yarn install --immutable','bun install --frozen-lockfile']]];
        }
        if (in_array($verb,['install','i'],true)) {
            return self::install($start,$end,$arguments);
        }
        if ($verb==='run') {
            return self::run($start,$end,$arguments);
        }
        if (!in_array($verb,['rm','remove','uninstall'],true) || !$arguments) return [];
        foreach ($arguments as [$word]) if (self::flag($word)) return [];
        return [self::verb($start,$end,'remove')];
    }

    private static function install(int $start, int $end, array $arguments): array
    {
        if (!$arguments) return [self::verb($start,$end,'install')];
        $hasPackage = false;
        $flags = [];
        foreach ($arguments as [$word,$offset]) {
            if (!self::flag($word)) {
                $hasPackage = true;
                continue;
            }
            if (!isset(self::ADD_FLAGS[$word])) return [];
            $flags[] = [$offset,$offset+strlen($word),self::ADD_FLAGS[$word]];
        }
        return $hasPackage ? [self::verb($start,$end,'add'),...$flags] : [];
    }

    private static function run(int $start, int $end, array $arguments): array
    {
        if (!$arguments || self::flag($arguments[0][0])) return [];
        $edits = [self::verb($start,$end,'run')];
        $previous = array_shift($arguments);
        foreach ($arguments as [$word,$offset]) {
            if ($word==='--') {
                $edits[] = [$previous[1]+strlen($previous[0]),$offset+2,['','','']];
                return $edits;
            }
            if (self::flag($word)) return [];
            $previous = [$word,$offset];
        }
        return $edits;
    }

    private static function flag(string $word): bool
    {
        return str_starts_with(ltrim($word,"'\""),'-');
    }

    private static function verb(int $start, int $end, string $verb): array
    {
        return [$start,$end,array_map(static fn($manager)=>$manager.' '.$verb,self::MANAGERS)];
    }
}

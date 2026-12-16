<?php
namespace FireflyTheme;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class CodeGroups
{
    public static function attributes(string $source): array
    {
        preg_match_all('~(?:^|\s)([a-zA-Z][\w-]*)=(?:"([^"]*)"|\'([^\']*)\'|\[([^\]]*)\]|([^\s]+))~u', $source, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        $attrs = [];
        foreach ($matches as $match) {
            $attrs[$match[1]] = $match[2] ?? $match[3] ?? $match[4] ?? $match[5];
        }
        return $attrs;
    }

    public static function start(array $attrs): string
    {
        $orientation = ($attrs['orientation'] ?? '') === 'vertical' ? 'vertical' : 'horizontal';
        $default = isset($attrs['default']) ? ' data-default="'.ff_e($attrs['default']).'"' : '';
        return '<div class="ff-code-group" data-orientation="'.$orientation.'" data-label="'.ff_e($attrs['label'] ?? ff_t('codeGroup'))
            .'" data-sync="'.ff_e($attrs['sync'] ?? '').'" data-persist="'.ff_e($attrs['persist'] ?? '')
            .'"'.$default.'>';
    }

    public static function panel(string $label, string $value): string
    {
        $label = strtr($label, [':package:'=>'📦', ':yarn:'=>'🧶']);
        return '<div class="ff-code-panel" data-value="'.ff_e($value).'"><div class="ff-panel-label">'.ff_e($label).'</div>';
    }

    /** Split only native prose blocks. Fenced examples and raw block HTML keep their own parser. */
    public static function decorate(array $blocks, array $lines): array
    {
        $parts = $markers = $ends = $stack = [];
        foreach ($blocks as $block) {
            [$type, $from, $to] = $block;
            if ($type !== 'normal') {
                $parts[] = $block;
                continue;
            }
            $start = $from;
            for ($line = $from; $line <= $to; $line++) {
                if (!preg_match('~^ {0,3}(:{3,})(?:[ \t]+(code-group|code-tab)\b(.*)|\s*(note|tip|important|warning|caution|abstract|summary|tldr|info|todo|success|check|done|question|help|faq|attention|failure|missing|fail|danger|error|bug|example|quote|cite)(?:\[([^\]]*)\])?)?[ \t]*$~iD', $lines[$line], $match)) continue;
                if ($line > $start) $parts[] = [$type, $start, $line-1, $block[3]];
                $index = count($parts);
                $parts[] = [$type, $line, $line, null];
                $kind = strtolower(($match[2] ?? '') ?: ($match[4] ?? ''));
                $markers[$index] = [$kind, self::attributes($match[3] ?? ''), $match[5] ?? ''];
                if ($kind !== '') {
                    $stack[] = [$index, strlen($match[1])];
                } elseif ($stack && end($stack)[1] === strlen($match[1])) {
                    [$open] = array_pop($stack);
                    $ends[$open] = $index;
                }
                $start = $line + 1;
            }
            if ($start <= $to) $parts[] = [$type, $start, $to, $block[3]];
        }
        foreach ($ends as $open => $close) {
            [$kind, $attrs, $title] = $markers[$open];
            if ($kind === 'code-tab') continue;
            if ($kind === 'code-group') {
                if (!self::decoratePanels($parts, $lines, $markers, $ends, $open, $close, $attrs)) continue;
                $parts[$open][3] = ['html'=>self::start($attrs)];
                $parts[$close][3] = ['html'=>'</div>'];
            } else {
                $parts[$open][3] = ['callout'=>$kind,'title'=>$title];
                $parts[$close][3] = ['html'=>Callouts::definition($kind) ? '</div></div>' : '</blockquote>'];
            }
        }
        return $parts;
    }

    private static function decoratePanels(array &$parts, array $lines, array $markers, array $ends, int $open, int $close, array $attrs): bool
    {
        $panels = [];
        $labels = isset($attrs['labels']) ? array_map('trim', explode(',', $attrs['labels'])) : [];
        $mode = null;
        for ($i = $open+1; $i < $close; $i++) {
            [$type, $first, $last, $meta] = $parts[$i];
            if ($type === 'normal' && !isset($markers[$i])) {
                if (trim(implode("\n", array_slice($lines, $first, $last-$first+1))) === '') continue;
            }
            if ($type === 'code' && $mode !== 'rich') {
                $mode = 'compact';
                [$lang, $options] = CodeFrame::info($meta[1]);
                preg_match('~(?:^|\s)\[([^\]]+)\](?=\s|$)~u', $options, $label);
                $label = ($labels[count($panels)] ?? '') ?: ($label[1] ?? ($lang ?: (string)(count($panels)+1)));
                $panels[] = [$i, $i, $label, $label];
            } elseif (($markers[$i][0] ?? '') === 'code-tab' && isset($ends[$i]) && $ends[$i] < $close && $mode !== 'compact') {
                $mode = 'rich';
                $tab = $markers[$i][1];
                $label = $tab['label'] ?? (string)(count($panels)+1);
                $panels[] = [$i, $ends[$i], $label, $tab['value'] ?? $label];
                $i = $ends[$i];
            } else {
                return false;
            }
        }
        foreach ($panels as [$first, $last, $label, $value]) {
            $panel = self::panel($label, $value);
            if ($mode === 'compact') {
                $parts[$first][3]['panel'] = $panel;
            } else {
                $parts[$first][3] = ['html'=>$panel];
                $parts[$last][3] = ['html'=>'</div>'];
            }
        }
        return (bool)$panels;
    }
}

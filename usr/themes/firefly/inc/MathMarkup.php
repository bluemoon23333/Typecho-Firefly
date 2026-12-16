<?php
namespace FireflyTheme;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class MathMarkup
{
    /** HyperDown has already escaped TeX and isolated inline code at this hook. */
    public static function inline(string $html): string
    {
        if (!str_contains($html, '$')) return $html;
        $pattern = <<<'REGEX'
~(?:<code\b[^>]*>.*?</code>|<!--.*?-->|<(?:[^>"']|"[^"]*"|'[^']*')+>)(*SKIP)(*F)|(?<!\$)(\${1,2})(?![\s$])((?:\\.|[^<$\r\n\\])+?)(?<!\s)\1(?![\d$])~su
REGEX;
        return preg_replace_callback($pattern, static function ($match) {
            $mode = strlen($match[1]) === 2 ? 'display' : 'inline';
            return '<span class="ff-math" data-math="'.$mode.'">'.$match[0].'</span>';
        }, $html) ?? $html;
    }

    public static function block(string $html): string
    {
        return preg_replace('~^<p>(\s*\$\$\s*\n.*?\n\s*\$\$\s*)</p>$~sD', '<div class="ff-math" data-math="display">$1</div>', $html);
    }
}

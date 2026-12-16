<?php
namespace FireflyTheme;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class ImageGrid
{
    public static function blocks(array $blocks, array $lines): array
    {
        $result = [];
        foreach ($blocks as $block) {
            [$type, $from, $to] = $block;
            if ($type !== 'normal' || is_array($block[3])) {
                $result[] = $block;
                continue;
            }
            $open = null;
            $start = $from;
            for ($i = $from; $i <= $to; $i++) {
                $line = trim($lines[$i]);
                if ($line === '[grid]') $open = $i;
                elseif ($line === '[/grid]' && $open !== null) {
                    if ($start < $open) $result[] = [$type, $start, $open-1, $block[3]];
                    $result[] = [$type, $open, $i, ['grid'=>true]];
                    $start = $i+1;
                    $open = null;
                }
            }
            if ($start <= $to) $result[] = [$type, $start, $to, $block[3]];
        }
        return $result;
    }

    public static function render(string $html): string
    {
        // Keep native links intact and fall back to native output for mixed content.
        $item = '~'.FigureMarkup::ITEM.'~i';
        preg_match_all($item, $html, $images, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        $rest = preg_replace($item, '', $html);
        if (!$images || preg_replace('~\[/?grid\]|</?p>|<br\s*/?>|\s+~i', '', $rest) !== '') return $html;
        $grid = '<div class="ff-image-grid" style="--columns:'.min(4, count($images)).'">';
        foreach ($images as $image) $grid .= FigureMarkup::gridItem($image);
        return $grid.'</div>';
    }
}

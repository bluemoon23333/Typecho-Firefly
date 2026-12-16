<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

$music = \FireflyTheme\Music::config();
$music['siteTitle'] = (string)$this->options->title;
?>
<div data-music="<?= ff_e(json_encode($music,JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) ?>">
<audio preload="none" aria-label="<?= ff_e(ff_t('musicAudioPlayer')) ?>"></audio>
<?php if (ff_opt('ffMusicFloating','on')==='on'): ?>
<section class="ff-floating-lyrics" data-music-floating hidden aria-label="<?= ff_e(ff_t('musicFloatingLyrics')) ?>">
<div class="ff-floating-lines"><div class="ff-floating-lyric-track"></div></div>
<div class="ff-floating-lyric-actions">
<button type="button" aria-label="<?= ff_e(ff_t('musicCloseFloatingLyrics')) ?>"><?= ff_layout_icon('noticeClose') ?></button>
</div>
</section>
<?php endif; ?>
</div>

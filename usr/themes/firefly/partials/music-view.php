<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

$tracks = \FireflyTheme\Music::tracks();
$first = $tracks[0] ?? null;
$id = \FireflyTheme\Music::viewId($musicPlacement);
$persistMusic = $musicPlacement!=='navbar' && \FireflyTheme\PageNavigation::enabled($this);
?>
<?php if ($first): ?><noscript><a href="<?= ff_e($first['url']) ?>"><?= ff_e($first['name']) ?></a></noscript><?php endif; ?>
<section class="ff-music" aria-label="<?= ff_e(ff_t('music')) ?>" data-music-view<?= $persistMusic ? ' data-swup-persist="'.ff_e($id).'"' : '' ?> hidden>
<div class="ff-music-heading">
  <div class="ff-music-cover"><?= ff_layout_icon('musicNote') ?><img data-music-field="cover" alt="" referrerpolicy="no-referrer" hidden></div>
  <div class="ff-music-summary">
    <div class="ff-music-title-row">
      <strong data-music-field="title"><?= ff_e($first['name'] ?? ff_t('music')) ?></strong>
      <?php if (ff_opt('ffMusicLyrics','off')==='on'): ?>
      <button type="button" data-music-action="lyrics" aria-label="<?= ff_e(ff_t('musicLyrics')) ?>" aria-expanded="false" aria-controls="<?= $id ?>-lyrics">
        <?= \FireflyTheme\BannerIcons::render('material-symbols:subtitles-off-outline-rounded') ?>
        <?= \FireflyTheme\BannerIcons::render('material-symbols:subtitles-outline-rounded') ?>
      </button>
      <?php endif; ?>
    </div>
    <span data-music-field="artist"><?= ff_e($first['artist'] ?? '') ?></span>
    <div class="ff-music-time-row">
      <output data-music-field="time">0:00 / 0:00</output>
      <button type="button" data-music-action="mute" aria-label="<?= ff_e(ff_t('musicVolume')) ?>" aria-pressed="false"><?= ff_layout_icon('musicVolume').ff_layout_icon('musicMute') ?></button>
      <span class="ff-music-volume">
        <input type="range" data-music-field="volume" min="0" max="100" step="1" value="<?= max(0,min(100,(int)ff_opt('ffMusicVolume','70'))) ?>" aria-label="<?= ff_e(ff_t('musicVolume')) ?>">
      </span>
    </div>
  </div>
</div>
<div class="ff-music-progress">
  <input type="range" data-music-field="progress" min="0" max="1" step=".1" value="0" disabled aria-label="<?= ff_e(ff_t('musicProgress')) ?>">
</div>
<div class="ff-music-controls">
  <button type="button" data-music-action="mode" aria-label="<?= ff_e(ff_t('musicPlayMode')) ?>"><?= ff_layout_icon('musicRepeat').ff_layout_icon('musicRepeatOne').ff_layout_icon('musicShuffle') ?></button>
  <button type="button" data-music-action="prev" aria-label="<?= ff_e(ff_t('musicPrev')) ?>"><?= ff_layout_icon('wallPrev') ?></button>
  <button type="button" data-music-action="play" aria-label="<?= ff_e(ff_t('musicPlay')) ?>"><?= ff_layout_icon('wallPlay').ff_layout_icon('wallPause') ?></button>
  <button type="button" data-music-action="next" aria-label="<?= ff_e(ff_t('musicNext')) ?>"><?= ff_layout_icon('wallNext') ?></button>
  <button type="button" data-music-action="playlist" aria-label="<?= ff_e(ff_t('musicPlaylist')) ?>" aria-expanded="false" aria-controls="<?= $id ?>-playlist"><?= ff_layout_icon('musicList') ?></button>
</div>
<div data-music-field="status" role="status" hidden></div>
<div class="ff-music-drawer" data-music-drawer="lyrics"><div class="ff-music-drawer-content">
  <div data-music-field="lyrics" id="<?= $id ?>-lyrics" inert></div>
</div></div>
<div class="ff-music-drawer" data-music-drawer="playlist"><div class="ff-music-drawer-content">
  <div data-music-field="playlist" id="<?= $id ?>-playlist" inert><div class="ff-music-playlist-rows"></div></div>
</div></div>
<button type="button" data-music-action="retry" hidden><?= ff_e(ff_t('musicRetryPlaylist')) ?></button>
<div class="ff-music-loading" aria-hidden="true"><span><?= \FireflyTheme\BannerIcons::render('material-symbols:sync-rounded') ?></span></div>
</section>

import { lyricAt, parseLyrics } from './music-lyrics.js';
import { mountPlaylist } from './music-playlist.js';
import { loadMeting, publicMusicText } from './music-source.js';
import './music.css';

const modes = ['list','one','random'];
const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
const timeLabel = seconds => Number.isFinite(seconds)
  ? Math.floor(seconds / 60) + ':' + String(Math.floor(seconds % 60)).padStart(2, '0')
  : '0:00';

export function enhanceMusic(player) {
  const config = JSON.parse(player.dataset.music);
  const { labels } = config;
  const audio = player.querySelector('audio');
  const floating = player.querySelector('[data-music-floating]');
  const floatingViewport = floating?.querySelector('.ff-floating-lines');
  const floatingTrack = floatingViewport?.firstElementChild;
  let tracks = config.meting ? [] : config.tracks;
  let index = 0;
  let mediaIndex = 0;
  let mode = config.mode;
  let status = tracks.length ? '' : labels.noSongs;
  let sourceStatus = status;
  let loading = false;
  let retry = false;
  let lines = [];
  let lineIndex = -1;
  let lyricsState = labels.noLyrics;
  let lyricsRequest = null;
  let lyricsLoaded = false;
  let lyricsOpenedOnPlay = false;
  let floatingArmed = false;
  let floatingLines;
  let floatingLine;
  let version = 0;
  let views = [];
  let scrub = null;
  let wantsPlayback = false;
  const playlists = new Map();
  const detachedSidebars = new Map();
  let errorTimer;
  const failed = new Set();
  const lyricScroll = new Map();
  const media = navigator.mediaSession;
  let lastMediaPosition = -Infinity;
  let mediaActionsRegistered = false;

  audio.volume = config.volume / 100;
  try {
    const stored = localStorage.getItem('ff:music-volume');
    if (stored !== null && Number.isFinite(Number(stored)) && Number(stored) >= 0 && Number(stored) <= 1) audio.volume = Number(stored);
  } catch { /* Storage can be disabled. */ }
  audio.loop = mode === 'one';

  function saveVolume() {
    try { localStorage.setItem('ff:music-volume',String(audio.volume)); }
    catch { /* Playback still works with storage disabled. */ }
  }

  function setVolume(value) {
    audio.volume = value;
    audio.muted = false;
    saveVolume();
  }

  function controls(view) {
    return {
      root: view,
      fields: Object.fromEntries([...view.querySelectorAll('[data-music-field]')].map(node => [node.dataset.musicField, node])),
      actions: Object.fromEntries([...view.querySelectorAll('[data-music-action]')].map(node => [node.dataset.musicAction, node])),
    };
  }

  function writeControls() {
    const playing = !audio.paused && !audio.ended;
    const volume = audio.muted ? 0 : audio.volume * 100;
    if (media) media.playbackState = audio.hasAttribute('src') ? playing ? 'playing' : 'paused' : 'none';
    for (const { root, fields, actions } of views) {
      root.dataset.playing = playing ? '1' : '0';
      root.dataset.mode = mode;
      root.dataset.muted = audio.muted || audio.volume === 0 ? '1' : '0';
      actions.play.setAttribute('aria-label', playing ? labels.pause : labels.play);
      actions.play.title = playing ? labels.pause : labels.play;
      actions.mute.setAttribute('aria-pressed', String(audio.muted));
      actions.mode.setAttribute('aria-label', labels.mode + ' · ' + labels[mode]);
      actions.mode.title = labels.mode + ' · ' + labels[mode];
      fields.volume.value = String(volume);
      fields.volume.parentElement.style.setProperty('--music-value', volume + '%');
      const message = status || sourceStatus;
      if (fields.status.textContent!==message) fields.status.textContent = message;
      fields.status.hidden = !fields.status.textContent;
      actions.retry.hidden = !retry;
      actions.retry.disabled = loading;
      root.setAttribute('aria-busy',String(loading));
      root.toggleAttribute('data-awaiting-playlist',loading && !tracks.length);
      for (const action of ['play','next','prev']) actions[action].disabled = !tracks.length;
    }
    writeFloating();
  }

  function writeFloating() {
    if (!floating) return;
    const replaced = floatingLines !== lines;
    if (replaced) {
      floatingLines = lines;
      const fragment = document.createDocumentFragment();
      for (const {text} of lines) {
        const row = document.createElement('div');
        const translation = text.match(/\s*[(（]([^()（）]+)[)）]\s*$/);
        const original = translation && text.slice(0,translation.index).trim();
        row.textContent = original && /[\u4e00-\u9fff]/.test(translation[1]) && /[\u3040-\u30ffA-Za-z]/.test(original)
          ? original : text;
        fragment.append(row);
      }
      floatingTrack.replaceChildren(fragment);
    }
    const opened = floating.hidden;
    floating.hidden = !floatingArmed || !lines.length;
    const current = floatingTrack.children[lineIndex];
    const changed = current !== floatingLine;
    if (changed) {
      floatingLine?.removeAttribute('data-music-line');
      current?.setAttribute('data-music-line','0');
      floatingLine = current;
    }
    if (opened || replaced || changed) centerFloating(!opened && !replaced);
  }

  function centerFloating(smooth) {
    if (!floating || floating.hidden) return;
    const top = floatingLine ? floatingLine.offsetTop - (floatingViewport.clientHeight-floatingLine.offsetHeight)/2 : 0;
    floatingViewport.scrollTo({top,behavior:smooth && !reducedMotion.matches ? 'smooth' : 'instant'});
  }

  function writeProgress(fields,time,duration) {
    fields.time.textContent = timeLabel(time) + ' / ' + timeLabel(duration);
    fields.progress.max = String(duration || 1);
    fields.progress.disabled = !duration;
    fields.progress.value = String(time);
    fields.progress.style.setProperty('--music-value', duration ? time / duration * 100 + '%' : '0%');
    fields.progress.setAttribute('aria-valuetext',fields.time.textContent);
  }

  function centerLyric(panel, smooth = false) {
    if (panel.inert || !panel.clientHeight) return;
    const active = panel.querySelector('[aria-current=true]');
    if (active) panel.scrollTo({
      top: active.offsetTop + (active.offsetHeight-panel.clientHeight)/2,
      behavior: smooth && !reducedMotion.matches ? 'smooth' : 'instant',
    });
  }

  function syncMediaPosition(immediate = false) {
    const {duration,currentTime,playbackRate} = audio;
    if (!media?.setPositionState || !Number.isFinite(duration) || duration<=0 || audio.error) return;
    const now = performance.now();
    if (!immediate && now-lastMediaPosition<1000) return;
    media.setPositionState({
      duration, playbackRate: playbackRate || 1, position: Math.min(duration,Math.max(0,currentTime)),
    });
    lastMediaPosition = now;
  }

  function writeTime() {
    const duration = Number.isFinite(audio.duration) ? audio.duration : 0;
    const activeLine = lyricAt(lines,audio.currentTime);
    const changed = activeLine !== lineIndex;
    lineIndex = activeLine;
    for (const { fields } of views) {
      writeProgress(fields,scrub?.field===fields.progress ? scrub.time : audio.currentTime,duration);
      if (changed) {
        fields.lyrics.querySelector('[aria-current=true]')?.removeAttribute('aria-current');
        const active = fields.lyrics.querySelector('[data-music-lyric="' + lineIndex + '"]');
        active?.setAttribute('aria-current','true');
        if (!lyricScroll.has(fields.lyrics)) centerLyric(fields.lyrics,true);
      }
    }
    if (floating && (changed || floatingLines!==lines)) writeFloating();
  }

  function writeLyrics(targets = views) {
    const current = lyricAt(lines,audio.currentTime);
    for (const { fields } of targets) {
      fields.lyrics.replaceChildren();
      if (!lines.length) {
        fields.lyrics.textContent = lyricsState;
        continue;
      }
      const fragment = document.createDocumentFragment();
      lines.forEach((line, position) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.dataset.musicLyric = position;
        if (position === current) button.setAttribute('aria-current','true');
        const translation = line.text.match(/^(.*?)\s*[(（](.+?)[)）]\s*$/);
        if (translation?.[1] && translation[2]) {
          const original = document.createElement('span');
          const translated = document.createElement('span');
          original.textContent = translation[1].trim();
          translated.textContent = translation[2].trim();
          translated.className = 'ff-music-lyric-translation';
          button.setAttribute('aria-label',line.text);
          button.append(original,translated);
        } else button.textContent = line.text;
        fragment.append(button);
      });
      fields.lyrics.append(fragment);
      if (!lyricScroll.has(fields.lyrics)) centerLyric(fields.lyrics);
    }
    writeTime();
  }

  async function loadLyrics() {
    if (lyricsLoaded || !tracks[index]) return;
    lyricsLoaded = true;
    const track = tracks[index];
    const ticket = version;
    if (!track.lrcUrl) {
      lines = parseLyrics(track.lrc);
      writeLyrics();
      return;
    }
    const request = new AbortController();
    lyricsRequest = request;
    lyricsState = labels.loadingLyrics;
    writeLyrics();
    const timeout = setTimeout(() => request.abort(), 5000);
    try {
      const { text } = await publicMusicText(track.lrcUrl,131072,request.signal);
      if (ticket !== version) return;
      lines = parseLyrics(text);
      lyricsState = labels.noLyrics;
    } catch {
      if (ticket !== version) return;
      lyricsState = labels.failedLyrics;
    } finally {
      clearTimeout(timeout);
    }
    writeLyrics();
  }

  function writeTrack() {
    const track = tracks[index];
    if (media && window.MediaMetadata) {
      media.metadata = track ? new MediaMetadata({
        title: track.name, artist: track.artist || '',
        album: config.siteTitle || 'Firefly Music',
        artwork: track.cover ? [{src: new URL(track.cover,document.baseURI).href}] : [],
      }) : null;
    }
    for (const { fields } of views) {
      fields.title.textContent = track?.name || labels.music;
      fields.artist.textContent = track?.artist || labels.noPlaying;
      fields.title.title = track?.name || '';
      fields.artist.title = track?.artist || '';
      const cover = track?.cover;
      if (!cover) {
        fields.cover.hidden = true;
        fields.cover.removeAttribute('src');
      } else if (fields.cover.getAttribute('src') !== cover) {
        fields.cover.hidden = true;
        fields.cover.src = cover;
      }
      playlists.get(fields.playlist).select(index);
    }
  }

  function refreshViews() {
    if (scrub && !scrub.field.isConnected) clearScrub();
    for (const {root,fields} of views) {
      const id = root.dataset.swupPersist;
      if (root.isConnected || !id) continue;
      detachedSidebars.set(id,{
        drawer:['playlist','lyrics'].find(name=>!fields[name].inert),
        scroll:playlists.get(fields.playlist).scrollPosition(),
        track:tracks[index],
      });
    }
    for (const [panel,timer] of lyricScroll) {
      if (!panel.isConnected) {
        clearTimeout(timer);
        lyricScroll.delete(panel);
      }
    }
    for (const [element,playlist] of playlists) {
      if (element.isConnected) continue;
      playlist.dispose();
      playlists.delete(element);
    }
    const previousRoots = new Set(views.map(({root})=>root));
    views = [...document.querySelectorAll('[data-music-view]')].map(controls);
    for (const {root,fields,actions} of views) {
      root.hidden = false;
      if (!playlists.has(fields.playlist)) {
        playlists.set(fields.playlist,mountPlaylist(fields.playlist,(track,position)=>
          createPlaylistRow(track,position,fields,actions)));
      }
      const playlist = playlists.get(fields.playlist);
      playlist.load(tracks);
      const id = root.dataset.swupPersist;
      const saved = detachedSidebars.get(id);
      if (saved) {
        detachedSidebars.delete(id);
        if (saved.drawer && actions[saved.drawer]) setOpenPanel(fields,actions,saved.drawer);
        if (saved.track === tracks[index]) playlist.restoreScroll(saved.scroll,index);
      }
    }
    writeTrack();
    writeControls();
    writeLyrics(views.filter(({root})=>!previousRoots.has(root)));
  }

  function createPlaylistRow(track,position,fields,actions) {
    const button = document.createElement('button');
    const name = document.createElement('strong');
    const artist = document.createElement('span');
    const details = document.createElement('span');
    const artwork = document.createElement('span');
    const indicator = document.createElement('span');
    const bars = document.createElement('span');
    const playIcon = actions.play.querySelector('svg').cloneNode(true);
    details.className = 'ff-music-track-text';
    artwork.className = 'ff-music-track-art';
    indicator.className = 'ff-music-track-indicator';
    bars.className = 'ff-music-track-bars';
    playIcon.classList.add('ff-music-track-play');
    bars.append(document.createElement('i'),document.createElement('i'),document.createElement('i'));
    indicator.append(bars,playIcon);
    artwork.setAttribute('aria-hidden','true');
    artwork.append(fields.cover.previousElementSibling.cloneNode(true));
    if (track.cover) {
      const image = document.createElement('img');
      image.alt = '';
      image.loading = 'lazy';
      image.referrerPolicy = 'no-referrer';
      image.addEventListener('error',() => image.remove(),{once:true});
      image.src = track.cover;
      artwork.append(image);
    }
    artwork.append(indicator);
    name.title = name.textContent = track.name;
    artist.title = artist.textContent = track.artist;
    button.type = 'button';
    button.dataset.musicTrack = position;
    details.append(name,artist);
    button.append(artwork,details);
    return button;
  }

  function resetMedia() {
    version++;
    wantsPlayback = false;
    clearScrub();
    mediaIndex = 0;
    audio.pause();
    audio.removeAttribute('src');
    audio.load();
    media?.setPositionState?.();
    lastMediaPosition = -Infinity;
    lyricsRequest?.abort();
    lyricsLoaded = false;
    lyricsState = labels.noLyrics;
    floatingArmed = false;
    lines = [];
  }

  async function loadRemotePlaylist() {
    if (!config.meting || loading) return;
    loading = true;
    status = '';
    sourceStatus = labels.loading;
    writeControls();
    const result = await loadMeting(config.meting);
    loading = false;
    retry = result.tracks.length === 0;
    sourceStatus = retry ? config.tracks.length ? labels.fallback : result.empty ? labels.noSongs : labels.unavailable : '';
    if (!retry || tracks !== config.tracks) {
      clearTimeout(errorTimer);
      failed.clear();
      resetMedia();
      tracks = retry ? config.tracks : result.tracks;
      index = mode === 'random' && tracks.length ? Math.floor(Math.random() * tracks.length) : 0;
      syncMediaActions();
      for (const playlist of playlists.values()) playlist.load(tracks);
      writeTrack();
      writeLyrics();
    }
    writeControls();
  }

  async function play() {
    const track = tracks[index];
    if (!track) return;
    wantsPlayback = true;
    if (audio.error || !audio.hasAttribute('src')) audio.src = mediaIndex ? track.alternates[mediaIndex - 1] : track.url;
    status = '';
    writeControls();
    const ticket = version;
    const variation = mediaIndex;
    try {
      await audio.play();
    } catch (error) {
      if (version === ticket && mediaIndex === variation && wantsPlayback && !audio.error && error.name !== 'AbortError') {
        wantsPlayback = false;
        status = labels.error;
        writeControls();
      }
    }
  }

  function select(next, automatic = false) {
    if (!tracks[next]) return;
    clearTimeout(errorTimer);
    if (!automatic) failed.clear();
    resetMedia();
    index = next;
    writeTrack();
    writeLyrics();
    void play();
    if (floating || views.some(({fields}) => !fields.lyrics.inert)) void loadLyrics();
  }

  function advance(delta, ended = false) {
    if (!tracks.length) return;
    if (ended && mode === 'one') {
      audio.currentTime = 0;
      void play();
    } else {
      const next = mode === 'random' ? Math.floor(Math.random()*tracks.length) : (index+delta+tracks.length)%tracks.length;
      select(next);
    }
  }

  function seek(time) {
    if (Number.isFinite(audio.duration) && Number.isFinite(time)) {
      audio.currentTime = Math.min(audio.duration,Math.max(0,time));
      writeTime();
      syncMediaPosition(true);
    }
  }

  function clearScrub() {
    if (!scrub) return;
    const {track,pointerId} = scrub;
    scrub = null;
    delete track.dataset.scrubbing;
    if (track.hasPointerCapture(pointerId)) track.releasePointerCapture(pointerId);
  }

  function previewScrub(event) {
    if (scrub?.pointerId !== event.pointerId) return;
    const {field,fields,track} = scrub;
    const rect = track.getBoundingClientRect();
    if (!rect.width) return;
    const ratio = Math.min(1,Math.max(0,(event.clientX-rect.left)/rect.width));
    if (field === fields.volume) {
      setVolume(ratio);
      return;
    }
    scrub.time = ratio*audio.duration;
    writeProgress(fields,scrub.time,audio.duration);
  }

  function pause() {
    clearTimeout(errorTimer);
    wantsPlayback = false;
    if (status === labels.skipping) status = labels.error;
    audio.pause();
    writeControls();
  }

  function resume() {
    clearTimeout(errorTimer);
    failed.clear();
    if (audio.error) select(index);
    else if (audio.paused) void play();
  }

  function setOpenPanel(fields, actions, target) {
    for (const panel of ['lyrics','playlist']) {
      const field = fields[panel];
      const open = panel === target;
      if (!open && field.contains(document.activeElement)) (actions[target] || actions[panel])?.focus({preventScroll:true});
      field.inert = !open;
      field.closest('[data-music-drawer]').toggleAttribute('data-open',open);
      actions[panel]?.setAttribute('aria-expanded',String(open));
    }
  }

  function togglePanel(view, target) {
    if (target === 'lyrics' && !config.lyrics) return;
    const { fields, actions } = controls(view);
    const opening = fields[target].inert;
    setOpenPanel(fields,actions,opening ? target : null);
    if (target === 'playlist' && opening) playlists.get(fields.playlist).update();
    if (target === 'lyrics' && opening) {
      void loadLyrics();
      lineIndex = -1;
      writeTime();
    }
  }

  document.addEventListener('click',event => {
    const button = event.target.closest('button');
    if (!button) return;
    if (floating?.contains(button)) {
      floatingArmed = false;
      writeFloating();
      return;
    }
    const view = button.closest('[data-music-view]');
    if (!view) return;
    if ('musicTrack' in button.dataset) {
      const next = Number(button.dataset.musicTrack);
      return next===index && !audio.paused ? pause() : select(next);
    }
    if ('musicLyric' in button.dataset) return seek(lines[Number(button.dataset.musicLyric)]?.time);
    switch (button.dataset.musicAction) {
      case 'play':
        if (audio.paused || audio.error) {
          if (config.lyrics && !lyricsOpenedOnPlay && tracks.length) {
            lyricsOpenedOnPlay = true;
            if (view.querySelector('[data-music-field=lyrics]').inert) togglePanel(view,'lyrics');
          }
          resume();
        } else pause();
        break;
      case 'prev': advance(-1); break;
      case 'next': advance(1); break;
      case 'mute':
        audio.muted = !audio.muted;
        break;
      case 'mode':
        mode = modes[(modes.indexOf(mode) + 1) % modes.length];
        audio.loop = mode === 'one';
        writeControls();
        break;
      case 'lyrics': togglePanel(view,'lyrics'); break;
      case 'playlist': togglePanel(view,'playlist'); break;
      case 'retry': void loadRemotePlaylist(); break;
    }
  });
  document.addEventListener('input',event => {
    const field = event.target;
    if (!field.closest('[data-music-view]')) return;
    if (field.dataset.musicField === 'progress') seek(Number(field.value));
    if (field.dataset.musicField === 'volume') setVolume(Number(field.value) / 100);
  });
  document.addEventListener('toggle',event => {
    if (!event.target.matches('.ff-music-popover[open]')) return;
    const list = event.target.querySelector('[data-music-field=playlist]');
    playlists.get(list)?.update();
  },{capture:true});
  document.addEventListener('pointerdown', event => {
    if (event.button!==0 || scrub) return;
    // Touch hit testing can snap to the nearby progress control. Use the touched position.
    const target = event.pointerType==='touch' ? document.elementFromPoint(event.clientX,event.clientY) : event.target;
    const track = target?.closest('.ff-music-progress,.ff-music-volume');
    if (!track) return;
    const view = track.closest('[data-music-view]');
    const fields = views.find(({root}) => root===view)?.fields;
    const field = track.firstElementChild;
    if (!fields || field.disabled) return;
    event.preventDefault();
    if (field === fields.progress || event.pointerType !== 'touch') field.focus({preventScroll:true});
    track.setPointerCapture(event.pointerId);
    track.dataset.scrubbing = '';
    scrub = {field,fields,track,pointerId:event.pointerId,time:audio.currentTime};
    previewScrub(event);
  });
  document.addEventListener('pointermove',previewScrub);
  for (const type of ['pointerup','pointercancel','lostpointercapture']) document.addEventListener(type,event => {
    if (scrub?.pointerId !== event.pointerId) return;
    if (type==='pointerup') {
      previewScrub(event);
      const {field,fields,time} = scrub;
      clearScrub();
      if (field === fields.progress) seek(time);
    } else {
      clearScrub();
      writeTime();
    }
  });
  if (floating) window.addEventListener('resize',()=>centerFloating(false));
  function holdLyricScroll(event) {
    const panel = event.target.closest('[data-music-field=lyrics]');
    if (!panel) return;
    clearTimeout(lyricScroll.get(panel));
    lyricScroll.set(panel,setTimeout(() => {
      lyricScroll.delete(panel);
      centerLyric(panel);
    },3000));
  }
  for (const event of ['wheel','touchstart','touchmove']) document.addEventListener(event,holdLyricScroll,{passive:true});
  for (const event of ['pause','volumechange']) audio.addEventListener(event,writeControls);
  for (const event of ['timeupdate','loadedmetadata','durationchange','seeked']) audio.addEventListener(event,writeTime);
  audio.addEventListener('timeupdate',()=>syncMediaPosition());
  for (const event of ['play','pause','loadedmetadata','durationchange','seeked','ratechange']) {
    audio.addEventListener(event,()=>syncMediaPosition(true));
  }
  audio.addEventListener('playing',() => {
    failed.clear();
    writeControls();
  });
  audio.addEventListener('play',() => {
    if (floating) void loadLyrics();
    floatingArmed = true;
    writeControls();
  });
  audio.addEventListener('ended',() => advance(1,true));
  audio.addEventListener('error',() => {
    if (!audio.hasAttribute('src')) return;
    if (wantsPlayback && tracks[index]?.alternates?.[mediaIndex]) {
      mediaIndex++;
      void play();
      return;
    }
    floatingArmed = false;
    failed.add(index);
    clearTimeout(errorTimer);
    if (!wantsPlayback) status = labels.error;
    else if (failed.size === tracks.length) {
      wantsPlayback = false;
      status = labels.noPlayable;
    } else {
      status = labels.skipping;
      errorTimer = setTimeout(() => {
        const available = tracks.map((_,i) => i).filter(i => !failed.has(i));
        // Repeat-one applies to completed tracks. An unavailable track needs another source.
        const next = mode === 'random' ? available[Math.floor(Math.random()*available.length)]
          : (available.find(i => i > index) ?? available[0]);
        select(next,true);
      },2000);
    }
    writeControls();
  });
  document.addEventListener('error',event => {
    if (event.target.matches?.('[data-music-field=cover]')) event.target.hidden = true;
  },{capture:true});
  document.addEventListener('load',event => {
    if (event.target.matches?.('[data-music-field=cover]')) event.target.hidden = false;
  },{capture:true});
  const mediaActions = {
    play: resume,
    pause,
    previoustrack: () => advance(-1),
    nexttrack: () => advance(1),
    seekto: ({seekTime} = {}) => seek(seekTime),
    seekbackward: ({seekOffset = 10} = {}) => seek(audio.currentTime - seekOffset),
    seekforward: ({seekOffset = 10} = {}) => seek(audio.currentTime + seekOffset),
    stop: () => {
      pause();
      seek(0);
    },
  };
  function syncMediaActions() {
    const available = tracks.length>0;
    if (!media || mediaActionsRegistered===available) return;
    for (const [name,action] of Object.entries(mediaActions)) {
      try { media.setActionHandler(name,available ? action : null); }
      catch { /* The browser may expose only some system media controls. */ }
    }
    mediaActionsRegistered = available;
  }
  if (mode === 'random' && tracks.length) index = Math.floor(Math.random() * tracks.length);
  syncMediaActions();
  refreshViews();
  // Swup keeps the original audio. Native fallback pages get a short-lived, tab-local
  // position only, never a signed audio URL or a copy of the playlist.
  const enabled=Boolean(document.querySelector('[data-ff-navigation]'));
  const key='ff:audio-resume';
  let saved;
  if (enabled) {
    try {
      saved=JSON.parse(sessionStorage.getItem(key));
      sessionStorage.removeItem(key);
    } catch { /* Storage can be disabled. */ }
    window.addEventListener('pagehide',()=>{
      try {
        sessionStorage.removeItem(key);
        if (!tracks[index]||audio.paused||audio.ended||audio.error) return;
        sessionStorage.setItem(key,JSON.stringify({
          at:Date.now(), index, time:audio.currentTime, title:tracks[index].name, mode, muted:audio.muted,
          revision:document.querySelector('[data-ff-navigation]')?.dataset.ffNavigation
        }));
      } catch { /* Native navigation remains available. */ }
    });
  }
  function restore() {
    if (!saved || Date.now()-saved.at>30000 || !Number.isFinite(saved.time) || saved.time<0 ||
      saved.revision!==document.querySelector('[data-ff-navigation]')?.dataset.ffNavigation ||
      !Number.isInteger(saved.index) || !tracks[saved.index] || tracks[saved.index].name!==saved.title ||
      !modes.includes(saved.mode) || audio.hasAttribute('src')) return;
    index=saved.index;
    mode=saved.mode;
    audio.loop=mode==='one';
    audio.muted=!!saved.muted;
    writeTrack();
    const track=tracks[index];
    audio.src=track.url;
    audio.currentTime=saved.time;
    void play();
    if (floating || views.some(({fields})=>!fields.lyrics.inert)) void loadLyrics();
  }
  if (config.meting) void loadRemotePlaylist().then(restore);
  else restore();
  return refreshViews;
}

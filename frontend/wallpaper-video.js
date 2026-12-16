export function enhanceWallpaperVideo(wall, video, motion, onPlaybackChange, scope) {
  const urls = JSON.parse(video.dataset.wallVideo);
  const controls = document.querySelector('[data-video-controls]');
  const toggle = controls?.querySelector('[data-video-toggle]');
  if (!toggle || !urls.length) return;
  const prev = controls.querySelector('[data-video-prev]');
  const next = controls.querySelector('[data-video-next]');
  const status = controls.querySelector('[data-video-status]');
  const wide = matchMedia('(min-width:768px)');
  const random = video.dataset.videoOrder === 'random';
  let inView = false;
  let requested = false;
  let current = 0;
  let attempt = 0;
  let noticeTimer;

  function setPlaying(playing) {
    wall.toggleAttribute('data-video-playing',playing);
  }

  function setRequested(active) {
    requested = active;
    controls.toggleAttribute('data-video-active',active);
    toggle.title = active ? toggle.dataset.pause : toggle.dataset.play;
    toggle.setAttribute('aria-label',toggle.title);
    if (prev) prev.hidden = next.hidden = !active;
    onPlaybackChange(active);
  }

  function stop(failed = false) {
    ++attempt;
    video.pause();
    setPlaying(false);
    if (document.activeElement===prev || document.activeElement===next) toggle.focus({preventScroll:true});
    setRequested(false);
    if (failed) {
      video.removeAttribute('src');
      video.load();
      status.textContent = status.dataset.error;
      noticeTimer = setTimeout(()=>{ status.textContent = ''; },4000);
    }
  }

  function candidates(direction,includeCurrent = false) {
    const indices = Array.from({length:urls.length-1},(_,n)=>(current+direction*(n+1)+urls.length)%urls.length);
    if (random) {
      for (let i=indices.length-1; i>0; i--) {
        const j = Math.floor(Math.random()*(i+1));
        [indices[i],indices[j]] = [indices[j],indices[i]];
      }
    }
    return includeCurrent ? [current,...indices] : indices;
  }

  async function play(indices) {
    const id = ++attempt;
    clearTimeout(noticeTimer);
    status.textContent = '';
    setPlaying(false);
    setRequested(true);
    for (const index of indices) {
      current = index;
      if (video.getAttribute('src')!==urls[index] || video.error) video.src = urls[index];
      let deadline;
      try {
        await Promise.race([
          video.play(),
          new Promise((_,reject)=>{ deadline = setTimeout(()=>reject(new Error('Video load timed out')),12000); }),
        ]);
        if (id===attempt) setPlaying(true);
        return;
      } catch (error) {
        if (id!==attempt) return;
        if (error.name==='NotAllowedError') break;
      } finally {
        clearTimeout(deadline);
      }
    }
    stop(true);
  }

  function syncAvailability() {
    const available = wide.matches && inView && wall.getClientRects().length>0 && !motion.matches;
    if (requested && (!available || document.hidden)) {
      // Move focus before hiding the controls when the viewport changes.
      if (!available && controls.contains(document.activeElement)) document.querySelector('.navbar .brand').focus({preventScroll:true});
      stop();
    }
    controls.hidden = !available;
  }
  toggle.addEventListener('click',()=>{
    if (requested) stop();
    else play(candidates(1,true));
  });
  prev?.addEventListener('click',()=>play(candidates(-1)));
  next?.addEventListener('click',()=>play(candidates(1)));
  video.addEventListener('ended',()=>{
    if (!requested) return;
    if (urls.length>1) play(candidates(1));
    else stop();
  });
  video.addEventListener('error',()=>{
    if (requested && wall.hasAttribute('data-video-playing')) play(candidates(1));
  });
  video.addEventListener('pause',()=>{
    if (video.paused && !video.ended && wall.hasAttribute('data-video-playing')) stop();
  });
  scope.observe(new IntersectionObserver(([entry])=>{
    inView = entry.isIntersecting;
    syncAvailability();
  }),wall);
  scope.listen(wide,'change',syncAvailability);
  scope.listen(motion,'change',syncAvailability);
  scope.listen(document,'visibilitychange',syncAvailability);
  scope.listen(window,'firefly:appearance',event=>{
    if (event.detail==='wall' || event.detail==='fullscreen') syncAvailability();
  });
  scope.listen(window,'pagehide',()=>{ if (requested) stop(); });
  scope.dispose(()=>{
    ++attempt;
    clearTimeout(noticeTimer);
    video.pause();
    video.removeAttribute('src');
    video.load();
  });
}

export function enhanceTypewriter(row,scope) {
  if (!Intl.Segmenter) return;
  const motion = matchMedia('(prefers-reduced-motion: reduce)');
  const output = row.querySelector('[data-banner-output]');
  const sizing = row.querySelector('.banner-subtitle-sizing');
  const button = row.querySelector('[data-banner-toggle]');
  const videoWall = document.querySelector('[data-wall-video]')?.closest('[data-wallpaper]');
  const segmenter = new Intl.Segmenter(document.documentElement.lang,{granularity:'grapheme'});
  const lines = [...sizing.children].map(span=>Array.from(segmenter.segment(span.textContent),part=>part.segment));
  const speed = Number(row.dataset.speed);
  const deleteSpeed = Number(row.dataset.deleteSpeed);
  const pauseTime = Number(row.dataset.pauseTime);
  let line = 0;
  let offset = 0;
  let deleting = false;
  let paused = false;
  let complete = false;
  let visible = false;
  let timer;

  function tick() {
    const letters = lines[line];
    offset += deleting ? -1 : 1;
    output.textContent = letters.slice(0,offset).join('');
    let delay = deleting ? deleteSpeed : speed;
    if (offset===letters.length) {
      if (lines.length===1) {
        complete = true;
        row.removeAttribute('data-typing');
        return;
      }
      deleting = true;
      delay = pauseTime;
    } else if (offset===0) {
      deleting = false;
      line = (line+1)%lines.length;
      delay = speed;
    }
    timer = setTimeout(tick,delay);
  }

  function sync() {
    clearTimeout(timer);
    const enabled = !motion.matches;
    row.toggleAttribute('data-typewriter-enabled',enabled);
    sizing.hidden = output.hidden = !enabled;
    if (button) button.hidden = !enabled;
    const running = enabled && !paused && !complete && visible && !document.hidden && !videoWall?.hasAttribute('data-video-playing');
    row.toggleAttribute('data-typing',running);
    if (running) timer = setTimeout(tick,deleting && offset===lines[line].length ? pauseTime : (deleting ? deleteSpeed : speed));
  }

  button?.addEventListener('click',()=>{
    paused = !paused;
    row.toggleAttribute('data-typewriter-paused',paused);
    button.title = paused ? button.dataset.play : button.dataset.pause;
    button.setAttribute('aria-label',button.title);
    if (paused) {
      offset = lines[line].length;
      deleting = true;
      output.textContent = lines[line].join('');
    }
    sync();
  });
  scope.observe(new IntersectionObserver(([entry])=>{ visible = entry.isIntersecting; sync(); }),row);
  scope.listen(motion,'change',sync);
  if (videoWall) scope.observe(new MutationObserver(sync),videoWall,{attributeFilter:['data-video-playing']});
  scope.listen(document,'visibilitychange',sync);
  scope.listen(window,'pagehide',()=>clearTimeout(timer));
  scope.listen(window,'pageshow',sync);
  scope.dispose(()=>clearTimeout(timer));
}

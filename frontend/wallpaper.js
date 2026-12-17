import { enhanceWallpaperVideo } from './wallpaper-video.js';
import { imageReferrerPolicy } from './image-referrer.js';

const motion = matchMedia('(prefers-reduced-motion: reduce)');
const slidesByLayer = new WeakMap();

function swapWallpapers(incoming,outgoing,before,effect,slideFrom,slideTo) {
  const start = {opacity:0};
  const visible = {opacity:1};
  const end = {opacity:0};
  if (effect==='zoom') {
    start.transform = end.transform = 'scale(1.08)';
    visible.transform = 'scale(1)';
  } else if (effect==='slide') {
    start.transform = `translateX(${slideFrom}%)`;
    end.transform = `translateX(${slideTo}%)`;
    visible.transform = 'translateX(0)';
  }
  const timing = effect==='kenburns' ? {duration:800,easing:'ease-in-out'}
    : {duration:1000,easing:'cubic-bezier(.4,0,.2,1)'};
  const leaving = visible.transform ? before : {opacity:before.opacity};
  return [incoming.animate([start,visible],timing),outgoing.animate([leaving,end],timing)];
}

export function enhanceWallpaper(wall,scope) {
  const device = matchMedia('(min-width:1024px)');
  const hero = document.querySelector('.hero');
  const layers = wall.querySelector('.wallpaper-images');
  // Only the site slideshow persists across routes. The cover belongs to this page.
  const cover = wall.querySelector('[data-wall-cover]');
  const group = ()=>device.matches ? 'desktop' : 'mobile';
  const absolute = url=>new URL(url,document.baseURI).href;
  const from = list=>JSON.parse(list).map(absolute);
  const groups = {
    desktop:from(wall.dataset.wallDesktop),
    mobile:from(wall.dataset.wallMobile),
  };
  let slides = slidesByLayer.get(layers);
  if (!slides) {
    const initial = {
      desktop:absolute(wall.dataset.wallInitialDesktop),
      mobile:absolute(wall.dataset.wallInitialMobile),
    };
    slides = {initialLayer:layers.firstElementChild,initial,lastSlide:{...initial},hasChanged:{desktop:false,mobile:false},
      failed:new Set(),current:initial[group()],paused:false,nextAt:0};
    slidesByLayer.set(layers,slides);
  }
  const {initialLayer,initial,lastSlide,hasChanged,failed} = slides;
  const desktopImage = initialLayer.querySelector('[data-wall-desktop-image]') ?? initialLayer.querySelector('img');
  const mobileImage = initialLayer.querySelector('[data-wall-mobile-image]') ?? desktopImage;
  const fallback = absolute(wall.dataset.wallFallback);
  const interval = Number(wall.dataset.wallInterval);
  if (interval) wall.style.setProperty('--wall-carousel-interval',`${interval}ms`);
  const controls = document.querySelector('[data-wall-controls]');
  const pause = controls?.querySelector('[data-wall-pause]');
  let active = layers.querySelector('.is-active');
  let visible = false;
  let firstVisibility = true;
  let playingVideo = false;
  let timer;
  let initialCheck;
  let revision = 0;
  let prepared;
  let transition = [];
  const stopTransition = ()=>{ for (const animation of transition) animation.cancel(); };

  function prepare(src) {
    if (prepared?.src === src) return prepared.ready;
    const image = new Image();
    image.alt = '';
    image.className = 'wall-layer is-active';
    image.decoding = 'async';
    const policy = imageReferrerPolicy(src);
    if (policy) image.referrerPolicy = policy;
    const ready = new Promise(resolve=>{
      const deadline = setTimeout(()=>{
        image.removeAttribute('src');
        resolve(null);
      },5000);
      image.src = src;
      image.decode().then(()=>resolve(image),()=>resolve(null)).finally(()=>clearTimeout(deadline));
    });
    prepared = {src,ready};
    return ready;
  }

  const available = ()=>groups[group()].filter(src=>!failed.has(src));
  function carouselAvailable() {
    const mode = document.documentElement.dataset.wall;
    return !cover?.isConnected && Boolean(interval) && document.documentElement.dataset.carousel==='on'
      && (mode==='banner' || mode==='fullscreen') && !playingVideo && available().length>1;
  }
  function upcoming(direction = 1) {
    const list = available();
    const index = list.indexOf(slides.current);
    if (index<0) return direction>0 ? list : [...list].reverse();
    return direction>0 ? [...list.slice(index+1),...list.slice(0,index)]
      : [...list.slice(0,index).reverse(),...list.slice(index+1).reverse()];
  }

  function schedule(keepDeadline = false) {
    clearTimeout(timer);
    const multiple = carouselAvailable();
    wall.toggleAttribute('data-wall-drift',multiple && visible && !document.hidden && !motion.matches);
    if (controls) controls.hidden = !multiple;
    if (pause) {
      pause.disabled = motion.matches;
      pause.textContent = slides.paused || motion.matches ? pause.dataset.play : pause.dataset.pause;
    }
    if (!keepDeadline) slides.nextAt = 0;
    if (!multiple || slides.paused || motion.matches || !visible || document.hidden) return;
    const next = upcoming()[0];
    if (next) {
      prepare(next);
      const delay = slides.nextAt ? Math.max(0,slides.nextAt-performance.now()) : interval;
      slides.nextAt = performance.now()+delay;
      timer = setTimeout(()=>select(upcoming(),1),delay);
    }
  }

  async function select(candidates,direction,animate = true) {
    clearTimeout(timer);
    slides.nextAt = 0;
    const id = ++revision;
    for (const src of new Set(candidates)) {
      if (src === slides.current || failed.has(src)) continue;
      const image = await prepare(src);
      if (id !== revision) return;
      if (!image) {
        failed.add(src);
        continue;
      }
      const previous = active;
      const animated = animate && !motion.matches;
      const style = animated && getComputedStyle(previous);
      const before = animated && {opacity:style.opacity,transform:style.transform};
      const sources = groups[group()];
      const fromIndex = sources.indexOf(slides.current);
      const toIndex = sources.indexOf(src);
      const later = fromIndex<0 || toIndex<0 ? direction>0 : toIndex>fromIndex;
      // Earlier slides sit to the left once this device's carousel has made its first move.
      const slideFrom = hasChanged[group()] && !later ? -100 : 100;
      stopTransition();
      for (const layer of [...layers.children]) if (layer !== previous) layer.remove();
      previous.classList.remove('is-active');
      active = image;
      slides.current = src;
      lastSlide[group()] = src;
      layers.append(active);
      if (animated) {
        const swap = swapWallpapers(active,previous,before,wall.dataset.wallEffect,slideFrom,later ? -100 : 100);
        transition = swap;
        Promise.allSettled(swap.map(animation=>animation.finished)).then(()=>{
          previous.remove();
          if (transition===swap) transition = [];
        });
      } else previous.remove();
      if (animate) hasChanged[group()] = true;
      break;
    }
    schedule();
  }

  const currentInitialImage = ()=>device.matches ? desktopImage : mobileImage;
  if (cover) {
    const alternatives = JSON.parse(cover.dataset.wallCover);
    function recoverCover() {
      if (!cover.isConnected || !cover.complete || cover.naturalWidth) return;
      const next = alternatives.shift();
      if (next) {
        cover.removeAttribute('src');
        cover.referrerPolicy = imageReferrerPolicy(next);
        cover.src = next;
      } else {
        cover.parentElement.remove();
        checkInitialSource();
        schedule();
      }
    }
    scope.listen(cover,'error',recoverCover);
    recoverCover();
  }
  function recoverInitial() {
    if (active !== initialLayer) return false;
    const src = initial[group()];
    const image = currentInitialImage();
    // The image's error and the media query change can arrive in either order.
    if (!failed.has(src) && (image.currentSrc!==src || !image.complete || image.naturalWidth)) return false;
    slides.current = src;
    failed.add(src);
    select([...available(),fallback],1,false);
    return true;
  }
  function checkInitialSource() {
    clearTimeout(initialCheck);
    if (cover?.isConnected || active!==initialLayer || document.hidden || !wall.clientHeight) return;
    const image = currentInitialImage();
    if (image.currentSrc===initial[group()] && image.complete) {
      recoverInitial();
      return;
    }
    // A responsive <picture> update after resizing can fail without dispatching an error event.
    initialCheck = setTimeout(checkInitialSource,75);
  }
  if (active === initialLayer) {
    slides.current = initial[group()];
    for (const image of new Set([desktopImage,mobileImage])) {
      scope.listen(image,'error',()=>{ if (image===currentInitialImage()) recoverInitial(); });
    }
    recoverInitial();
  }
  scope.listen(device,'change',()=>{
    // A pending decode from the old viewport must not replace the current device's wallpaper.
    ++revision;
    if (active === initialLayer) {
      slides.current = initial[group()];
      if (!recoverInitial()) {
        schedule();
        checkInitialSource();
      }
    } else if (slides.current !== lastSlide[group()]) {
      select([lastSlide[group()],...available(),fallback],1,false);
    } else schedule();
  });

  controls?.querySelector('[data-wall-prev]').addEventListener('click',()=>select(upcoming(-1),-1));
  controls?.querySelector('[data-wall-next]').addEventListener('click',()=>select(upcoming(),1));
  controls?.addEventListener('keydown',event=>{
    if (event.key!=='ArrowLeft' && event.key!=='ArrowRight') return;
    event.preventDefault();
    const direction = event.key==='ArrowLeft' ? -1 : 1;
    select(upcoming(direction),direction);
  });
  function togglePlayback() {
    slides.paused = !slides.paused;
    schedule();
  }
  pause?.addEventListener('click',togglePlayback);

  const isControl = target => target.closest?.('a,button,input,textarea,select,summary,[role="button"],[contenteditable]');
  const canInteract = () => visible && hero && carouselAvailable() && !document.querySelector('dialog[open]');
  scope.listen(document,'keydown',event=>{
    if (event.defaultPrevented || event.isComposing || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey
      || !canInteract() || isControl(event.target)) return;
    const direction = event.key==='ArrowLeft' ? -1 : event.key==='ArrowRight' ? 1 : 0;
    if (direction) {
      event.preventDefault();
      select(upcoming(direction),direction);
    } else if (event.key===' ' && !motion.matches) {
      event.preventDefault();
      if (!event.repeat) togglePlayback();
    }
  });

  if (hero) {
    let swipeStart;
    scope.listen(hero,'touchstart',event=>{
      swipeStart = canInteract() && event.touches.length===1 && !isControl(event.target)
        && !event.target.closest('.post-stack') ? event.changedTouches[0] : null;
    },{passive:true});
    scope.listen(hero,'touchcancel',()=>{ swipeStart = null; },{passive:true});
    scope.listen(hero,'touchend',event=>{
      const start = swipeStart;
      swipeStart = null;
      if (!start || !canInteract() || event.touches.length) return;
      const end = Array.from(event.changedTouches).find(touch=>touch.identifier===start.identifier);
      if (!end) return;
      const x = end.clientX-start.clientX;
      const y = end.clientY-start.clientY;
      if (Math.abs(x)>50 && Math.abs(x)>Math.abs(y)) {
        const direction = x<0 ? 1 : -1;
        select(upcoming(direction),direction);
      }
    },{passive:true});
  }
  scope.listen(motion,'change',()=>{
    if (motion.matches) stopTransition();
    schedule();
  });
  scope.listen(document,'visibilitychange',()=>{
    checkInitialSource();
    schedule();
  });
  scope.listen(window,'firefly:appearance',event=>{
    if (event.detail==='wall') checkInitialSource();
    if (event.detail==='wall' || event.detail==='carousel') schedule();
  });
  scope.observe(new IntersectionObserver(([entry])=>{
    visible = entry.isIntersecting;
    if (visible) checkInitialSource();
    schedule(firstVisibility && visible);
    firstVisibility = false;
  }),hero ?? wall);
  scope.dispose(()=>{ clearTimeout(timer); clearTimeout(initialCheck); revision++; stopTransition(); });
  const video = wall.querySelector('[data-wall-video]');
  if (video) enhanceWallpaperVideo(wall,video,motion,active=>{
    playingVideo = active;
    if (!scope.signal.aborted) schedule();
  },scope);
  if (active !== initialLayer && slides.current !== lastSlide[group()]) {
    select([lastSlide[group()],...available(),fallback],1,false);
  } else schedule(true);
}

export function enhanceFullscreen(wall,scope) {
  const hero = document.querySelector('.hero');
  const title = hero?.querySelector('.hero-feature, .hero-text');
  if (!title && !wall.closest('.post-lead')) return;
  let frame = 0;
  let oldBlur = -1;
  function paint() {
    frame = 0;
    if (!document.documentElement.matches('[data-wall=fullscreen][data-fullscreen=hero]')) return;
    const y = Math.max(0,window.scrollY);
    const maximum = parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--wall-blur')) || 0;
    // The original keeps the lower 2px step until the next threshold is reached.
    const blur = motion.matches ? 0 : Math.floor(Math.min(y/300,1)*maximum/2)*2;
    if (blur !== oldBlur) {
      wall.style.setProperty('--wall-current-blur',blur+'px');
      oldBlur = blur;
    }
    title?.style.setProperty('--wall-title-opacity',motion.matches ? '1' : String(Math.max(0,1-y/(innerHeight*.5))));
  }
  function schedule() {
    if (!frame) frame = requestAnimationFrame(paint);
  }
  scope.listen(window,'scroll',schedule,{passive:true});
  scope.listen(window,'resize',schedule);
  scope.listen(motion,'change',schedule);
  scope.listen(window,'firefly:appearance',event=>{
    if (['wall','fullscreen','wallBlur'].includes(event.detail)) schedule();
  });
  scope.dispose(()=>cancelAnimationFrame(frame));
  paint();
}

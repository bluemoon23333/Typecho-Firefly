import { drawPetals } from './sakura-draw.js';

export function enhanceSakura(host,scope) {
  const root = document.documentElement;
  const motion = matchMedia('(prefers-reduced-motion: reduce)');
  const phone = matchMedia('(max-width:767px)');
  const src = host.dataset.petalSrc;
  const animation = JSON.parse(host.dataset.petalOptions);
  let surface, renderer, worker, resized;
  let canTransfer = typeof Worker==='function' && 'transferControlToOffscreen' in HTMLCanvasElement.prototype;
  let failed = false;
  let paused = false;

  function options() {
    const mobile = phone.matches;
    const scale = Math.min(devicePixelRatio,mobile ? 1 : 1.5);
    return {width:innerWidth,height:innerHeight,mobile,scale,count:Math.min(Number(host.dataset.petalCount),mobile ? 24 : 60),animation};
  }
  function stop() {
    cancelAnimationFrame(resized);
    resized = 0;
    renderer?.stop();
    renderer = null;
    worker?.terminate();
    worker = null;
    surface?.remove();
    surface = null;
    paused = false;
    host.removeAttribute('data-sakura-renderer');
  }
  function shouldRun() {
    return root.dataset.sakura==='on' && !failed && !motion.matches
      && !document.body.classList.contains('immersive');
  }
  function fallback(canvas) {
    if (surface!==canvas) return;
    canTransfer = false;
    stop();
    sync();
  }
  function sync() {
    if (!shouldRun()) {
      stop();
      return;
    }
    if (surface) {
      if (paused!==document.hidden) {
        paused = document.hidden;
        renderer?.setPaused(paused);
        worker?.postMessage({paused});
      }
      return;
    }
    if (document.hidden) return;
    const canvas = document.createElement('canvas');
    surface = canvas;
    host.append(canvas);
    if (canTransfer) {
      try {
        const offscreen = canvas.transferControlToOffscreen();
        worker = new Worker(new URL('./sakura-worker.js',import.meta.url),{type:'module'});
        worker.addEventListener('message',({data})=>{
          if (surface!==canvas) return;
          if (data==='ready') host.dataset.sakuraRenderer = 'worker';
          else fallback(canvas);
        });
        worker.addEventListener('error',event=>{
          event.preventDefault();
          fallback(canvas);
        });
        worker.postMessage({canvas:offscreen,src,options:options()},[offscreen]);
      } catch {
        fallback(canvas);
      }
      return;
    }
    const image = new Image();
    image.src = src;
    image.decode().then(()=>{
      if (surface!==canvas) return;
      renderer = drawPetals(canvas,image);
      renderer.setPaused(paused);
      renderer.resize(options());
      host.dataset.sakuraRenderer = 'canvas';
    }).catch(()=>{
      if (surface!==canvas) return;
      failed = true;
      stop();
    });
  }
  scope.listen(window,'resize',()=>{
    if (!surface || resized) return;
    resized = requestAnimationFrame(()=>{
      resized = 0;
      renderer?.resize(options());
      worker?.postMessage({options:options()});
    });
  });
  scope.listen(window,'firefly:appearance',event=>{
    if (event.detail==='sakura') {
      failed = false;
      sync();
    }
  });
  scope.listen(motion,'change',sync);
  scope.listen(document,'visibilitychange',sync);
  scope.observe(new MutationObserver(sync),document.body,{attributeFilter:['class']});
  scope.listen(window,'pagehide',stop);
  scope.listen(window,'pageshow',sync);
  scope.dispose(stop);
  sync();
}

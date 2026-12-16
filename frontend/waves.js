import { WavesRenderer } from './waves-draw.ts';

export function waves(canvas,scope) {
  const ctx = canvas.getContext('2d');
  if (!ctx || typeof Path2D!=='function') return;
  const wallpaper = canvas.closest('[data-wallpaper]');
  const motion = matchMedia('(prefers-reduced-motion: reduce)');
  let renderer, frame, visible = true;
  const origin = performance.now();
  function paint(time) {
    renderer?.draw(time, origin);
    if (!motion.matches && visible && !document.hidden) frame = requestAnimationFrame(paint);
  }
  function restart() {
    cancelAnimationFrame(frame);
    const {width,height} = canvas.getBoundingClientRect();
    if (!width || !height) canvas.classList.remove('ready');
    if (!width || !height || !visible || document.hidden || wallpaper.hasAttribute('data-video-playing')) return;
    const dpr = Math.min(devicePixelRatio, 2);
    canvas.width = Math.ceil(width*dpr);
    canvas.height = Math.ceil(height*dpr);
    renderer = new WavesRenderer(ctx,width,height,dpr,getComputedStyle(document.body).backgroundColor);
    paint(motion.matches ? origin : performance.now());
    canvas.classList.add('ready');
  }
  scope.observe(new ResizeObserver(restart),canvas);
  scope.observe(new IntersectionObserver(([entry]) => { visible = entry.isIntersecting; restart(); }),canvas);
  scope.observe(new MutationObserver(restart),document.documentElement,{attributes:true,attributeFilter:['class','style']});
  scope.observe(new MutationObserver(restart),wallpaper,{attributeFilter:['data-video-playing']});
  scope.listen(motion,'change',restart);
  scope.listen(document,'visibilitychange',restart);
  scope.dispose(()=>cancelAnimationFrame(frame));
}

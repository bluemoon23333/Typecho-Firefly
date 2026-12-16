export function drawPetals(canvas, image) {
  const ctx = canvas.getContext('2d');
  if (!ctx) throw new Error('Canvas 2D unavailable');
  const schedule = typeof requestAnimationFrame==='function'
    ? callback=>requestAnimationFrame(callback) : callback=>setTimeout(()=>callback(performance.now()),16);
  const cancel = typeof cancelAnimationFrame==='function' ? cancelAnimationFrame : clearTimeout;
  const between = (min,max)=>min+Math.random()*(max-min);
  let width, height, count, minFrame, last = 0, frame, settings;
  const petals = [];
  let paused = false;

  function appearance() {
    return {size:40*between(...settings.size),angle:between(0,6),alpha:between(...settings.opacity)};
  }

  function petal() {
    return {x:between(0,width),y:between(0,height),...appearance(),cycles:settings.limitTimes,
      vx:between(...settings.horizontal),vy:between(...settings.vertical)};
  }

  function recycle(item) {
    const fromSide = Math.random()<=.4;
    item.x = fromSide ? (item.vx<0 ? width : 0) : between(0,width);
    item.y = fromSide ? between(0,height) : (item.vy<0 ? height : 0);
    Object.assign(item,appearance());
    if (item.cycles>0) item.cycles--;
  }

  function hasActivePetals() {
    return petals.some((item,index)=>index<count && item);
  }

  function tick(now) {
    const elapsed = now-last;
    if (elapsed>=minFrame) {
      const step = Math.min(50,elapsed)/(1000/60);
      last = now;
      ctx.clearRect(0,0,width,height);
      for (let i=0;i<count;i++) {
        const item = petals[i];
        if (!item) continue;
        item.x += item.vx*step;
        item.y += item.vy*step;
        item.angle += settings.rotation*step;
        item.alpha -= settings.fadeSpeed*.01*step;
        if (item.x<0 || item.x>width || item.y<0 || item.y>height || item.alpha<=0) {
          if (item.cycles===0) { petals[i] = null; continue; }
          recycle(item);
        }
        ctx.save();
        ctx.translate(item.x,item.y);
        ctx.rotate(item.angle);
        ctx.globalAlpha = item.alpha;
        ctx.drawImage(image,0,0,item.size,item.size);
        ctx.restore();
      }
    }
    if (hasActivePetals()) frame = schedule(tick);
  }

  return {
    resize(options) {
      cancel(frame);
      ({width,height,count} = options);
      settings = options.animation;
      minFrame = options.mobile ? 1000/30-2 : 1000/60-2;
      canvas.width = Math.ceil(width*options.scale);
      canvas.height = Math.ceil(height*options.scale);
      ctx.setTransform(options.scale,0,0,options.scale,0,0);
      while (petals.length<count) petals.push(petal());
      last = performance.now()-minFrame;
      if (!paused && hasActivePetals()) frame = schedule(tick);
    },
    setPaused(value) {
      if (paused===value) return;
      paused = value;
      cancel(frame);
      if (!paused && hasActivePetals()) {
        last = performance.now();
        frame = schedule(tick);
      }
    },
    stop() { cancel(frame); },
  };
}

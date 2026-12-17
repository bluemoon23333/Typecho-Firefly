import { enableLightboxGestures } from './lightbox-gestures.js';

export function lightbox(body,scope) {
  const cover = body.closest('article')?.querySelector('.entry-cover img,img.entry-cover');
  const candidates = [...(cover ? [cover] : []),...body.querySelectorAll('img')];
  const images = candidates.filter(img => img.getAttribute('src') &&
    !img.closest('button,label,[role=button],[onclick],pre,code,svg,dialog,.ff-math,.ff-diagram,.card-wiki-link,.card-github'));
  // A linked photo belongs to the article gallery, while its anchor still owns direct clicks.
  const triggers = images.filter(img=>!img.closest('a[href]'));
  if (!triggers.length || typeof HTMLDialogElement === 'undefined') return;
  const dialog = document.createElement('dialog');
  dialog.className = 'ff-lightbox';
  dialog.setAttribute('aria-label',body.dataset.image);
  const viewer = document.createElement('div');
  viewer.className = 'ff-lightbox-view';
  const stage = document.createElement('figure');
  stage.className = 'ff-lightbox-stage';
  let photo = new Image();
  photo.hidden = true;
  const error = document.createElement('p');
  error.className = 'ff-lightbox-error';
  error.setAttribute('role','status');
  const loading = document.createElement('span');
  loading.className = 'ff-lightbox-loading';
  loading.setAttribute('aria-hidden','true');
  loading.hidden = true;
  const caption = document.createElement('figcaption');
  caption.className = 'ff-lightbox-caption';
  caption.setAttribute('aria-live','polite');
  stage.append(photo,loading,error,caption);
  const toolbar = document.createElement('div');
  toolbar.className = 'ff-lightbox-toolbar';
  const leading = document.createElement('div');
  leading.className = 'ff-lightbox-leading';
  const indicator = document.createElement('span');
  indicator.setAttribute('aria-hidden','true');
  const tools = document.createElement('details');
  tools.className = 'ff-lightbox-tools';
  const toolToggle = document.createElement('summary');
  const controls = document.createElement('div');
  controls.className = 'ff-lightbox-controls';
  const actions = document.createElement('div');
  actions.className = 'ff-lightbox-actions';
  const thumbs = document.createElement('div');
  thumbs.className = 'ff-lightbox-thumbs';
  const thumbTrack = document.createElement('div');
  thumbTrack.className = 'ff-lightbox-thumb-track';
  thumbs.append(thumbTrack);
  const labels = JSON.parse(body.dataset.imageTools);
  error.textContent = labels[11];

  function icon(name) {
    const namespace = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(namespace,'svg');
    svg.setAttribute('viewBox','0 0 24 24');
    svg.setAttribute('aria-hidden','true');
    const use = document.createElementNS(namespace,'use');
    use.setAttribute('href',body.dataset.imageIcons+'#'+name);
    svg.append(use);
    return svg;
  }
  function button(container,name,label,symbol,action) {
    const element = document.createElement('button');
    element.type = 'button';
    element.dataset.photoAction = name;
    element.setAttribute('aria-label',label);
    element.title = label;
    element.append(icon(symbol));
    element.addEventListener('click',action);
    container.append(element);
    return element;
  }
  toolToggle.setAttribute('aria-label',labels[9]);
  toolToggle.title = labels[9];
  toolToggle.append(icon('tools'));
  tools.append(toolToggle,controls);
  leading.append(indicator,tools);
  toolbar.append(leading,actions);

  let active = 0;
  let opener;
  let gallery = [];
  let scale = 1, rotation = 0, flipX = 1, flipY = 1, shiftX = 0, shiftY = 0;
  let fit = 1;
  let fullSize = false;
  let zoomIcon = 'zoomIn';
  let lastWheelAt = -Infinity;
  let slideshow = false;
  let slideshowTimer;
  const slideDuration = 2000;
  const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
  let outgoing;
  let animations = [];
  let zoomAnimation;
  let panFrame = 0;
  let panPosition;
  let dragged;
  let dragOffset = 0;
  let dragAxis = 'x';
  let dismissScale = 1;
  let dragTarget = 0, dragVelocity = 0, dragTime = 0, dragFrame = 0;
  let selection = 0;
  let loadingTimer;
  let thumbnailFrame = 0;
  let draggedThumbnails = [];

  function imageSource(img) {
    return img===cover || img.closest('picture.ff-attachment') ? img.src : img.currentSrc || img.src;
  }

  function fittedWidth(image,width,height) {
    const ratio = Math.min(1,width/image.naturalWidth,height/image.naturalHeight);
    image.style.width = image.naturalWidth * ratio + 'px';
    return ratio;
  }

  function panAxis(position,movement,limit,fittedSize) {
    const excess = Math.max(0,Math.abs(position)-limit);
    // Outside the viewing bounds, each further drag sample has less effect.
    if (!limit || excess && Math.sign(position)===Math.sign(movement)) {
      movement *= .2*Math.max(0,1-excess/Math.max(1,fittedSize));
    }
    return position+movement;
  }

  function positionPhoto(x,y) {
    photo.style.transform = `translate(${x}px,${y}px) rotate(${rotation}deg) scale(${scale*flipX},${scale*flipY})`;
  }

  function stopPan() {
    cancelAnimationFrame(panFrame);
    panFrame = 0;
    panPosition = undefined;
  }

  function advancePan(time) {
    const position = panPosition;
    const elapsed = Math.max(0,time-position.time);
    position.time += elapsed;
    const fraction = 1-Math.exp(-elapsed/100);
    position.x += (shiftX-position.x)*fraction;
    position.y += (shiftY-position.y)*fraction;
    if (Math.hypot(shiftX-position.x,shiftY-position.y)<.1) {
      positionPhoto(shiftX,shiftY);
      stopPan();
      return;
    }
    positionPhoto(position.x,position.y);
    panFrame = requestAnimationFrame(advancePan);
  }

  function render({constrain = true,delta,followPan = false} = {}) {
    stopZoomAnimation();
    if (followPan) {
      // The drag target stays independent of the position painted on the last frame.
      panPosition ??= {x:shiftX,y:shiftY,time:performance.now()};
      if (!panFrame) panFrame = requestAnimationFrame(advancePan);
    } else stopPan();
    const sideways = rotation % 180 !== 0;
    const {clientWidth: width,clientHeight: height} = stage;
    if (width && height && photo.naturalWidth && !photo.hidden) {
      fit = fittedWidth(photo,sideways ? height : width,sideways ? width : height);
      if (fullSize) scale = 1/fit;
    }
    const imageWidth = sideways ? photo.clientHeight : photo.clientWidth;
    const imageHeight = sideways ? photo.clientWidth : photo.clientHeight;
    const limitX = Math.max(0,(imageWidth*scale-width)/2);
    const limitY = Math.max(0,(imageHeight*scale-height)/2);
    if (delta) {
      shiftX = panAxis(shiftX,delta.x,limitX,imageWidth);
      shiftY = panAxis(shiftY,delta.y,limitY,imageHeight);
    }
    if (constrain) {
      shiftX = Math.max(-limitX,Math.min(limitX,shiftX));
      shiftY = Math.max(-limitY,Math.min(limitY,shiftY));
    }
    if (!followPan) positionPhoto(shiftX,shiftY);
    const zoomed = scale>1.001;
    photo.toggleAttribute('data-zoomed',zoomed);
    const nextIcon = zoomed ? 'zoomOut' : 'zoomIn';
    if (nextIcon !== zoomIcon) {
      zoomIcon = nextIcon;
      actual.replaceChildren(icon(zoomIcon));
    }
    actual.setAttribute('aria-pressed',String(zoomed));
  }
  function viewpoint() {
    return {scale,x:shiftX,y:shiftY};
  }

  function zoomTo(value,{origin,view=viewpoint(),pinching=false,delta,animate=false} = {}) {
    const start = animate && !reducedMotion.matches ? getComputedStyle(photo).transform : null;
    const previousScale = scale;
    fullSize = false;
    scale = Math.max(1,Math.min(Math.max(3,1/fit),value));
    if (origin) {
      const {left,top,width,height} = stage.getBoundingClientRect();
      const centerX = left+width/2, centerY = top+height/2;
      const ratio = (scale-(pinching ? previousScale : view.scale))/view.scale;
      shiftX = (pinching ? shiftX : view.x)-(origin.x-centerX-view.x)*ratio;
      shiftY = (pinching ? shiftY : view.y)-(origin.y-centerY-view.y)*ratio;
    }
    render({constrain:!pinching,delta});
    animateZoomFrom(start);
  }
  function stopZoomAnimation() {
    if (!zoomAnimation) return;
    zoomAnimation.cancel();
    zoomAnimation = undefined;
    photo.removeAttribute('data-zooming');
  }

  function animateZoomFrom(start) {
    if (!start || start===getComputedStyle(photo).transform) return;
    photo.setAttribute('data-zooming','');
    const animation = photo.animate([{transform:start},{transform:photo.style.transform}],
      {duration:400,easing:'cubic-bezier(.2,.82,.29,1)'});
    zoomAnimation = animation;
    animation.onfinish = ()=>{ if (zoomAnimation===animation) stopZoomAnimation(); };
  }

  function grabViewpoint() {
    if (panPosition) {
      ({x:shiftX,y:shiftY} = panPosition);
      render({constrain:false});
    } else if (zoomAnimation) {
      const current = new DOMMatrixReadOnly(getComputedStyle(photo).transform);
      const currentScale = Math.max(1,Math.hypot(current.a,current.b));
      shiftX = current.e;
      shiftY = current.f;
      if (Math.abs(currentScale-scale)>.001) fullSize = false;
      scale = currentScale;
      render({constrain:false});
    }
    return viewpoint();
  }

  function toggleActual(point) {
    if (photo.hidden) return;
    const animate = point && !reducedMotion.matches;
    const start = animate ? getComputedStyle(photo).transform : null;
    fullSize = scale <= 1.001 && fit < 1;
    shiftX = shiftY = 0;
    if (fullSize && point) {
      const {left,top,width,height} = stage.getBoundingClientRect();
      const change = 1 - 1/(fit*scale);
      shiftX = (point.clientX-left-width/2)*change;
      shiftY = (point.clientY-top-height/2)*change;
    }
    if (!fullSize) scale = 1;
    render();
    animateZoomFrom(start);
  }
  function stopThumbnailScroll() {
    cancelAnimationFrame(thumbnailFrame);
    thumbnailFrame = 0;
  }

  function syncThumbnails(animate = false) {
    stopThumbnailScroll();
    const expanded = !thumbs.hidden && !thumbs.inert;
    thumbsToggle.setAttribute('aria-expanded',String(expanded));
    const chosen = thumbTrack.children[active];
    if (!chosen || !expanded || !dialog.open) return;
    const overflow = thumbTrack.offsetWidth > thumbs.clientWidth;
    thumbs.toggleAttribute('data-overflow',overflow);
    if (!overflow) return;
    const frame = thumbs.getBoundingClientRect();
    const direction = getComputedStyle(thumbs).direction==='rtl' ? -1 : 1;
    const center = frame.left + (frame.width - 8*direction) / 2;
    const offset = () => {
      const tile = chosen.getBoundingClientRect();
      return tile.left + tile.width / 2 - center;
    };
    const distance = offset();
    if (!animate) {
      thumbs.scrollLeft += distance;
      return;
    }
    let start;
    // Follow the changing tile widths while easing the newly selected tile toward the center.
    function scroll(now) {
      start ??= now;
      const remaining = Math.max(0,1-(now-start)/350);
      thumbs.scrollLeft += offset() - distance*remaining**2;
      thumbnailFrame = remaining ? requestAnimationFrame(scroll) : 0;
    }
    thumbnailFrame = requestAnimationFrame(scroll);
  }

  function finishTransition(keep) {
    for (const animation of animations) animation.cancel();
    animations = [];
    if (outgoing && outgoing!==keep) outgoing.remove();
    outgoing = keep;
  }

  function transitionFrames(incoming, leaving, duration) {
    const runs = [];
    for (const [image,start,end] of [incoming,leaving]) {
      if (!image) continue;
      image.style.removeProperty('translate');
      runs.push(image.animate([{translate:`${start}px 0px`},{translate:`${end}px 0px`}],
        {duration,easing:'cubic-bezier(.16,.98,.29,1)'}));
    }
    animations = runs;
    Promise.all(runs.map(animation=>animation.finished)).then(()=>{
      if (animations!==runs) return;
      finishTransition();
      scheduleSlideshow();
    },()=>{});
  }

  function photoNode(image) {
    const node = new Image();
    node.hidden = true;
    node.draggable = false;
    node.alt = image.alt;
    node.referrerPolicy = image.referrerPolicy;
    return node;
  }

  function travel() {
    return stage.clientWidth + 16;
  }

  function clearThumbnailDrag() {
    for (const thumb of draggedThumbnails) {
      thumb.style.removeProperty('--thumb-open');
      thumb.style.removeProperty('--thumb-before');
      thumb.style.removeProperty('--thumb-after');
    }
    draggedThumbnails = [];
    delete thumbs.dataset.dragging;
  }

  function previewThumbnailDrag(neighbor,progress) {
    stopThumbnailScroll();
    clearThumbnailDrag();
    thumbs.dataset.dragging = '';
    thumbs.dataset.animate = '';
    const last = gallery.length-1;
    const weight = index => index===active ? 1-progress : index===neighbor ? progress : 0;
    const positions = new Set([active-1,active,active+1,neighbor-1,neighbor,neighbor+1]);
    for (const position of positions) {
      const thumb = thumbTrack.children[position];
      if (!thumb) continue;
      thumb.style.setProperty('--thumb-open',weight(position));
      thumb.style.setProperty('--thumb-before',weight(Math.max(0,position-1)));
      thumb.style.setProperty('--thumb-after',weight(Math.min(last,position+1)));
      draggedThumbnails.push(thumb);
    }
  }

  function clearDrag(keep) {
    cancelAnimationFrame(dragFrame);
    dragFrame = dragTarget = dragVelocity = 0;
    if (dragged && dragged.photo!==keep) dragged.photo.remove();
    dragged = undefined;
    dragOffset = 0;
    dragAxis = 'x';
    dismissScale = 1;
    dialog.style.removeProperty('--ff-lightbox-drag-opacity');
    photo.style.removeProperty('translate');
    photo.style.removeProperty('scale');
    clearThumbnailDrag();
  }

  function displayDrag(offset) {
    dragOffset = offset;
    if (dragAxis==='y') {
      const opacity = 1-.8*Math.min(1,Math.abs(offset)/(.65*stage.clientHeight));
      dialog.style.setProperty('--ff-lightbox-drag-opacity',opacity);
      photo.style.translate = `0px ${offset}px`;
      photo.style.scale = dismissScale;
      return;
    }
    const distance = travel();
    photo.style.translate = `${dragOffset}px 0px`;
    const direction = dragOffset<0 ? 1 : -1;
    const index = (active+direction+gallery.length)%gallery.length;
    if (dragged?.index!==index) {
      dragged?.photo.remove();
      const image = gallery[index];
      const neighbor = photoNode(image);
      neighbor.setAttribute('aria-hidden','true');
      dragged = {index,photo:neighbor};
      const show = () => {
        if (dragged?.photo!==neighbor || !neighbor.naturalWidth) return;
        fittedWidth(neighbor,stage.clientWidth,stage.clientHeight);
        neighbor.hidden = false;
      };
      neighbor.addEventListener('load',show,{once:true});
      stage.prepend(neighbor);
      neighbor.src = imageSource(image);
      if (neighbor.complete) show();
    }
    dragged.photo.style.translate = `${dragOffset + distance*direction}px 0px`;
    if (!thumbs.hidden && !thumbs.inert) previewThumbnailDrag(index,Math.abs(dragOffset/distance));
  }

  function advanceDrag(now) {
    dragFrame = 0;
    // A damped spring lets the slide and its thumbnail follow fast touch movements together.
    const damping = dragAxis==='y' ? 8.5 : 12.5;
    const tension = dragAxis==='y' ? 960 : 700;
    const frequency = Math.sqrt(tension-damping*damping);
    const elapsed = Math.min(.05,Math.max(0,(now-dragTime)/1000));
    dragTime = now;
    const displacement = dragOffset-dragTarget;
    const wave = (dragVelocity+damping*displacement)/frequency;
    const attenuation = Math.exp(-damping*elapsed);
    const cosine = Math.cos(frequency*elapsed), sine = Math.sin(frequency*elapsed);
    const remaining = attenuation*(displacement*cosine+wave*sine);
    if (remaining*displacement<=0 || Math.abs(remaining)<1) {
      dragVelocity = 0;
      displayDrag(dragTarget);
    } else {
      dragVelocity = attenuation*(dragVelocity*cosine-(frequency*displacement+damping*wave)*sine);
      displayDrag(dragTarget+remaining);
      dragFrame = requestAnimationFrame(advanceDrag);
    }
  }

  function drag(offset, axis = 'x') {
    if (!offset) return clearDrag();
    if ((axis==='x' && gallery.length<2) || reducedMotion.matches || photo.hidden) return;
    dragAxis = axis;
    const distance = axis==='y' ? stage.clientHeight : travel();
    if (!distance) return;
    if (axis==='y') dismissScale = 1-.23*Math.min(1,Math.abs(dragOffset)/(.33*distance));
    dragTarget = Math.max(-distance,Math.min(distance,offset));
    if (!dragFrame) {
      clearSlideshowTimer();
      finishTransition();
      dragTime = performance.now();
      dragFrame = requestAnimationFrame(advanceDrag);
    }
  }

  function settleDrag() {
    if (!dragOffset) {
      clearDrag();
      scheduleSlideshow();
      return;
    }
    const offset = dragOffset;
    if (dragAxis==='y') {
      const scale = dismissScale;
      clearDrag();
      finishTransition();
      const animation = photo.animate([{translate:`0px ${offset}px`,scale},
        {translate:'0px 0px',scale:1}],{duration:200,easing:'ease-out'});
      animations = [animation];
      animation.finished.then(()=>scheduleSlideshow(),()=>{});
      return;
    }
    const neighbor = dragged?.photo;
    const edge = -Math.sign(offset)*travel();
    clearDrag(neighbor);
    finishTransition(neighbor);
    transitionFrames([photo,offset,0],[neighbor,offset+edge,edge],200);
  }

  function dismissDrag(direction) {
    if (reducedMotion.matches || photo.hidden) return dialog.close();
    const start = dragAxis==='y' ? dragOffset : 0;
    const scale = dismissScale;
    clearDrag();
    finishTransition();
    const animation = photo.animate([{translate:`0px ${start}px`,opacity:1,scale},
      {translate:`0px ${start+direction*150}px`,opacity:0,scale}],{duration:200,easing:'ease-out',fill:'forwards'});
    animations = [animation];
    animation.finished.then(()=>{
      if (animations[0]===animation && dialog.open) dialog.close();
    },()=>{});
  }

  function clearLoading() {
    clearTimeout(loadingTimer);
    loading.hidden = true;
    stage.removeAttribute('aria-busy');
  }

  function select(index) {
    clearSlideshowTimer();
    clearLoading();
    const requested = ++selection;
    const direction = Math.sign(index-active);
    active = (index + gallery.length) % gallery.length;
    const img = gallery[active];
    const source = imageSource(img);
    const last = photo;
    const next = dragged?.index===active ? dragged.photo :
      last.src===source && last.complete && last.naturalWidth ? last : photoNode(img);
    const offset = dragAxis==='x' && -Math.sign(dragOffset)===direction ? dragOffset : 0;
    const canSlide = dialog.open && direction && last!==next && !reducedMotion.matches;
    const previous = canSlide ? (last.hidden ? outgoing : last) : undefined;
    stopPan();
    stopZoomAnimation();
    clearDrag(next);
    finishTransition(previous);
    if (last!==next && last!==previous) last.remove();
    if (previous) {
      previous.setAttribute('aria-hidden','true');
      previous.style.translate = `${offset}px 0px`;
    }
    photo = next;
    photo.removeAttribute('aria-hidden');
    photo.style.removeProperty('translate');
    photo.alt = img.alt;
    photo.referrerPolicy = img.referrerPolicy;
    stage.prepend(photo);
    fit = scale = flipX = flipY = 1;
    rotation = shiftX = shiftY = 0;
    fullSize = false;
    lastWheelAt = -Infinity;
    error.hidden = true;
    indicator.textContent = (active+1) + ' / ' + gallery.length;
    caption.textContent = indicator.textContent + (img.alt ? ' · '+img.alt : '');
    const animateThumbnails = dialog.open && !!direction && !reducedMotion.matches;
    thumbs.toggleAttribute('data-animate',animateThumbnails);
    for (const [position,thumb] of [...thumbTrack.children].entries()) {
      thumb.setAttribute('aria-pressed',String(active===position));
    }
    syncThumbnails(animateThumbnails);
    function ready() {
      if (selection!==requested) return;
      clearLoading();
      photo.hidden = false;
      render();
      if (!outgoing || !dialog.open) {
        scheduleSlideshow();
        return;
      }
      const distance = travel()*direction;
      const duration = offset ? Math.max(220,Math.round(850*(1-Math.abs(offset/distance)))) : 850;
      transitionFrames([photo,distance+offset,0],[outgoing,offset,-distance],duration);
    }
    function failed() {
      if (selection!==requested) return;
      clearLoading();
      finishTransition();
      error.hidden = false;
      scheduleSlideshow();
    }
    const hasSource = photo.src===source;
    if (hasSource && photo.complete) {
      if (photo.naturalWidth) ready();
      else failed();
    } else {
      stage.setAttribute('aria-busy','true');
      loadingTimer = setTimeout(()=>{
        if (!dialog.open) return;
        finishTransition();
        loading.hidden = false;
      },200);
      photo.addEventListener('load',ready,{once:true});
      photo.addEventListener('error',failed,{once:true});
      if (!hasSource) photo.src = source;
    }
  }

  button(controls,'zoom-in',labels[0],'zoomIn',()=>zoomTo(scale+.25));
  button(controls,'zoom-out',labels[1],'zoomOut',()=>zoomTo(scale-.25));
  button(controls,'rotate-left',labels[3],'rotateLeft',()=>{ rotation -= 90; render(); });
  button(controls,'rotate-right',labels[4],'rotateRight',()=>{ rotation += 90; render(); });
  button(controls,'flip-x',labels[5],'flipX',()=>{ flipX *= -1; render(); });
  button(controls,'flip-y',labels[6],'flipY',()=>{ flipY *= -1; render(); });
  const actual = button(actions,'actual',labels[2],zoomIcon,()=>toggleActual());
  const slideProgress = document.createElement('span');
  slideProgress.className = 'ff-lightbox-slide-progress';
  slideProgress.setAttribute('aria-hidden','true');
  slideProgress.style.animationDuration = `${slideDuration}ms`;
  const autoplay = button(actions,'slideshow',labels[8],'slideshow',()=>{
    if (slideshow) stopSlideshow();
    else {
      slideshow = true;
      autoplay.setAttribute('aria-pressed','true');
      autoplay.replaceChildren(icon('pause'));
      scheduleSlideshow();
    }
  });
  function clearSlideshowTimer() {
    clearTimeout(slideshowTimer);
    slideshowTimer = undefined;
    slideProgress.remove();
  }
  function scheduleSlideshow() {
    if (!slideshow || !dialog.open || slideshowTimer || outgoing || (photo.hidden && error.hidden)) return;
    autoplay.append(slideProgress);
    slideshowTimer = setTimeout(()=>{
      if (dialog.open) select(active+1);
    },slideDuration);
  }
  function stopSlideshow() {
    clearSlideshowTimer();
    slideshow = false;
    autoplay.setAttribute('aria-pressed','false');
    autoplay.replaceChildren(icon('slideshow'));
  }
  const fullscreen = button(actions,'fullscreen',labels[10],'fullscreen',async()=>{
    try {
      if (document.fullscreenElement===viewer) await document.exitFullscreen();
      else if (!document.fullscreenElement) await viewer.requestFullscreen();
    } catch {
      fullscreen.disabled = true;
    }
  });
  fullscreen.hidden = !document.fullscreenEnabled;
  fullscreen.setAttribute('aria-pressed','false');
  scope.listen(document,'fullscreenchange',()=>{
    const expanded = document.fullscreenElement===viewer;
    fullscreen.setAttribute('aria-pressed',String(expanded));
    fullscreen.replaceChildren(icon(expanded ? 'exitFullscreen' : 'fullscreen'));
  });
  const thumbsToggle = button(actions,'thumbs',labels[7],'thumbs',()=>{
    thumbs.inert = !thumbs.inert;
    if (thumbs.inert) clearThumbnailDrag();
    syncThumbnails();
  });
  const close = button(actions,'close',body.dataset.close,'close',()=>dialog.close());
  const previous = button(stage,'previous',body.dataset.prev,'previous',()=>select(active-1));
  const next = button(stage,'next',body.dataset.next,'next',()=>select(active+1));
  viewer.append(toolbar,stage,thumbs);
  dialog.append(viewer);
  document.body.append(dialog);
  thumbs.addEventListener('pointerdown',stopThumbnailScroll);
  thumbs.addEventListener('wheel',stopThumbnailScroll,{passive:true});
  scope.observe(new ResizeObserver(()=>{ if (dialog.open) render(); }),stage);
  let lastStripWidth = 0;
  scope.observe(new ResizeObserver(([entry])=>{
    if (entry.contentRect.width !== lastStripWidth) {
      lastStripWidth = entry.contentRect.width;
      syncThumbnails();
    }
  }),thumbs);
  scope.dispose(()=>{
    clearLoading();
    stopSlideshow();
    stopThumbnailScroll();
    stopPan();
    stopZoomAnimation();
    clearDrag();
    finishTransition();
    if (dialog.open) dialog.close();
    dialog.remove();
  });
  dialog.addEventListener('close',()=>{
    if (dialog.open) return;
    clearLoading();
    stopSlideshow();
    stopThumbnailScroll();
    stopPan();
    stopZoomAnimation();
    clearDrag();
    finishTransition();
    if (document.fullscreenElement===viewer) document.exitFullscreen().catch(()=>{});
    if (scope.signal.aborted) return;
    const selected = gallery[active]?.closest('button.ff-photo,a[href]');
    const target = selected?.isConnected && selected.getClientRects().length ? selected : opener;
    if (target?.isConnected) target.focus({preventScroll:target===opener});
  });
  const steps = { ArrowRight:1,ArrowUp:1,PageUp:1,ArrowLeft:-1,ArrowDown:-1,PageDown:-1 };
  dialog.addEventListener('keydown',event=>{
    if (event.ctrlKey || event.altKey || event.metaKey) return;
    if (event.key==='Delete' || event.key==='Backspace') {
      event.preventDefault();
      dialog.close();
    } else if (steps[event.key] && gallery.length>1) {
      event.preventDefault();
      select(active+steps[event.key]);
    }
  });
  dialog.addEventListener('click',event=>{
    if (tools.open && !tools.contains(event.target)) tools.open = false;
  });
  stage.addEventListener('wheel',event=>{
    if (event.target!==photo || event.ctrlKey || !event.deltaY) return;
    event.preventDefault();
    // Wheel events from a trackpad can arrive in a burst for one zoom step.
    if (photo.hidden || event.timeStamp-lastWheelAt<150) return;
    lastWheelAt = event.timeStamp;
    zoomTo(scale*(event.deltaY>0 ? .5 : 1.5),{origin:{x:event.clientX,y:event.clientY},animate:true});
  },{passive:false});
  scope.listen(reducedMotion,'change',()=>{
    if (reducedMotion.matches) {
      syncThumbnails();
      stopZoomAnimation();
      if (panPosition) render({constrain:false});
      clearDrag();
      finishTransition();
      scheduleSlideshow();
    }
  });
  enableLightboxGestures(stage,dialog,{
    click:event=>{ if (event.target===photo) toggleActual(event); },
    viewpoint:grabViewpoint,
    zoom:zoomTo,
    pan:delta=>render({constrain:false,delta,followPan:!reducedMotion.matches}),
    settleZoom:momentum=>{
      const start = reducedMotion.matches ? null : getComputedStyle(photo).transform;
      if (start && momentum) {
        shiftX += momentum.x;
        shiftY += momentum.y;
      }
      render();
      animateZoomFrom(start);
      scheduleSlideshow();
    },
    drag,
    settle:settleDrag,
    navigate:step=>select(active+step),
    dismiss:dismissDrag,
  });

  const inlinePhotos = new Set(triggers.filter(img=>img.matches('.prose :is(p,li) > img') &&
    getComputedStyle(img).display.startsWith('inline')));
  for (const img of triggers) {
    const trigger = document.createElement('button');
    trigger.type = 'button';
    trigger.className = img===cover ? 'ff-photo ff-photo-cover' : 'ff-photo';
    trigger.setAttribute('aria-label',[body.dataset.image,img.alt].filter(Boolean).join(' · '));
    if (inlinePhotos.has(img)) trigger.dataset.inlinePhoto = '';
    const item = img.closest('picture') || img;
    const hero = img===cover ? item.closest('.entry-cover-hero') : null;
    if (hero) {
      hero.append(trigger);
    } else {
      item.before(trigger);
      trigger.append(item);
    }
    trigger.setAttribute('aria-haspopup','dialog');
    trigger.addEventListener('click',()=>{
      opener = trigger;
      gallery = images.filter(image=>image===img || image.getClientRects().length>0);
      thumbTrack.replaceChildren(...gallery.map((image,index)=>{
        const thumb = document.createElement('button');
        const preview = new Image();
        thumb.type = 'button';
        thumb.setAttribute('aria-label',(index+1)+' · '+(image.alt || body.dataset.image));
        preview.alt = '';
        preview.referrerPolicy = image.referrerPolicy;
        preview.src = image.currentSrc || image.src;
        preview.loading = 'lazy';
        thumb.append(preview);
        thumb.addEventListener('click',()=>select(index));
        return thumb;
      }));
      previous.hidden = next.hidden = thumbsToggle.hidden = autoplay.hidden = thumbs.hidden = gallery.length===1;
      thumbs.inert = false;
      stopSlideshow();
      tools.open = false;
      select(gallery.indexOf(img));
      dialog.showModal();
      syncThumbnails();
      close.focus({preventScroll:true});
    });
  }
}

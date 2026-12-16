export function enableLightboxGestures(stage,dialog,{click,viewpoint,zoom,pan,settleZoom,drag,settle,navigate,dismiss}) {
  const pointers = new Map();
  const hasTouchEvents = 'ontouchstart' in window;
  let gesture;
  let moved = false;
  let pinched = false;
  let tap;

  dialog.addEventListener('touchstart',event=>{
    const control = event.target.closest('button,summary');
    const point = event.changedTouches[0];
    tap = control && event.touches.length===1 ? {control,point} : null;
  },{passive:true});
  dialog.addEventListener('touchcancel',()=>{ tap = null; },{passive:true});
  dialog.addEventListener('touchend',event=>{
    if (!tap) return;
    const {control,point} = tap;
    tap = null;
    const release = event.changedTouches[0];
    if (!event.cancelable || event.touches.length || release.identifier!==point.identifier ||
        Math.hypot(release.clientX-point.clientX,release.clientY-point.clientY)>8 ||
        !control.contains(document.elementFromPoint(release.clientX,release.clientY))) return;
    // A tap immediately after moving the image may have its compatibility click suppressed.
    event.preventDefault();
    control.click();
  },{passive:false});

  function pinchPoints() {
    const [first,second] = pointers.values();
    return {
      midpoint:{x:(first.x+second.x)/2,y:(first.y+second.y)/2},
      distance:Math.hypot(first.x-second.x,first.y-second.y),
    };
  }
  function begin(point,time) {
    const view = viewpoint();
    const pinch = pointers.size===2 ? pinchPoints() : null;
    gesture = {origin:pinch?.midpoint ?? point,view,distance:pinch?.distance ?? 0,
      axis:null,swipeStart:null,panPoint:null,samples:[{point,time}]};
  }
  function releaseMomentum(point,time,axis,duration=30) {
    const recent = gesture.samples.filter(sample=>time-sample.time<100);
    // Three recent positions and the release distinguish a flick from a brief jump.
    if (recent.length<3) return 0;
    const elapsed = time-recent[0].time;
    const distance = point[axis]-recent[0].point[axis];
    return elapsed>0 && Math.abs(distance)>3 ? distance/elapsed*duration : 0;
  }
  function sample(point,time) {
    const {samples} = gesture;
    samples.push({point,time});
    while (time-samples[0].time>=100) samples.shift();
  }
  function panDelta(point) {
    const {origin,panPoint} = gesture;
    if (!panPoint && Math.hypot(point.x-origin.x,point.y-origin.y)<5) return;
    gesture.panPoint = point;
    moved = true;
    if (panPoint) return {x:point.x-panPoint.x,y:point.y-panPoint.y};
  }
  function trackSlide(point,dx,dy) {
    if (!gesture.axis) {
      if (Math.max(Math.abs(dx),Math.abs(dy))<5) return;
      gesture.axis = Math.abs(dx)>=Math.abs(dy) ? 'x' : 'y';
      moved = true;
    }
    const {axis} = gesture;
    if (gesture.swipeStart===null) {
      if (axis==='x' && Math.abs(dx)<=15) return;
      gesture.swipeStart = point[axis];
    }
    drag(point[axis]-gesture.swipeStart,axis);
  }
  function start(id,point,time) {
    if (pointers.size===2) return;
    if (!pointers.size) moved = pinched = false;
    pointers.set(id,point);
    if (pointers.size===2) {
      pinched = moved = true;
      drag(0);
    }
    begin(point,time);
  }
  function move(point,time) {
    const {origin,view} = gesture;
    if (pointers.size===2) {
      const {midpoint,distance} = pinchPoints();
      if (gesture.distance>0) zoom(view.scale*distance/gesture.distance,
        {origin,view,pinching:true,delta:panDelta(midpoint)});
      return;
    }
    const dx = point.x-origin.x, dy = point.y-origin.y;
    sample(point,time);
    if (view.scale>1.001 || pinched) {
      const delta = panDelta(point);
      if (delta) pan(delta);
      return;
    }
    if (Math.max(Math.abs(dx),Math.abs(dy))>8) moved = true;
    trackSlide(point,dx,dy);
  }
  function finish(id,point,time,commit,touch=false) {
    const last = pointers.get(id);
    if (!last) return;
    pointers.delete(id);
    if (pointers.size) {
      begin(pointers.values().next().value,time);
      return;
    }
    const {axis,swipeStart,view} = gesture;
    if (pinched || view.scale>1.001) {
      let momentum;
      if (!pinched && commit && point && gesture.panPoint) {
        // A touch release coasts for a shorter distance than a mouse release at the same speed.
        const duration = touch ? 110 : 210;
        momentum = {x:releaseMomentum(point,time,'x',duration),y:releaseMomentum(point,time,'y',duration)};
      }
      return settleZoom(momentum);
    }
    if (!commit || swipeStart===null) return settle();
    const offset = last[axis]-swipeStart;
    const momentum = releaseMomentum(point ?? last,time,axis);
    if (axis==='y') {
      if (Math.abs(offset)>50 || Math.abs(momentum)>5) {
        dismiss(Math.sign(momentum || offset));
        return;
      }
    } else {
      const projected = offset+momentum;
      const direction = Math.abs(projected)>=(stage.clientWidth+16)/2 ? Math.sign(projected)
        : Math.abs(momentum)>10 ? Math.sign(momentum) : 0;
      if (direction) {
        navigate(-direction);
        return;
      }
    }
    settle();
  }

  const fromEvent = event => ({x:event.clientX,y:event.clientY});
  const pointerHandled = event => !hasTouchEvents || event.pointerType!=='touch';
  const touchId = point => `touch-${point.identifier}`;
  stage.addEventListener('pointerdown',event=>{
    if (!pointerHandled(event) || event.button || event.target.closest('button') || pointers.size===2) return;
    start(event.pointerId,fromEvent(event),event.timeStamp);
    event.target.setPointerCapture(event.pointerId);
  });
  stage.addEventListener('pointermove',event=>{
    if (!pointerHandled(event) || !pointers.has(event.pointerId)) return;
    const point = fromEvent(event);
    pointers.set(event.pointerId,point);
    move(point,event.timeStamp);
  });
  for (const type of ['pointerup','pointercancel','lostpointercapture']) stage.addEventListener(type,event=>{
    if (!pointerHandled(event)) return;
    const released = type==='pointerup';
    const canceledTouch = type==='pointercancel' && event.pointerType==='touch';
    finish(event.pointerId,released ? fromEvent(event) : null,event.timeStamp,released || canceledTouch,
      event.pointerType==='touch');
  });
  // Use the browser's delivered touch samples for touch gestures. Pointer and touch streams may be coalesced differently.
  if (hasTouchEvents) {
    stage.addEventListener('touchstart', event=>{
      if (event.target.closest('button')) return;
      const time = performance.now();
      for (const point of Array.from(event.changedTouches)) start(touchId(point),fromEvent(point),time);
    },{passive:true});
    stage.addEventListener('touchmove', event=>{
      const time = performance.now();
      let point;
      for (const touch of Array.from(event.changedTouches)) {
        const id = touchId(touch);
        if (!pointers.has(id)) continue;
        point = fromEvent(touch);
        pointers.set(id,point);
      }
      if (point) move(point,time);
    },{passive:true});
    for (const type of ['touchend','touchcancel']) stage.addEventListener(type,event=>{
      const time = performance.now();
      for (const point of Array.from(event.changedTouches)) {
        finish(touchId(point),type==='touchend' ? fromEvent(point) : null,time,true,true);
      }
    },{passive:true});
  }
  stage.addEventListener('click',event=>{
    if (moved || event.target.closest('button')) return;
    if (event.target===stage) dialog.close();
    else click(event);
  });
  dialog.addEventListener('close',()=>{
    if (dialog.open) return;
    pointers.clear();
    tap = null;
    moved = pinched = false;
  });
}

export function enhancePostStack(stack,scope) {
  const cards = [...stack.querySelectorAll('.stack-card')];
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  let selected = -1;
  let visible = false;
  let frame = 0;
  let pointer;
  let touch;

  function select(index) {
    if (index===selected) return;
    cards[selected]?.removeAttribute('data-front');
    selected = index;
    cards[index]?.setAttribute('data-front','');
    stack.toggleAttribute('data-open',index>=0);
  }

  function reset() {
    cancelAnimationFrame(frame);
    frame = 0;
    stack.style.removeProperty('--tilt-x');
    stack.style.removeProperty('--tilt-y');
    if (!stack.querySelector(':focus-visible')) select(-1);
  }

  function track() {
    frame = 0;
    const box = stack.getBoundingClientRect();
    if (!box.width || !box.height) return;
    const u = (pointer.clientX-box.left)/box.width;
    const v = (pointer.clientY-box.top)/box.height;
    // Slice the stationary container, independent of card transforms and paint order.
    const inside = u>=0 && u<1 && v>=0 && v<=1;
    if (inside) select(Math.floor(u*cards.length));
    else if (selected>=0 && !cards[selected].matches(':focus-visible')) select(-1);
    if (reduced.matches) return;
    const clamp = (angle,max)=>Math.max(-max,Math.min(max,angle)).toFixed(2)+'deg';
    stack.style.setProperty('--tilt-x',clamp((.5-v)*10,12));
    stack.style.setProperty('--tilt-y',clamp((u-.5)*15,22));
  }

  scope.observe(new IntersectionObserver(([entry])=>{
    visible = entry.isIntersecting;
    if (!visible) reset();
  }),stack);
  scope.listen(window,'pointermove',event=>{
    if (!visible || event.pointerType!=='mouse' || document.documentElement.dataset.wall!=='fullscreen') return;
    pointer = event;
    if (!frame) frame = requestAnimationFrame(track);
  },{passive:true});
  scope.listen(document.documentElement,'pointerleave',event=>{
    if (event.pointerType==='mouse') reset();
  });
  scope.listen(reduced,'change',reset);
  scope.dispose(()=>cancelAnimationFrame(frame));

  scope.listen(stack,'focusin',event=>{
    if (event.target.matches(':focus-visible')) select(cards.indexOf(event.target));
  });
  scope.listen(stack,'focusout',event=>{
    if (!stack.contains(event.relatedTarget)) select(-1);
  });
  scope.listen(stack,'keydown',event=>{
    if (event.key!=='ArrowLeft' && event.key!=='ArrowRight') return;
    event.preventDefault();
    const index = cards.indexOf(event.target)+(event.key==='ArrowRight' ? 1 : -1);
    cards[(index+cards.length)%cards.length].focus({preventScroll:true});
  });

  // A horizontal swipe is local to the stack. Keep vertical page scrolling native.
  scope.listen(stack,'touchstart',event=>{
    touch = event.touches.length===1 ? event.touches[0] : null;
  },{passive:true});
  scope.listen(stack,'touchend',event=>{
    const start = touch;
    touch = null;
    if (!start || cards.length<2) return;
    const end = event.changedTouches[0];
    const dx = end.clientX-start.clientX;
    if (Math.abs(dx)<30 || Math.abs(dx)<=Math.abs(end.clientY-start.clientY)) return;
    if (event.cancelable) event.preventDefault();
    select((Math.max(0,selected)+(dx<0 ? 1 : -1)+cards.length)%cards.length);
  },{passive:false});
}

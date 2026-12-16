export function enhanceAdvertisements(scope) {
  const groups = new Map();
  const site = new URL(document.querySelector('.navbar .brand').href).pathname;
  for (const card of document.querySelectorAll('[data-ad]')) {
    const key = 'ff:ad:'+site+':'+card.dataset.ad;
    if (!groups.has(key)) groups.set(key,[]);
    groups.get(key).push(card);
  }
  for (const [key,cards] of groups) {
    const limits = cards.map(card=>Number(card.dataset.adLimit)).filter(limit=>limit>0);
    const limit = limits.length ? Math.min(...limits) : 0;
    const count = () => {
      try { return Math.max(0,parseInt(localStorage.getItem(key),10) || 0); }
      catch { return 0; }
    };
    const releaseFocus = () => {
      if (cards.some(card=>card.contains(document.activeElement))) {
        document.getElementById('content-column').focus({preventScroll:true});
      }
    };
    const hide = () => {
      releaseFocus();
      for (const card of cards) card.hidden = true;
    };
    if (limit && count()>=limit) {
      hide();
      continue;
    }
    function observeVisible() {
      observer.disconnect();
      if (!document.hidden) for (const card of cards) observer.observe(card);
    }
    function stopObserving() {
      observer?.disconnect();
      document.removeEventListener('visibilitychange',observeVisible);
    }
    const observer = limit ? new IntersectionObserver(entries=>{
      if (document.hidden || !entries.some(entry=>entry.isIntersecting && entry.intersectionRatio>0)) return;
      stopObserving();
      const previous = count();
      if (previous>=limit) hide();
      else {
        try { localStorage.setItem(key,String(previous+1)); } catch {}
      }
    }) : null;
    if (observer) {
      observeVisible();
      scope.listen(document,'visibilitychange',observeVisible);
      scope.dispose(stopObserving);
    }
    for (const card of cards) {
      const close = card.querySelector('[data-dismiss-ad]');
      if (!close) continue;
      close.hidden = false;
      close.addEventListener('click',()=>{
        stopObserving();
        if (matchMedia('(prefers-reduced-motion: reduce)').matches) {
          hide();
          return;
        }
        releaseFocus();
        for (const copy of cards) copy.inert = true;
        card.dataset.adClosing = '';
        const motion = card.animate([
          {translate:'0',opacity:1},
          {translate:'100%',opacity:0},
        ],{duration:300,easing:'ease-out',fill:'forwards'});
        const clearMotion = () => {
          delete card.dataset.adClosing;
          motion.cancel();
        };
        scope.dispose(clearMotion);
        motion.finished.then(()=>{
          hide();
          clearMotion();
        },()=>{});
      });
    }
  }
}

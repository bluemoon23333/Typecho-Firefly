// Horizontal link rows let the page keep scrolling once an edge is reached.
export function enhanceLinkScroll(scroll,scope) {
  const area = scroll.parentElement;
  function syncEdges() {
    const maximum = scroll.scrollWidth - scroll.clientWidth;
    area.toggleAttribute('data-overflow',maximum > 1);
    area.toggleAttribute('data-left',scroll.scrollLeft > 1);
    area.toggleAttribute('data-right',scroll.scrollLeft < maximum - 1);
    scroll.tabIndex = maximum > 1 ? 0 : -1;
  }
  scope.listen(scroll,'scroll',syncEdges,{passive:true});
  scope.observe(new ResizeObserver(syncEdges),scroll);
  scope.listen(scroll,'wheel',event => {
    if (event.ctrlKey || Math.abs(event.deltaX) >= Math.abs(event.deltaY)) return;
    const scale = event.deltaMode===1 ? 16 : event.deltaMode===2 ? scroll.clientWidth : 1;
    const before = scroll.scrollLeft;
    const maximum = scroll.scrollWidth - scroll.clientWidth;
    if (event.deltaY < 0 ? before<=1 : before>=maximum-1) return;
    scroll.scrollLeft = Math.max(0,Math.min(maximum,before+event.deltaY*scale));
    if (before !== scroll.scrollLeft) event.preventDefault();
  },{passive:false});
  document.fonts.ready.then(()=>{ if (!scope.signal.aborted) syncEdges(); });
  syncEdges();
}

export function centerCategory(scroll, item, behavior = 'instant') {
  const bounds = item.getBoundingClientRect();
  const inStrip = scroll.contains(item);
  const origin = inStrip ? scroll : item.closest('.category-bar');
  // Fixed links use their position in the bar. A scrolling pill uses its position on the track.
  const center = (bounds.left + bounds.right) / 2 - origin.getBoundingClientRect().left;
  const left = (inStrip ? scroll.scrollLeft : 0) + center - scroll.clientWidth / 2;
  scroll.scrollTo({left,behavior});
}

export function categoryFeedback() {
  let pending;

  function clear(owner = pending?.owner, {restoreScroll = true} = {}) {
    if (!pending || pending.owner !== owner) return;
    pending.link.removeAttribute('data-category-pending');
    if (restoreScroll) pending.scroll.scrollLeft = pending.left;
    pending = undefined;
  }

  return {
    show(link, owner) {
      if (pending && pending.owner === owner && pending.link === link) return;
      clear();
      const scroll = link?.closest('.category-bar')?.querySelector('.category-scroll');
      if (!scroll) return;
      pending = {owner,link,scroll,left:scroll.scrollLeft};
      link.setAttribute('data-category-pending','');
      centerCategory(scroll,link);
    },
    clear,
  };
}

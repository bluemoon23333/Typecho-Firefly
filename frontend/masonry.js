export function arrangeCards(container, appearance, scope) {
  const cards = [...container.querySelectorAll(':scope > .post-card-wrapper')];
  if (cards.length < 2) return;
  const root = document.documentElement;
  const minimum = Number(container.dataset.masonry);
  let frame = 0;

  function arrange() {
    frame = 0;
    const gap = parseFloat(getComputedStyle(container).columnGap);
    const width = container.clientWidth;
    const columns = Math.floor((width + gap) / (minimum + gap));
    if (appearance.values[appearance.layoutKey()] !== 'grid' || columns < 2) {
      container.removeAttribute('data-packed');
      container.style.removeProperty('--packed-height');
      return;
    }

    const itemWidth = (width - (columns - 1) * gap) / columns;
    container.style.setProperty('--packed-width',itemWidth+'px');
    container.setAttribute('data-packed','');
    const heights = cards.map(card=>card.getBoundingClientRect().height);
    const offsets = Array(columns).fill(0);
    cards.forEach((card,index)=>{
      const column = offsets.indexOf(Math.min(...offsets));
      card.style.setProperty('--packed-x',column*(itemWidth+gap)+'px');
      card.style.setProperty('--packed-y',offsets[column]+'px');
      offsets[column] += heights[index]+gap;
    });
    container.style.setProperty('--packed-height',Math.max(...offsets)-gap+'px');
  }

  function schedule() {
    if (!frame) frame = requestAnimationFrame(arrange);
  }
  const sizeObserver = new ResizeObserver(schedule);
  scope.observe(sizeObserver,container);
  cards.forEach(card=>sizeObserver.observe(card));
  scope.observe(new MutationObserver(schedule),root,{attributes:true,attributeFilter:['data-layout','data-mobile']});
  scope.listen(appearance.desktop,'change',schedule);
  scope.dispose(()=>cancelAnimationFrame(frame));
  schedule();
}

const rowHeight = 42;
const overscan = 8;

export function mountPlaylist(list, createRow) {
  const content = list.firstElementChild;
  const rows = new Map();
  const lifecycle = new AbortController();
  let tracks;
  let active = -1;
  let revealActive = true;
  let savedTop = 0;
  let frame = 0;

  function reveal(position) {
    const top = content.offsetTop + position * rowHeight;
    if (top < list.scrollTop || top + rowHeight > list.scrollTop + list.clientHeight) {
      list.scrollTo({top,behavior:'instant'});
    }
  }

  function draw() {
    if (!tracks?.length || list.inert || !list.clientHeight || list.closest('details:not([open])')) return;
    // A hidden drawer can report zero scroll even while it still has a saved position.
    if (list.scrollTop !== savedTop) list.scrollTo({top:savedTop,behavior:'instant'});
    if (revealActive && active >= 0) {
      reveal(active);
      revealActive = false;
    }
    savedTop = list.scrollTop;
    const start = Math.max(0,Math.floor((savedTop-content.offsetTop)/rowHeight)-overscan);
    const end = Math.min(tracks.length,Math.ceil((savedTop+list.clientHeight-content.offsetTop)/rowHeight)+overscan);
    const positions = Array.from({length:end-start},(_,offset)=>start+offset);
    const focus = document.activeElement;
    if (focus?.parentElement === content) {
      const position = Number(focus.dataset.musicTrack);
      if (!positions.includes(position)) {
        positions.push(position);
        positions.sort((a,b)=>a-b);
      }
    }
    const visible = new Set(positions);
    for (const [position,row] of rows) {
      if (visible.has(position)) continue;
      row.remove();
      rows.delete(position);
    }
    let next = content.firstElementChild;
    for (const position of positions) {
      let row = rows.get(position);
      if (!row) {
        row = createRow(tracks[position],position);
        row.style.insetBlockStart = `${position*rowHeight}px`;
        rows.set(position,row);
      }
      if (row !== next) content.insertBefore(row,next);
      next = row.nextElementSibling;
      if (position === active) row.setAttribute('aria-current','true');
      else row.removeAttribute('aria-current');
    }
  }

  function update() {
    if (frame) return;
    frame = requestAnimationFrame(() => {
      frame = 0;
      draw();
    });
  }

  list.addEventListener('scroll',() => {
    if (list.inert || !list.clientHeight || list.closest('details:not([open])')) return;
    savedTop = list.scrollTop;
    update();
  },{passive:true,signal:lifecycle.signal});
  list.addEventListener('keydown',event => {
    const row = event.target.closest('[data-music-track]');
    if (!row || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
    const position = Number(row.dataset.musicTrack);
    const destinations = {ArrowDown:position+1,ArrowUp:position-1,Home:0,End:tracks.length-1};
    if (!Object.hasOwn(destinations,event.key)) return;
    const next = Math.max(0,Math.min(tracks.length-1,destinations[event.key]));
    event.preventDefault();
    reveal(next);
    savedTop = list.scrollTop;
    draw();
    rows.get(next)?.focus({preventScroll:true});
  },{signal:lifecycle.signal});
  const observer = new ResizeObserver(update);
  observer.observe(list);

  return {
    update,
    scrollPosition() { return savedTop; },
    restoreScroll(position, selection) {
      savedTop = position;
      active = selection;
      revealActive = false;
      update();
    },
    load(items) {
      if (tracks === items) return;
      tracks = items;
      rows.clear();
      content.replaceChildren();
      content.style.height = `${items.length*rowHeight}px`;
      revealActive = true;
      savedTop = 0;
      update();
    },
    select(position) {
      if (active !== position) revealActive = true;
      active = position;
      update();
    },
    dispose() {
      lifecycle.abort();
      observer.disconnect();
      cancelAnimationFrame(frame);
    },
  };
}

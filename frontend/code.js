const plainLanguages = new Set(['','text','txt','plaintext','plain','ansi']);

function ranges(spec = '') {
  return spec.split(',').map(item => item.trim().split('-').map(Number))
    .filter(([first, last = first]) => first > 0 && first <= last)
    .map(([first, last = first]) => [first, last]);
}

function toggleButton(body, initial, change) {
  const button = document.createElement('button');
  button.className = 'ff-fold';
  button.type = 'button';
  let expanded = initial;
  function update(interacted = false) {
    button.setAttribute('aria-expanded', String(expanded));
    button.textContent = expanded ? body.dataset.less : body.dataset.more;
    change(expanded,interacted);
  }
  button.addEventListener('click', () => { expanded = !expanded; update(true); });
  update();
  return button;
}

function applyTextMarks(code, source, spans) {
  if (!spans?.length) return;
  const boundaries = new Map();
  for (const [,start,length] of spans) {
    boundaries.set(start,0);
    boundaries.set(start+length,0);
  }
  let bytes = 0, chars = 0;
  for (const char of source) {
    if (boundaries.has(bytes)) boundaries.set(bytes,chars);
    const point = char.codePointAt(0);
    bytes += point < 128 ? 1 : point < 2048 ? 2 : point < 65536 ? 3 : 4;
    chars += char.length;
  }
  boundaries.set(bytes,chars);
  const hits = spans.map(([type,offset,length])=>({type,start:boundaries.get(offset),end:boundaries.get(offset+length)}))
    .sort((a,b)=>a.start-b.start || b.end-a.end);
  const walker = document.createTreeWalker(code,NodeFilter.SHOW_TEXT);
  const nodes = [];
  while (walker.nextNode()) nodes.push(walker.currentNode);
  let offset = 0, index = 0;
  for (const node of nodes) {
    const end = offset + node.length;
    let cursor = offset;
    while (index < hits.length && hits[index].end <= offset) index++;
    const fragment = document.createDocumentFragment();
    for (let j=index; j<hits.length && hits[j].start<end; j++) {
      const hit = hits[j];
      const from = Math.max(cursor,hit.start), to = Math.min(end,hit.end);
      if (to <= from) continue;
      fragment.append(node.data.slice(cursor-offset,from-offset));
      const mark = document.createElement('mark');
      mark.dataset.kind = hit.type;
      mark.textContent = node.data.slice(from-offset,to-offset);
      fragment.append(mark);
      cursor = to;
    }
    if (fragment.childNodes.length) {
      fragment.append(node.data.slice(cursor-offset));
      node.replaceWith(fragment);
    }
    offset = end;
  }
}

export function enhanceFrames(body,scope) {
  const pending = new Map();
  const reduceMotion = matchMedia('(prefers-reduced-motion: reduce)');
  let status;
  let announcementTimer;
  scope.dispose(()=>clearTimeout(announcementTimer));

  function foldStatus() {
    if (status) return;
    status = document.createElement('span');
    status.className = 'sr-only';
    status.setAttribute('role','status');
    status.setAttribute('aria-atomic','true');
    status.setAttribute('data-code-fold-status','');
    body.after(status);
  }

  function syncCodeScroll(pre) {
    if (!pre.clientWidth) return;
    if (pre.scrollWidth > pre.clientWidth) {
      pre.tabIndex = 0;
      pre.setAttribute('role','region');
    } else {
      pre.removeAttribute('tabindex');
      pre.removeAttribute('role');
    }
  }
  const scrollObserver = new ResizeObserver(entries => {
    const blocks = new Set(entries.map(({target})=>target.closest('pre')));
    for (const block of blocks) syncCodeScroll(block);
  });
  scope.dispose(()=>scrollObserver.disconnect());

  function announceFold(expanded) {
    if (!status) return;
    clearTimeout(announcementTimer);
    status.textContent = expanded ? body.dataset.codeExpanded : body.dataset.codeCollapsed;
    announcementTimer = setTimeout(()=>{ status.textContent = ''; },1000);
  }
  async function paint(frame) {
    const {source,language,rows,spans} = pending.get(frame);
    pending.delete(frame);
    if (scope.signal.aborted) return;
    try {
      const {colorMarkers,syntaxLines} = await import('./code-syntax.js');
      if (scope.signal.aborted) return;
      const input = language==='ansi'
        ? new TextDecoder().decode(Uint8Array.from(atob(frame.dataset.ansi),char=>char.charCodeAt(0)))
        : source;
      const result = await syntaxLines(input,language);
      if (scope.signal.aborted || !result || result.length!==rows.length) return;
      if (result.map(line=>line.textContent).join('\n')!==source) return;
      if (spans?.length) {
        const fragment = document.createDocumentFragment();
        for (const line of result) {
          const holder = document.createElement('span');
          holder.append(line);
          fragment.append(holder,'\n');
        }
        applyTextMarks(fragment,source,spans);
        Array.from(fragment.children).forEach((line,i)=>rows[i].replaceChildren(...line.childNodes));
      } else {
        result.forEach((line,i)=>rows[i].replaceChildren(line));
      }
      for (const row of rows) if (row.dataset.mark || spans?.length) colorMarkers(row);
    } catch { /* Text, folding and copy work independently of syntax assets. */ }
  }
  for (const frame of body.querySelectorAll('.ff-frame')) {
    const code = frame.querySelector('pre > code');
    const pre = code.parentElement;
    const source = code.textContent;
    const language = frame.dataset.language.toLowerCase();
    const markers = ['mark', 'ins', 'del'].map(type => [type, ranges(frame.dataset[type])]);
    const diffMarkers = new Map();
    for (const [type, lines] of [['ins',frame.dataset.diffIns],['del',frame.dataset.diffDel]]) {
      if (lines) for (const line of lines.split(',')) diffMarkers.set(Number(line), type);
    }
    const marks = JSON.parse(frame.dataset.textMarks || '{}');
    const rows = [];
    const text = source.split('\n');
    const fragment = document.createDocumentFragment();
    text.forEach((line, i) => {
      const row = document.createElement('span');
      row.className = 'ff-line';
      row.dataset.number = String(i + Number(frame.dataset.start));
      for (const [type, spans] of markers) {
        if (spans.some(([from, to]) => from <= i+1 && i+1 <= to)) row.dataset.mark = type;
      }
      for (const [type,label,range] of marks.labels || []) {
        for (const [first,last] of ranges(range)) {
          if (first <= i+1 && i+1 <= last) row.dataset.mark = type;
          if (first === i+1) row.dataset.label = label;
        }
      }
      const diffMarker = diffMarkers.get(i+1);
      if (diffMarker) {
        row.dataset.mark = diffMarker;
        row.dataset.diffSign = diffMarker === 'ins' ? '+' : '-';
      }
      row.append(line);
      rows.push(row);
      fragment.append(row);
      if (i+1 < text.length) fragment.append('\n');
    });
    code.replaceChildren(fragment);
    applyTextMarks(code,source,marks.spans);
    code.classList.add('ff-lines');
    if (frame.dataset.numbers==='1') {
      const digits = rows.at(-1).dataset.number.length;
      if (digits>2) frame.style.setProperty('--code-line-digits',digits);
    }
    const folding = body.dataset.codeFold !== '0';
    const sections = folding ? ranges(frame.dataset.collapse) : [];
    // Merge overlapping sections so every control owns a distinct set of lines.
    const merged = [];
    for (const [first, last] of sections.sort((a,b) => a[0] - b[0])) {
      if (first > rows.length) break;
      const previous = merged.at(-1);
      if (previous && first <= previous[1]) previous[1] = Math.max(previous[1], last);
      else merged.push([first, last]);
    }
    for (const [first,last] of merged) {
      const section = rows.slice(first-1, last);
      const button = toggleButton(body, false, expanded => {
        for (const row of section) row.classList.toggle('ff-section-hidden', !expanded);
      });
      rows[first-1].before(button);
    }
    scrollObserver.observe(pre);
    scrollObserver.observe(code);
    syncCodeScroll(pre);
    const preview = Number(body.dataset.codeFoldPreview ?? 8);
    const threshold = Number(body.dataset.codeFoldThreshold ?? 15);
    if (folding && rows.length > Math.max(preview,threshold)) {
      foldStatus();
      frame.style.setProperty('--ff-code-preview-lines',preview);
      frame.append(toggleButton(body,body.dataset.codeFoldDefault==='0',(expanded,interacted)=>{
        const returnToCode = interacted && !expanded && frame.getBoundingClientRect().top<0;
        frame.classList.toggle('ff-short',!expanded);
        if (returnToCode) {
          frame.scrollIntoView({block:'start',behavior:reduceMotion.matches ? 'instant' : 'smooth'});
        }
        if (interacted) announceFold(expanded);
      }));
      for (const row of rows.slice(preview)) row.classList.add('ff-beyond-preview');
      for (const button of code.querySelectorAll('button')) {
        if (button.nextElementSibling?.classList.contains('ff-beyond-preview')) button.classList.add('ff-beyond-preview');
      }
    }
    if (source && source.length<=100000 && (!plainLanguages.has(language) || frame.dataset.ansi)) {
      pending.set(frame,{source,language,rows,spans:marks.spans});
    }
  }
  if (!pending.size) return;
  if (!('IntersectionObserver' in window)) {
    for (const frame of pending.keys()) paint(frame);
    return;
  }
  const observer = new IntersectionObserver(entries=>{
    for (const {target,isIntersecting} of entries) {
      if (!isIntersecting || !pending.has(target)) continue;
      observer.unobserve(target);
      paint(target);
    }
  },{rootMargin:'500px 0px'});
  for (const frame of pending.keys()) observer.observe(frame);
  scope.dispose(()=>observer.disconnect());
}

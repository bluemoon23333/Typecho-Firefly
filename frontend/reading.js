import { enhanceGroups } from './code-groups.js';
import { enhanceCodeCopy } from './code-copy.js';

export function enhanceReading(scope, reader, session, scrollToInitialAnchor) {
  const body = document.querySelector('[data-read]');
  for (const photo of body?.querySelectorAll('picture.ff-attachment > img') ?? []) {
    const fallback = () => {
      if (!photo.complete || photo.naturalWidth) return;
      const sources = [...photo.parentElement.querySelectorAll('source')];
      const failed = sources.findIndex(source=>source.srcset.includes(photo.currentSrc+' '));
      for (const source of sources.slice(0,failed<0 ? sources.length : failed+1)) source.remove();
    };
    scope.listen(photo,'error',fallback);
    if (photo.complete) fallback();
  }
  const drawerToggle = document.querySelector('[data-reading-toc]');
  const drawer = drawerToggle && document.getElementById(drawerToggle.getAttribute('aria-controls'));
  const desktop = matchMedia('(min-width:1024px)');
  const root = document.documentElement;
  let scrollFrame;
  let syncToc;
  function setDrawer(open) {
    if (!drawer) return;
    if (open) drawer.hidden = false;
    document.body.classList.toggle('immersive-directory-open',open);
    drawer.inert = !open;
    drawerToggle.setAttribute('aria-expanded',String(open));
    const label = open ? drawerToggle.dataset.collapse : drawerToggle.dataset.expand;
    drawerToggle.setAttribute('aria-label',label);
    drawerToggle.title = label;
    if (syncToc) schedule();
  }
  function setImmersive(enabled, continued=false) {
    if (enabled===document.body.classList.contains('immersive')) return;
    const position = session.position;
    const focused = document.activeElement;
    const fromDrawer = drawer?.contains(focused) || drawerToggle===focused;
    if (!continued) session.position = enabled ? window.scrollY : null;
    if (!continued) {
      // Sidebar and header reflow would otherwise move the explicit scroll position.
      root.setAttribute('data-reader-scroll','');
      cancelAnimationFrame(scrollFrame);
      scrollFrame = requestAnimationFrame(() => {
        scrollFrame = requestAnimationFrame(() => root.removeAttribute('data-reader-scroll'));
      });
    }
    document.body.classList.toggle('immersive',enabled);
    reader.setAttribute('aria-pressed',String(enabled));
    reader.setAttribute('aria-label',enabled ? reader.dataset.exit : reader.dataset.enter);
    reader.title = reader.getAttribute('aria-label');
    setDrawer(enabled);
    if (drawerToggle) drawerToggle.hidden = !enabled;
    if (!enabled && fromDrawer && desktop.matches) reader.focus({preventScroll:true});
    // Swup scrolls to the new article, its fragment, or the saved history position.
    if (!continued) window.scrollTo({top:enabled ? 0 : position ?? 0,behavior:'instant'});
    syncToc?.(!enabled && fromDrawer && !desktop.matches ? focused : undefined);
  }
  if (reader) {
    reader.hidden = false;
    reader.addEventListener('click', () => setImmersive(!document.body.classList.contains('immersive')));
    drawerToggle?.addEventListener('click',() => setDrawer(drawerToggle.getAttribute('aria-expanded')!=='true'));
    drawer?.querySelector('[data-close-reading-toc]').addEventListener('click',() => {
      setDrawer(false);
      drawerToggle.focus({preventScroll:true});
    });
    scope.listen(window,'keydown',event => {
      if (event.key!=='Escape' || event.defaultPrevented || !document.body.classList.contains('immersive')
        || document.fullscreenElement || document.querySelector('dialog[open]')) return;
      event.preventDefault();
      setImmersive(false);
      reader.focus({preventScroll:true});
    });
    scope.listen(desktop,'change',() => { if (!desktop.matches) setImmersive(false); });
    scope.dispose(() => {
      cancelAnimationFrame(scrollFrame);
      root.removeAttribute('data-reader-scroll');
      document.body.classList.remove('immersive','immersive-directory-open');
    });
    if (!desktop.matches) session.position = null;
    else if (session.position!==null || body.dataset.immersiveDefault==='1') setImmersive(true,session.position!==null);
  }

  enhanceCodeCopy(body,scope);
  enhanceGroups(body);
  if (body.querySelector('.ff-diagram[data-kind=mermaid],.ff-diagram[data-light]')) {
    import('./diagrams.js').then(({ enhanceDiagrams }) => { if (!scope.signal.aborted) enhanceDiagrams(body,scope); });
  }
  if (body.querySelector('img') || document.querySelector('.entry-cover img,img.entry-cover')) import('./lightbox.js').then(({ lightbox }) => { if (!scope.signal.aborted) lightbox(body,scope); });
  if (body.querySelector('.ff-math')) import('./math.js').then(({ renderMath }) => { if (!scope.signal.aborted) renderMath(body); });
  if (body.querySelector('.ff-frame')) import('./code.js').then(({ enhanceFrames }) => { if (!scope.signal.aborted) enhanceFrames(body,scope); });
  const spoilers = body.querySelectorAll('.ff-spoiler');
  for (const spoiler of spoilers) {
    const contents = spoiler.querySelector(':scope > .ff-spoiler-text');
    if (!contents || spoiler.closest('a,button')) continue;
    const reveal = document.createElement('button');
    reveal.className = 'ff-spoiler-button';
    reveal.type = 'button';
    reveal.setAttribute('aria-label', body.dataset.spoiler);
    reveal.setAttribute('aria-expanded', 'false');
    spoiler.prepend(reveal);
    reveal.addEventListener('click', () => {
      reveal.setAttribute('aria-expanded', String(spoiler.toggleAttribute('data-revealed')));
    });
  }
  if (spoilers.length) {
    let touched;
    scope.listen(document,'click',event => {
      if (event.pointerType !== 'touch') return;
      const spoiler = event.target.closest('.ff-spoiler');
      if (spoiler === touched) return;
      touched?.removeAttribute('data-touch-revealed');
      touched = spoiler && body.contains(spoiler) ? spoiler : null;
      touched?.setAttribute('data-touch-revealed','');
    });
  }
  function findAnchor(fragment) {
    if (!fragment) return;
    let target;
    const hash = fragment.slice(1);
    target = document.getElementById(hash);
    try { target ??= document.getElementById(decodeURIComponent(hash)); } catch { return; }
    if (target && body.contains(target)) return target;
  }
  function openAnchorContainers(target) {
    let opened = false;
    for (let el = target; el && el !== body; el = el.parentElement) {
      if (el.matches('.ff-code-panel[hidden]')) {
        document.getElementById(el.getAttribute('aria-labelledby'))?.click();
        opened ||= !el.hidden;
      }
      if (el.matches('details:not([open])')) {
        el.open = true;
        opened = true;
      }
    }
    return opened;
  }
  function revealAnchor(scroll) {
    const target = findAnchor(location.hash);
    if (!target) return;
    const opened = openAnchorContainers(target);
    if (scroll === 'always' || (scroll === 'revealed' && opened)) target.scrollIntoView();
  }
  scope.listen(window,'hashchange',()=>revealAnchor('revealed'));
  const initialScroll = scrollToInitialAnchor ? 'always' : undefined;
  if (body.dataset.tocEnabled !== '1') return revealAnchor(initialScroll);
  scope.listen(document,'click',event => {
    if (event.defaultPrevented || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    const link = event.target.closest?.('[data-toc] a[href^="#"]');
    const target = link && findAnchor(link.hash);
    if (!target) return;
    // Swup writes same-page fragments without dispatching hashchange. Open the target before it scrolls.
    if (openAnchorContainers(target)) schedule();
    if (drawer?.contains(link)) {
      if (!target.hasAttribute('tabindex')) target.tabIndex = -1;
      target.focus({preventScroll:true});
    }
  },{capture:true});
  const headings = [...body.querySelectorAll('h1,h2,h3,h4,h5,h6')]
    .filter(el => !el.closest('pre,code,template,[data-footnote-heading]'));
  const reserved = new Set([...document.querySelectorAll('[id]')].map(el => el.id));
  const min = Math.min(...headings.map(el => Number(el.tagName[1])));
  const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
  const list = document.createElement('ol');
  const tocIds = [];
  let chapter = 0;
  for (const heading of headings) {
    const text = [...heading.childNodes].filter(node=>!node.matches?.('a[data-heading-permalink]'))
      .map(node=>node.textContent).join('').trim();
    if (!heading.id) {
      const base = text.toLowerCase().replace(/[^\p{L}\p{N}\s_-]/gu,'').replace(/\s+/g,'-') || 'section';
      let id = base, suffix = 0;
      while (reserved.has(id)) id = base + '-' + ++suffix;
      heading.id = id;
      reserved.add(id);
    }
    const level = Number(heading.tagName[1]) - min;
    if (level > 2) continue;
    tocIds.push(heading.id);
    const li = document.createElement('li');
    const link = document.createElement('a');
    link.href = '#' + encodeURIComponent(heading.id);
    const label = document.createElement('span');
    label.textContent = text;
    link.append(label);
    link.setAttribute('aria-label',label.textContent);
    link.title = label.textContent;
    link.dataset.badge = level === 0 ? String(++chapter) : level === 1 ? '•' : '·';
    li.append(link);
    list.append(li);
  }
  const floating = document.querySelector('[data-floating-toc]');
  const inline = document.querySelector('.toc-inline');
  const floatingNav = floating?.querySelector('[data-toc]');
  const inlineNav = inline?.querySelector('[data-toc]');
  const directories = [];
  for (const nav of document.querySelectorAll('[data-toc]')) {
    const rendered = nav.querySelector(':scope > :is([data-sidebar-toc],[data-toc-empty])');
    const details = nav.closest('details');
    // The in-article directory is a fallback for pages without a floating control.
    if (floating && inline && details === inline) continue;
    if (floating && details === floating) nav.hidden = false;
    if (!list.children.length) continue;
    const copy = list.cloneNode(true);
    if (rendered) rendered.replaceWith(copy);
    else nav.append(copy);
    directories.push({list:copy,links:[...copy.querySelectorAll('a')],first:null,height:0});
    nav.hidden = false;
    if (details) {
      details.addEventListener('toggle',schedule);
    }
  }
  const sideTocs = [...document.querySelectorAll('.sidebar:not(.mobile) .toc-side')];

  function scrollDirectoryTo(list,item,behavior) {
    if (!list) return;
    const view = list.getBoundingClientRect();
    const row = item.getBoundingClientRect();
    if (row.top < view.top || row.bottom > view.bottom) {
      list.scrollTo({top:list.scrollTop + row.top - view.top - (list.clientHeight-row.height)/2,behavior});
    }
  }

  syncToc = (focused = document.activeElement) => {
    const sidebar = sideTocs.find(nav => nav.getClientRects().length > 0);
    const immersive = document.body.classList.contains('immersive');
    const hideFloating = Boolean(sidebar || immersive);
    const hideInline = Boolean(floating || sidebar || immersive || !list.children.length);
    const from = focused?.closest('[data-toc]') ??
      (floating?.contains(focused) ? floatingNav : inline?.contains(focused) ? inlineNav :
        focused===drawerToggle ? drawer : null);
    if (inline) inline.hidden = hideInline;
    if (floating) {
      if (hideFloating) floating.open = false;
      floating.hidden = hideFloating;
    }
    if (!from) return;
    const hidden = from===floatingNav ? hideFloating : from===inlineNav ? hideInline :
      from===drawer ? !immersive : !from.getClientRects().length;
    if (!hidden) return;

    const visible = immersive ? drawer : sidebar || floatingNav || inlineNav;
    const details = visible?.closest('details');
    const previous = focused.closest('a');
    const matching = previous && [...(visible?.querySelectorAll('a') ?? [])].find(link=>link.hash===previous.hash);
    const link = matching || visible?.querySelector('a[aria-current]') || visible?.querySelector('a');
    if (link && (!details || previous)) {
      if (details) details.open = true;
      link.focus({preventScroll:visible!==inlineNav});
      scrollDirectoryTo(link.closest('ol'),link,'instant');
    } else {
      (details?.querySelector('summary') || (immersive && reader) ||
        document.getElementById('content-column'))?.focus({preventScroll:true});
    }
  };
  scope.listen(window,'resize',()=>syncToc());
  syncToc();
  if (floating) {
    const summary = floating.querySelector('summary');
    scope.listen(document,'click',event => {
      if (floating.open && !floating.contains(event.target)) {
        if (floating.contains(document.activeElement)) summary.focus({preventScroll:true});
        floating.open = false;
      }
    });
    floating.addEventListener('keydown', event => {
      if (!floating.open || event.key !== 'Escape') return;
      event.preventDefault();
      floating.open = false;
      summary.focus({preventScroll:true});
    });
    floating.addEventListener('click', event => {
      const link = event.target.closest('[data-toc] a');
      if (!link || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
      const heading = findAnchor(link.hash);
      if (!heading) return;
      heading.tabIndex = -1;
      heading.focus({preventScroll:true});
      floating.open = false;
    });
  }
  let frame = 0;
  let current;
  let visible = [];
  let firstIndex = -1, lastIndex = -1;
  const visibilityOptions = {contentVisibilityAuto:true,visibilityProperty:true};
  function updateLocation() {
    frame = 0;
    const active = [];
    const viewportHeight = innerHeight;
    let closest, distance = Infinity;
    for (const heading of headings) {
      if (!(heading.checkVisibility?.(visibilityOptions) ?? heading.getClientRects().length)) continue;
      const {top,bottom} = heading.getBoundingClientRect();
      if (top < viewportHeight && bottom > 0) active.push(heading.id);
      else if (!active.length && Math.abs(top) < distance) {
        closest = heading;
        distance = Math.abs(top);
      }
    }
    if (!active.length && closest) active.push(closest.id);
    let fromHash;
    try { fromHash = decodeURIComponent(location.hash.slice(1)); } catch {}
    const activeId = active.includes(fromHash) ? fromHash : active[0];
    // Every directory is a clone of the same list. Deeper headings can be active without a link.
    if (current !== activeId || active.length !== visible.length || active.some((id,i)=>id!==visible[i])) {
      const ids = new Set(active);
      const previous = new Set(visible);
      firstIndex = -1;
      tocIds.forEach((id,index) => {
        const marked = ids.has(id);
        if (!marked && !previous.has(id)) return;
        if (marked) {
          if (firstIndex < 0) firstIndex = index;
          lastIndex = index;
        }
        for (const {links} of directories) {
          const link = links[index];
          if (marked !== previous.has(id)) link.toggleAttribute('data-toc-visible',marked);
          if (activeId !== current) {
            if (id === activeId) link.setAttribute('aria-current','location');
            else if (id === current) link.removeAttribute('aria-current');
          }
        }
      });
      current = activeId;
      visible = active;
    }
    for (const directory of directories) {
      const {list,links} = directory;
      const height = list.clientHeight;
      const resized = height!==directory.height;
      directory.height = height;
      if (firstIndex < 0 || !height || list.closest('details:not([open])') || getComputedStyle(list).visibility==='hidden') {
        list.removeAttribute('data-toc-marker');
        directory.first = null;
        continue;
      }
      const first = links[firstIndex];
      const view = list.getBoundingClientRect();
      const item = first.getBoundingClientRect();
      const last = firstIndex === lastIndex ? item : links[lastIndex].getBoundingClientRect();
      list.style.setProperty('--toc-marker-top',item.top - view.top + list.scrollTop+'px');
      list.style.setProperty('--toc-marker-height',last.bottom-item.top+'px');
      list.toggleAttribute('data-toc-marker',true);
      if (directory.first!==first || resized) {
        const focused = document.activeElement;
        const target = list.contains(focused) && focused.matches('a:focus-visible') ? focused : first;
        scrollDirectoryTo(list,target,reducedMotion.matches ? 'instant' : 'smooth');
      }
      directory.first = first;
    }
  }
  function schedule() {
    if (directories.length && !frame) frame = requestAnimationFrame(updateLocation);
  }
  scope.listen(window,'scroll',schedule,{passive:true});
  scope.listen(window,'resize',schedule);
  scope.observe(new ResizeObserver(schedule),body);
  scope.dispose(()=>cancelAnimationFrame(frame));
  revealAnchor(initialScroll);
  schedule();
}

import Swup, { Location, updateHistoryRecord } from 'swup';
import { calendarNavigationHeaders } from './calendar.js';
import { categoryFeedback } from './category-bar.js';
import './partial-navigation.css';

const shell = '#ff-page-shell';
const wallpaperImages = '[data-swup-persist="ff-wallpaper-images"]';
const start = 'meta[data-ff-page-head=start]';
const end = 'meta[data-ff-page-head=end]';

function pageHead(doc) {
  const after = doc.querySelector(end);
  let node = doc.querySelector(start)?.nextElementSibling;
  if (!node || !after) return null;
  const elements = [];
  while (node && node !== after) {
    if (!node.matches('meta:not([http-equiv]),link,script[type="application/ld+json"]')) return null;
    elements.push(node);
    node = node.nextElementSibling;
  }
  return node === after ? elements : null;
}

const galleryScript = '#ff-page-shell article.entry .prose[data-ff-gallery] script';
function mountGallery() {
  const script = document.querySelector(galleryScript);
  const container = script?.closest('.prose')?.querySelector('#media-gallery-app');
  if (!container || container.querySelector('input')) return;
  // Parsed documents have inert scripts. Only remount the server-verified gallery.
  const active = document.createElement('script');
  active.textContent = script.textContent;
  script.replaceWith(active);
}

function hasForeignScripts(doc) {
  return Boolean(doc.querySelector('base')) || [...doc.scripts].some(script=>{
    if (script.matches('[data-ff-appearance],[data-ff-chrome-init],[data-ff-main],[type="application/ld+json"],[type="application/json"]')) return false;
    if (!script.attributes.length && script.matches(galleryScript) && doc.querySelectorAll(galleryScript).length===1) return false;
    // Browser extensions and asynchronous SDKs in the live head are not page components.
    if (doc===document && (script.hasAttribute('data-ff-analytics-sdk')
      || /^(chrome|moz|safari-web)-extension:/.test(script.src)
      || (script.src && script.async && doc.head.contains(script)))) return false;
    return true;
  });
}

function reflectRoute(doc, incoming, previous) {
  const marker = document.querySelector(end);
  for (const node of incoming) {
    const index = previous.findIndex(existing=>existing.outerHTML===node.outerHTML);
    marker.before(index<0 ? node.cloneNode(true) : previous.splice(index,1)[0]);
  }
  for (const node of previous) node.remove();
  document.body.className = doc.body.className;
  for (const option of ['data-sidebar','data-tablet-sidebar','style']) {
    const value = doc.body.getAttribute(option);
    if (value===null) document.body.removeAttribute(option);
    else document.body.setAttribute(option,value);
  }
}

function navigationProgress(bar, reduce) {
  let owner, animation;
  function clear() {
    animation?.cancel();
    animation = undefined;
    owner = undefined;
    bar.removeAttribute('data-loading');
  }
  function cancel(id) {
    if (owner === id) clear();
  }
  return {
    start(id) {
      if (owner === id) return;
      clear();
      owner = id;
      bar.setAttribute('data-loading','');
      if (!reduce.matches) {
        animation = bar.animate([{transform:'scaleX(0)'},{transform:'scaleX(.95)'}],
          {duration:8000,easing:'cubic-bezier(.1,.05,.1,1)',fill:'forwards'});
      }
    },
    finish(id) {
      if (owner !== id) return;
      clear();
      if (!reduce.matches) {
        animation = bar.animate([{transform:'scaleX(1)',opacity:1},{transform:'scaleX(1)',opacity:0}],
          {duration:500,easing:'ease-out'});
      }
    },
    cancel,
    clear,
  };
}

function navigationLayout(base, index, hasHomeLayout) {
  const path = url=>url.pathname.replace(/\/$/,'');
  const homePaths = [path(base),path(index)];
  const body = document.body;
  const duration = 220;
  let active, titleTimer;

  function position(grid) {
    return grid.getBoundingClientRect().top + scrollY;
  }
  function offset(node) {
    return new DOMMatrix(getComputedStyle(node).transform).m42;
  }
  function move(element, from, to, duration, fill='none') {
    return element.animate([{transform:`translateY(${from}px)`},{transform:`translateY(${to}px)`}],
      {duration,easing:'linear',fill});
  }
  function clear() {
    clearTimeout(titleTimer);
    active?.animations.forEach(animation=>animation.cancel());
    body.removeAttribute('data-ff-wall-changing');
    body.removeAttribute('data-ff-wall-target');
    active = undefined;
  }

  return {
    start(visit) {
      clear();
      const mode = document.documentElement.dataset.wall;
      if (!hasHomeLayout || !visit.animation.animate || visit.to.hash
        || !['banner','fullscreen'].includes(mode) || body.classList.contains('immersive')) return;
      const url = new URL(visit.to.url,base);
      const wasHome = body.classList.contains('is-home');
      const target = path(url).replace(/\/page\/1$/,'');
      const home = !url.searchParams.has('s') && homePaths.includes(target);
      if (!home && !wasHome) return;

      active = {id:visit.id,animations:[]};
      const changingRoute = home !== wasHome;
      const wall = changingRoute && mode==='banner' && document.querySelector('[data-wallpaper]');
      // Commit the outgoing transform before setting the destination styles.
      if (wall) void getComputedStyle(wall).transform;
      active.wall = wall;
      body.setAttribute('data-ff-wall-changing','');
      if (!changingRoute) return;
      body.dataset.ffWallTarget = home ? 'home' : 'inner';

      const grid = document.getElementById('main-grid');
      const hero = grid.previousElementSibling;
      const previous = (hero?.matches('.hero,.post-lead') ? hero.getBoundingClientRect().height : 0)
        + parseFloat(getComputedStyle(grid).marginTop);
      const space = home ? '--wall-home-height' : '--wall-inner-gap';
      // Measure the other route's offset with the same responsive sizes as the page layout.
      const transform = grid.style.transform;
      grid.style.transform = `translateY(calc(var(${space}) - ${previous}px))`;
      const shift = offset(grid);
      grid.style.transform = transform;
      if (Math.abs(shift)<1 || (mode!=='fullscreen' && Math.abs(shift)>innerHeight*.75)) return;
      active.grid = grid;
      active.gridAnimation = move(grid,0,shift,duration,'forwards');
      active.animations.push(active.gridAnimation);
    },
    capture(id) {
      if (active?.id!==id) return;
      const backdrop = active.wall && active.wall.getAnimations().find(animation=>animation.transitionProperty==='transform');
      return {
        grid:active.grid && {top:position(active.grid),remaining:Math.max(0,duration-(active.gridAnimation.currentTime || 0))},
        wall:backdrop && {offset:offset(active.wall),remaining:Math.max(0,duration-(backdrop.currentTime || 0))},
      };
    },
    replace(id, previous) {
      if (!previous || active?.id!==id) return;
      active.animations.splice(0).forEach(animation=>animation.cancel());
      active.grid = active.wall = null;
      body.removeAttribute('data-ff-wall-target');
      let gridAnimation;
      if (previous.grid) {
        const grid = document.getElementById('main-grid');
        const shift = previous.grid.top - position(grid);
        if (Math.abs(shift)>=1) {
          gridAnimation = move(grid,shift,0,previous.grid.remaining || 120);
          active.animations.push(gridAnimation);
        }
      }
      // An early response can replace the backdrop before its CSS transition ends.
      if (previous.wall?.remaining > 0 && document.documentElement.dataset.wall==='banner' && innerWidth>=1024) {
        const wall = document.querySelector('[data-wallpaper]');
        if (wall) {
          const next = offset(wall);
          const shift = previous.wall.offset - next;
          if (Math.abs(shift)>=1) {
            active.animations.push(move(wall,previous.wall.offset,next,previous.wall.remaining));
            const title = document.querySelector('.inner-hero');
            if (title) active.animations.push(move(title,shift,0,previous.wall.remaining));
          }
        }
      }
      return gridAnimation;
    },
    finish(id) {
      if (active?.id!==id) return;
      titleTimer = setTimeout(()=>body.removeAttribute('data-ff-wall-changing'),200);
    },
    cancel(id) {
      if (active?.id===id) clear();
    },
    clear,
  };
}

export function installNavigation(dispose, mount, readingSession) {
  const initial = document.querySelector(shell);
  if (!pageHead(document) || hasForeignScripts(document)) return;
  const base = new URL(document.querySelector('.navbar .brand').href);
  const admin = new URL(initial.dataset.ffAdmin).pathname.replace(/\/?$/,'/');
  const index = new URL(initial.dataset.ffIndex);
  const actions = new URL(index.href.replace(/\/?$/,'/')+'action/').pathname;
  const uploads = new URL('usr/uploads/',base).pathname;
  const revision = initial.dataset.ffNavigation;
  const script = document.querySelector('script[data-ff-main]').getAttribute('src');
  const reduce = matchMedia('(prefers-reduced-motion: reduce)');
  const progress = navigationProgress(document.querySelector('[data-ff-route-progress]'),reduce);
  const layout = navigationLayout(base,index,initial.dataset.ffHomeLayout==='1');
  const category = categoryFeedback();
  const progressId = visit=>visit.meta.progressTicket ?? visit.id;
  const categoryOwner = visit=>visit.meta.progressTicket ?? visit;
  const analyticsActive = ()=>Boolean(document.querySelector('[data-ff-analytics-active]'));
  let linkSequence = 0;
  let pendingLink;

  function cancelPendingLink() {
    if (pendingLink == null) return;
    progress.cancel(pendingLink);
    category.clear(pendingLink);
    pendingLink = undefined;
  }
  function compatible(doc) {
    return doc && doc.querySelector(shell)?.dataset.ffNavigation===revision
      && doc.querySelector('script[data-ff-main]')?.getAttribute('src')===script
      && !hasForeignScripts(doc) && pageHead(doc)
      && (!analyticsActive() || doc.querySelector('meta[data-ff-analytics-page]'));
  }
  const swup = new Swup({
    containers:[shell],
    animationSelector:'#ff-route-content',
    cache:false,
    timeout:8000,
    ignoreVisit(href,{el} = {}) {
      const url = new URL(href,location.href);
      const samePage = url.pathname===location.pathname && url.search===location.search;
      // Let Swup retain its history record when selecting an article heading.
      const headingLink = url.hash && el?.closest('[data-toc] a,[data-heading-permalink]');
      return url.origin!==location.origin || !url.pathname.startsWith(base.pathname)
        || [admin,actions,uploads].some(path=>url.pathname.startsWith(path) || url.pathname===path.slice(0,-1))
        || /\.(?:xml|txt|zip|json|pdf|avif|bmp|gif|jpe?g|png|svg|webp)$/i.test(url.pathname)
        || ['preview','replyTo','_'].some(key=>url.searchParams.has(key))
        || (analyticsActive() && Boolean(url.search))
        || (samePage && url.hash && !headingLink)
        || Boolean(el?.closest('[data-no-swup],[download],[data-cal-action],.comment-reply,.cancel-comment-reply,[data-float-jump]'));
    },
  });
  const scrollPositions = new Map();
  let renderedIndex = history.state?.index;
  let keepSavedScroll = false;
  let movingToTop = false;
  const root = document.documentElement;
  function setHistoryScroll(restoring) {
    root.toggleAttribute('data-ff-history-scroll',restoring);
  }
  function rememberScroll(settle = scrollPositions.get(renderedIndex)?.settle) {
    if (renderedIndex == null || history.state?.index !== renderedIndex) return;
    scrollPositions.set(renderedIndex,{left:scrollX,top:scrollY,behavior:'instant',settle});
  }
  function releaseSavedScroll() {
    movingToTop = false;
    window.removeEventListener('wheel',scrollInsteadOfReturningToTop);
    keepSavedScroll = false;
    setHistoryScroll(false);
  }

  function rememberAutomaticTop() {
    movingToTop = scrollY !== 0;
    keepSavedScroll = movingToTop;
    if (movingToTop) window.addEventListener('wheel',scrollInsteadOfReturningToTop,{passive:false});
    else window.removeEventListener('wheel',scrollInsteadOfReturningToTop);
    if (renderedIndex!=null) scrollPositions.set(renderedIndex,{left:0,top:0,behavior:'instant'});
  }
  function scrollInsteadOfReturningToTop(event) {
    if (!event.isTrusted || !event.cancelable || event.defaultPrevented || event.ctrlKey || !event.deltaY) return;
    // Let a scrollable panel handle the wheel while it can still move in this direction.
    for (let el = event.target; el instanceof Element && el !== document.scrollingElement; el = el.parentElement) {
      const max = el.scrollHeight - el.clientHeight;
      if (max > 0 && /^(auto|scroll)$/.test(getComputedStyle(el).overflowY)
        && (event.deltaY > 0 ? el.scrollTop<max : el.scrollTop>0)) return;
    }
    const units = event.deltaMode===2 ? innerHeight
      : event.deltaMode===1 ? parseFloat(getComputedStyle(document.body).lineHeight) || 16 : 1;
    // Stopping an in-flight smooth scroll also consumes this wheel's native movement.
    event.preventDefault();
    releaseSavedScroll();
    window.scrollBy({left:event.deltaX*units,top:event.deltaY*units,behavior:'instant'});
    rememberScroll(true);
  }
  function adoptFragment() {
    const next = Location.fromUrl(location.href);
    if (history.state !== null || next.url !== swup.location.url) return;
    // Native fragment links add a browser entry. Give Swup its index without adding another entry.
    const index = swup.currentHistoryIndex + 1;
    updateHistoryRecord(null,{index});
    swup.currentHistoryIndex = renderedIndex = index;
    swup.location = next;
    releaseSavedScroll();
    rememberScroll(false);
  }
  window.addEventListener('hashchange',event=>{
    if (event.newURL === location.href && Location.fromUrl(event.oldURL).url === swup.location.url) adoptFragment();
  });
  window.addEventListener('scroll',()=>{
    if (movingToTop && scrollY === 0 && history.state?.index === renderedIndex) releaseSavedScroll();
    if (!swup.navigating && !keepSavedScroll) rememberScroll();
  },{passive:true});
  const scrollKeys = new Set(['ArrowUp','ArrowDown','PageUp','PageDown','Home','End',' ']);
  for (const event of ['wheel','touchmove','pointerdown','keydown']) {
    window.addEventListener(event,input=>{
      if (!input.isTrusted) return;
      if (movingToTop) {
        // A link activation must not turn an animation frame into the reading position.
        if (event === 'pointerdown' || event === 'wheel') return;
        if (event === 'keydown') {
          if (!scrollKeys.has(input.key) || input.target.closest?.('input,textarea,select,[contenteditable]')) return;
          if (input.key === ' ' && input.target.closest?.('button,summary,[role=button]')) return;
        }
        window.scrollTo({left:scrollX,top:scrollY,behavior:'instant'});
        rememberScroll(true);
      }
      releaseSavedScroll();
    },{passive:true});
  }
  swup.hooks.on('link:anchor',(visit,{hash})=>{
    releaseSavedScroll();
    const readingAnchor = document.body.classList.contains('immersive')
      && visit.trigger.el?.closest('#ff-reader-directory');
    if (readingAnchor || history.state?.ffReadingAnchor) {
      updateHistoryRecord(null,{ffReadingAnchor:readingAnchor ? hash : null});
    }
  });
  swup.hooks.before('link:self',visit=>{
    releaseSavedScroll();
    visit.meta.scrollToSelf = true;
  });
  swup.hooks.on('link:self',visit=>{
    swup.location = Location.fromUrl(location.href);
    if (visit.meta.smoothTop) rememberAutomaticTop();
    else rememberScroll();
  });
  document.addEventListener('click',event=>{
    if (event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    if (event.target.closest?.('[data-float-jump],.hero-down')) releaseSavedScroll();
  },true);
  document.addEventListener('click',event=>{
    if (pendingLink == null || event.defaultPrevented || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    const link = event.target.closest?.('a[href]');
    if (link && !link.hasAttribute('download') && (!link.target || link.target.toLowerCase()==='_self')
      && ['http:','https:'].includes(link.protocol)) cancelPendingLink();
  });
  document.addEventListener('firefly:replace-page-url',event=>{
    event.preventDefault();
    const next = Location.fromUrl(event.detail.url);
    if (swup.navigating || next.origin!==location.origin || next.pathname!==location.pathname) return;
    try {
      // Back and forward visits use Swup's saved URL as well as the browser address.
      history.replaceState({...history.state,url:next.url+next.hash},'',next.href);
      swup.location = next;
      cancelPendingLink();
    } catch { /* Keep the current route if the history entry cannot be updated. */ }
  });
  swup.hooks.before('fetch:request',(_visit,{url,options})=>{
    options.cache = 'no-store';
    Object.assign(options.headers,calendarNavigationHeaders(url));
  });
  async function followTrackedLink(visit,{el,event},ticket) {
    let page;
    try {
      // Validate eligibility before Swup changes history and SDKs observe the new URL.
      const result = await swup.fetchPage(visit.to.url,{visit});
      if (compatible(new DOMParser().parseFromString(result.html,'text/html'))) page = result;
    } catch { /* Let the browser handle an unavailable response. */ }
    if (ticket!==pendingLink) return;
    pendingLink = undefined;
    if (page) swup.navigate(page.url+visit.to.hash,{meta:{analyticsPage:page,progressTicket:ticket}},{el,event});
    else {
      progress.cancel(ticket);
      category.clear(ticket);
      location.assign(visit.to.url+visit.to.hash);
    }
  }
  window.addEventListener('popstate',event=>{
    cancelPendingLink();
    category.clear();
    const next = Location.fromUrl(location.href);
    if (!swup.navigating && next.url === swup.location.url && event.state?.source === 'swup') {
      const index = event.state.index;
      renderedIndex = swup.currentHistoryIndex = index;
      swup.location = next;
      const saved = scrollPositions.get(index);
      movingToTop = false;
      window.removeEventListener('wheel',scrollInsteadOfReturningToTop);
      keepSavedScroll = Boolean(saved);
      setHistoryScroll(Boolean(saved));
      if (saved) requestAnimationFrame(()=>{
        // The browser can jump to the hash after popstate, even if the reader left it earlier.
        if (!swup.navigating && renderedIndex === index && history.state?.index === index && keepSavedScroll) {
          window.scrollTo(saved);
        }
      });
    }
  });
  window.addEventListener('pagehide',()=>{
    cancelPendingLink();
    releaseSavedScroll();
    layout.clear();
    progress.clear();
    category.clear();
  });
  swup.hooks.replace('link:click',(visit,args,follow)=>{
    if (!analyticsActive()) return follow(visit,args);
    // An in-page visit keeps the mounted document and its existing pageview.
    if (visit.to.url === visit.from.url) {
      if (!swup.navigating) cancelPendingLink();
      return follow(visit,args);
    }
    args.event.preventDefault();
    const ticket = pendingLink = ++linkSequence;
    category.show(args.el,ticket);
    progress.start(ticket);
    void followTrackedLink(visit,args,ticket);
  });
  swup.hooks.on('visit:start',visit=>{
    category.show(visit.trigger.el,categoryOwner(visit));
    visit.meta.beforeFallbackScroll = {left:scrollX,top:scrollY,behavior:'instant'};
    if (!visit.history.popstate) {
      adoptFragment();
      if (!movingToTop) rememberScroll();
    }
    // Allow the saved coordinates to win over automatic anchoring during a history swap.
    setHistoryScroll(visit.history.popstate && scrollPositions.has(history.state?.index));
    if (reduce.matches) visit.animation.animate = false;
    // Scroll to headings in their final position while the new content fades in.
    if (visit.to.hash) visit.animation.name = 'section-anchor';
    if (visit.animation.animate && innerWidth>=768 && !visit.to.hash) window.scrollTo({top:0,behavior:'instant'});
    progress.start(progressId(visit));
    layout.start(visit);
  });
  swup.hooks.on('visit:end',visit=>{
    layout.finish(visit.id);
    progress.finish(progressId(visit));
  });
  for (const hook of ['visit:abort','fetch:error','fetch:timeout']) {
    swup.hooks.on(hook,visit=>{
      category.clear(categoryOwner(visit));
      layout.cancel(visit.id);
      progress.cancel(progressId(visit));
    });
  }
  swup.hooks.replace('page:load',async (visit,args,load)=>{
    try {
      return visit.meta.analyticsPage ?? await load(visit,args);
    } catch (error) {
      category.clear(categoryOwner(visit));
      throw error;
    }
  });
  function openNativeDocument(visit) {
    const url = visit.to.url+visit.to.hash;
    const sourceIndex = renderedIndex;
    const pushedEntries = visit.history.popstate || sourceIndex == null ? 0 : history.state?.index - sourceIndex;
    if (!(pushedEntries>0)) {
      location.replace(url);
      return;
    }
    // Restore the current document's entry before assigning the native destination.
    const skip = swup.options.skipPopStateHandling;
    swup.options.skipPopStateHandling = event=>{
      swup.options.skipPopStateHandling = skip;
      swup.navigating = false;
      if (event.state?.index!==sourceIndex) return skip(event);
      swup.currentHistoryIndex = sourceIndex;
      swup.location = Location.fromUrl(location.href);
      window.scrollTo(visit.meta.beforeFallbackScroll);
      location.assign(url);
      return true;
    };
    history.go(-pushedEntries);
  }
  swup.hooks.replace('content:replace',async (visit,args,replace)=>{
    if (visit.done) return;
    const incoming = visit.to.document;
    const previousHead = pageHead(document);
    const nextHead = compatible(incoming) && pageHead(incoming);
    category.clear(categoryOwner(visit),{restoreScroll:!nextHead || !previousHead});
    if (!nextHead || !previousHead) {
      visit.abort();
      layout.cancel(visit.id);
      progress.cancel(progressId(visit));
      swup.classes.clear();
      openNativeDocument(visit);
      return;
    }
    const previousLayout = layout.capture(visit.id);
    if (document.body.classList.contains('immersive') && !incoming.querySelector('[data-floating-immersive]')) {
      visit.meta.readingExitScroll = readingSession.position;
    }
    // Swup restores the existing layers after inserting the shell. Skip requesting its replacement image.
    if (document.querySelector(wallpaperImages)) incoming.querySelector(wallpaperImages)?.replaceChildren();
    // Keep the visible section of the category strip for pages without a selected category.
    const categoryScrollLeft = document.querySelector('.category-scroll')?.scrollLeft;
    dispose();
    await replace(visit,args);
    reflectRoute(incoming,nextHead,previousHead);
    mountGallery();
    const routeGridAnimation = layout.replace(visit.id,previousLayout);
    const reading = mount({scrollToInitialAnchor:false,categoryScrollLeft,routeGridAnimation});
    // Resolve generated headings and open their containers before Swup positions the page.
    if (reading && (visit.to.hash || visit.meta.readingExitScroll != null)) await reading.catch(()=>{});
  });
  swup.hooks.replace('content:scroll',async (visit,args,scroll)=>{
    if (visit.done) return false;
    const readingExit = visit.meta.readingExitScroll;
    // A cross-page return to a chapter selected in the immersive directory opens that chapter again.
    if (readingExit == null && visit.history.popstate && visit.to.hash
      && history.state?.ffReadingAnchor === visit.to.hash && swup.getAnchorElement(visit.to.hash)) {
      visit.meta.restoreReadingAnchor = true;
      visit.scroll.target = visit.to.hash;
      return scroll(visit,args);
    }
    const saved = readingExit != null ? {top:readingExit,left:0,behavior:'instant',settle:true}
      : visit.history.popstate && scrollPositions.get(history.state?.index);
    // The browser can restore against the outgoing, shorter page before Swup swaps it.
    if (!saved) return scroll(visit,args);
    if (saved.settle) {
      // Let the restored header and sidebars settle before applying the reading position.
      await new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve)));
      if (visit.done) return false;
    }
    visit.meta.restoredScroll = true;
    window.scrollTo(saved);
    return true;
  });
  swup.hooks.before('scroll:anchor',(visit,{options})=>{
    if (visit.meta.restoreReadingAnchor && !reduce.matches) options.behavior = 'smooth';
  });
  swup.hooks.before('scroll:top',(visit,{options})=>{
    if (reduce.matches) return;
    if (!visit.meta.scrollToSelf && (!visit.animation.animate || visit.history.popstate || innerWidth>=768)) return;
    options.behavior = 'smooth';
    visit.meta.smoothTop = true;
  });
  swup.hooks.on('page:view',visit=>{
    if (visit.done) return;
    renderedIndex = history.state?.index;
    if (visit.meta.smoothTop) rememberAutomaticTop();
    else {
      movingToTop = false;
      window.removeEventListener('wheel',scrollInsteadOfReturningToTop);
      keepSavedScroll = visit.meta.restoredScroll===true;
    }
    const anchor = visit.to.hash ? document.getElementById(safeFragment(visit.to.hash)) : null;
    const bounds = anchor?.getBoundingClientRect();
    const restoredAwayFromAnchor = visit.meta.restoredScroll && bounds && (bounds.bottom<=0 || bounds.top>=innerHeight);
    const focus = (!restoredAwayFromAnchor && anchor) || document.getElementById('content-column');
    if (focus) {
      if (focus===anchor && !focus.hasAttribute('tabindex')) focus.tabIndex = -1;
      focus.focus({preventScroll:true});
    }
    if (!visit.meta.smoothTop) {
      if (visit.meta.readingExitScroll != null) rememberScroll(true);
      else if (!keepSavedScroll) rememberScroll();
    }
    document.dispatchEvent(new CustomEvent('firefly:navigation',{detail:{url:location.href}}));
  });
  window.dispatchEvent(new Event('firefly:navigation-ready'));
}

function safeFragment(hash) {
  try { return decodeURIComponent(hash.slice(1)); }
  catch { return ''; }
}

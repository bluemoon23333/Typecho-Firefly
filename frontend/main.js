import { enhanceAppearance } from './appearance-panel.js';
import './palette.styl';
import './site.css';
import './comments.css';
import { installNavigation } from './partial-navigation.js';
import './directories.css';
import './reading.css';
import './code-markers.css';
import './wiki.styl';

import { enhanceNavigation } from './navigation.js';
import { enhanceSiteChrome } from './site-chrome.js';
import { enhanceShare } from './share.js';
import { enhanceComments } from './comments.js';
import { createPageScope } from './page-scope.js';
import { enhanceImageReferrers } from './image-referrer.js';
import { centerCategory } from './category-bar.js';
import { sortTaxonomies } from './taxonomy-index.js';

let scope;
let refreshMusic;
let pendingMusic;
const readingSession = { position:null };
const {syncBrowserColor} = window.fireflyAppearance;
new MutationObserver(syncBrowserColor).observe(document.documentElement,{
  attributes:true,attributeFilter:['class','style']
});

function mountPage({scrollToInitialAnchor = true, categoryScrollLeft = 0, routeGridAnimation} = {}) {
  const page = scope = createPageScope();
  const reader = document.querySelector('[data-floating-immersive]');
  if (!reader) readingSession.position = null;
  enhanceImageReferrers(page);
  const load = (loaded,init) => loaded.then(module=>{ if (!page.signal.aborted) init(module); });
  const directory = document.querySelector('[data-friends]');
  if (directory) load(import('./friends.js'),({filterFriends})=>filterFriends(directory,page));
  if (document.querySelector('[data-directory-image]')) {
    load(import('./directory-media.js'),({enhanceDirectoryImages})=>enhanceDirectoryImages(page));
  }
  const waveCanvas = document.querySelector('canvas[data-waves]');
  if (waveCanvas) load(import('./waves.js'),({waves})=>waves(waveCanvas,page));
  const wallpaper = document.querySelector('[data-wallpaper]');
  if (wallpaper) load(import('./wallpaper.js'),({enhanceWallpaper,enhanceFullscreen})=>{
    enhanceWallpaper(wallpaper,page);
    if (document.documentElement.matches('[data-fullscreen=hero],[data-allow-fullscreen="1"]')) enhanceFullscreen(wallpaper,page);
  });
  const subtitle = document.querySelector('[data-banner-typewriter]');
  if (subtitle) load(import('./typewriter.js'),({enhanceTypewriter})=>enhanceTypewriter(subtitle,page));
  const appearance = window.fireflyAppearance;
  syncBrowserColor();
  enhanceAppearance(appearance,page);
  enhanceNavigation(document.querySelector('.navbar'),appearance.desktop,page);
  const arrows = document.querySelectorAll('.hero-down,.is-inner .inner-wall-cue');
  if (arrows.length) {
    const updateArrowVisibility = () => {
      for (const arrow of arrows) arrow.toggleAttribute('data-scrolled',window.scrollY > 100);
    };
    page.listen(window,'scroll',updateArrowVisibility,{passive:true});
    updateArrowVisibility();
  }
  const down = document.querySelector('.hero-down');
  if (down) {
    const viewport = window.visualViewport;
    const updateArrowPosition = () => {
      if (innerWidth < 1024 && /EdgA\//i.test(navigator.userAgent)) {
        const overlap = viewport && wallpaper
          ? Math.max(0,wallpaper.getBoundingClientRect().bottom-(viewport.height+viewport.offsetTop))
          : 0;
        down.style.setProperty('--scroll-cue-bottom',(104 + (overlap || 48)) + 'px');
      } else down.style.removeProperty('--scroll-cue-bottom');
    };
    page.listen(window,'resize',updateArrowPosition,{passive:true});
    if (viewport) {
      page.listen(viewport,'resize',updateArrowPosition,{passive:true});
      page.listen(viewport,'scroll',updateArrowPosition,{passive:true});
    }
    if (wallpaper) page.listen(wallpaper,'transitionend',updateArrowPosition);
    page.listen(window,'firefly:appearance',event=>{
      if (event.detail==='wall' || event.detail==='fullscreen') updateArrowPosition();
    });
    page.listen(down,'click',event => {
      if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
      event.preventDefault();
      const target = document.querySelector('#main-grid');
      document.querySelector('#content-column')?.focus({preventScroll:true});
      target.scrollIntoView({behavior:matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth'});
    });
    updateArrowPosition();
  }
  const categoryScroll = document.querySelector('.category-scroll');
  if (categoryScroll) {
    const area = categoryScroll.parentElement;
    const syncEdges = () => {
      const maximum = categoryScroll.scrollWidth - categoryScroll.clientWidth;
      area.toggleAttribute('data-overflow',maximum > 1);
      area.toggleAttribute('data-left',categoryScroll.scrollLeft > 1);
      area.toggleAttribute('data-right',categoryScroll.scrollLeft < maximum - 1);
      categoryScroll.tabIndex = maximum > 1 ? 0 : -1;
    };
    page.listen(categoryScroll,'scroll',syncEdges,{passive:true});
    page.observe(new ResizeObserver(syncEdges),categoryScroll);
    page.listen(categoryScroll,'wheel',event => {
      if (event.ctrlKey || Math.abs(event.deltaX) >= Math.abs(event.deltaY)) return;
      const scale = event.deltaMode===1 ? 16 : event.deltaMode===2 ? categoryScroll.clientWidth : 1;
      const before = categoryScroll.scrollLeft;
      const maximum = categoryScroll.scrollWidth - categoryScroll.clientWidth;
      if (event.deltaY < 0 ? before<=1 : before>=maximum-1) return;
      categoryScroll.scrollLeft = Math.max(0,Math.min(maximum,before+event.deltaY*scale));
      if (before !== categoryScroll.scrollLeft) event.preventDefault();
    },{passive:false});
    categoryScroll.scrollLeft = categoryScrollLeft;
    const active = area.closest('.category-bar').querySelector('[aria-current],[data-post-category],[data-category-filter]');
    if (active) {
      const banner = document.documentElement.dataset.wall==='banner';
      const bannerDelay = innerWidth<1024 && banner && !active.matches('.category-home');
      const behavior = bannerDelay || matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth';
      const reveal = () => {
        if (!page.signal.aborted) centerCategory(categoryScroll,active,behavior);
      };
      if (bannerDelay) {
        const timer = setTimeout(()=>requestAnimationFrame(()=>requestAnimationFrame(reveal)),220);
        page.dispose(()=>clearTimeout(timer));
      } else if (banner && routeGridAnimation && active.matches('[data-post-category]')) {
        // Delay the article's automatic horizontal scroll until the banner layout settles.
        routeGridAnimation.finished.then(reveal,()=>{});
      } else {
        reveal();
        const initialScroll = categoryScroll.scrollLeft;
        document.fonts.ready.then(() => {
          if (categoryScroll.scrollLeft===initialScroll) reveal();
        });
      }
    }
    syncEdges();
  }
  sortTaxonomies();
  for (const preview of document.querySelectorAll('.taxonomy-preview')) {
    const observer = new IntersectionObserver(entries => {
      for (const entry of entries) {
        entry.target.inert = entry.intersectionRatio < .99;
      }
    },{root:preview,threshold:.99});
    for (const link of preview.querySelectorAll('a')) observer.observe(link);
    page.dispose(() => observer.disconnect());
  }
  enhanceSiteChrome(page);
  const shareArticle = document.querySelector('[data-share-article]');
  if (shareArticle) enhanceShare(shareArticle,page);
  if (document.querySelector('img[data-cover-sources]')) load(import('./cover.js'),({enhanceCovers})=>enhanceCovers(page));
  if (document.querySelector('[data-ad]')) load(import('./advertisement.js'),({enhanceAdvertisements})=>enhanceAdvertisements(page));
  if (document.querySelector('.ff-calendar')) load(import('./calendar.js'),({enhanceCalendar})=>enhanceCalendar(page));
  const masonry = document.querySelector('.posts[data-masonry]');
  if (masonry) load(import('./masonry.js'),({arrangeCards})=>arrangeCards(masonry,appearance,page));
  for (const form of document.querySelectorAll('form[data-endpoint]')) {
    if (form.dataset.endpoint) load(import('./search.js'),({suggest})=>suggest(form,page));
  }
  const pager = document.querySelector('[data-page-jump]');
  if (pager) load(import('./page-jump.js'),({enhancePageJump})=>enhancePageJump(pager));
  const reading = document.querySelector('[data-read]') &&
    load(import('./reading.js'),({enhanceReading})=>enhanceReading(page,reader,readingSession,scrollToInitialAnchor));
  if (document.querySelector('[data-repository-url]')) load(import('./repository.js'),({enhanceRepositories})=>enhanceRepositories(page));
  if (refreshMusic) refreshMusic();
  else if (!pendingMusic && document.querySelector('[data-music-view]')) {
    const player = document.querySelector('[data-music]');
    if (player) pendingMusic = import('./music.js').then(({enhanceMusic})=>{ refreshMusic = enhanceMusic(player); });
  }
  if (document.querySelector('#comments')) {
    // Swup exposes the new form as soon as the page is mounted.
    enhanceComments(page);
  }
  for (const controls of document.querySelectorAll('[data-feed-copy]')) {
    const button = controls.querySelector('[data-copy-link]');
    const status = controls.querySelector('[data-copy-status]');
    const label = button.textContent;
    let timer;
    function reset() {
      clearTimeout(timer);
      button.classList.remove('is-copied');
      button.textContent = label;
      status.textContent = '';
    }
    page.dispose(reset);
    button.hidden = false;
    page.listen(button,'click',async () => {
      reset();
      try {
        await navigator.clipboard.writeText(button.dataset.copyLink);
        if (page.signal.aborted) return;
        button.classList.add('is-copied');
        button.textContent = button.dataset.success;
        status.textContent = status.dataset.copied;
        timer = setTimeout(reset,2000);
      } catch {
        if (page.signal.aborted) return;
        status.textContent = status.dataset.failed;
        controls.querySelector('a').focus();
        window.getSelection()?.selectAllChildren(controls.querySelector('code'));
      }
    });
  }
  return reading;
}

mountPage();
const petals = document.querySelector('[data-sakura-effect]');
if (petals) import('./sakura.js').then(({enhanceSakura})=>enhanceSakura(petals,createPageScope()));
const analytics = document.querySelector('[data-ff-analytics]');
if (analytics) import('./analytics.js').then(({enhanceAnalytics})=>enhanceAnalytics(analytics));
if (document.querySelector('[data-ff-navigation]')) {
  installNavigation(()=>scope.destroy(),mountPage,readingSession);
}

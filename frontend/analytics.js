import { analyticsProviders } from './analytics-providers.js';
import './analytics.css';

function publicUrl(value) {
  try {
    const url = new URL(value);
    return ['https:','http:'].includes(url.protocol) ? url.origin+url.pathname : '';
  } catch {
    return '';
  }
}

export function enhanceAnalytics(host) {
  const config = JSON.parse(host.dataset.ffAnalytics);
  const key = 'ff:analytics:'+host.dataset.ffAnalyticsSite;
  const revision = host.dataset.ffAnalyticsRevision;
  const panel = host.querySelector('#ff-analytics-panel');
  const open = host.querySelector('[data-analytics-open]');
  const accept = host.querySelector('[data-analytics-accept]');
  const decline = host.querySelector('[data-analytics-decline]');
  const eligible = () => Boolean(document.querySelector('meta[data-ff-analytics-page]')) && !location.search;
  const granted = 'allow';
  const denied = 'deny';
  const ask = host.dataset.ffAnalyticsAsk !== 'off';
  let decision = savedDecision();
  let providers;
  let shown = !decision && eligible();
  let visited = '';
  let referrer = publicUrl(document.referrer);

  function savedDecision() {
    if (!ask) return granted;
    try {
      const saved = JSON.parse(localStorage.getItem(key));
      if (saved?.revision===revision && [granted,denied].includes(saved.decision)) return saved.decision;
    } catch { /* Without storage, the choice applies to the current document. */ }
    return null;
  }

  function render() {
    host.hidden = !ask;
    if (!ask) return;
    panel.hidden = !shown;
    open.hidden = shown;
    open.setAttribute('aria-expanded',String(shown));
    accept.setAttribute('aria-pressed',String(decision===granted));
    decline.setAttribute('aria-pressed',String(decision===denied));
  }

  function applyVisit() {
    if (!eligible() || decision!==granted) return;
    if (!providers) {
      host.dataset.ffAnalyticsActive = '';
      providers = analyticsProviders(config,()=>decision===granted && eligible());
    }
    const url = publicUrl(location.href);
    if (visited===url) return;
    providers.view({url,title:document.title,referrer});
    visited = url;
    referrer = url;
  }

  function change(next, persist = false) {
    decision = next;
    shown = false;
    if (persist) {
      try { localStorage.setItem(key,JSON.stringify({revision,decision})); } catch {}
    }
    if (providers && decision!==granted) {
      providers.stop();
      // A new document stops the third-party listeners and recorders as well as theme events.
      location.reload();
      return;
    }
    render();
    if (persist) open.focus({preventScroll:true});
    applyVisit();
  }

  open.addEventListener('click',()=>{
    shown = true;
    render();
    (decision===granted ? accept : decline).focus({preventScroll:true});
  });
  panel.addEventListener('keydown',event=>{
    if (event.key!=='Escape') return;
    shown = false;
    render();
    open.focus({preventScroll:true});
  });
  accept.addEventListener('click',()=>change(granted,true));
  decline.addEventListener('click',()=>change(denied,true));
  document.addEventListener('firefly:navigation',()=>{
    if (!decision && eligible()) shown = true;
    render();
    applyVisit();
  });
  window.addEventListener('storage',event=>{
    if (event.key!==key && event.key!==null) return;
    const next = savedDecision();
    if (next!==decision) change(next);
  });
  window.addEventListener('pageshow',event=>{
    if (!event.persisted) return;
    const next = savedDecision();
    if (next!==decision) change(next);
    if (decision===granted) {
      visited = '';
      referrer = publicUrl(document.referrer);
      applyVisit();
    }
  });
  document.addEventListener('click',event=>{
    if (!providers || decision!==granted || !eligible()) return;
    const href = event.target.closest('a[href]')?.href;
    const url = href && publicUrl(href);
    if (url && new URL(url).origin!==location.origin) providers.outbound(url);
  });
  render();
  applyVisit();
}

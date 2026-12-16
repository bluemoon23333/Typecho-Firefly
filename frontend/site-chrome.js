const dismissedAnnouncements = new Set();
const openSidebarDisclosures = new Set();

export function enhanceSiteChrome(scope) {
  function remember(key, isOpen) {
    // Swup disposes the outgoing page before mounting fresh markup for the same sidebar.
    scope.dispose(() => {
      if (isOpen()) openSidebarDisclosures.add(key);
      else openSidebarDisclosures.delete(key);
    });
    return openSidebarDisclosures.has(key);
  }

  for (const toggle of document.querySelectorAll('.category-widget-toggle')) {
    const isOpen = () => toggle.getAttribute('aria-expanded')==='true';
    const setOpen = open => toggle.setAttribute('aria-expanded',String(open));
    setOpen(remember(toggle.getAttribute('aria-controls'),isOpen));
    scope.listen(toggle,'click',() => setOpen(!isOpen()));
    toggle.hidden = false;
  }
  for (const details of document.querySelectorAll('[data-site-info-placement]')) {
    details.open = remember('site-info-'+details.dataset.siteInfoPlacement,()=>details.open);
  }

  for (const link of document.querySelectorAll('a[data-ff-mail]')) {
    scope.listen(link,'click',event => {
      try {
        const bytes = Uint8Array.from(atob(link.dataset.ffMail),character=>character.charCodeAt(0));
        link.href = 'mailto:' + new TextDecoder().decode(bytes);
        delete link.dataset.ffMail;
      } catch {
        event.preventDefault();
      }
    },{once:true});
  }
  for (const button of document.querySelectorAll('[data-dismiss-announcement]')) {
    const placement = button.dataset.dismissAnnouncement;
    const card = button.closest('[data-widget=announcement]');
    if (dismissedAnnouncements.has(placement)) {
      card.hidden = true;
      continue;
    }
    button.hidden = false;
    scope.listen(button,'click',() => {
      dismissedAnnouncements.add(placement);
      card.hidden = true;
      document.getElementById('content-column').focus({preventScroll:true});
    });
  }

  const top = document.querySelector('[data-float-jump=top]');
  const comments = document.querySelector('[data-float-jump=comments]');
  const motion = matchMedia('(prefers-reduced-motion: reduce)');
  for (const link of [top,comments].filter(Boolean)) {
    scope.listen(link,'click',event => {
      if (event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
      const target = document.getElementById(link.hash.slice(1));
      if (!target) return;
      event.preventDefault();
      const behavior = motion.matches ? 'instant' : 'smooth';
      target.focus({preventScroll:true});
      if (link===top) window.scrollTo({top:0,behavior});
      else target.scrollIntoView({behavior,block:'start'});
    });
  }
  if (top) {
    const sync = () => { top.hidden = scrollY <= 200 && document.activeElement !== top; };
    scope.listen(window,'scroll',sync,{passive:true});
    scope.listen(window,'pageshow',sync);
    scope.listen(top,'blur',sync);
    sync();
  }
}

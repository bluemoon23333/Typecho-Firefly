export function enhanceNavigation(navbar,desktop,scope) {
  const pages = navbar.querySelector('.pages-menu');
  const tools = navbar.querySelector('.nav-tools');
  const brand = navbar.querySelector('.brand');
  const brandTitle = brand.querySelector('span');
  const menus = [...navbar.querySelectorAll('details,.mode-switch')];
  const mode = navbar.querySelector('.mode-switch');
  const modeTrigger = mode?.querySelector('.mode-trigger');
  const modePanel = mode?.querySelector('.mode-options');
  const drawer = pages.querySelector('.mobile-nav');
  const nav = pages.querySelector('nav');
  const navTrigger = pages.querySelector('summary');
  const groups = [...nav.querySelectorAll('.nav-group')];
  scope.listen(nav,'toggle',event => {
    if (groups.includes(event.target)) {
      event.target.querySelector('summary').setAttribute('aria-expanded',String(event.target.open));
    }
  },{capture:true});
  for (const group of groups) group.querySelector('summary').setAttribute('aria-expanded',String(group.open));
  const probe = document.createElement('div');
  probe.className = 'pages-menu desktop-nav nav-measure';
  probe.inert = true;
  probe.setAttribute('aria-hidden','true');
  const sample = nav.cloneNode(false);
  probe.append(sample);
  for (const item of nav.children) {
    if (item.matches('.nav-group')) {
      const group = item.cloneNode(false);
      group.open = false;
      group.append(item.querySelector('summary').cloneNode(true));
      sample.append(group);
    } else sample.append(item.cloneNode(true));
  }
  function setModeOpen(open) {
    if (!modeTrigger) return;
    modeTrigger.setAttribute('aria-expanded',String(open));
    modePanel.inert = !open;
  }
  function isOpen(menu) {
    return menu===mode ? !modePanel.inert : menu.open;
  }
  function dismiss(menu) {
    if (menu===mode) setModeOpen(false);
    else menu.open = false;
  }
  modeTrigger?.addEventListener('click',()=>setModeOpen(modePanel.inert));
  function closeDrawer(restoreFocus = true) {
    if (!drawer.open) return;
    drawer.close();
    pages.insertBefore(nav,drawer);
    pages.open = false;
    navTrigger.setAttribute('aria-expanded','false');
    if (restoreFocus) (pages.classList.contains('desktop-nav') ? brand : navTrigger).focus({preventScroll:true});
  }
  function openDrawer() {
    setModeOpen(false);
    for (const group of groups) group.open = Boolean(group.querySelector('[aria-current=page]'));
    pages.open = true;
    drawer.append(nav);
    drawer.showModal();
    navTrigger.setAttribute('aria-expanded','true');
  }
  function expandGroup(group,open,keepFocused = false) {
    if (open) for (const other of groups) {
      if (other!==group && !(keepFocused && other.contains(document.activeElement))) other.open = false;
    }
    group.open = open;
  }
  navTrigger.setAttribute('aria-expanded','false');
  navTrigger.addEventListener('click',event => {
    if (pages.classList.contains('desktop-nav')) return;
    event.preventDefault();
    openDrawer();
  });
  drawer.querySelector('button').addEventListener('click',()=>closeDrawer());
  drawer.addEventListener('cancel',event => { event.preventDefault(); closeDrawer(); });
  drawer.addEventListener('click',event => {
    if (event.target===drawer && event.clientX<drawer.getBoundingClientRect().left) closeDrawer();
  });
  nav.addEventListener('click',event => {
    if (drawer.open && event.target.closest('a[href]')) closeDrawer();
  });
  function menuFit() {
    if (!desktop.matches || innerWidth<1024) return {wide:false,wrapped:false};
    const style = getComputedStyle(navbar);
    const usable = navbar.clientWidth-parseFloat(style.paddingLeft)-parseFloat(style.paddingRight)-2*parseFloat(style.columnGap);
    const brandLimit = usable*.25;
    navbar.style.setProperty('--nav-brand-limit',`${brandLimit}px`);
    const logoWidths = [...brand.querySelectorAll(':scope > img,:scope > svg')]
      .map(node=>node.getBoundingClientRect().width);
    const brandStyle = getComputedStyle(brand);
    const brandWidth = Math.min(brandLimit,brandTitle.scrollWidth+Math.max(0,...logoWidths)
      +parseFloat(brandStyle.columnGap)+parseFloat(brandStyle.paddingInlineStart)+parseFloat(brandStyle.paddingInlineEnd));
    const toolsWidth = tools.getBoundingClientRect().width;
    const centered = navbar.dataset.navWidth==='full' && navbar.dataset.navAlign==='center';
    const fitWidth = centered ? usable-2*Math.max(brandWidth,toolsWidth) : usable-brandWidth-toolsWidth;
    navbar.style.setProperty('--nav-fit-width',Math.max(0,fitWidth)+'px');
    // The inert sample measures desktop labels without moving focus out of the live drawer.
    navbar.append(probe);
    probe.classList.remove('nav-wrap');
    const intrinsic = sample.getBoundingClientRect().width;
    let wrapped = false;
    if (intrinsic>fitWidth+.5 && fitWidth>0) {
      probe.style.setProperty('--nav-fit-width',`${fitWidth}px`);
      probe.classList.add('nav-wrap');
      const bounds = sample.getBoundingClientRect();
      wrapped = bounds.height<=navbar.clientHeight && [...sample.children].every(item => {
        const rect = item.getBoundingClientRect();
        return rect.left>=bounds.left-.5 && rect.right<=bounds.right+.5;
      });
    }
    probe.remove();
    return {wide:intrinsic<=fitWidth+.5 || wrapped,wrapped};
  }
  function syncMenu() {
    const {wide,wrapped} = menuFit();
    navbar.classList.toggle('nav-compact',desktop.matches && !wide);
    if (drawer.open && !wide) return;
    const focused = document.activeElement;
    const wasInMenu = nav.contains(focused);
    const wasDrawerOpen = drawer.open;
    if (wasDrawerOpen) closeDrawer(false);
    if (!wide && pages.classList.contains('desktop-nav')) {
      for (const group of groups) group.open = false;
    }
    pages.open = wide;
    pages.classList.toggle('desktop-nav',wide);
    pages.classList.toggle('nav-wrap',wrapped);
    if (wide && pages.nextElementSibling!==tools) navbar.insertBefore(pages,tools);
    if (!wide && pages.previousElementSibling!==tools) navbar.append(pages);
    if (wasDrawerOpen) {
      const group = wasInMenu && focused.closest('.nav-group');
      if (group && focused.matches('a')) expandGroup(group,true);
      (wasInMenu ? focused : brand).focus({preventScroll:true});
    }
    if (!wide && wasInMenu) navTrigger.focus({preventScroll:true});
    if (wide && focused===navTrigger) nav.querySelector('a,summary')?.focus({preventScroll:true});
  }
  pages.open = desktop.matches;
  syncMenu();
  scope.listen(window,'resize',syncMenu);
  const menuSize = new ResizeObserver(syncMenu);
  scope.observe(menuSize,navbar);
  menuSize.observe(tools);
  document.fonts.ready.then(()=>{ if (!scope.signal.aborted) syncMenu(); });
  for (const group of groups) {
    const trigger = group.querySelector('summary');
    let openedByHover = false;
    let keyboardPreview = false;
    let pointerType;
    trigger.addEventListener('focus',event => {
      if (pages.classList.contains('desktop-nav') && trigger.matches(':focus-visible') &&
          !group.contains(event.relatedTarget)) {
        expandGroup(group,true);
        keyboardPreview = true;
      }
    });
    trigger.addEventListener('pointerdown',event => { pointerType = event.pointerType; });
    group.addEventListener('pointerenter',event => {
      if (event.pointerType==='mouse' && pages.classList.contains('desktop-nav') && !group.open) {
        // A passing pointer can preview another group without hiding the focused link.
        expandGroup(group,true,true);
        openedByHover = true;
      }
    });
    group.addEventListener('pointerleave',() => {
      if (openedByHover && !group.contains(document.activeElement)) group.open = false;
      openedByHover = false;
    });
    trigger.addEventListener('click',event => {
      if (!drawer.open && !pages.classList.contains('desktop-nav')) return;
      event.preventDefault();
      const mouse = event.detail>0 && (event.pointerType || pointerType)==='mouse';
      const confirmPreview = !drawer.open && event.detail===0 && group.open && keyboardPreview;
      keyboardPreview = false;
      if (!drawer.open && mouse) {
        expandGroup(group,true);
        return;
      }
      openedByHover = false;
      if (!confirmPreview) expandGroup(group,!group.open);
    });
    group.addEventListener('keydown',event => {
      if (!['ArrowDown','ArrowUp'].includes(event.key)) return;
      event.preventDefault();
      keyboardPreview = false;
      expandGroup(group,true);
      const links = [...group.querySelectorAll('a')];
      const index = links.indexOf(document.activeElement);
      const next = index<0 ? (event.key==='ArrowUp' ? links.length-1 : 0) : (index+(event.key==='ArrowDown'?1:-1)+links.length)%links.length;
      links[next].focus();
    });
    group.addEventListener('focusout',event => {
      if (drawer.open || group.contains(event.relatedTarget)) return;
      if (group.matches(':hover')) {
        // A pointer press on a link may move focus to the body before the click.
        openedByHover = true;
      } else {
        group.open = false;
      }
    });
  }
  scope.listen(document,'click', event => {
    if (drawer.open) return;
    for (const menu of menus) {
      if (!menu.contains(event.target) && !menu.classList.contains('desktop-nav')) dismiss(menu);
    }
  });
  scope.listen(document,'keydown',event => {
    if (event.key !== 'Escape') return;
    if (drawer.open) {
      event.preventDefault();
      closeDrawer();
      return;
    }
    const open = menus.filter(menu=>isOpen(menu) && !menu.classList.contains('desktop-nav'));
    const focused = open.reverse().find(menu=>menu.contains(document.activeElement));
    const innermost = focused || open.find(menu=>menu!==mode);
    if (!innermost) return;
    event.preventDefault();
    const trigger = innermost.querySelector('summary,.mode-trigger');
    const group = groups.includes(innermost);
    if (group && focused) trigger.focus();
    dismiss(innermost);
    if (!group) trigger.focus();
  });
  scope.dispose(()=>closeDrawer(false));
  const scrollMode = navbar.dataset.scroll;
  const home = document.body.classList.contains('is-home');
  let lastY = window.scrollY;
  function onScroll() {
    const wall = document.documentElement.dataset.wall;
    const fullscreenHome = wall==='fullscreen' && home;
    const y = Math.max(0,window.scrollY);
    const boundary = wall==='banner' ? innerHeight*(home ? .65 : .45) : fullscreenHome ? innerHeight : 0;
    navbar.classList.toggle('wall-scrolled',y>8);
    if (scrollMode==='dynamic') {
      if (y<boundary || y<=80 || y<lastY) navbar.classList.remove('nav-hidden');
      else if (y>150 && y>lastY) navbar.classList.add('nav-hidden');
    } else if (scrollMode==='static') navbar.classList.toggle('nav-hidden',Boolean(boundary) && y>=boundary-88);
    lastY = y;
  }
  scope.listen(window,'scroll',onScroll,{passive:true});
  scope.listen(window,'resize',onScroll);
  scope.listen(window,'firefly:appearance',event=>{
    if (event.detail!=='wall') return;
    navbar.classList.remove('nav-hidden');
    onScroll();
  });
  onScroll();
}

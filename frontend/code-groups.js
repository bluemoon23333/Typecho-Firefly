import { replacePageUrl } from './page-url.js';

function storage(mode) {
  return mode === 'local' ? localStorage : mode === 'session' ? sessionStorage : null;
}

function replaceSelectionUrl(sync,value) {
  const url = new URL(location.href);
  url.searchParams.set('rcg-' + sync,value);
  replacePageUrl(url);
}

export function enhanceGroups(body) {
  const groups = [];
  const synchronized = new Map();
  const initialUrl = new URL(location.href);
  for (const group of body.querySelectorAll('.ff-code-group')) {
    const panels = [...group.querySelectorAll(':scope > .ff-code-panel')];
    if (!panels.length) continue;
    const bar = document.createElement('div');
    bar.className = 'ff-tabs';
    bar.setAttribute('role', 'tablist');
    bar.setAttribute('aria-label', group.dataset.label);
    const vertical = group.dataset.orientation === 'vertical';
    bar.setAttribute('aria-orientation', vertical ? 'vertical' : 'horizontal');
    const tabs = panels.map((panel, index) => {
      const tab = document.createElement('button');
      tab.type = 'button';
      tab.setAttribute('role', 'tab');
      tab.textContent = panel.querySelector(':scope > .ff-panel-label').textContent;
      let id = 'ff-code-' + (groups.length + 1) + '-' + (index + 1);
      while (document.getElementById(id) || document.getElementById(id + '-tab')) id += '-';
      tab.id = id + '-tab';
      panel.id = id;
      tab.setAttribute('aria-controls', id);
      panel.setAttribute('role', 'tabpanel');
      panel.setAttribute('aria-labelledby', tab.id);
      panel.tabIndex = 0;
      bar.append(tab);
      return tab;
    });
    const { sync, persist, default: defaultValue } = group.dataset;
    const select = index => {
      tabs.forEach((tab, i) => {
        tab.tabIndex = i === index ? 0 : -1;
        tab.setAttribute('aria-selected', String(i === index));
        panels[i].hidden = i !== index;
      });
    };
    const indexOf = value => panels.findIndex(panel => panel.dataset.value === value);
    const selectValue = value => {
      const index = indexOf(value);
      if (index < 0) return false;
      select(index);
      return true;
    };
    const key = 'firefly.code.' + sync;
    function activate(index) {
      select(index);
      if (!sync) return;
      const value = panels[index].dataset.value;
      const modes = new Set([persist]);
      for (const peer of groups) {
        if (peer.group !== group && peer.sync === sync && peer.selectValue(value)) modes.add(peer.persist);
      }
      if (modes.has('url') && location.pathname===initialUrl.pathname) replaceSelectionUrl(sync,value);
      for (const mode of modes) {
        try { storage(mode)?.setItem(key,value); } catch { /* Storage can be unavailable. */ }
      }
    }
    for (const [index, tab] of tabs.entries()) {
      tab.addEventListener('click', () => activate(index));
      tab.addEventListener('keydown', event => {
        const rtl = getComputedStyle(bar).direction === 'rtl';
        const previous = vertical ? 'ArrowUp' : rtl ? 'ArrowRight' : 'ArrowLeft';
        const next = vertical ? 'ArrowDown' : rtl ? 'ArrowLeft' : 'ArrowRight';
        let target;
        switch (event.key) {
          case previous: target = (index + tabs.length - 1) % tabs.length; break;
          case next: target = (index + 1) % tabs.length; break;
          case 'Home': target = 0; break;
          case 'End': target = tabs.length - 1; break;
          default: return;
        }
        event.preventDefault();
        activate(target);
        tabs[target].focus();
      });
    }
    group.prepend(bar);
    let stored;
    if (sync) {
      if (persist==='url') stored = initialUrl.searchParams.get('rcg-' + sync);
      else {
        try { stored = storage(persist)?.getItem(key); } catch { /* Use the group default. */ }
      }
    }
    const preferredValue = stored ?? synchronized.get(sync);
    const preferred = preferredValue ? indexOf(preferredValue) : -1;
    const initial = preferred<0 ? Math.max(0,indexOf(defaultValue)) : preferred;
    select(initial);
    if (sync) {
      const value = panels[initial].dataset.value;
      if (value) synchronized.set(sync,value);
      if (stored) for (const peer of groups) if (peer.sync===sync) peer.selectValue(stored);
    }
    group.dataset.enhanced = '';
    groups.push({ group, sync, persist, selectValue });
  }
}

const dateParam = 'ffCal';
const viewParam = 'ffCalView';
let calendarSelection;

function hasCalendarSelection(query) {
  return query.has(dateParam) || query.has(viewParam);
}

function setHeatTabStops(calendar) {
  for (const cell of calendar.querySelectorAll('.calendar-heat-cell[tabindex="0"]')) {
    if (cell.dataset.month !== calendar.dataset.month) cell.tabIndex = -1;
  }
}

export function calendarNavigationHeaders(url) {
  if (!calendarSelection || hasCalendarSelection(new URL(url,location.href).searchParams)) return {};
  return {
    'X-Firefly-Calendar-Date': calendarSelection.get(dateParam) ?? '',
    'X-Firefly-Calendar-View': calendarSelection.get(viewParam) ?? '',
  };
}

export function enhanceCalendar(scope) {
  const widget = '.sidebar [data-widget=calendar] .ff-calendar';
  const heatCell = `${widget} .calendar-heat-cell`;
  const routeSelection = new URLSearchParams(location.search);
  if (hasCalendarSelection(routeSelection)) calendarSelection = routeSelection;
  document.querySelectorAll(widget).forEach(setHeatTabStops);
  let pending;
  let tooltip;
  let tooltipCell;

  function hideTooltip() {
    if (tooltip) tooltip.setAttribute('aria-hidden','true');
    tooltipCell = null;
  }

  function showTooltip(cell) {
    if (!tooltip) {
      tooltip = document.createElement('div');
      tooltip.className = 'calendar-heat-tooltip';
      tooltip.setAttribute('role','tooltip');
      tooltip.setAttribute('aria-hidden','true');
      document.body.append(tooltip);
    }
    cell.removeAttribute('title');
    tooltipCell = cell;
    tooltip.textContent = cell.dataset.heatTip;
    const {left,top,bottom,width} = cell.getBoundingClientRect();
    const {offsetWidth,offsetHeight} = tooltip;
    tooltip.style.left = `${Math.max(8,Math.min(left+(width-offsetWidth)/2,innerWidth-offsetWidth-8))}px`;
    tooltip.style.top = `${top>=offsetHeight+8 ? top-offsetHeight-6 : bottom+6}px`;
    tooltip.setAttribute('aria-hidden','false');
  }

  scope.dispose(()=>{
    pending?.abort();
    tooltip?.remove();
  });
  scope.listen(document,'pointerover',event=>{
    const cell = event.target.closest?.(heatCell);
    if (cell && event.pointerType!=='touch') showTooltip(cell);
  });
  scope.listen(document,'pointerout',event=>{
    if (event.target===tooltipCell && !tooltipCell.matches(':focus-visible')) hideTooltip();
  });
  scope.listen(document,'focusin',event=>{
    const cell = event.target.closest?.(heatCell);
    if (!cell) return;
    const grid = cell.closest('.calendar-heatmap');
    const previous = grid.querySelector('.calendar-heat-cell[tabindex="0"]');
    if (previous) previous.tabIndex = -1;
    cell.tabIndex = 0;
    if (cell.matches(':focus-visible')) showTooltip(cell);
  });
  scope.listen(document,'focusout',event=>{
    if (event.target===tooltipCell) hideTooltip();
  });
  scope.listen(document,'keydown',event=>{
    if (event.key==='Escape') hideTooltip();
    const cell = event.target.closest?.(heatCell);
    if (!cell || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
    const column = Number(cell.dataset.month.slice(-2))-1;
    const row = Number(cell.dataset.week)-1;
    const columns = 12;
    const next = {
      ArrowLeft: row*columns+Math.max(0,column-1),
      ArrowRight: row*columns+Math.min(columns-1,column+1),
      ArrowUp: Math.max(0,row-1)*columns+column,
      ArrowDown: Math.min(3,row+1)*columns+column,
      Home: row*columns,
      End: row*columns+columns-1,
    }[event.key];
    if (!Number.isInteger(next)) return;
    event.preventDefault();
    cell.closest('.calendar-heatmap').querySelectorAll('.calendar-heat-cell')[next]?.focus();
  });
  scope.listen(document,'scroll',hideTooltip,{capture:true,passive:true});
  scope.listen(window,'resize',hideTooltip);
  scope.listen(document,'click', async event => {
    if (event.defaultPrevented || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    const link = event.target.closest('a[data-cal-action]');
    const active = link?.closest(widget);
    if (!active || link.origin!==location.origin) return;
    event.preventDefault();
    hideTooltip();
    pending?.abort();
    const controller = new AbortController();
    pending = controller;
    const calendars = [...document.querySelectorAll(widget)];
    calendars.forEach(calendar=>calendar.setAttribute('aria-busy','true'));
    try {
      const response = await fetch(link.href,{signal:controller.signal,cache:'no-store',mode:'same-origin'});
      if (!response.ok) throw new Error();
      const documentFragment = new DOMParser().parseFromString(await response.text(),'text/html');
      const sections = new Map([...documentFragment.querySelectorAll(widget)].map(section=>[section.id,section]));
      if (controller.signal.aborted) return;
      if (!sections.has(active.id)) throw new Error();
      const selection = new URL(link.href).searchParams;
      calendarSelection = hasCalendarSelection(selection) ? selection : undefined;
      for (const calendar of calendars) {
        const next = sections.get(calendar.id);
        if (!next) continue;
        setHeatTabStops(next);
        calendar.replaceWith(next);
        if (calendar===active) {
          const sameAction = [...next.querySelectorAll('[data-cal-action]')].find(item=>item.dataset.calAction===link.dataset.calAction);
          (sameAction ?? next.querySelector('.calendar-heading') ?? next).focus({preventScroll:true});
        }
      }
    } catch {
      if (!controller.signal.aborted) location.assign(link.href);
    } finally {
      if (pending===controller) {
        pending = null;
        calendars.forEach(calendar=>calendar.removeAttribute('aria-busy'));
      }
    }
  });
}

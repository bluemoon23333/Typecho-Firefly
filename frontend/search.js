function element(tag,className,text) {
  const node = document.createElement(tag);
  if (className) node.className = className;
  if (text) node.textContent = text;
  return node;
}

function searchSpinner() {
  const namespace = 'http://www.w3.org/2000/svg';
  const spinner = document.createElementNS(namespace,'svg');
  spinner.setAttribute('class','ff-search-spinner');
  spinner.setAttribute('aria-hidden','true');
  spinner.setAttribute('viewBox','0 0 24 24');
  const ring = document.createElementNS(namespace,'circle');
  for (const [name,value] of Object.entries({cx:12,cy:12,r:9.5})) ring.setAttribute(name,value);
  spinner.append(ring);
  return spinner;
}

function highlight(node,text,ranges,query) {
  const chars = Array.from(text);
  if (!ranges) {
    const index = text.toLowerCase().indexOf(query.toLowerCase());
    const start = index === -1 ? -1 : Array.from(text.slice(0,index)).length;
    ranges = start === -1 ? [] : [[start,start + Array.from(query).length]];
  }
  let offset = 0;
  for (const [start,end] of ranges) {
    node.append(chars.slice(offset,start).join(''),element('mark','',chars.slice(start,end).join('')));
    offset = end;
  }
  node.append(chars.slice(offset).join(''));
}

export function suggest(form,scope) {
  const input = form.elements.s;
  const list = form.querySelector('.suggestions');
  const results = form.hasAttribute('data-search-page-form') ? document.querySelector('[data-search-results]') : null;
  const titleIcon = form.querySelector('[data-search-title-icon]')?.content;
  const moreIcon = form.querySelector('[data-search-more-icon]')?.content;
  const id = results ? 'firefly-search-results' : `firefly-search-suggestions-${[...document.querySelectorAll('.site-search')].indexOf(form)}`;
  const output = results || list;
  const status = element(results ? 'p' : 'li','search-status');
  status.setAttribute('role','status');
  const statusLabel = results ? element('span') : status;
  if (results) {
    status.classList.add('card-base','ff-search-message');
    status.append(searchSpinner(),statusLabel);
    results.before(status);
  }
  output.id = id;
  input.setAttribute('aria-controls',id);
  form.dataset.searchReady = '';
  let timer, request, resultsPage = 1;

  function cancel() {
    clearTimeout(timer);
    request?.abort();
    output.removeAttribute('aria-busy');
  }
  scope.dispose(cancel);

  function message(text,state) {
    if (results) {
      status.hidden = !text;
      statusLabel.classList.toggle('sr-only',state === 'loading');
    } else if (text && !status.isConnected) {
      output.append(status);
    } else if (!text) {
      status.remove();
    }
    statusLabel.textContent = text;
    status.dataset.state = state;
  }
  if (results) message('','idle');

  function hitRow(hit,query) {
    const row = element(results ? 'article' : 'li',results ? 'card-base post-card-content ff-search-result' : 'suggestion-hit');
    const link = element('a');
    link.href = hit.permalink;
    const title = element(results ? 'h2' : 'span','',hit.title);
    title.dataset.suggestTitle = '';
    if (titleIcon) title.append(titleIcon.cloneNode(true));
    link.append(title);
    const excerpt = element(results ? 'p' : 'span','suggestion-excerpt');
    highlight(excerpt,hit.summary,hit.summaryHighlights,query);
    if (results || excerpt.querySelector('mark')) link.append(excerpt);
    row.append(link);
    return row;
  }

  async function show(query,page = 1) {
    const controller = new AbortController();
    request = controller;
    output.setAttribute('aria-busy','true');
    message(form.dataset.loading,'loading');
    try {
      const url = new URL(form.dataset.endpoint);
      url.searchParams.set('q',query);
      if (page > 1) url.searchParams.set('page',page);
      const response = await fetch(url,{signal:controller.signal,credentials:'omit'});
      if (!response.ok) throw new Error('Search unavailable');
      const data = await response.json();
      if (controller.signal.aborted || input.value.trim() !== query) return;
      const hits = results ? data.items : data.items.slice(0,5);
      const rows = hits.map(hit=>hitRow(hit,query));
      output.querySelector('[data-search-more]')?.closest('[data-search-more-row]')?.remove();
      if (page === 1) output.replaceChildren();
      resultsPage = page;
      output.append(...rows);
      message(rows.length || page > 1 ? '' : form.dataset.empty,'empty');

      const shown = results ? output.querySelectorAll('.ff-search-result').length : hits.length;
      if (data.next || (!results && data.items.length > shown)) {
        const row = element(results ? 'div' : 'li','search-more-row');
        row.dataset.searchMoreRow = '';
        const remaining = data.total - shown;
        const text = remaining > 0 ? form.dataset.more.replace('{count}',String(remaining)) : form.dataset.moreFallback;
        const more = element('button');
        if (moreIcon) {
          const label = element('span','search-more-label',text);
          label.append(moreIcon.cloneNode(true));
          more.append(label);
        } else {
          more.textContent = text;
        }
        more.dataset.searchMore = '';
        more.type = results ? 'button' : 'submit';
        if (results) more.addEventListener('click',() => {
          more.disabled = true;
          void show(query,resultsPage+1);
        });
        row.append(more);
        output.append(row);
      }
      if (results && page > 1 && rows.length) {
        rows[0].querySelector('a').focus({preventScroll:true});
        rows[0].scrollIntoView({block:'nearest'});
      }
    } catch {
      if (!controller.signal.aborted) {
        message(form.dataset.error,'error');
        const more = output.querySelector('[data-search-more]:disabled');
        if (more) more.disabled = false;
      }
    } finally {
      if (request === controller && !controller.signal.aborted) output.removeAttribute('aria-busy');
    }
  }

  function schedule() {
    cancel();
    output.replaceChildren();
    const query = input.value.trim();
    const prompt = results || form.closest('.nav-search-popover') ? form.dataset.prompt : '';
    message(query ? form.dataset.loading : prompt,query ? 'loading' : 'prompt');
    if (query) timer = setTimeout(() => void show(query),300);
  }
  scope.listen(input,'input',event=>{ if (!event.isComposing) schedule(); });
  scope.listen(input,'compositionend',schedule);
  if (!results) {
    scope.listen(form,'keydown',event=>{
      if (event.key !== 'Escape' || !list.childElementCount) return;
      if (!form.closest('details')) {
        event.stopPropagation();
        event.preventDefault();
        // Returning focus while results are still present avoids starting the same search again.
        input.focus();
      }
      cancel();
      list.replaceChildren();
    });
    scope.listen(input,'focus',() => { if (!list.childElementCount) schedule(); });
  }
}

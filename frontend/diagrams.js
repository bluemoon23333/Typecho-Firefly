import './diagrams.styl';
import { attachPanZoom } from './diagram-controls.js';

async function plantImage(url, signal) {
  const response = await fetch(url, {
    signal, credentials: 'omit', redirect: 'error', referrerPolicy: 'no-referrer',
  });
  if (!response.ok || !response.headers.get('content-type')?.toLowerCase().startsWith('image/svg+xml')) {
    const error = new Error('Invalid PlantUML response');
    error.status = response.status;
    throw error;
  }
  const reader = response.body.getReader();
  const chunks = [];
  let size = 0;
  while (true) {
    const {done, value} = await reader.read();
    if (done) break;
    size += value.byteLength;
    if (size > 4 * 1024 * 1024) {
      await reader.cancel();
      throw new Error('PlantUML image exceeds the size limit');
    }
    chunks.push(value);
  }
  const blob = new Blob(chunks, {type:'image/svg+xml'});
  const img = new Image();
  const objectUrl = URL.createObjectURL(blob);
  try {
    img.src = objectUrl;
    await img.decode();
    return objectUrl;
  } catch (error) {
    URL.revokeObjectURL(objectUrl);
    throw error;
  }
}

export function enhanceDiagrams(body,scope) {
  const plants = [];
  let index = 0;
  function mount(section) {
    const kind = section.dataset.kind;
    const details = section.querySelector('details');
    const diagramIndex = index++;
    const container = document.createElement('div');
    container.className = 'diagram-container ' + kind + '-diagram-container';
    const wrapper = document.createElement('div');
    wrapper.className = 'diagram-wrapper ' + kind + '-wrapper';
    container.append(wrapper);
    let sourceChosen = false;
    details.querySelector('summary').addEventListener('click',()=>{ sourceChosen = true; });
    const loading = document.createElement('p');
    loading.className = 'diagram-loading';
    loading.setAttribute('role','status');
    loading.textContent = body.dataset.diagramLoading;
    const errorBox = document.createElement('div');
    errorBox.className = 'plantuml-error';
    errorBox.setAttribute('role','status');
    const message = document.createElement('p');
    message.textContent = body.dataset.diagramError;
    const retry = document.createElement('button');
    retry.type = 'button';
    retry.textContent = body.dataset.retry;
    errorBox.append(message,retry);
    errorBox.hidden = true;
    section.prepend(container,errorBox);
    let controller;
    let lastUrl;
    let activeImage;
    const cache = new Map();
    scope.dispose(()=>{
      controller?.abort();
      for (const {objectUrl} of cache.values()) URL.revokeObjectURL(objectUrl);
    });
    const bundledNotice = document.createElement('small');
    bundledNotice.textContent = body.dataset.bundled;
    bundledNotice.hidden = true;
    section.insertBefore(bundledNotice, details);
    async function draw(force = false) {
      const mode = document.documentElement.classList.contains('dark') ? 'dark' : 'light';
      const url = section.dataset[mode];
      if (kind === 'plantuml' && !force && url === lastUrl) return;
      lastUrl = url;
      controller?.abort();
      const task = new AbortController();
      controller = task;
      retry.disabled = true;
      const timeout = kind === 'plantuml' ? setTimeout(() => task.abort(), 15000) : undefined;
      try {
        if (kind === 'mermaid') {
          container.hidden = false;
          errorBox.hidden = true;
          wrapper.replaceChildren(loading);
          const { drawMermaid } = await import('./mermaid.js');
          if (task.signal.aborted) return;
          const source = details.querySelector('pre');
          const code = source.textContent;
          const rendered = await drawMermaid(wrapper, code, diagramIndex, {
            light:body.dataset.mermaidLight, dark:body.dataset.mermaidDark,
          });
          if (task.signal.aborted) return;
          if (!rendered) {
            message.textContent = body.dataset.mermaidError;
            source.replaceChildren(code);
            source.classList.add('mermaid-fallback-code');
            errorBox.className = 'mermaid-error';
            errorBox.replaceChildren(message,source);
            container.replaceChildren(errorBox);
            container.hidden = false;
            errorBox.hidden = false;
            details.hidden = true;
            return;
          }
        } else {
          if (!cache.has(url)) {
            let objectUrl;
            let bundled = false;
            try {
              objectUrl = await plantImage(url, task.signal);
            } catch (error) {
              const alternative = section.dataset[mode+'Bundled'];
              if (!alternative || ![400,422].includes(error.status)) throw error;
              objectUrl = await plantImage(alternative, task.signal);
              bundled = true;
            }
            if (task.signal.aborted) { URL.revokeObjectURL(objectUrl); throw new Error('Cancelled'); }
            cache.set(url, {objectUrl, bundled});
          }
          activeImage ??= Object.assign(new Image(), {className:'plantuml-image',alt:'PlantUML'});
          const image = cache.get(url);
          activeImage.src = image.objectUrl;
          bundledNotice.hidden = !image.bundled;
          wrapper.replaceChildren(activeImage);
          section.dataset.appearance = mode;
        }
        if (task.signal.aborted) return;
        container.hidden = false;
        if (!sourceChosen && !section.hasAttribute('data-ready')) details.open = false;
        section.dataset.ready = '';
        errorBox.hidden = true;
        attachPanZoom(container,scope,body.dataset);
      } catch {
        if (task !== controller) return;
        container.hidden = true;
        bundledNotice.hidden = true;
        errorBox.hidden = false;
        details.open = true;
      } finally {
        clearTimeout(timeout);
        if (task === controller) retry.disabled = false;
      }
    }
    retry.addEventListener('click', () => draw(true));
    if (kind === 'plantuml') plants.push(draw);
    draw();
  }
  const observer = new IntersectionObserver(entries => {
    for (const entry of entries) if (entry.isIntersecting) {
      observer.unobserve(entry.target);
      mount(entry.target);
    }
  }, {rootMargin:'400px'});
  scope.dispose(()=>observer.disconnect());
  for (const section of body.querySelectorAll('.ff-diagram[data-kind=mermaid],.ff-diagram[data-light]')) observer.observe(section);
  scope.observe(new MutationObserver(() => plants.forEach(draw => draw())),document.documentElement,{attributes:true,attributeFilter:['class']});
}

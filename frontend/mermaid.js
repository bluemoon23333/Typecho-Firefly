import {
  initMerman, MERMAN_WASM_URL, renderSvg, assertSelfContainedSvgForDom, prepareSelfContainedSvgForDomMount,
} from '@mermanjs/web-render';

async function rendererStream(stream,inflater) {
  const [sample,body] = stream.tee();
  const reader = sample.getReader();
  try {
    let chunk;
    do chunk = await reader.read();
    while (!chunk.done && !chunk.value.length);
    if (chunk.done) throw new Error('Empty Mermaid renderer');
    // Fetch may already have decoded gzip when the server applies Content-Encoding.
    return chunk.value[0] === 0 ? body : body.pipeThrough(inflater);
  } finally {
    // Do not wait for cancellation of one branch before consuming the other branch.
    void reader.cancel().catch(()=>{});
  }
}

async function mermaidRuntime() {
  try {
    const inflater = new DecompressionStream('gzip');
    const url = new URL(MERMAN_WASM_URL);
    url.pathname += '.gz';
    const response = await fetch(url);
    if (!response.ok || !response.body) throw new Error('Compressed Mermaid renderer unavailable');
    const stream = await rendererStream(response.body,inflater);
    // Keep WebAssembly streaming compilation available even on servers that serve .gz as a download.
    const wasm = new Response(stream,{headers:{'Content-Type':'application/wasm'}});
    return await initMerman({wasm});
  } catch {
    return initMerman();
  }
}

let ready;
export async function drawMermaid(wrapper, source, index, themes) {
  ready ??= mermaidRuntime().catch(error => { ready = null; throw error; });
  await ready;
  const pair = document.createDocumentFragment();
  try {
    for (const appearance of ['light', 'dark']) {
      const layer = document.createElement('div');
      layer.className = 'mermaid-svg-' + appearance;
      const markup = renderSvg(source, {
        theme: { preset: themes[appearance], appearance },
        svg: { diagram_id: 'mermaid-' + index + '-' + appearance, pipeline: 'parity' },
      });
      const admission = assertSelfContainedSvgForDom(markup);
      const parsed = new DOMParser().parseFromString(markup, 'image/svg+xml');
      const svg = document.importNode(parsed.documentElement, true);
      prepareSelfContainedSvgForDomMount(admission, svg, document);
      svg.style.removeProperty('max-width');
      svg.setAttribute('role','img');
      svg.setAttribute('aria-label','Mermaid');
      layer.append(svg);
      pair.append(layer);
    }
  } catch {
    return false;
  }
  wrapper.replaceChildren(pair);
  return true;
}

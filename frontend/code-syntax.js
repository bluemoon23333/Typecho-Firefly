import wasmUrl from 'shiki/onig.wasm?url';
import { replacements as colorReplacements, marks } from './code-colors.json';

const languages = {
  javascript: () => import('shiki/langs/javascript.mjs'),
  jsx: () => import('shiki/langs/jsx.mjs'),
  typescript: () => import('shiki/langs/typescript.mjs'),
  tsx: () => import('shiki/langs/tsx.mjs'),
  html: () => import('shiki/langs/html.mjs'),
  css: () => import('shiki/langs/css.mjs'),
  json: () => import('shiki/langs/json.mjs'),
  yaml: () => import('shiki/langs/yaml.mjs'),
  php: () => import('shiki/langs/php.mjs'),
  python: () => import('shiki/langs/python.mjs'),
  sql: () => import('shiki/langs/sql.mjs'),
  markdown: () => import('shiki/langs/markdown.mjs'),
  mdx: () => import('shiki/langs/mdx.mjs'),
  shellscript: () => import('shiki/langs/shellscript.mjs'),
  shellsession: () => import('shiki/langs/shellsession.mjs'),
  powershell: () => import('shiki/langs/powershell.mjs'),
  diff: () => import('shiki/langs/diff.mjs'),
};
const aliases = new Map(Object.entries({
  js:'javascript', mjs:'javascript', cjs:'javascript', ts:'typescript', py:'python',
  md:'markdown', yml:'yaml', bash:'shellscript', sh:'shellscript', zsh:'shellscript',
  shell:'shellscript', console:'shellsession', ps:'powershell', ps1:'powershell',
}));
const themes = {light:'one-light',dark:'one-dark-pro'};
const loadingLanguages = new Map();
let highlighter;

async function prepareHighlighter() {
  const [{prepareEngine},wasm] = await Promise.all([import('./code-engine.js'),fetch(wasmUrl)]);
  if (!wasm.ok) throw new Error('Cannot load the code highlighting engine');
  // Some Typecho hosts serve theme assets with a generic content type.
  return prepareEngine(await wasm.arrayBuffer());
}

function tokenFragments(tokens) {
  return tokens.map(line=>{
    const fragment = document.createDocumentFragment();
    for (const token of line) {
      const span = document.createElement('span');
      span.className = 'ff-code-token';
      for (const [name,value] of Object.entries(token.htmlStyle)) span.style.setProperty(name,value);
      span.textContent = token.content;
      fragment.append(span);
    }
    return fragment;
  });
}

export async function syntaxLines(source, language) {
  if (language==='ansi') {
    const {ansiTokens} = await import('./code-ansi.js');
    return tokenFragments(ansiTokens(source));
  }
  const lang = aliases.get(language) ?? language;
  if (Object.hasOwn(languages,lang)) {
    try {
      highlighter ??= prepareHighlighter();
      if (!loadingLanguages.has(lang)) {
        loadingLanguages.set(lang,Promise.all([highlighter,languages[lang]()])
          .then(([{instance},grammar])=>instance.loadLanguage(grammar)));
      }
      await loadingLanguages.get(lang);
      const {instance,codeToTokens} = await highlighter;
      const tokens = codeToTokens(instance,source,{lang,themes,colorReplacements,defaultColor:false,cssVariablePrefix:'--ff-code-'}).tokens;
      return tokenFragments(tokens);
    } catch { /* Bundled alternative for missing assets or WebAssembly support. */ }
  }
  const { fallbackLines } = await import('./code-fallback.js');
  return fallbackLines(source,language);
}

export function colorMarkers(row) {
  const line = row.dataset.mark ?? '';
  for (const token of row.querySelectorAll('.ff-code-token')) {
    const inline = token.querySelectorAll('mark[data-kind]');
    if (!line && !inline.length) continue;
    for (const mode of Object.keys(themes)) {
      const property = `--ff-code-${mode}`;
      const original = token.style.getPropertyValue(property).toLowerCase();
      const lineColor = marks[mode][`${line}/`]?.[original];
      if (lineColor) token.style.setProperty(property,lineColor);
      for (const marker of inline) {
        const color = marks[mode][`${line}/${marker.dataset.kind}`]?.[original] ?? original;
        marker.style.setProperty(property,color);
      }
    }
  }
}

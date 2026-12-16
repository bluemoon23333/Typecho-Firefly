import hljs from 'highlight.js/lib/common';

// Keep token spans that cross a newline coloured on both sides of that newline.
export function fallbackLines(source, language) {
  if (!hljs.getLanguage(language)) return null;
  const lines = [document.createDocumentFragment()];
  const tokens = document.createElement('template');
  tokens.innerHTML = hljs.highlight(source, { language, ignoreIllegals: true }).value;
  function visit(node, parents) {
    if (node.nodeType === Node.ELEMENT_NODE) {
      for (const child of node.childNodes) visit(child, [...parents, node]);
      return;
    }
    node.textContent.split('\n').forEach((text, index) => {
      if (index) lines.push(document.createDocumentFragment());
      if (!text) return;
      let part = document.createTextNode(text);
      for (let i = parents.length - 1; i >= 0; i--) {
        const token = parents[i].cloneNode(false);
        token.append(part);
        part = token;
      }
      lines.at(-1).append(part);
    });
  }
  for (const node of tokens.content.childNodes) visit(node, []);
  return lines;
}

import katex from 'katex';
import 'katex/contrib/mhchem';
import 'katex/dist/katex.min.css';

export function renderMath(body) {
  for (const element of body.querySelectorAll('.ff-math[data-math]')) {
    if (element.closest('pre,code,script,style,textarea')) continue;
    const raw = element.textContent.trim();
    const size = raw.startsWith('$$') ? 2 : 1;
    try {
      katex.render(raw.slice(size, -size), element, {
        displayMode: element.dataset.math === 'display',
        output: 'htmlAndMathml',
        throwOnError: true,
        trust: false,
      });
    } catch {
      element.textContent = raw;
    }
  }
}

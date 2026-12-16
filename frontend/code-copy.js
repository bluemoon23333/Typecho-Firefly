function icon(sprite,id) {
  const svg = document.createElementNS('http://www.w3.org/2000/svg','svg');
  const glyph = document.createElementNS(svg.namespaceURI,'use');
  svg.setAttribute('viewBox','0 0 24 24');
  svg.setAttribute('aria-hidden','true');
  glyph.setAttribute('href',`${sprite}#${id}`);
  svg.append(glyph);
  return svg;
}

async function writeCode(source,button) {
  if (navigator.clipboard) {
    try {
      await navigator.clipboard.writeText(source);
      return true;
    } catch {
      if (!button.isConnected) return false;
    }
  }
  const field = document.createElement('textarea');
  field.value = source;
  field.style.cssText = 'position:fixed;inset:0 auto auto -100vw';
  document.body.append(field);
  try {
    field.select();
    return document.execCommand('copy');
  } catch {
    return false;
  } finally {
    field.remove();
    button.focus({preventScroll:true});
  }
}

export function enhanceCodeCopy(body,scope) {
  const blocks = body.querySelectorAll('pre');
  if (!blocks.length) return;
  let copyTarget;
  let dismissFeedback;
  scope.dispose(() => dismissFeedback?.());
  for (const pre of blocks) {
    // Capture the source before line numbers, folding, or highlighting alter the DOM.
    const source = pre.textContent;
    const control = document.createElement('div');
    control.className = 'code-copy-control';
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'code-copy';
    button.setAttribute('aria-label',body.dataset.copy);
    button.title = body.dataset.copy;
    const copyGlyph = icon(body.dataset.copyIcons,'codeCopy');
    const copiedGlyph = icon(body.dataset.copyIcons,'codeCopied');
    button.append(copyGlyph,copiedGlyph);
    const feedback = document.createElement('span');
    feedback.className = 'code-copy-feedback';
    feedback.setAttribute('role','status');
    control.append(feedback,button);
    pre.before(control);

    scope.listen(button,'blur',() => {
      if (copyTarget === button) dismissFeedback?.();
    });
    scope.listen(button,'click',async () => {
      if (copyTarget !== button) dismissFeedback?.();
      copyTarget = button;
      const copied = await writeCode(source,button);
      if (scope.signal.aborted || copyTarget !== button || !button.getClientRects().length) return;
      if (!copied) {
        const selection = getSelection();
        const range = document.createRange();
        range.selectNodeContents(pre);
        selection.removeAllRanges();
        selection.addRange(range);
        return;
      }
      if (dismissFeedback) return;
      feedback.textContent = body.dataset.copied;
      control.setAttribute('data-copied','');
      const reset = setTimeout(() => dismissFeedback?.(),1500);
      dismissFeedback = () => {
        clearTimeout(reset);
        control.removeAttribute('data-copied');
        feedback.textContent = '';
        dismissFeedback = undefined;
      };
    });
  }

  const noHover = matchMedia('(hover: none)');
  let revealed;
  scope.listen(document,'click',event => {
    const target = event.target;
    if (!(target instanceof Element) || target.closest('.code-copy-control')) return;
    // The whole-block toggle sits outside the code area used to reveal Copy.
    const frame = target.closest('.ff-frame > .ff-fold') ? null : target.closest('.ff-frame');
    if (copyTarget && !frame?.contains(copyTarget)) {
      dismissFeedback?.();
      copyTarget = undefined;
    }
    const next = (event.pointerType === 'touch' || noHover.matches) && body.contains(frame) ? frame : null;
    if (revealed === next) return;
    revealed?.removeAttribute('data-copy-revealed');
    revealed = next;
    revealed?.setAttribute('data-copy-revealed','');
  },{capture:true});
}

function pageRange(current,total) {
  let first = Math.max(1,current - 2);
  const last = Math.min(total,first + 4);
  first = Math.max(1,last - 4);
  const visible = [];
  if (first > 1) visible.push(1);
  if (first > 2) visible.push(first === 3 ? 2 : null);
  for (let page = first; page <= last; page++) visible.push(page);
  if (total - last > 1) visible.push(total - last === 2 ? total - 1 : null);
  if (last < total) visible.push(total);
  return visible;
}

function boxed(tag,text,className = '') {
  const node = document.createElement(tag);
  node.className = className;
  node.textContent = text;
  if (tag === 'button') node.type = 'button';
  return node;
}

export function enhancePageJump(wrapper) {
  const list = wrapper.querySelector(':scope > ol.page-navigator');
  const current = Number(list?.querySelector('li.current > a')?.textContent);
  const total = Number(wrapper.dataset.pages);
  if (!Number.isSafeInteger(current) || current < 1 || current > total) return;
  const links = [...list.querySelectorAll('li:not(.prev,.next) > a')]
    .map(link => ({url:link.href,number:Number(link.textContent)}))
    .filter(({number}) => Number.isSafeInteger(number) && number > 0);
  const sample = links.find(({number}) => number > 1);
  if (!sample || links.length < 2) return;
  const digits = String(sample.number);
  let href;
  for (let i = sample.url.indexOf(digits); i !== -1; i = sample.url.indexOf(digits,i + 1)) {
    const prefix = sample.url.slice(0,i), suffix = sample.url.slice(i + digits.length);
    if (links.every(({url,number}) => url === prefix + number + suffix || (number === 1 && url === wrapper.dataset.first))) {
      href = page => page === 1 ? wrapper.dataset.first : prefix + page + suffix;
      break;
    }
  }
  if (!href) return;

  const pageDigits = String(total).length;
  const label = wrapper.dataset.label;
  function jumpTrigger(kind,value) {
    const button = boxed('button',value,kind);
    button.setAttribute('aria-label',label);
    button.title = label;
    button.addEventListener('click',() => {
      const input = boxed('input','',kind);
      input.type = 'text';
      input.inputMode = 'numeric';
      input.maxLength = pageDigits;
      input.setAttribute('aria-label',label);
      const onBlur = () => close(false);
      function close(restoreFocus) {
        if (!input.isConnected) return;
        input.removeEventListener('blur',onBlur);
        input.replaceWith(button);
        if (restoreFocus) button.focus({preventScroll:true});
      }
      input.addEventListener('blur',onBlur,{once:true});
      input.addEventListener('input',() => { input.value = input.value.replace(/\D/g,'').slice(0,pageDigits); });
      input.addEventListener('keydown',event => {
        if (event.key === 'Escape') {
          event.preventDefault();
          close(true);
        } else if (event.key === 'Enter') {
          event.preventDefault();
          const target = Math.max(1,Math.min(total,Number(input.value)));
          const url = input.value && target!==current ? href(target) : '';
          close(true);
          if (url) {
            const link = document.createElement('a');
            link.href = url;
            // Use the same route and navigation lifecycle as the numbered links.
            wrapper.append(link);
            link.click();
            link.remove();
          }
        }
      });
      button.replaceWith(input);
      input.focus();
    });
    return button;
  }

  function arrow(step,name,direction) {
    const number = current + step;
    const link = boxed('a','','pager-box pager-arrow');
    link.setAttribute('aria-label',name);
    if (number < 1 || number > total) {
      link.setAttribute('aria-disabled','true');
    } else {
      link.href = href(number);
      link.rel = step < 0 ? 'prev' : 'next';
    }
    const svg = document.createElementNS('http://www.w3.org/2000/svg','svg');
    svg.setAttribute('viewBox','0 0 24 24');
    svg.setAttribute('aria-hidden','true');
    const use = document.createElementNS(svg.namespaceURI,'use');
    use.setAttribute('href',`${wrapper.dataset.icons}#chevron-${direction}-rounded`);
    svg.append(use);
    link.append(svg);
    return link;
  }

  const desktop = boxed('div','','pager-desktop');
  const mobile = boxed('div','','pager-mobile');
  const indicator = boxed('div','','pager-indicator');
  indicator.style.setProperty('--pager-digits',pageDigits + .5 + 'ch');
  indicator.append(jumpTrigger('pager-current',current),boxed('span','/','pager-divider'),boxed('span',total));
  const pages = pageRange(current,total).map(number => {
    if (number === null) return jumpTrigger('pager-box pager-ellipsis','⋯');
    const node = boxed(number === current ? 'span' : 'a',number,'pager-box');
    if (number === current) node.setAttribute('aria-current','page');
    else {
      node.href = href(number);
      if (wrapper.dataset.pageLabel) node.setAttribute('aria-label',wrapper.dataset.pageLabel + ' ' + number);
    }
    return node;
  });
  for (const [row,items] of [[desktop,pages],[mobile,[indicator]]]) {
    row.append(arrow(-1,wrapper.dataset.prev,'left'),...items,arrow(1,wrapper.dataset.next,'right'));
  }
  wrapper.append(desktop,mobile);
  wrapper.classList.add('pager-ready');
}

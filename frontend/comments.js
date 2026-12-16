import { replacePageUrl } from './page-url.js';

const draftKey = 'ff:comment-draft';

function nativeDraft(form, mode) {
  const area = form?.closest('#comments');
  const input = form?.elements.namedItem('text');
  if (!area || !input) return;
  const identity = form.action + '#' + area.dataset.cid;
  try {
    if (mode === 'save') {
      sessionStorage.setItem(draftKey,JSON.stringify({identity,hash:location.hash,text:input.value}));
      return;
    }
    const saved = JSON.parse(sessionStorage.getItem(draftKey));
    if (saved?.identity !== identity) return;
    const target = /^#comment-\d+$/.test(location.hash) && document.getElementById(location.hash.slice(1));
    if (mode === 'clear' || (saved.hash !== location.hash && target && area.contains(target))) {
      sessionStorage.removeItem(draftKey);
    } else if (!input.value && typeof saved.text === 'string') {
      input.value = saved.text;
    }
  } catch { /* The native form remains usable without browser storage. */ }
}

function compose(form) {
  if (!form) return;
  const input=form.elements.text;
  const preview=form.querySelector('[data-comment-preview]');
  const toggle=form.querySelector('[data-preview-toggle]');
  const emoji=form.querySelector('[data-emoji]');
  const length=form.querySelector('.comment-length');
  if (!toggle||!preview||!emoji||!length||!input) return;
  const count=()=>{
    length.textContent=Array.from(input.value).length;
    toggle.disabled=!input.value.trim();
  };
  const show=active=>{
    preview.hidden=!active;
    input.hidden=emoji.hidden=active;
    toggle.textContent=active?toggle.dataset.edit:toggle.dataset.preview;
    toggle.setAttribute('aria-pressed',String(active));
    if (active) preview.textContent=input.value;
    else input.focus();
  };
  toggle.hidden=length.hidden=emoji.hidden=false;
  count();
  input.addEventListener('input',count);
  input.addEventListener('invalid',()=>show(false));
  toggle.addEventListener('click',()=>show(preview.hidden));
  emoji.addEventListener('click',event=>{
    if (!event.target.matches('button')) return;
    input.setRangeText(event.target.textContent,input.selectionStart,input.selectionEnd,'end');
    input.dispatchEvent(new Event('input',{bubbles:true}));
    input.focus();
  });
  const subscribe=form.elements.ff_notify;
  const mail=form.elements.mail;
  if (subscribe && mail) {
    const required=mail.required;
    subscribe.onchange=()=>mail.required=required||subscribe.checked;
    subscribe.onchange();
  }
  input.addEventListener('keydown',event=>{
    if ((event.ctrlKey||event.metaKey)&&event.key==='Enter'&&!event.isComposing) {
      event.preventDefault();
      form.requestSubmit(form.querySelector('[type=submit]'));
    }
  });
}

function fallbackAvatar(img) {
  if (!img.matches?.('.comment-author img.avatar')) return;
  const initial = document.createElement('span');
  initial.className='avatar comment-initial';
  initial.setAttribute('aria-hidden','true');
  initial.textContent=Array.from(img.alt.trim())[0] || '•';
  img.replaceWith(initial);
}

export function enhanceComments(scope) {
  scope.listen(document,'error',event=>fallbackAvatar(event.target),{capture:true});
  for (const img of document.querySelectorAll('.comment-author img.avatar')) {
    if (img.complete&&!img.naturalWidth) fallbackAvatar(img);
  }
  if (document.querySelector('[data-ff-comment-core]')) bindCoreComments(scope);
  nativeDraft(document.getElementById('comment-form'),'restore');
  compose(document.getElementById('comment-form'));
  let pending = false;
  const fail = (form, message) => {
    form.dataset.native = '1';
    form.querySelector('[role=status]').textContent = message;
  };
  scope.listen(document,'submit', async event => {
    const form = event.target;
    if (!form.matches('#comment-form') || event.defaultPrevented) return;
    if (form.dataset.ajax!=='on' || form.dataset.native || event.submitter?.dataset.native) {
      nativeDraft(form,'save');
      return;
    }
    if (pending) { event.preventDefault(); return; }
    const area = form.closest('#comments');
    const fields = new FormData(form);
    // A site plugin can own extra fields and their submission lifecycle.
    const supported = ['author','mail','url','text','parent','_','ff_notify'];
    if ([...fields.keys()].some(key => !supported.includes(key))) {
      nativeDraft(form,'save');
      return;
    }
    event.preventDefault();
    const status = form.querySelector('[role=status]');
    if (form.dataset.anti === '1' && !fields.get('_')) {
      fail(form, form.dataset.token);
      return;
    }
    const submit = form.querySelector('[type=submit]');
    pending = submit.disabled = true;
    status.textContent = '';
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 15000);
    try {
      const oldIds = new Set([...area.querySelectorAll('.comment-body[id]')].map(el => el.id));
      const response = await fetch(form.action, { method:'POST', body:fields, credentials:'same-origin',
        mode:'same-origin', cache:'no-store', signal:controller.signal });
      const result = new DOMParser().parseFromString(await response.text(), 'text/html');
      if (scope.signal.aborted) return;
      const next = result.getElementById('comments');
      const url = new URL(response.url);
      const inserted = [...(next?.querySelectorAll('.comment-body[id]') || [])].filter(el => !oldIds.has(el.id));
      const target = inserted.find(el => '#' + el.id === url.hash) ||
        inserted.find(el => el.querySelector('.comment-author')?.textContent.includes(fields.get('author') || form.dataset.author));
      if (!response.ok || !response.redirected || !next || !target || next.dataset.cid !== area.dataset.cid) {
        fail(form, form.dataset.error);
        return;
      }
      url.hash = target.id;
      // A different comment page has its own URL-bound core token and header hooks.
      if (url.pathname !== location.pathname || url.search !== location.search || next.querySelector('script')) {
        nativeDraft(form,'clear');
        location.assign(url.href);
        return;
      }
      const nextForm = next.querySelector('#comment-form');
      if (nextForm && fields.has('_') && !nextForm.elements.namedItem('_')) {
        const token = document.createElement('input');
        token.type = 'hidden';
        token.name = '_';
        token.value = fields.get('_');
        nextForm.append(token);
      }
      nativeDraft(form,'clear');
      area.replaceWith(next);
      for (const img of next.querySelectorAll('.comment-author img.avatar')) {
        if (img.complete&&!img.naturalWidth) fallbackAvatar(img);
      }
      compose(next.querySelector('#comment-form'));
      target.tabIndex = -1;
      replacePageUrl(url);
      target.focus();
    } catch {
      if (!scope.signal.aborted) fail(form, form.dataset.error);
    } finally {
      clearTimeout(timer);
      pending = submit.disabled = false;
    }
  });
}

function bindCoreComments(scope) {
  let holder;
  const form = ()=>document.querySelector('[data-ff-comment-core] #comment-form');
  function token() {
    const current = form();
    if (!current?.dataset.ffCommentToken || current.elements.namedItem('_')) return;
    const input = document.createElement('input');
    input.type = 'hidden';
    input.name = '_';
    input.value = current.dataset.ffCommentToken;
    current.append(input);
  }
  for (const type of ['scroll','pointermove','keyup','touchstart']) scope.listen(window,type,token,{passive:true});
  scope.listen(document,'submit',event=>{
    if (event.isTrusted && event.target===form()) token();
  },{capture:true});
  const replyApi = {
    reply(id, parent, trigger) {
      const comment = document.getElementById(id);
      const current = form();
      const respond = current?.closest('.respond');
      if (!comment || !respond || !comment.contains(trigger)) return true;
      if (!holder?.isConnected) {
        holder = document.createComment('comment form');
        respond.before(holder);
      }
      const existing = current.elements.namedItem('parent');
      const input = existing || document.createElement('input');
      input.type = 'hidden';
      input.name = 'parent';
      input.value = parent;
      if (!existing) current.append(input);
      let child = trigger;
      while (child.parentElement !== comment) child = child.parentElement;
      child.after(respond);
      respond.querySelector('#cancel-comment-reply-link').style.display = '';
      current.elements.text.focus();
      return false;
    },
    cancelReply() {
      const current = form();
      if (!holder?.isConnected || !current) return true;
      current.elements.namedItem('parent')?.remove();
      const respond = current.closest('.respond');
      respond.querySelector('#cancel-comment-reply-link').style.display = 'none';
      holder.after(respond);
      return false;
    },
  };
  window.TypechoComment = replyApi;
  scope.dispose(()=>{ if (window.TypechoComment===replyApi) delete window.TypechoComment; });
}

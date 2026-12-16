// The JSON endpoint returns stable, sized /pic/tx/ URLs in one request.
const endpoint='https://t.alcy.cc/json?tx=6&w=96';
const cacheKey='ff:comment-pictures:96';
const cooldown=30000;
const lifetime=30*60*1000;
const valid=url=>typeof url==='string' && /^https:\/\/t\.alcy\.cc\/pic\/tx\/[A-Za-z0-9_-][A-Za-z0-9_.-]{0,159}\.webp\?w=96$/.test(url);
let cache={requested:0,received:0,links:[]};
let pending;

function readCache() {
  try {
    const saved=JSON.parse(localStorage.getItem(cacheKey));
    if (saved?.requested>=cache.requested && saved.requested<=Date.now() && Array.isArray(saved.links)) {
      cache={requested:saved.requested,received:Number(saved.received)||0,links:saved.links.filter(valid).slice(0,6)};
    }
  } catch { /* The in-memory cache still limits requests when storage is disabled. */ }
  return cache;
}

function saveCache(next) {
  cache=next;
  try { localStorage.setItem(cacheKey,JSON.stringify(next)); } catch { /* Optional cache. */ }
}

function batch(refresh) {
  if (pending) return pending;
  const saved=readCache();
  const now=Date.now();
  if (now-saved.requested<cooldown || (!refresh && now-saved.received<lifetime && saved.links.length)) {
    return Promise.resolve(saved.links);
  }
  // Reserve the cooldown before the request so closing/reopening or a failed request cannot bypass it.
  saveCache({...saved,requested:now});
  const controller=new AbortController();
  const timer=setTimeout(()=>controller.abort(),8000);
  pending=fetch(endpoint,{credentials:'omit',referrerPolicy:'no-referrer',redirect:'error',cache:'no-store',signal:controller.signal})
    .then(async response=>{
      if (!response.ok) throw new Error();
      const result=await response.json();
      const urls=result.links ?? result.data?.map(item=>item.link);
      if (result.category!=='tx' || !Array.isArray(urls)) throw new Error();
      const links=[...new Set(urls.filter(valid))].slice(0,6);
      if (!links.length) throw new Error();
      saveCache({requested:now,received:Date.now(),links});
      return links;
    }).finally(()=>{
      pending=null;
      clearTimeout(timer);
    });
  return pending;
}

function image(url,onError) {
  const img=document.createElement('img');
  img.alt='';
  img.width=img.height=48;
  img.referrerPolicy='no-referrer';
  img.onerror=onError;
  img.src=url;
  return img;
}

export function bindAvatar(form,close) {
  const picker=form.querySelector('[data-picker=avatar]');
  if (!picker) return;
  const choice=form.elements.ff_avatar;
  const toggle=picker.querySelector('[data-picker-toggle]');
  const refresh=picker.querySelector('[data-avatar-refresh]');
  const pictures=picker.querySelector('[data-pictures]');
  const key='ff:avatar:'+form.closest('#comments').dataset.likeUrl;
  const fallback=picker.dataset.defaultAvatar;
  const update=()=>{
    const buttons=[...picker.querySelectorAll('[data-avatar]')];
    const selected=buttons.find(button=>button.dataset.avatar===choice.value);
    const remote=pictures && valid(choice.value);
    if (!selected && !remote) choice.value='';
    for (const button of buttons) button.setAttribute('aria-pressed',String(button.dataset.avatar===choice.value));
    const url=remote?choice.value:!choice.value && fallback;
    if (url) {
      const img=image(url,()=>{
        if (img.parentNode!==toggle) return;
        if (fallback && url!==fallback) toggle.replaceChildren(image(fallback,()=>{toggle.textContent='👤';}));
        else toggle.textContent='👤';
      });
      toggle.replaceChildren(img);
    } else {
      const name=form.elements.author?.value || form.dataset.author;
      toggle.textContent=choice.value==='initial' ? Array.from(name.trim())[0] || 'A'
        : choice.value ? selected.textContent : '👤';
    }
  };
  try { choice.value=localStorage.getItem(key)||''; } catch { /* Optional preference. */ }
  update();
  form.elements.author?.addEventListener('input',()=>{ if (choice.value==='initial') update(); });
  picker.addEventListener('click',event=>{
    const button=event.target.closest('[data-avatar]');
    if (!button) return;
    choice.value=button.dataset.avatar;
    update();
    try { localStorage.setItem(key,choice.value); } catch { /* Keep this form usable. */ }
    close(picker);
    toggle.focus();
  });
  if (!pictures) return;

  let timer;
  const tick=()=>{
    clearTimeout(timer);
    if (!picker.isConnected || toggle.getAttribute('aria-expanded')!=='true') return;
    const remaining=Math.ceil((cache.requested+cooldown-Date.now())/1000);
    refresh.disabled=remaining>0;
    refresh.textContent=refresh.dataset.label+(remaining>0?' ('+remaining+'s)':'');
    if (remaining>0) timer=setTimeout(tick,1000);
  };
  const load=async force=>{
    const request=batch(force);
    tick();
    const label=picker.querySelector('[data-batch-label]');
    label.textContent=pictures.dataset.label;
    if (!pictures.childElementCount) pictures.textContent=pictures.dataset.loading;
    pictures.setAttribute('aria-busy','true');
    try {
      const links=await request;
      if (!picker.isConnected || toggle.getAttribute('aria-expanded')!=='true') return;
      if (!links.length) throw new Error();
      if (links.join(' ')===pictures.dataset.batch) return;
      pictures.dataset.batch=links.join(' ');
      pictures.replaceChildren(...links.map((url,index)=>{
        const button=document.createElement('button');
        button.type='button';
        button.dataset.avatar=url;
        button.setAttribute('aria-label',pictures.dataset.label+' '+(index+1));
        button.setAttribute('aria-pressed',String(url===choice.value));
        button.append(image(url,()=>{
          button.remove();
          if (!pictures.childElementCount) pictures.textContent=pictures.dataset.error;
        }));
        return button;
      }));
    } catch {
      if (!pictures.childElementCount) pictures.textContent=pictures.dataset.error;
      else label.textContent=pictures.dataset.error;
    } finally {
      pictures.removeAttribute('aria-busy');
      tick();
    }
  };
  toggle.addEventListener('click',()=>{ if (toggle.getAttribute('aria-expanded')==='true') load(false); });
  refresh.addEventListener('click',()=>load(true));
}

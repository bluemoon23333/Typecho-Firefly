// Keep one cache and one in-flight request across comment refreshes and partial navigation.
const lifetime=30*60*1000;
const picture=/^https:\/\/t\.alcy\.cc\/pic\/tx\/[A-Za-z0-9_-][A-Za-z0-9_.-]{0,159}\.webp\?w=([1-9][0-9]{1,2})$/;
let activePool;

function avatarPool(pictures) {
  const count=Number(pictures.dataset.count || 6);
  const width=Number(pictures.dataset.width || 96);
  const cooldown=Number(pictures.dataset.cooldown || 30)*1000;
  const endpoint='https://t.alcy.cc/json?tx='+count+'&w='+width;
  const cacheKey='ff:comment-pictures:'+width+':'+count;
  if (activePool?.endpoint===endpoint && activePool.cooldown===cooldown) return activePool;
  const valid=url=>typeof url==='string' && Number(picture.exec(url)?.[1])===width;
  let cache={requested:0,received:0,links:[]};
  let pending;

  function readCache() {
    try {
      const saved=JSON.parse(localStorage.getItem(cacheKey));
      if (saved?.requested>=cache.requested && saved.requested<=Date.now() && Array.isArray(saved.links)) {
        cache={requested:saved.requested,received:Number(saved.received)||0,links:saved.links.filter(valid).slice(0,count)};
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
        const urls=result.links ?? (Array.isArray(result.data)
          ? result.data.map(item=>item?.link) : [result.data?.link]);
        if (result.category!=='tx' || !Array.isArray(urls)) throw new Error();
        const links=[...new Set(urls.filter(valid))].slice(0,count);
        if (!links.length) throw new Error();
        saveCache({requested:now,received:Date.now(),links});
        return links;
      }).finally(()=>{
        pending=null;
        clearTimeout(timer);
      });
    return pending;
  }
  activePool={endpoint,cooldown,batch,remaining:()=>Math.ceil((cache.requested+cooldown-Date.now())/1000)};
  return activePool;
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
  const placeholder=toggle.firstElementChild;
  const reset=()=>toggle.replaceChildren(...(placeholder?[placeholder]:[]));
  const update=()=>{
    const buttons=[...picker.querySelectorAll('[data-avatar]')];
    const remote=pictures && picture.test(choice.value);
    if (remote) choice.value=choice.value.replace(/\d+$/,pictures.dataset.width || '96');
    else if (choice.value!=='initial') choice.value='';
    for (const button of buttons) button.setAttribute('aria-pressed',String(button.dataset.avatar===choice.value));
    const url=remote?choice.value:!choice.value && fallback;
    if (url) {
      const img=image(url,()=>{
        if (img.parentNode!==toggle) return;
        if (fallback && url!==fallback) toggle.replaceChildren(image(fallback,reset));
        else reset();
      });
      toggle.replaceChildren(img);
    } else if (choice.value==='initial') {
      const name=form.elements.author?.value || form.dataset.author;
      toggle.textContent=Array.from(name.trim())[0] || 'A';
    } else reset();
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

  const pool=avatarPool(pictures);
  let timer;
  const tick=()=>{
    clearTimeout(timer);
    if (!picker.isConnected || toggle.getAttribute('aria-expanded')!=='true') return;
    const remaining=pool.remaining();
    refresh.disabled=remaining>0;
    refresh.textContent=refresh.dataset.label+(remaining>0?' ('+remaining+'s)':'');
    if (remaining>0) timer=setTimeout(tick,1000);
  };
  const load=async force=>{
    const request=pool.batch(force);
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

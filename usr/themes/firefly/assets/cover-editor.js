(() => {
  const field=document.querySelector('#custom-field [name="fields[ff_cover]"]');
  if (!field) return;
  const sources=JSON.parse(field.dataset.coverSources || '[]');
  field.placeholder='https://… 或 /usr/uploads/…';
  const tools=document.createElement('div');
  tools.className='ff-actions';
  const preview=document.createElement('div');
  preview.className='ff-cover-preview';
  const status=document.createElement('p');
  status.className='ff-cover-message';
  status.setAttribute('role','status');
  field.after(tools,status,preview);
  let active;
  const button=label=>{
    const el=document.createElement('button');
    el.type='button';
    el.className='btn';
    el.textContent=label;
    tools.append(el);
    return el;
  };
  const random=button('随机封面');
  const clear=button('清空');

  function address(value) {
    if (typeof value!=='string' || !/^(https?:\/\/[^/]|\/(?!\/))/i.test(value) || /[\s\\]/.test(value)) return null;
    try {
      const url=new URL(value,location.origin);
      if (!url.username && !url.password) return url;
    } catch { /* Incomplete manual input. */ }
    return null;
  }

  // The public image endpoint changes on every visit. Ask for one file URL instead.
  function alcy(url) {
    if (url.hostname!=='t.alcy.cc') return null;
    const key=url.pathname.replace(/^\/|\/$/g,'');
    const category=({ycy:'pc',moez:'moe',ysz:'ys'})[key] || key;
    if (!/^(pc|mp|moe|moemp|ys|ysmp|fj|bd|tx|lai|xhl)$/.test(category)) return null;
    const query=new URLSearchParams({[category]:1});
    for (const param of ['w','h']) {
      const value=url.searchParams.get(param);
      if (/^\d{1,5}$/.test(value)) query.set(param,value);
    }
    return 'https://t.alcy.cc/json?'+query;
  }

  async function resolve(source,signal) {
    const url=address(source);
    if (!url) throw Error('请检查随机封面来源。');
    const endpoint=alcy(url);
    if (!endpoint && /\.(?:avif|webp|png|jpe?g|gif|bmp|svg)$/i.test(url.pathname)) return source;
    const response=await fetch(endpoint || url,{signal,cache:'no-store',credentials:'omit',referrerPolicy:'no-referrer'});
    if (!response.ok) throw Error('图源暂时不可用，请稍后重试。');
    let link;
    if (response.headers.get('content-type')?.includes('json')) {
      const json=await response.json();
      const data=Array.isArray(json.data) ? json.data[0] : json.data;
      link=data?.link || data?.url || json.link || json.url;
    } else {
      // The image is loaded once by the preview below. Do not keep a second copy.
      response.body?.cancel();
      if (response.redirected) link=response.url;
    }
    const fixed=address(link);
    if (!fixed || fixed.href===url.href || alcy(fixed) ||
        (endpoint && (fixed.origin!=='https://t.alcy.cc' || !fixed.pathname.startsWith('/pic/')))) {
      throw Error('该图源没有返回可固定的图片链接。请使用栗次元、图片直链或能返回直链的接口。');
    }
    return fixed.href;
  }

  function loadImage(src,signal) {
    return new Promise((done,fail)=>{
      const img=new Image();
      img.alt='封面预览';
      img.referrerPolicy='no-referrer';
      img.onload=()=>done(img);
      img.onerror=()=>fail(Error('封面图片加载失败，请检查地址或更换图片。'));
      signal.addEventListener('abort',()=>{
        img.removeAttribute('src');
        fail(signal.reason);
      },{once:true});
      img.src=src;
    });
  }
  function cancel() {
    active?.abort();
    active=null;
    random.disabled=false;
    random.textContent='随机封面';
    status.textContent='';
  }
  function commit(value) {
    field.value=value;
    field.dispatchEvent(new Event('input',{bubbles:true}));
    field.dispatchEvent(new Event('change',{bubbles:true}));
  }
  async function show(pick) {
    cancel();
    const value=field.value.trim();
    if (pick && !sources.length) {
      status.textContent='请在「设置外观 → 封面与图片」开启随机封面并填写来源，例如 https://t.alcy.cc/pc。';
      return;
    }
    if (!pick) {
      preview.replaceChildren();
      const url=address(value);
      if (value==='api' || (url && alcy(url))) {
        status.textContent='当前使用动态封面。点击「随机封面」可换成固定图片。';
        return;
      }
      if (!url) return;
    }
    const controller=active=new AbortController();
    const timer=setTimeout(()=>controller.abort(),12000);
    if (pick) {
      random.disabled=true;
      random.textContent='获取中…';
    }
    try {
      const choices=sources.filter(src=>src!==value);
      const pool=choices.length ? choices : sources;
      const src=pick ? await resolve(pool[Math.floor(Math.random()*pool.length)],controller.signal) : value;
      const image=await loadImage(src,controller.signal);
      if (active!==controller || field.value.trim()!==value) return;
      preview.replaceChildren(image);
      active=null;
      if (pick) {
        commit(src);
        status.textContent=src===value ? '本次仍是同一张图片。' : '已填入固定链接，保存后生效。';
      }
    } catch (e) {
      if (active!==controller) return;
      status.textContent=controller.signal.aborted ? '加载超时，请重试。' :
        e instanceof TypeError ? '无法读取图源，请检查网络及接口的跨域设置。' : e.message;
    } finally {
      clearTimeout(timer);
      if (active===controller) active=null;
      if (!active) {
        random.disabled=false;
        random.textContent='随机封面';
      }
    }
  }

  random.addEventListener('click',()=>show(true));
  clear.addEventListener('click',()=>{
    cancel();
    preview.replaceChildren();
    commit('');
    field.focus();
  });
  field.addEventListener('input',event=>{
    if (!event.isTrusted) return;
    cancel();
    preview.replaceChildren();
  });
  field.addEventListener('change',event=>{ if (event.isTrusted) show(false); });
  show(false);
})();

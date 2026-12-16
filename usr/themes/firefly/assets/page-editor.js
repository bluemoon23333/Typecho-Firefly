(() => {
  const raw = document.querySelector('textarea[name="fields[ff_page_data]"]');
  const template = document.querySelector('select[name="template"]');
  if (!raw || !template || raw.dataset.editor) return;
  raw.dataset.editor='directory';
  const custom = raw.closest('#custom-field');
  const group = raw.closest('.ff-directory-group');
  raw.closest('li.field').classList.add('ff-directory-row');
  raw.hidden=true;
  raw.setAttribute('aria-label','页面数据 JSON');
  const fields = {
    friends: { title:'名称', tags:'类型', desc:'简介', siteurl:'站点链接', imgurl:'头像链接', weight:'权重', enabled:'启用' },
    methods: { name:'方式名称', link:'链接', qrCode:'二维码地址', description:'说明', icon:'Iconify 图标', enabled:'启用' },
    sponsors: { name:'名称', avatar:'头像', amount:'金额', date:'日期', enabled:'启用' },
  };
  const hints = {
    title:'例如 萤火手记', tags:'例如 Blog, 工具',
    desc:'一句话介绍这个站点', siteurl:'https://example.com/',
    imgurl:'https://… 或 /usr/uploads/…', weight:'0', date:'例如 2026-03-08',
  };
  const groups = () => template.value === 'friends.php' ? ['friends'] : template.value === 'sponsor.php' ? ['methods','sponsors'] : [];
  const titles = { friends:'友链', methods:'打赏方式', sponsors:'贡献者' };
  const shell = document.createElement('section');
  shell.className='ff-directory-editor';
  raw.after(shell);
  const status = document.createElement('p');
  status.className='ff-directory-error';
  status.setAttribute('role','status');
  const body = document.createElement('div');
  const review = document.createElement('div');
  review.className='ff-json-review';
  let model, editedTemplate;
  const addressKeys = ['link','qrCode','imgurl','siteurl','avatar'];
  function validUrl(value) {
    if (typeof value!=='string' || value.length>2048 || !/^\/(?!\/)|^https?:\/\//i.test(value) || /[\s\\]/.test(value)) return false;
    try { new URL(value,location.origin); return true; } catch { return false; }
  }
  const make = (tag,text) => { const el=document.createElement(tag); el.textContent=text; return el; };
  const button = (label,click) => {
    const el = make('button',label); el.type='button'; el.className='btn'; el.addEventListener('click',click); return el;
  };
  function control(label,key,value,update) {
    const wrap=make('label','');
    const input=document.createElement('input');
    input.dataset.key=key;
    if (['enabled','randomizeSort','showSponsorsList'].includes(key)) {
      wrap.className='ff-check';
      input.type='checkbox';
      input.checked=value;
      input.addEventListener('change',()=>update(input.checked));
      wrap.append(input,label);
    } else {
      input.className='text';
      input.placeholder=hints[key] || '';
      if (addressKeys.includes(key)) input.inputMode='url';
      if (key==='weight') {
        input.type='number';
        input.addEventListener('invalid',()=>{
          if (custom) custom.open=true;
          if (group) group.open=true;
          input.closest('details').open=true;
        });
      }
      if (key==='tags') input.setAttribute('list','ff-known-types');
      if (key==='desc' || key==='usage') wrap.className='ff-wide';
      input.value=Array.isArray(value) ? value.join(', ') : value ?? '';
      input.addEventListener('input',()=>{
        const text=input.value;
        if (key==='tags') update([...new Set(text.split(/[,，、]/).map(s=>s.trim()).filter(Boolean))]);
        else if (key==='weight') update(Number(text));
        else update(addressKeys.includes(key) ? text.trim() : text);
      });
      wrap.append(make('span',label),input);
    }
    return wrap;
  }
  function check(value) {
    const allowed=groups();
    if (!value || typeof value!=='object' || Array.isArray(value) || value.version!==1) throw Error('需要 version 为数字 1 的 JSON 对象');
    const extras=template.value==='friends.php' ? ['randomizeSort'] : ['usage','showSponsorsList'];
    if (Object.keys(value).some(k=>!['version',...allowed,...extras].includes(k))) throw Error('属性与当前页面模板不符');
    for (const key of extras) {
      if (!(key in value)) continue;
      if (key==='usage' ? (typeof value[key]!=='string'||value[key].length>1000) : typeof value[key]!=='boolean') throw Error(key+' 格式错误');
    }
    for (const group of allowed) {
      const rows=value[group] ?? [];
      if (!Array.isArray(rows) || rows.length>300) throw Error(group+' 需要最多 300 项的数组');
      rows.forEach((row,index)=>{
        function invalid(message,key) {
          const error=Error(titles[group]+'第 '+(index+1)+' 项'+message);
          throw Object.assign(error,{group,index,key});
        }
        if (!row || typeof row!=='object' || Array.isArray(row) || Object.keys(row).some(k=>!Object.hasOwn(fields[group],k))) invalid('属性错误');
        const name=row[group==='friends'?'title':'name'];
        if (typeof name!=='string'||!name.trim()||name.length>160) invalid('需要名称',group==='friends'?'title':'name');
        if (group==='friends'&&!row.siteurl) invalid('需要站点链接','siteurl');
        if (group==='methods'&&!row.link&&!row.qrCode) invalid('需要链接或二维码','link');
        for (const [k,v] of Object.entries(row)) {
          let valid;
          if (k==='tags') valid=Array.isArray(v)&&v.length<=16&&v.every(s=>typeof s==='string'&&s.length<=64);
          else if (k==='weight') valid=Number.isInteger(v)&&Math.abs(v)<=100000;
          else if (k==='enabled') valid=typeof v==='boolean';
          else if (addressKeys.includes(k)) valid=v==='' || validUrl(v);
          else valid=typeof v==='string'&&v.length<=1000;
          if (!valid) invalid('的'+fields[group][k]+(addressKeys.includes(k) ? '请填写 HTTP(S) 地址或站内绝对路径' : '格式错误'),k);
        }
      });
    }
    return value;
  }
  const snapshot = () => {
    if (new Blob([raw.value]).size>131072) throw Error('页面数据超过 128 KiB');
    return JSON.parse(raw.value.trim() || '{"version":1}');
  };
  function clearNotice() {
    status.textContent='';
    if (status.parentNode!==shell) body.after(status);
  }
  function sync() {
    editedTemplate=template.value;
    raw.value=JSON.stringify(model);
    raw.dispatchEvent(new Event('input',{bubbles:true}));
    review.replaceChildren();
    clearNotice();
  }
  function rowEditor(key,row,index,rows) {
    const section=document.createElement('details');
    section.className='ff-directory-item';
    section.dataset.group=key;
    const summary=document.createElement('summary');
    const mark=make('span','');
    mark.className='ff-directory-mark';
    const name=make('strong','');
    const info=make('span','');
    const badge=make('span','');
    badge.className='ff-directory-badge';
    const caption=make('span','');
    caption.append(name,info);
    summary.append(mark,caption,badge);
    function describe() {
      name.textContent=row.title || row.name || '新'+titles[key];
      info.textContent=row.desc || row.siteurl || row.description || row.amount || '展开填写详细资料';
      badge.textContent=row.enabled===false ? '已停用' : (row.tags||[]).join(' · ');
      section.classList.toggle('ff-inactive',row.enabled===false);
      if (!mark.firstElementChild) mark.textContent=Array.from(name.textContent.trim())[0] || '·';
    }
    function avatar() {
      mark.replaceChildren();
      describe();
      if (!validUrl(row.imgurl)) return;
      const img=new Image();
      img.alt='';
      img.loading='lazy';
      img.referrerPolicy='no-referrer';
      img.onerror=()=>{ img.remove(); describe(); };
      img.src=row.imgurl;
      mark.replaceChildren(img);
    }
    avatar();
    const controls=make('div','');
    controls.className='ff-directory-inputs';
    for (const [k,label] of Object.entries(fields[key])) {
      const field=control(label,k,row[k]??(k==='enabled' ? true : ''),value=>{
        row[k]=value;
        describe();
        sync();
      });
      if (k==='imgurl') field.querySelector('input').addEventListener('change',avatar);
      controls.append(field);
    }
    const actions=make('div','');
    actions.className='ff-actions';
    for (const [label,offset] of [['上移',-1],['下移',1]]) {
      const move=button(label,()=>{
        [rows[index],rows[index+offset]]=[rows[index+offset],rows[index]];
        sync();
        draw(row);
      });
      move.disabled=index+offset<0||index+offset>=rows.length;
      actions.append(move);
    }
    const remove=button('移除',()=>{
      if ((row.title||row.name) && !confirm('移除「'+(row.title||row.name)+'」？')) return;
      rows.splice(index,1);
      sync();
      draw();
    });
    remove.classList.add('ff-remove');
    actions.append(remove);
    section.append(summary,controls,actions);
    return section;
  }
  function draw(focus) {
    body.replaceChildren();
    const friends=template.value==='friends.php';
    if (friends) {
      const types=make('datalist','');
      types.id='ff-known-types';
      for (const tag of new Set((model.friends||[]).flatMap(row=>row.tags||[]))) types.append(new Option(tag,tag));
      body.append(types);
    } else {
      body.append(control('用途说明','usage',model.usage||'',v=>{model.usage=v;sync();}));
    }
    for (const key of groups()) {
      const rows=model[key] ??= [];
      const head=make('div','');
      head.className='ff-actions ff-directory-tools';
      head.append(make('strong',titles[key]+' · '+rows.length));
      if (friends) head.append(control('随机排序','randomizeSort',model.randomizeSort??false,v=>{model.randomizeSort=v;sync();}));
      if (key==='sponsors') head.append(control('显示贡献者','showSponsorsList',model.showSponsorsList??true,v=>{model.showSponsorsList=v;sync();}));
      const add=button('添加'+titles[key],()=>{
        const row={enabled:true};
        rows.push(row);
        sync();
        draw(row);
      });
      add.disabled=rows.length>=300;
      head.append(add);
      body.append(head);
      if (friends) body.append(make('p','名称和站点链接必填。多个类型用逗号分隔。未开启随机排序时，权重高的排在前面。'));
      rows.forEach((row,index)=>{
        const item=rowEditor(key,row,index,rows);
        body.append(item);
        if (row===focus) {
          item.open=true;
          item.querySelector('input').focus();
        }
      });
    }
  }
  function refresh() {
    shell.hidden=!groups().length;
    clearNotice(); body.replaceChildren(); review.replaceChildren();
    raw.hidden=true;
    advanced.setAttribute('aria-expanded','false');
    if (shell.hidden) return;
    // A template switch can happen halfway through filling out a new row.
    if (template.value===editedTemplate && raw.value===JSON.stringify(model)) {
      draw();
      return;
    }
    try { model=check(snapshot()); editedTemplate=template.value; draw(); }
    catch(e) {
      raw.hidden=false;
      advanced.setAttribute('aria-expanded','true');
      status.textContent=e.message+'。请检查模板或修正 JSON，也可以从文件导入。';
    }
  }
  const file=document.createElement('input'); file.type='file'; file.accept='.json,application/json'; file.hidden=true;
  file.addEventListener('change',async()=>{
    const selected=file.files[0]; file.value=''; if (!selected) return;
    review.replaceChildren();
    try {
      if (selected.size>131072) throw Error('文件超过 128 KiB');
      const value=check(JSON.parse(await selected.text()));
      const details=document.createElement('details'); details.open=true;
      details.append(make('summary','导入预览'),make('h4','当前数据'),make('pre',raw.value||'{}'),make('h4','导入后'),make('pre',JSON.stringify(value,null,2)));
      review.append(details,button('应用导入',()=>{model=value;sync();draw();}),button('取消',()=>review.replaceChildren()));
    } catch(e) { status.textContent=e.message; }
  });
  const save=button('导出 JSON',()=>{
    try {
      const value=check(snapshot());
      const href=URL.createObjectURL(new Blob([JSON.stringify(value)],{type:'application/json'}));
      const a=document.createElement('a'); a.href=href;a.download='firefly-'+template.value.replace('.php','.json'); a.click();
      setTimeout(()=>URL.revokeObjectURL(href),1000);
    } catch(e) {status.textContent=e.message;}
  });
  const toolbar=document.createElement('div');
  toolbar.className='ff-actions ff-directory-files';
  const advanced=button('高级 JSON',()=>{
    raw.hidden=!raw.hidden;
    advanced.setAttribute('aria-expanded',String(!raw.hidden));
    if (!raw.hidden) raw.focus();
  });
  toolbar.append(advanced,button('导入 JSON',()=>file.click()),save,file);
  shell.append(body,status,toolbar,review);
  raw.form.addEventListener('submit',event=>{
    if (!groups().length) return;
    try { check(snapshot()); }
    catch(e) {
      // Typecho locks the publish button in its submit handler.
      event.preventDefault();
      event.stopImmediatePropagation();
      if (custom) custom.open=true;
      if (group) group.open=true;
      status.textContent=e.message;
      const section=e.group && body.querySelectorAll('.ff-directory-item[data-group="'+e.group+'"]')[e.index];
      if (section) {
        section.open=true;
        section.append(status);
        section.querySelector('[data-key="'+e.key+'"]')?.focus();
      } else if (!raw.hidden) raw.focus();
      status.scrollIntoView({block:'nearest'});
    }
  },true);
  raw.addEventListener('change',refresh);
  template.addEventListener('change',refresh);
  refresh();
})();

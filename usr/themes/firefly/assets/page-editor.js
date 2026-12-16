(() => {
  const raw = document.querySelector('textarea[name="fields[ff_page_data]"]');
  const template = document.querySelector('select[name="template"]');
  if (!raw || !template) return;
  const fields = {
    friends: { title:'名称', siteurl:'站点地址', imgurl:'头像', desc:'简介', tags:'标签（以逗号分隔）', weight:'权重', enabled:'启用' },
    methods: { name:'方式名称', link:'链接', qrCode:'二维码地址', description:'说明', icon:'Iconify 图标', enabled:'启用' },
    sponsors: { name:'名称', avatar:'头像', amount:'金额', date:'日期', enabled:'启用' },
  };
  const groups = () => template.value === 'friends.php' ? ['friends'] : template.value === 'sponsor.php' ? ['methods','sponsors'] : [];
  const titles = { friends:'友链', methods:'打赏方式', sponsors:'贡献者' };
  const shell = document.createElement('section');
  raw.after(shell);
  const status = document.createElement('p');
  status.setAttribute('role','status');
  const body = document.createElement('div');
  const review = document.createElement('div');
  let model;
  const make = (tag,text) => { const el=document.createElement(tag); el.textContent=text; return el; };
  const button = (label,click) => {
    const el = make('button',label); el.type='button'; el.className='btn'; el.addEventListener('click',click); return el;
  };
  function control(label, key, value, update) {
    const wrap=make('label',label+' ');
    const el=document.createElement('input');
    if (['enabled','randomizeSort','showSponsorsList'].includes(key)) {
      el.type='checkbox'; el.checked=value;
      el.addEventListener('change',()=>update(el.checked));
    } else {
      el.className='text';
      if (key==='weight') el.type='number';
      el.value=Array.isArray(value) ? value.join(', ') : value ?? '';
      el.addEventListener('input',()=>update(key==='weight' ? Number(el.value) : key==='tags' ? el.value.split(/[,，]/).map(s=>s.trim()).filter(Boolean) : el.value));
    }
    wrap.append(el);
    const row=document.createElement('p'); row.append(wrap); return row;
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
        const path=group+' ['+index+']';
        if (!row || typeof row!=='object' || Array.isArray(row) || Object.keys(row).some(k=>!Object.hasOwn(fields[group],k))) throw Error(path+' 属性错误');
        const name=row[group==='friends'?'title':'name'];
        if (typeof name!=='string'||!name.trim()||name.length>160) throw Error(path+' 需要名称');
        if (group==='friends'&&!row.siteurl) throw Error(path+' 需要站点地址');
        if (group==='methods'&&!row.link&&!row.qrCode) throw Error(path+' 需要链接或二维码');
        for (const [k,v] of Object.entries(row)) {
          let valid;
          if (k==='tags') valid=Array.isArray(v)&&v.length<=16&&v.every(s=>typeof s==='string'&&s.length<=64);
          else if (k==='weight') valid=Number.isInteger(v)&&Math.abs(v)<=100000;
          else if (k==='enabled') valid=typeof v==='boolean';
          else if (['link','qrCode','imgurl','siteurl','avatar'].includes(k)) {
            valid=typeof v==='string'&&v.length<=2048&&(!v||(/^\/(?!\/)|^https?:\/\//i.test(v)&&!/[\s\\]/.test(v)));
            if (valid && v) { try { new URL(v,location.origin); } catch { valid=false; } }
          } else valid=typeof v==='string'&&v.length<=1000;
          if (!valid) throw Error(path+'.'+k+' 格式错误');
        }
      });
    }
    return value;
  }
  const snapshot = () => JSON.parse(raw.value.trim() || '{"version":1}');
  function sync() {
    raw.value=JSON.stringify(model,null,2);
    raw.dispatchEvent(new Event('input',{bubbles:true}));
    review.replaceChildren();
    status.textContent='';
  }
  function draw() {
    body.replaceChildren();
    const settings=template.value==='friends.php' ? [['随机排序','randomizeSort',false]] : [['用途说明','usage',''],['显示贡献者','showSponsorsList',true]];
    for (const [label,k,def] of settings) body.append(control(label,k,model[k]??def,v=>{ model[k]=v; sync(); }));
    for (const g of groups()) {
      const rows=model[g] ??= [];
      body.append(make('h4',titles[g]));
      rows.forEach((row,index)=>{
        const section=document.createElement('details');
        const summary=make('summary',row.title||row.name||titles[g]+' '+(index+1));
        section.append(summary);
        for (const [k,label] of Object.entries(fields[g])) section.append(control(label,k,row[k]??(k==='enabled' ? true : ''),value=>{
          row[k]=value;
          if (k==='name'||k==='title') summary.textContent=value;
          sync();
        }));
        for (const [label,offset] of [['上移',-1],['下移',1]]) {
          const move=button(label,()=>{ [rows[index],rows[index+offset]]=[rows[index+offset],rows[index]]; sync(); draw(); });
          move.disabled=index+offset<0||index+offset>=rows.length; section.append(move);
        }
        section.append(button('移除',()=>{ rows.splice(index,1); sync(); draw(); }));
        body.append(section);
      });
      body.append(button('添加'+titles[g],()=>{ rows.push({enabled:true}); sync(); draw(); body.querySelectorAll('details')[groups().slice(0,groups().indexOf(g)+1).reduce((sum,k)=>sum+model[k].length,0)-1].open=true; }));
    }
  }
  function refresh() {
    shell.hidden=!groups().length;
    body.replaceChildren(); review.replaceChildren(); status.textContent='';
    if (shell.hidden) return;
    try { model=check(snapshot()); draw(); }
    catch(e) { status.textContent=e.message+'。修正 JSON 后点击重新读取。'; }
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
      const href=URL.createObjectURL(new Blob([JSON.stringify(value,null,2)],{type:'application/json'}));
      const a=document.createElement('a'); a.href=href;a.download='firefly-'+template.value.replace('.php','.json'); a.click();
      setTimeout(()=>URL.revokeObjectURL(href),1000);
    } catch(e) {status.textContent=e.message;}
  });
  const toolbar=document.createElement('div');
  toolbar.append(button('重新读取 JSON',refresh),button('导入 JSON',()=>file.click()),save,file);
  shell.append(toolbar,status,review,body);
  raw.form.addEventListener('submit',event=>{
    if (!groups().length) return;
    try { check(snapshot()); }
    catch(e) { event.preventDefault(); status.textContent=e.message; raw.focus(); }
  });
  raw.addEventListener('change',refresh);
  template.addEventListener('change',refresh);
  refresh();
})();

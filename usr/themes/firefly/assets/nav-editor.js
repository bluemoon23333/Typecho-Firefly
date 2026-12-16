(()=>{
  const data=document.querySelector('#ff-editor-data');
  if (!data) return;
  const {pages,automatic}=JSON.parse(data.textContent);
  const make=(tag,text='',cls='')=>Object.assign(document.createElement(tag),{textContent:text,className:cls});
  const button=(text,action,disabled=false)=>Object.assign(make('button',text,'btn'),{type:'button',onclick:action,disabled});
  const textField=(row,key,label,placeholder='',required=false)=>{
    const input=Object.assign(make('input'),{type:'text',value:row[key]??'',placeholder,required});
    input.setAttribute('aria-label',label);
    input.oninput=()=>row[key]=input.value.trim();
    const wrap=make('label',label);
    wrap.append(input);
    return wrap;
  };
  function setup(key) {
    const raw=document.querySelector('textarea[name="'+key+'"]');
    const nav=key==='ffNavItems';
    const footer=key==='ffFooterLinks';
    const limit=nav?50:footer?12:8;
    const editor=make('div','','ff-editor');
    raw.before(editor);
    const advanced=make('details','','ff-advanced');
    raw.before(advanced);
    advanced.append(make('summary','高级源数据'),raw);
    let rows,auto;
    function encode() {
      if (auto) return '';
      if (nav) return JSON.stringify({version:1,items:rows});
      if (footer) return rows.map(row=>[row.name,row.url,...(row.icon?[row.icon]:[])].join(' | ')).join('\n');
      return JSON.stringify(rows.map(row=>{
        const name=row.name||row.icon?.split(':').pop()||row.url?.split('/')[2]||'链接';
        return {...row,name:Array.from(name).slice(0,32).join('')};
      }));
    }
    function save() {
      auto=false;
      raw.value=encode();
      raw.dispatchEvent(new Event('input',{bubbles:true}));
    }
    function change(action) {
      action();
      save();
      draw();
    }
    function drawList(parent,list,child=false) {
      list.forEach((row,index)=>{
        const box=make('div','','ff-item');
        const tools=make('div','','ff-actions');
        const move=offset=>change(()=>list.splice(index+offset,0,...list.splice(index,1)));
        tools.append(make('strong',(child?'子栏目 ':nav?'栏目 ':'链接 ')+(index+1)),
          button('上移',()=>move(-1),index===0),button('下移',()=>move(1),index===list.length-1),
          button('删除',()=>{
            if (row.children?.length&&!confirm('同时删除此栏目下的所有子栏目？')) return;
            change(()=>list.splice(index,1));
          }));
        const body=make('div','','ff-fields');
        box.append(tools,body);
        if (nav) {
          const dest=make('select');
          dest.setAttribute('aria-label','指向');
          if (!child) dest.add(new Option('子菜单','group'));
          dest.add(new Option('自定义链接','url'));
          for (const [id,title] of Object.entries(pages)) dest.add(new Option(title+' (#'+id+')',id));
          if (row.cid&&!Object.hasOwn(pages,row.cid)) dest.add(new Option('页面不可用 #'+row.cid,row.cid));
          dest.value=row.children?'group':String(row.cid||'url');
          dest.onchange=()=>{
            const target=dest.value;
            if (row.children?.length&&!confirm('切换后将移除此分组的子栏目，继续吗？')) { dest.value='group';return; }
            change(()=>{
              delete row.children;
              delete row.cid;
              delete row.url;
              if (target==='group') row.children=[];
              else if (target==='url') row.url='';
              else row.cid=Number(target);
            });
          };
          const label=make('label','指向');
          label.append(dest);
          body.append(textField(row,'name','名称',row.cid?'沿用页面标题':'栏目名称',!row.cid),label);
        }
        if (footer) body.append(textField(row,'name','名称','备案号或链接名',true));
        if (!row.children&&!row.cid) body.append(textField(row,'url','链接','https:// 或 /路径',true));
        body.append(textField(row,'icon','图标',footer?'图片地址或 mdi:shield':'mdi:github'));
        if (!nav&&!footer) {
          body.append(textField(row,'name','名称（选填）','自动生成'));
          const label=make('label','显示名称');
          const show=Object.assign(make('input'),{type:'checkbox',checked:!!row.showName});
          show.oninput=()=>row.showName=show.checked;
          label.append(show);
          body.append(label);
        }
        if (row.children) drawList(box,row.children,true);
        parent.append(box);
      });
      const add=make('div','','ff-actions');
      add.append(button(child?'＋ 子栏目':nav?'＋ 栏目':'＋ 链接',()=>change(()=>list.push({name:'',url:'',icon:''})),list.length>=limit));
      if (nav&&!child) add.append(button('＋ 分组',()=>change(()=>list.push({name:'',icon:'',children:[]})),list.length>=limit));
      if (!child&&!footer) add.append(button('恢复默认',()=>{
        if (!auto&&confirm('恢复默认配置？保存设置后生效。')) {raw.value='';load();}
      },auto));
      parent.append(add);
    }
    function draw() {
      editor.replaceChildren();
      if (auto&&!footer) editor.append(make('p',nav?'正在使用自动分组。编辑后切换为自定义，主页始终保留。':'正在使用默认链接。添加后切换为自定义。'));
      drawList(editor,rows);
    }
    function load() {
      const source=raw.value.trim();
      auto=!source;
      try {
        const parsed=source&&!footer?JSON.parse(source):null;
        if (nav&&parsed&&parsed.version!==1) throw Error();
        rows=auto?(nav?structuredClone(automatic):[]):nav?parsed.items:footer?
          source.split(/\r?\n/).filter(s=>s.trim()).map(s=>{
            const [name,url,icon]=s.split('|').map(v=>v.trim());
            return {name,url,icon};
          }):parsed;
        if (!Array.isArray(rows)||rows.length>limit||rows.some(row=>!row||typeof row!=='object'||
          (row.children&&(!nav||!Array.isArray(row.children)||row.children.some(item=>!item||item.children))))) throw Error();
        draw();
      } catch {
        advanced.open=true;
        editor.replaceChildren(make('p','无法解析，请检查下方源数据或重新导入。'));
      }
    }
    editor.addEventListener('input',e=>{ if(e.target.tagName==='INPUT') save(); });
    raw.addEventListener('change',load);
    load();
    if (!nav) return;
    const picker=document.querySelector('[data-nav-file]');
    const status=document.querySelector('[data-nav-status]');
    document.querySelector('[data-nav-import]').onclick=()=>picker.click();
    picker.onchange=async()=>{
      const file=picker.files[0];
      if (!file) return;
      picker.value='';
      try {
        if (file.size>32768) throw Error();
        const value=(await file.text()).trim();
        const config=JSON.parse(value);
        if (config?.version!==1||(!config.auto&&!Array.isArray(config.items))) throw Error();
        raw.value=config.auto===true?'':value;
        load();
        status.textContent='已载入，请检查后保存设置。';
      } catch { status.textContent='文件过大或 JSON 格式有误。'; }
    };
    document.querySelector('[data-nav-export]').onclick=()=>{
      const content=raw.value.trim()||JSON.stringify({version:1,auto:true});
      const url=URL.createObjectURL(new Blob([content],{type:'application/json'}));
      Object.assign(make('a'),{href:url,download:'firefly-navigation.json'}).click();
      setTimeout(()=>URL.revokeObjectURL(url),1000);
    };
  }
  for (const field of ['ffNavItems','ffBannerLinks','ffProfileLinks','ffFooterLinks']) setup(field);
})();

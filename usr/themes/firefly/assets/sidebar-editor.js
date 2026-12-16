(() => {
  const raw = document.querySelector('textarea[name="ffSidebarItems"]');
  const source = document.getElementById('ff-sidebar-defaults');
  if (!raw || !source) return;
  const defaults = JSON.parse(source.textContent);
  const groups = {left:'左侧',right:'右侧',mobile:'手机底部'};
  const types = {profile:'资料',announcement:'公告',music:'音乐',categories:'分类',tags:'标签',stats:'站点统计',siteInfo:'站点信息',calendar:'站点日历',toc:'目录',advertisement:'广告'};
  const pages = {home:'首页',post:'文章',page:'独立页',index:'索引与搜索'};

  const make = (tag,text='') => {
    const node = document.createElement(tag);
    node.textContent = text;
    return node;
  };
  const button = (label,action) => {
    const node = make('button',label);
    node.type = 'button';
    node.className = 'btn';
    node.addEventListener('click',action);
    return node;
  };
  const shell = make('details');
  const status = make('p');
  status.setAttribute('role','status');
  const body = make('div');
  const file = make('input');
  file.type = 'file';
  file.accept = '.json,application/json';
  file.hidden = true;
  let config;

  function parse(text) {
    if (!text.trim()) return structuredClone(defaults);
    const data = JSON.parse(text);
    if (data?.version !== 1 || Object.keys(data).some(key=>key!=='version' && !Object.hasOwn(groups,key))) throw new Error();
    for (const side of Object.keys(groups)) {
      const rows = data[side];
      if (!Array.isArray(rows) || rows.length>Object.keys(types).length+3) throw new Error();
      const seen = new Set();
      let ads = 0;
      for (const row of rows) {
        if (!row || !Object.hasOwn(types,row.type)) throw new Error();
        const advertisement = row.type==='advertisement';
        const keys = ['type','position','showTitle','pages'];
        if (['categories','tags'].includes(row.type)) {
          keys.push('collapseThreshold');
          if ('collapseThreshold' in row && (!Number.isInteger(row.collapseThreshold)
            || row.collapseThreshold<0 || row.collapseThreshold>100)) throw new Error();
        }
        if (advertisement) {
          keys.push('ad');
          if (++ads>4 || !row.ad || typeof row.ad!=='object' || Array.isArray(row.ad)) throw new Error();
          if ('id' in row.ad && (typeof row.ad.id!=='string' || !/^[a-zA-Z0-9_-]{1,48}$/.test(row.ad.id))) throw new Error();
        }
        if (Object.keys(row).some(key=>!keys.includes(key))) throw new Error();
        const identity = advertisement ? 'ad:'+(row.ad.id ?? JSON.stringify(row.ad)) : row.type;
        if (seen.has(identity)) throw new Error();
        if ('position' in row && (side==='mobile' || !['top','sticky'].includes(row.position))) throw new Error();
        if ('showTitle' in row && typeof row.showTitle !== 'boolean') throw new Error();
        if ('pages' in row && (!Array.isArray(row.pages) || new Set(row.pages).size!==row.pages.length ||
          row.pages.some(page=>!Object.hasOwn(pages,page)))) throw new Error();
        seen.add(identity);
      }
    }
    return data;
  }

  function write() {
    raw.value = JSON.stringify(config,null,2);
    raw.dispatchEvent(new Event('input',{bubbles:true}));
    status.textContent = '配置已更新，保存外观设置后生效。';
  }
  function checkbox(label,checked,change) {
    const wrap = make('label',label+' ');
    const input = make('input');
    input.type = 'checkbox';
    input.checked = checked;
    input.addEventListener('change',()=>{ change(input.checked); write(); });
    wrap.prepend(input,' ');
    return wrap;
  }
  function draw() {
    body.replaceChildren();
    for (const [side,title] of Object.entries(groups)) {
      const zone = make('fieldset');
      zone.dataset.sidebarEditorSide = side;
      zone.append(make('legend',title));
      const rows = config[side];
      const find = index => body.querySelectorAll('[data-sidebar-editor-side="'+side+'"] > details')[index];
      rows.forEach((row,index)=>{
        const item = make('details');
        item.dataset.sidebarEditorType = row.type;
        const up = button('上移',()=>move(-1));
        const down = button('下移',()=>move(1));
        function move(direction) {
          const next = index+direction;
          rows.splice(next,0,rows.splice(index,1)[0]);
          write();
          draw();
          const moved = find(next);
          moved.open = true;
          moved.querySelector('summary').focus();
        }
        up.disabled = index===0;
        down.disabled = index===rows.length-1;
        const title = make('summary',row.ad?.title || types[row.type]);
        item.append(title,up,down,button('移除',()=>{
          rows.splice(index,1);
          write();
          draw();
          body.querySelector('[data-sidebar-editor-side="'+side+'"] select[data-add-widget]')?.focus();
        }));
        if (side!=='mobile') {
          const label = make('label','位置 ');
          const select = make('select');
          select.append(new Option('普通','top'),new Option('吸顶','sticky'));
          select.value = row.position ?? 'top';
          select.addEventListener('change',()=>{ row.position=select.value; write(); });
          label.append(select);
          item.append(label);
        }
        item.append(checkbox('显示组件标题',row.showTitle ?? true,value=>{ row.showTitle=value; }));
        if (['categories','tags'].includes(row.type)) {
          const label = make('label','默认显示项数（0 表示全部） ');
          const field = make('input');
          field.type = 'number';
          field.min = '0';
          field.max = '100';
          field.value = String(row.collapseThreshold ?? 0);
          field.addEventListener('change',()=>{
            if (!field.checkValidity()) return field.reportValidity();
            row.collapseThreshold = Number(field.value);
            write();
          });
          label.append(field);
          item.append(label);
        }
        if (row.ad) {
          const label = make('label','广告内容 JSON ');
          const field = make('textarea');
          field.rows = 5;
          field.value = JSON.stringify(row.ad,null,2);
          field.addEventListener('change',()=>{
            try {
              const edited = JSON.parse(field.value);
              const candidate = structuredClone(config);
              candidate[side][index].ad = edited;
              parse(JSON.stringify(candidate));
              row.ad = edited;
              field.setCustomValidity('');
              title.textContent = row.ad.title || types[row.type];
              write();
            } catch {
              field.setCustomValidity('广告内容必须是有效的 JSON 对象，广告 ID 不能和同侧的广告重复。');
              field.reportValidity();
            }
          });
          label.append(field);
          item.append(label);
        }
        const scope = make('p','显示页面 ');
        for (const [key,label] of Object.entries(pages)) {
          scope.append(checkbox(label,(row.pages ?? Object.keys(pages)).includes(key),value=>{
            const selected = new Set(row.pages ?? Object.keys(pages));
            if (value) selected.add(key);
            else selected.delete(key);
            row.pages = Object.keys(pages).filter(page=>selected.has(page));
          }));
        }
        item.append(scope);
        zone.append(item);
      });
      const select = make('select');
      select.dataset.addWidget = '';
      select.setAttribute('aria-label',title+'可添加组件');
      for (const [key,label] of Object.entries(types)) {
        const count = rows.filter(row=>row.type===key).length;
        if (count < (key==='advertisement' ? 4 : 1)) select.append(new Option(label,key));
      }
      const add = button('添加组件',()=>{
        const row = {type:select.value};
        if (row.type==='advertisement') {
          const ids = new Set(Object.keys(groups).flatMap(group=>config[group].map(item=>item.ad?.id)));
          let number = 1;
          while (ids.has('ad-'+number)) number++;
          row.ad = {id:'ad-'+number};
        }
        rows.push(row);
        write();
        draw();
        const added = find(rows.length-1);
        added.open = !!row.ad;
        added.querySelector('summary').focus();
      });
      add.disabled = !select.options.length;
      select.disabled = add.disabled;
      zone.append(select,add);
      body.append(zone);
    }
  }

  function load() {
    try {
      config = parse(raw.value);
      draw();
      status.textContent = '';
    } catch {
      body.replaceChildren();
      status.textContent = 'JSON 无法读取，修正后可继续编辑。';
    }
  }
  raw.addEventListener('change',load);
  file.addEventListener('change',async ()=>{
    const selected = file.files[0];
    if (!selected) return;
    const current = raw.value;
    try {
      if (selected.size>16384) throw new Error();
      const text = await selected.text();
      if (!text.trim()) throw new Error();
      const imported = parse(text);
      if (current!==raw.value) {
        status.textContent = '编辑框内容已变化，请重新导入。';
        return;
      }
      config = imported;
      write();
      draw();
    } catch {
      status.textContent = '导入失败，请检查文件大小、版本或组件配置。';
    } finally {
      file.value = '';
    }
  });
  const download = button('导出侧栏 JSON',()=>{
    try {
      const value = JSON.stringify(parse(raw.value),null,2);
      const url = URL.createObjectURL(new Blob([value],{type:'application/json'}));
      const link = make('a');
      link.href = url;
      link.download = 'firefly-sidebar.json';
      link.click();
      setTimeout(()=>URL.revokeObjectURL(url),1000);
    } catch { status.textContent = '请修正 JSON 后再导出。'; }
  });
  shell.append(make('summary','编排侧栏'),button('导入侧栏 JSON',()=>file.click()),download, file, status, body);
  raw.after(shell);
  load();
})();

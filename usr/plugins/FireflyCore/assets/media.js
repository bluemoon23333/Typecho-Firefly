(()=>{
  const config=JSON.parse(document.getElementById('ff-media-config').textContent);
  const form=document.querySelector('form[name="manage_medias"]');
  const field=document.querySelector('#attachment-url');
  if (!form&&!field) return;
  const make=(tag,text='',className='')=>Object.assign(document.createElement(tag),{textContent:text,className});
  const button=text=>Object.assign(make('button',text,'btn btn-s'),{type:'button'});
  const bytes=n=>n<1024?n+' B':n<1048576?(n/1024).toFixed(1)+' KB':(n/1048576).toFixed(2)+' MB';
  const rows=new Map();
  const panel=make('section','','ff-media');
  const heading=make('div','','ff-media-title');
  const action=button(form?'预生成并替换全部历史图片':'预生成并替换');
  const stop=button('暂停');
  const progress=make('div','','ff-media-progress');
  const details=make('div','','ff-media-files');
  const failures=make('div','','ff-media-errors');
  progress.setAttribute('role','status');
  heading.append(make('strong','Firefly 图片优化'),action,stop);
  stop.hidden=true;
  action.disabled=true;
  const canGenerate=config.enabled&&!config.issue;
  panel.append(heading,make('div',config.enabled?config.issue||
    '原尺寸 WebP Q'+config.quality+'　／　'+config.formats.map(f=>f.toUpperCase()+' Q'+config[f]).join(' + ')+' · '+config.widths+' px':
    '到「设置外观 → 封面与图片」开启附件图片预生成与替换。已转换的主图仍可使用。','description'),progress,details,failures);
  if (form) {
    form.before(panel);
    for (const input of form.querySelectorAll('tbody input[name="cid[]"]')) {
      const cell=input.closest('tr').cells[2];
      const label=make('div','','ff-media-state');
      cell.append(label);
      rows.set(Number(input.value),label);
    }
  } else {
    field.closest('p').after(panel);
    rows.set(Number(new URL(location.href).searchParams.get('cid')),details);
  }
  async function request(data) {
    const response=await fetch(config.url,{method:'POST',credentials:'same-origin',
      headers:{'X-Firefly-Token':config.token},body:new URLSearchParams(data)});
    if (!response.headers.get('content-type')?.includes('json')) throw Error('服务不可用，请刷新或检查 PHP 超时及插件路由。');
    const value=await response.json();
    if (!response.ok||value.error) throw Error(value.error||'操作失败');
    return value;
  }
  const link=(text,url)=>Object.assign(make('a',text),{href:url,target:'_blank',rel:'noopener'});
  function render(item) {
    const slot=rows.get(item.cid);
    if (!slot) return;
    slot.replaceChildren();
    if (form&&item.state==='skip'&&!item.url) return;
    const status=make('span',item.message,'ff-media-badge');
    status.dataset.state=item.state;
    slot.append(status);
    if (form) {
      const title=slot.parentElement.querySelector('a[href*="media.php?cid="]');
      if (title&&item.title) title.textContent=item.title;
      if (item.master) {
        const formats=[...new Set(item.variants.map(v=>v.format))];
        slot.append(make('small',['WebP 主图',...formats.map(f=>f.toUpperCase()+' × '+item.variants.filter(v=>v.format===f&&v.exists).length)].join(' · ')));
        slot.title=item.variants.map(v=>v.width+'px '+v.format+' '+(v.exists?bytes(v.bytes):'缺失')).join('\n');
      }
      return;
    }
    action.disabled=!item.url||!canGenerate||item.state==='skip';
    if (item.master) {
      action.textContent='重新生成各档图片';
      const [w,h,q]=item.master;
      const add=(label,size,quality,n,url)=>{
        const row=make('div','','ff-media-file');
        row.append(url?link(label,url):make('span',label),make('span',size),make('span',quality),make('span',url?bytes(n):'缺失'));
        slot.append(row);
      };
      add('WebP 主图',w+' × '+h,q?'Q'+q:'原文件',item.bytes,item.url);
      for (const v of item.variants) add(v.format.toUpperCase(),v.width+' × '+v.height,'Q'+v.quality,v.bytes,v.exists?v.url:null);
    }
  }
  let paused=false,after=0;
  const count={ready:0,skip:0,error:0,pending:0};
  stop.onclick=()=>{paused=true;stop.disabled=true;progress.textContent='处理完当前文件后暂停…';};
  action.onclick=async()=>{
    if (!after&&!confirm((form?'将处理全站附件，包括其他分页和未归档文件，与当前筛选无关。':'将处理本附件。')+
      '校验通过后会删除非 WebP 源文件，原尺寸 WebP 有损且不可逆。旧文章由插件映射，站外旧直链需另配回退。请确认已备份文件和数据库。')) return;
    if (!after) {
      failures.replaceChildren();
      for (const key in count) count[key]=0;
    }
    paused=false;
    action.disabled=true;
    stop.disabled=false;
    stop.hidden=!form;
    progress.textContent='正在预生成…';
    try {
      if (!form) {
        const {item}=await request({op:'one',confirm:'webp',cid:[...rows.keys()][0]});
        if (item.url&&field.value!==item.url) {location.reload();return;}
        render(item);
        progress.textContent='';
        return;
      }
      while (!paused) {
        const {item,more}=await request({op:'batch',confirm:'webp',after});
        if (item) {
          render(item);
          after=item.cid;
          count[item.state]++;
          if (item.state==='error') {
            const line=make('div');
            line.append(link(item.name,'media.php?cid='+item.cid),document.createTextNode(' · '+item.message));
            failures.append(line);
          }
        }
        progress.textContent=(more?(paused?'已暂停':'处理中'):'处理完成')+' · 就绪 '+count.ready+' · 跳过 '+count.skip+
          ' · 待更新 '+count.pending+' · 失败 '+count.error+(item?'　'+item.name:'');
        if (!more) {after=0;break;}
      }
    } catch(e) {progress.textContent=e.message;}
    finally {
      stop.hidden=true;
      action.disabled=false;
      if (form) action.textContent=after?'继续处理':'预生成并替换全部历史图片';
    }
  };
  request({op:'status',ids:[...rows.keys()].join(',')}).then(({items})=>{
    items.forEach(render);
    if (form) action.disabled=!canGenerate;
  }).catch(e=>{progress.textContent=e.message;});
  if (field&&window.jQuery) window.jQuery(()=>{
    const done=window.Typecho.uploadComplete;
    window.Typecho.uploadComplete=function(...args) {
      done?.apply(this,args);
      location.reload();
    };
  });
})();

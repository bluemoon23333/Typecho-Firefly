(()=>{
  const list=document.querySelector('#custom-field .fields');
  if (!list) return;
  const groups=[
    ['封面与摘要','cover cover_in_post excerpt pinned'],
    ['系列与标签','series series_order tag_order wiki_path'],
    ['阅读与搜索','toc outdated lang seo_description'],
    ['来源与许可','source_url license_name license_url']
  ];
  const grid=document.createElement('li');
  grid.className='ff-post-settings';
  list.prepend(grid);
  for (const [title,names] of groups) {
    const group=document.createElement('details');
    group.open=grid.children.length===0;
    const heading=document.createElement('summary');
    heading.textContent=title;
    const rows=document.createElement('ul');
    group.append(heading,rows);
    for (const name of names.split(' ')) {
      const field=list.querySelector('[name="fields[ff_'+name+']"]');
      if (!field) continue;
      const row=field.closest('li.field');
      rows.append(row);
      if (name==='series_order') { field.type='number'; field.step=1; field.placeholder='例如 0、1、2'; }
      if (name==='cover') {
        field.placeholder='https://… 或 /usr/uploads/…';
        const tools=document.createElement('div');
        tools.className='ff-actions';
        for(const [label,value] of [['随机封面','api'],['清空','']]) {
          const button=document.createElement('button');
          button.textContent=label;
          button.className='btn';
          button.type='button';
          button.onclick=()=>{
            field.value=value;
            field.dispatchEvent(new Event('change',{bubbles:true}));
            field.focus();
          };
          tools.append(button);
        }
        field.after(tools);
      }
      if (name==='excerpt') {
        const counter=document.createElement('small');
        const update=()=>counter.textContent=Array.from(field.value).length+' 字';
        field.addEventListener('input',update);
        update();
        field.after(counter);
      }
      field.addEventListener('invalid',()=>group.open=true);
    }
    if (rows.children.length) grid.append(group);
  }
})();

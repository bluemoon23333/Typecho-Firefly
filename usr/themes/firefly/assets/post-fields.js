(()=>{
  const list=document.querySelector('#custom-field .fields');
  if (!list) return;
  const pageData=list.querySelector('[name="fields[ff_page_data]"]');
  const template=pageData && list.closest('form').querySelector('select[name=template]');
  const groups=template ? [
    ['页面内容','directory_description page_data'],
    ['封面设置','cover cover_in_post cover_wallpaper'],
    ['阅读与搜索','toc lang seo_description']
  ] : [
    ['封面与摘要','cover cover_in_post cover_wallpaper excerpt pinned'],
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
  if (template) {
    const directory=pageData.closest('details');
    const heading=directory.querySelector('summary');
    directory.className='ff-directory-group';
    const update=()=>{
      const friends=template.value==='friends.php';
      directory.hidden=!friends && template.value!=='sponsor.php';
      heading.textContent=friends ? '友链管理' : '打赏管理';
      if (!directory.hidden) directory.open=true;
      else if (!grid.querySelector('details[open]:not([hidden])')) directory.nextElementSibling.open=true;
    };
    template.addEventListener('change',update);
    update();
  }
})();

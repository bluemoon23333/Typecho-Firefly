(() => {
  const root = document.documentElement;
  const data = root.dataset;
  const scheme = matchMedia('(prefers-color-scheme: dark)');
  const desktop = matchMedia('(min-width:768px)');
  const wallDesktop = matchMedia('(min-width:1024px)');
  const browserColor = document.querySelector('meta[name="theme-color"]');
  let paletteProbe;
  const overrides = new Set();
  const wallpaper = JSON.parse(data.wallPreferences || '{}');
  const variables = {wallOpacity:['--wall-opacity','%'],wallBlur:['--wall-blur','px'],cardOpacity:['--wall-card-opacity','%']};
  const defaults = {mode:data.mode,hue:data.hue,layout:data.layout,mobile:data.mobile,border:data.border,color:data.color,
    wall:data.wall,fullscreen:data.fullscreen,sakura:data.sakura,
    ...Object.fromEntries(Object.entries(wallpaper).map(([key,setting])=>[key,setting.value]))};
  const values = {...defaults};
  const allowed = {mode:data.allowMode==='1',hue:data.allowHue==='1',layout:data.allowLayout==='1',mobile:data.allowLayout==='1',
    border:data.allowBorder==='1',color:data.allowColor==='1',wall:data.allowWall==='1',
    fullscreen:data.allowFullscreen==='1',sakura:data.allowSakura==='1',
    ...Object.fromEntries(Object.entries(wallpaper).map(([key,setting])=>[key,setting.allowed]))};
  function valid(key,value) {
    if (key === 'hue') return /^\d{1,3}$/.test(value) && Number(value)<=360;
    if (key === 'mode') return ['system','light','dark'].includes(value);
    if (key === 'border' || key === 'color' || key === 'sakura') return value==='on' || value==='off';
    if (key === 'wall') return ['banner','fullscreen','overlay','none'].includes(value);
    if (key === 'fullscreen') return ['classic','hero'].includes(value);
    if (Object.hasOwn(wallpaper,key)) {
      const range = wallpaper[key].range;
      if (!range) return value==='on' || value==='off';
      return /^\d{1,3}$/.test(value) && Number(value)>=range[0] && Number(value)<=range[1];
    }
    return ['grid','list'].includes(value);
  }
  function paint() {
    root.classList.toggle('dark',values.mode==='dark' || (values.mode==='system' && scheme.matches));
    root.style.setProperty('--hue',values.hue);
    data.layout = values.layout;
    data.mobile = values.mobile;
    data.border = values.border;
    data.color = values.color;
    if (data.wall!==values.wall) data.wall = values.wall;
    if (data.fullscreen!==values.fullscreen) data.fullscreen = values.fullscreen;
    if (data.sakura!==values.sakura) data.sakura = values.sakura;
    for (const key of Object.keys(wallpaper)) {
      if (Object.hasOwn(variables,key)) {
        const [name,unit] = variables[key];
        const value = values[key]+unit;
        if (root.style.getPropertyValue(name)!==value) root.style.setProperty(name,value);
      } else if (data[key]!==values[key]) data[key] = values[key];
    }
    for (const key of ['waves','gradient']) root.toggleAttribute('data-override-'+key,overrides.has(key));
  }
  function syncBrowserColor() {
    if (!browserColor) return;
    const color = getComputedStyle(root).getPropertyValue('--page-bg').trim();
    if (!color) return;
    paletteProbe ??= document.createElement('canvas').getContext('2d');
    if (!paletteProbe) return;
    paletteProbe.clearRect(0,0,1,1);
    paletteProbe.fillStyle = color;
    paletteProbe.fillRect(0,0,1,1);
    const rgb = paletteProbe.getImageData(0,0,1,1).data;
    const hex = '#' + Array.from(rgb.subarray(0,3),value=>value.toString(16).padStart(2,'0')).join('');
    if (browserColor.content !== hex) browserColor.content = hex;
  }
  function wallValue(key,useDefault = false) {
    const mobile = {waves:data.mobileWaves,gradient:data.mobileGradient}[key];
    if (!wallDesktop.matches && (useDefault || !overrides.has(key)) && ['on','off'].includes(mobile)) return mobile;
    return (useDefault ? defaults : values)[key];
  }
  function storePreference(key,value) {
    if (!allowed[key]) return;
    try {
      if (value===null) localStorage.removeItem('ff:'+key);
      else localStorage.setItem('ff:'+key,valid(key,value) ? value : defaults[key]);
    } catch {}
  }
  function set(key,value) {
    if (!allowed[key]) return;
    const previous = wallValue(key);
    values[key] = valid(key,value) ? value : defaults[key];
    if (value===null) overrides.delete(key);
    else if (valid(key,value)) overrides.add(key);
    storePreference(key,value);
    paint();
    if (previous!==wallValue(key)) window.dispatchEvent(new CustomEvent('firefly:appearance',{detail:key}));
  }
  for (const key of Object.keys(defaults)) {
    try {
      if (!allowed[key]) localStorage.removeItem('ff:'+key);
      else {
        const saved = localStorage.getItem('ff:'+key);
        if (valid(key,saved)) {
          values[key] = saved;
          overrides.add(key);
        }
      }
    } catch {}
  }
  paint();
  if (browserColor) browserColor.content = `hsl(${values.hue} 12% ${root.classList.contains('dark') ? '10%' : '96%'})`;
  scheme.addEventListener('change',()=>{
    paint();
    syncBrowserColor();
  });
  window.fireflyAppearance = {values,set,storePreference,desktop,wallDesktop,wallValue,syncBrowserColor,defaultValue:key=>wallValue(key,true),
    layoutKey:()=>desktop.matches ? 'layout' : 'mobile'};
})();

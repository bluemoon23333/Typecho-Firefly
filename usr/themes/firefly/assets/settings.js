(()=>{
  const anchor = document.querySelector('#ff-editor-data');
  if (!anchor) return;
  const form = anchor.closest('form');
  const fields = new Map([...form.querySelectorAll('ul.typecho-option > li > :is(input,select,textarea)[name^="ff"]')]
    .filter(el=>/^ff[A-Z]/.test(el.name)).map(el=>[el.name,el]));
  if (!fields.size) return;
  const make = (tag,text='',cls='')=>Object.assign(document.createElement(tag),{textContent:text,className:cls});
  const button = (text,fn)=>{
    const el = make('button',text,'btn');
    el.type='button';
    el.onclick=fn;
    return el;
  };
  const groups = [
    ['站点与外观','Locale Mode Hue PageWidth SiteSubtitle SiteKeywords Favicon FaviconDark CardBorder CardColor SiteStarted StatsTotalWords SiteLicenseName SiteLicenseUrl'],
    ['访客权限','ModeAccess Settings HueAccess LayoutAccess CardBorderAccess CardColorAccess WallpaperAccess FullscreenAccess SakuraAccess WavesAccess GradientAccess BannerTextAccess CarouselAccess WallpaperOpacityAccess WallpaperBlurAccess CardOpacityAccess'],
    ['导航与搜索','NavbarMode NavbarWidth NavbarAlign NavbarTitle NavbarTint NavbarIcon Logo LogoDark BannerNavGlass BannerNavBlur FullscreenNavGlass FullscreenNavBlur NavbarSearch SearchColor SearchDarkColor SearchOpacity NavItems NavSourceLinks'],
    ['页面绑定','PageArchiveCid PageCategoriesCid PageTagsCid PageSeriesCid PageRssCid PageFriendsCid PageGuestbookCid PageSponsorCid PageAboutCid FriendsPage GuestbookPage SponsorPage SponsorCid'],
    ['横幅','BannerText BannerTitle BannerTitleSize BannerSub BannerSubSize BannerSubtitles BannerTypewriter BannerTypeControls BannerTypeSpeed BannerDeleteSpeed BannerTypePause BannerPostInfo BannerLinksEnabled BannerLinks MaskEmail'],
    ['壁纸与特效','Wallpaper BannerImage MobileImage PresetWallpaper BannerPosition FullscreenLayout FullscreenPosts FullscreenPosition FullscreenBlurDesktop FullscreenBlurMobile WallpaperOpacity WallpaperCardOpacity WallpaperBlur WallpaperDim WallpaperCarousel DesktopSlides MobileSlides WallpaperEffect WallpaperSeconds WallpaperVideo WallpaperVideos WallpaperVideoOrder Waves MobileWaves Gradient MobileGradient GradientHeight Sakura SakuraCount SakuraOptions'],
    ['字体','CustomFonts BodyFont NavFont BannerTitleFont BannerSubFont CodeFont'],
    ['侧栏与资料卡','Sidebar TabletSidebar MobileSidebar SidebarOnPost SidebarEmptyWidth SidebarItems CalendarHeatmap Profile ProfilePreset Avatar ProfileBio ProfileLinks NoticeTitle Notice NoticeDismiss NoticeLinkEnabled NoticeLinkLabel NoticeLink NoticeExternal NoticeAbout'],
    ['列表与归档','CategoryBar CategoryArchive CategoryShape TagShape ArchivePageSize FoldArchive ArchiveCompact Layout MobileLayout GridMasonry GridWidth GridCoverFull CoverPosition DescriptionLines TagsPosition TagsStyle TagCount CardPublished CardCategory CardTags CardWords CardMinutes StatsDate StatsWords StatsMinutes StatsIcons'],
    ['封面与图片','CoverInPost CoverWallpaper CoverOverlay PostLeadAlign CoverLoading CoverRandom CoverSeed CoverSources CoverFallback MediaVariants MediaLibrary MediaFormat MediaWidths MediaWebpQuality MediaAvifQuality MediaMasterQuality ImageDomains'],
    ['阅读与评论','Toc Immersive ImmersiveDefault ImmersiveToc FloatingControls FloatingToc FloatingReader LastModified OutdatedDays PostNavigation RelatedPosts RandomPosts ArticleLicense ArticleLicenseName ArticleLicenseUrl ArticleLicenseIcon AjaxComments CommentAvatar CommentRandomAvatar CommentAvatarCount CommentAvatarSize CommentAvatarCooldown CommentReplyMail CommentMailFrom'],
    ['代码与图表','CodeFolding CodeFoldDefault CodeFoldThreshold CodeFoldPreview CodeLanguageBadge CodeLanguageLogo CodeLanguageLogoColor CodeLanguageLogoExclude RepositoryCards Callouts PythonAdmonitions DiagramLight DiagramDark PlantServer PlantScope PlantLight PlantDark'],
    ['音乐与跨页','PageNavigation MusicNavbar MusicSidebar MusicVolume MusicMode MusicLyrics MusicFloating MusicSource PresetTrack MusicPlaylist MetingServer MetingType MetingId MetingApi MetingFallbackApis MetingPublicAuth'],
    ['访客统计','Analytics AnalyticsAsk AnalyticsGa AnalyticsClarity AnalyticsUmami AnalyticsUmamiScript AnalyticsUmamiOutbound AnalyticsUmamiVitals AnalyticsUmamiReplay AnalyticsUmamiRecorder AnalyticsUmamiMask AnalyticsUmamiSample AnalyticsUmamiDuration AnalyticsUmamiBlock AnalyticsLa AnalyticsLaCk AnalyticsLaScript AnalyticsLaEvents AnalyticsLaRecord'],
    ['分享与收录','ShareMetadata ShareDefaultImage OgImages OgCover SharePoster Sitemap Robots Llms'],
    ['页脚','Footer FooterNote FooterMarkup FooterLinks FooterSeparator FooterOwner FooterFeeds'],
    ['其他','']
  ];
  form.classList.add('ff-config');
  const header=make('header','','ff-settings-header');
  const title=make('strong','Typecho-Firefly');
  const guide=make('a','使用说明 ↗');
  guide.href='https://github.com/bluemoon23333/Typecho-Firefly/blob/main/docs/guide.md';
  guide.target='_blank';
  guide.rel='noopener';
  const status=make('p','','ff-message');
  status.setAttribute('role','status');
  const picker=Object.assign(make('input'),{type:'file',accept:'.json,application/json',hidden:true});
  const current=()=>Object.fromEntries([...fields].map(([name,el])=>[name,el.value]));
  const backup=button('导出外观',()=>{
    const data={theme:'Typecho-Firefly',version:1,settings:current()};
    const url=URL.createObjectURL(new Blob([JSON.stringify(data,null,2)],{type:'application/json'}));
    const link=Object.assign(make('a'),{download:'Typecho-Firefly-'+new Date().toISOString().slice(0,10)+'.json',href:url});
    link.click();
    setTimeout(()=>URL.revokeObjectURL(url),1000);
    status.textContent='已导出当前表单。文件包含服务配置，请妥善保管。';
  });
  picker.onchange=async()=>{
    const file=picker.files[0];
    if (!file) return;
    picker.value='';
    try {
      if (file.size>2097152) throw Error('文件超过 2 MB。');
      const data=JSON.parse(await file.text());
      if (data?.theme!=='Typecho-Firefly'||data.version!==1||!data.settings||typeof data.settings!=='object'||Array.isArray(data.settings)) throw Error('文件格式或版本不匹配。');
      const changes=[];
      const skipped=[];
      for (const [key,val] of Object.entries(data.settings)) {
        const el=fields.get(key);
        if (!el) { skipped.push(key); continue; }
        if (typeof val!=='string'||(el.tagName==='SELECT'&&![...el.options].some(o=>o.value===val))) throw Error('请检查选项 '+key+'，页面绑定需要与本站匹配。');
        if (el.value!==val) changes.push([el,val]);
      }
      if (!changes.length) { status.textContent='没有可更新的设置。忽略 '+skipped.length+' 项。'; return; }
      if (!confirm('将替换表单中的 '+changes.length+' 项设置，忽略 '+skipped.length+' 项。仅导入可信文件，尤其请核对统计脚本、导航和页面绑定。保存后生效。')) return;
      for (const [el,value] of changes) el.value=value;
      for (const [el] of changes) el.dispatchEvent(new Event('change',{bubbles:true}));
      status.textContent='已载入 '+changes.length+' 项，检查后点击保存设置。刷新可撤销。';
    } catch(e) { status.textContent='未导入。'+(e instanceof SyntaxError?'文件不是有效的 JSON。':e.message); }
  };
  header.append(title,guide,backup,button('导入外观',()=>picker.click()),picker,status);
  form.prepend(header);
  const submit=form.querySelector('.typecho-option-submit');
  const shell=make('div','','ff-settings-layout');
  const tabs=make('nav','','ff-tabs');
  const search=Object.assign(make('input'),{type:'search',placeholder:'查找设置…'});
  search.setAttribute('aria-label','查找设置');
  search.onkeydown=e=>{ if(e.key==='Enter') e.preventDefault(); };
  const panels=make('div','','ff-panels');
  const empty=make('p','没有匹配的配置项');
  tabs.append(search);
  shell.append(tabs,panels);
  submit.before(shell);
  const pending=new Map(fields);
  const sections=[];
  function show(target,query='') {
    let count=0;
    for (const section of sections) {
      const active=target===section;
      section.tab.setAttribute('aria-pressed',String(active));
      let visible=false;
      for (const [row,keywords] of section.rows) {
        row.hidden=!!query&&!keywords.includes(query);
        if (!row.hidden) visible=true;
      }
      section.panel.hidden=query?!visible:!active;
      if (!section.panel.hidden) count++;
    }
    empty.hidden=!!count;
  }
  function select(section) {
    search.value='';
    show(section);
    if (shell.getBoundingClientRect().top<0) shell.scrollIntoView({block:'start'});
  }
  for (const [label,keys] of groups) {
    const panel=make('section','','ff-section');
    const section={panel,rows:[],tab:button(label,()=>select(section))};
    panel.append(make('h3',label));
    for (const key of keys?keys.split(' ').map(k=>'ff'+k):[...pending.keys()]) {
      const field=pending.get(key);
      if (!field) continue;
      pending.delete(key);
      const row=field.closest('ul');
      section.rows.push([row,(label+' '+key+' '+row.querySelector('label')?.textContent+' '+(row.querySelector('.description')?.textContent||'')).toLowerCase()]);
      panel.append(row);
      if (key==='ffMediaWidths') {
        const tools=make('div','','ff-media-widths');
        const update=()=>{
          tools.replaceChildren();
          const widths=field.value.trim().split(/[\s,，]+/).filter(Boolean);
          const apply=values=>{
            field.value=values.join(', ');
            field.dispatchEvent(new Event('input',{bubbles:true}));
          };
          for (const [index,width] of widths.slice(0,8).entries()) {
            const chip=button(width+' px ×',()=>apply(widths.filter((_,i)=>index!==i)));
            chip.setAttribute('aria-label','移除 '+width+' 像素档位');
            chip.disabled=widths.length===1;
            tools.append(chip);
          }
          const add=button('添加档位',()=>{
            const value=prompt('新档位宽度（64–4096 像素）','');
            if (value===null) return;
            if (!/^[1-9]\d{1,3}$/.test(value)||value<64||value>4096||widths.includes(value)) {
              alert('请填写不重复的 64–4096 像素整数。');
              return;
            }
            apply([...widths,value].sort((a,b)=>a-b));
          });
          add.disabled=widths.length>=8;
          tools.append(add,button('恢复默认',()=>apply([480,828,1280,1600])));
        };
        field.after(tools);
        field.addEventListener('input',update);
        field.addEventListener('change',update);
        update();
      }
      if (/^ffSearch(Dark)?Color$/.test(key)) {
        const swatch=Object.assign(make('input'),{type:'color',value:field.value});
        swatch.setAttribute('aria-label','选择搜索框底色');
        swatch.oninput=()=>field.value=swatch.value;
        field.addEventListener('change',()=>swatch.value=field.value);
        field.after(swatch);
      }
    }
    if (!section.rows.length) continue;
    tabs.append(section.tab);
    panels.append(panel);
    sections.push(section);
  }
  panels.append(empty);
  const sectionOf=el=>sections.find(section=>section.panel.contains(el));
  const firstError=form.querySelector('.ff-section .typecho-option.error,.ff-section .message.error');
  let restored;
  try {
    const key='firefly:settings-tab:'+location.pathname;
    restored=sections.find(s=>s.tab.textContent===sessionStorage.getItem(key));
    sessionStorage.removeItem(key);
    form.addEventListener('submit',()=>{
      const active=sections.find(s=>!s.panel.hidden);
      if (active) sessionStorage.setItem(key,active.tab.textContent);
    });
  } catch { /* Browser storage is optional. */ }
  show(firstError&&sectionOf(firstError)||restored||sections[0]);
  search.oninput=()=>show(sections[0],search.value.trim().toLowerCase());
  let revealing=false;
  form.addEventListener('invalid',event=>{
    const section=sectionOf(event.target);
    if (!section||revealing) return;
    revealing=true;
    select(section);
    setTimeout(()=>revealing=false,0);
  },true);
})();

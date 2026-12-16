function posterLogo(fallback) {
  const brand = document.querySelector('.navbar .brand');
  const icon = brand?.querySelector('svg[data-icon]');
  if (icon) {
    const image = icon.cloneNode(true);
    image.setAttribute('xmlns','http://www.w3.org/2000/svg');
    image.setAttribute('width','44');
    image.setAttribute('height','44');
    image.style.color = '#1f2937';
    const svg = new XMLSerializer().serializeToString(image);
    return 'data:image/svg+xml;charset=utf-8,'+encodeURIComponent(svg);
  }
  const image = brand?.querySelector('.brand-light');
  return image?.currentSrc || image?.src || fallback;
}

export function enhanceShare(article,scope) {
  const data = JSON.parse(article.dataset.shareArticle);
  const open = article.querySelector('[data-share-open]');
  const dialog = article.querySelector('[data-share-dialog]');
  const status = dialog.querySelector('[data-share-status]');
  const progress = dialog.querySelector('[data-share-progress]');
  const preview = dialog.querySelector('[data-share-preview]');
  const download = dialog.querySelector('[data-share-download]');
  const copy = dialog.querySelector('[data-share-copy]');
  const [copyLabel,copiedLabel] = copy.children;
  const link = dialog.querySelector('[data-share-link]');
  let pending, blobUrl, lastColor, copiedTimer;

  function showCopied(copied) {
    clearTimeout(copiedTimer);
    copyLabel.hidden = copied;
    copiedLabel.hidden = !copied;
    status.toggleAttribute('data-copy-success',copied);
    if (copied) {
      status.textContent = copy.dataset.copied;
      copiedTimer = setTimeout(()=>showCopied(false),2000);
    } else if (status.textContent===copy.dataset.copied) status.textContent = '';
  }

  if (!dialog.showModal) return;
  open.hidden = false;
  open.addEventListener('click',()=>{
    if (!dialog.open) dialog.showModal();
    const color = getComputedStyle(download).backgroundColor;
    if ((pending || blobUrl) && color===lastColor) return;
    lastColor = color;
    if (blobUrl) URL.revokeObjectURL(blobUrl);
    blobUrl = undefined;
    preview.hidden = download.disabled = true;
    progress.hidden = false;
    showCopied(false);
    status.textContent = '';
    const cover = data.cover ? article.closest('.entry').querySelector('.entry-cover')?.currentSrc : '';
    const avatar = document.querySelector('.profile .avatar');
    const assets = {...data,logo:posterLogo(data.logo),avatar:avatar?.currentSrc || avatar?.src || data.avatar};
    const generation = import('./share-poster.js').then(({createPoster})=>createPoster(assets,cover,color));
    pending = generation;
    generation.then(blob=>{
      if (scope.signal.aborted || pending!==generation) return;
      blobUrl = URL.createObjectURL(blob);
      preview.src = blobUrl;
      preview.hidden = download.disabled = false;
    }).catch(()=>{
      if (!scope.signal.aborted && pending===generation) {
        showCopied(false);
        status.textContent = status.dataset.error;
      }
    }).finally(()=>{
      if (pending===generation) {
        progress.hidden = true;
        pending = null;
      }
    });
  });
  download.addEventListener('click',()=>{
    if (!blobUrl) return;
    const file = document.createElement('a');
    file.href = blobUrl;
    file.download = `poster-${data.title.trim().replace(/\s+/g,'-')}.png`;
    file.click();
  });
  dialog.addEventListener('close',()=>open.focus({preventScroll:true}));
  dialog.addEventListener('click',event=>{
    if (event.target!==dialog) return;
    const box = dialog.getBoundingClientRect();
    if (event.clientX<box.left || event.clientX>box.right || event.clientY<box.top || event.clientY>box.bottom) dialog.close();
  });
  copy.addEventListener('click',async ()=>{
    const url = new URL(data.url);
    const {searchParams} = new URL(location.href);
    for (const group of article.closest('.entry').querySelectorAll('.ff-code-group[data-persist=url][data-sync]:not([data-sync=""])')) {
      const key = 'rcg-' + group.dataset.sync;
      const value = searchParams.get(key);
      if (value && [...group.querySelectorAll(':scope > .ff-code-panel')].some(panel=>panel.dataset.value===value)) {
        url.searchParams.set(key,value);
      }
    }
    try {
      await navigator.clipboard.writeText(url.href);
      link.hidden = true;
      showCopied(true);
    } catch {
      showCopied(false);
      link.value = url.href;
      link.hidden = false;
      link.focus();
      link.select();
      status.textContent = copy.dataset.manual;
    }
  });
  scope.listen(window,'pagehide',event=>{
    if (!event.persisted && blobUrl) URL.revokeObjectURL(blobUrl);
  });
  scope.dispose(()=>{
    clearTimeout(copiedTimer);
    if (blobUrl) URL.revokeObjectURL(blobUrl);
  });
}

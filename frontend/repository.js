const countFormat = new Intl.NumberFormat('en-US', { notation: 'compact', maximumFractionDigits: 1 });

function watchSnapshotAvatar(card, scope) {
  const picture = card.querySelector('.gc-avatar');
  const image = picture.querySelector('img');
  if (!image) return;
  function failed() {
    if (image.parentElement!==picture) return;
    image.remove();
    picture.setAttribute('data-avatar-error','');
  }
  if (image.complete && !image.naturalWidth) failed();
  else scope.listen(image,'error',failed,{once:true});
}

function updateAvatar(picture, imageUrl, scope) {
  if (!/^https:\/\/avatars\.githubusercontent\.com\/u\/\d+\?s=64$/.test(imageUrl)) {
    picture.replaceChildren();
    picture.removeAttribute('data-avatar-error');
    return;
  }
  if (picture.querySelector('img')?.src===imageUrl) return;
  const avatar = new Image(24, 24);
  avatar.alt = '';
  avatar.referrerPolicy = 'no-referrer';
  scope.listen(avatar,'load',()=>{
    picture.removeAttribute('data-avatar-error');
    picture.replaceChildren(avatar);
  },{once:true});
  scope.listen(avatar,'error',()=>{
    if (!picture.querySelector('img')) picture.setAttribute('data-avatar-error','');
  },{once:true});
  avatar.src = imageUrl;
}

async function populate(card, scope) {
  try {
    if (scope.signal.aborted) return;
    const endpoint = new URL(card.dataset.repositoryUrl, location.href);
    if (endpoint.origin !== location.origin) return;
    const clock = new AbortController();
    const timer = setTimeout(()=>clock.abort(),4500);
    const abort = ()=>clock.abort();
    scope.signal.addEventListener('abort',abort,{once:true});
    let response, data, state;
    try {
      const credentials = endpoint.searchParams.get('access')==='protected' ? 'same-origin' : 'omit';
      response = await fetch(endpoint,{credentials,signal:clock.signal});
      if (!response.ok) return;
      ({state,data} = await response.json());
    } finally {
      clearTimeout(timer);
      scope.signal.removeEventListener('abort',abort);
    }
    if (scope.signal.aborted || (state!=='unavailable' && (!data || !['ready','stale','snapshot'].includes(state)))) return;

    const description = card.querySelector('.gc-description');
    description.textContent = data ? (data.description || description.dataset.empty) : description.dataset.unavailable;
    for (const field of card.querySelectorAll('[data-repo-stat]')) {
      const key = field.dataset.repoStat;
      const value = key==='license' && data ? (data.license || 'no-license') : data?.[key];
      if (value === undefined || value === '') {
        field.textContent = key==='language' ? '' : '—';
        field.removeAttribute('aria-label');
        continue;
      }
      field.textContent = typeof value === 'number' ? countFormat.format(value).replaceAll('\u202f','') : value;
      field.title = field.dataset.label;
      field.setAttribute('aria-label', field.dataset.label + ' ' + value);
    }
    updateAvatar(card.querySelector('.gc-avatar'),data?.avatar,scope);
    card.dataset.repositoryState = state;
  } catch {
    // The server-rendered GitHub link and fallback text remain usable.
  }
}

export function enhanceRepositories(scope) {
  const cards = document.querySelectorAll('[data-repository-url]');
  cards.forEach(card=>watchSnapshotAvatar(card,scope));
  let queue = Promise.resolve();
  const schedule = card => { queue = queue.then(() => populate(card, scope)); };
  if (!('IntersectionObserver' in window)) {
    cards.forEach(schedule);
    return;
  }
  const observer = new IntersectionObserver(entries => {
    for (const entry of entries) {
      if (!entry.isIntersecting) continue;
      observer.unobserve(entry.target);
      schedule(entry.target);
    }
  }, { rootMargin: '200px' });
  scope.dispose(()=>observer.disconnect());
  cards.forEach(card => observer.observe(card));
}

import { imageReferrerPolicy } from './image-referrer.js';

export function enhanceCovers(scope) {
  for (const image of document.querySelectorAll('.ff-cover-frame img[data-cover-sources]')) {
    const container = image.closest('.ff-cover-frame');
    const sources = JSON.parse(image.dataset.coverSources);
    const picture = container.querySelector('.ff-cover-picture');
    const variants = [...(picture?.querySelectorAll('source') ?? [])];
    const message = container.querySelector('.ff-cover-error');
    let next = 1;
    let preview;
    function finish() {
      preview?.disconnect();
      container.removeAttribute('data-cover-pending');
    }
    function loaded() {
      finish();
      container.removeAttribute('data-cover-error');
      container.setAttribute('data-cover-ready','');
      message.hidden = true;
      if (picture?.style.getPropertyValue('--cover-preview')) {
        const fading = image.getAnimations().find(animation=>animation.transitionProperty==='opacity');
        Promise.resolve(fading?.finished).catch(()=>{}).then(()=>{
          if (!scope.signal.aborted) picture.style.removeProperty('--cover-preview');
        });
      }
    }
    function fallback() {
      // An error from the previous source can arrive while the new one is pending.
      if (!image.complete || image.naturalWidth) return;
      container.removeAttribute('data-cover-ready');
      if (variants.length) {
        const failedVariant = image.currentSrc!==image.src;
        const format = image.currentSrc && new URL(image.currentSrc).searchParams.get('format');
        const failed = variants.findIndex(source=>source.type===`image/${format}`);
        // Removing the failed format lets <picture> choose the next supported source.
        for (const source of variants.splice(0,failed<0 ? variants.length : failed+1)) source.remove();
        if (failedVariant) return;
      }
      if (next < sources.length) {
        const source = sources[next++];
        const policy = imageReferrerPolicy(source);
        if (policy!==image.referrerPolicy) {
          // Changing the policy can restart the image request in some browsers.
          image.removeAttribute('src');
          if (policy) image.referrerPolicy = policy;
          else image.removeAttribute('referrerpolicy');
        }
        image.src = source;
        return;
      }
      finish();
      container.setAttribute('data-cover-error','');
      message.hidden = false;
    }
    scope.listen(image,'load',loaded);
    scope.listen(image,'error',fallback);
    if (image.complete && image.naturalWidth) {
      container.setAttribute('data-cover-ready','');
      continue;
    }
    container.setAttribute('data-cover-pending','');
    if (picture?.dataset.coverPreview) {
      preview = new IntersectionObserver(entries=>{
        if (!entries.some(entry=>entry.isIntersecting)) return;
        preview.disconnect();
        const low = new Image();
        scope.listen(low,'load',()=>{
          if (container.hasAttribute('data-cover-pending') || container.hasAttribute('data-cover-error')) {
            picture.style.setProperty('--cover-preview','url('+JSON.stringify(low.src)+')');
          }
        },{once:true});
        low.src = picture.dataset.coverPreview;
      },{rootMargin:'120px'});
      scope.observe(preview,container);
    }
    if (image.complete) fallback();
  }
}

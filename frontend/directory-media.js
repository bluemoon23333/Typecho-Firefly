export function enhanceDirectoryImages(scope) {
  for (const image of document.querySelectorAll('img[data-directory-image]')) {
    const alternative = image.nextElementSibling;
    const qr = image.closest('.support-qr');
    function finishLoading() {
      qr?.removeAttribute('data-qr-loading');
    }
    function showFallback() {
      finishLoading();
      image.hidden = true;
      alternative.hidden = false;
    }
    scope.listen(image,'error',showFallback,{once:true});
    if (image.complete && !image.naturalWidth) showFallback();
    else if (qr && !image.complete) {
      qr.setAttribute('data-qr-loading','');
      scope.listen(image,'load',finishLoading,{once:true});
    }
  }
}

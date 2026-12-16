export function replacePageUrl(url) {
  if (url.href===location.href) return;
  const change = new CustomEvent('firefly:replace-page-url',{cancelable:true,detail:{url}});
  try {
    if (document.dispatchEvent(change)) history.replaceState(history.state,'',url);
  } catch { /* The page remains usable if the browser disallows history writes. */ }
}

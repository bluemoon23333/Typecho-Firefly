const domains = document.querySelector('meta[name="ff-image-referrer-domains"]');
const patterns = domains ? JSON.parse(domains.content).map(pattern=>{
  const escaped = pattern.split('*').map(part=>part.replace(/[.*+?^${}()|[\]\\]/g,'\\$&')).join('.*');
  return new RegExp('^'+escaped+'$','i');
}) : [];

export function imageReferrerPolicy(source) {
  if (!patterns.length || !/^(?:https?:)?\/\//i.test(source)) return '';
  try {
    const {hostname} = new URL(source,document.baseURI);
    return patterns.some(pattern=>pattern.test(hostname)) ? 'no-referrer' : '';
  } catch {
    return '';
  }
}

export function enhanceImageReferrers(scope) {
  if (!patterns.length) return;
  function apply(image) {
    if (image.hasAttribute('referrerpolicy')) return;
    const policy = imageReferrerPolicy(image.getAttribute('src')?.trim() ?? '');
    if (policy) image.referrerPolicy = policy;
  }
  function scan(node) {
    if (node instanceof HTMLImageElement) apply(node);
    node.querySelectorAll?.('img').forEach(apply);
  }
  scan(document.body);
  scope.observe(new MutationObserver(records=>{
    for (const record of records) for (const node of record.addedNodes) scan(node);
  }),document.body,{childList:true,subtree:true});
}

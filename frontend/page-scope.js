export function createPageScope() {
  const controller = new AbortController();
  const { signal } = controller;
  function dispose(callback) {
    signal.addEventListener('abort',callback,{once:true});
  }
  return {
    signal,
    listen(target,event,handler,options = {}) {
      target.addEventListener(event,handler,{...options,signal});
    },
    observe(observer,target,options) {
      observer.observe(target,options);
      dispose(() => observer.disconnect());
    },
    dispose,
    destroy: () => controller.abort(),
  };
}

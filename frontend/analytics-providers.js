function script(url, attributes = {}) {
  return new Promise(resolve => {
    const element = document.createElement('script');
    element.async = true;
    element.referrerPolicy = 'no-referrer';
    element.dataset.ffAnalyticsSdk = '';
    for (const [key,value] of Object.entries(attributes)) element.setAttribute(key,value);
    const timeout = setTimeout(() => finish(false),8000);
    function finish(loaded) {
      clearTimeout(timeout);
      element.onload = element.onerror = null;
      if (!loaded) element.remove();
      resolve(loaded);
    }
    element.onload = () => finish(true);
    element.onerror = () => finish(false);
    element.src = url;
    document.head.append(element);
  });
}

function google({id}) {
  window.dataLayer ??= [];
  function tag() { window.dataLayer.push(arguments); }
  const advertising = {ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied'};
  tag('consent','default',{...advertising,analytics_storage:'granted'});
  tag('js',new Date());
  tag('config',id,{send_page_view:false,allow_google_signals:false,allow_ad_personalization_signals:false});
  return {
    ready:script('https://www.googletagmanager.com/gtag/js?id='+encodeURIComponent(id)),
    view(page) {
      tag('event','page_view',{send_to:id,page_title:page.title,page_location:page.url,page_referrer:page.referrer});
    },
    stop() {
      window['ga-disable-'+id] = true;
      tag('consent','update',{...advertising,analytics_storage:'denied'});
    },
  };
}

function clarity({id}) {
  window.clarity ??= function(){ (window.clarity.q ??= []).push(arguments); };
  window.clarity('consentv2',{ad_Storage:'denied',analytics_Storage:'granted'});
  return {
    ready:script('https://www.clarity.ms/tag/'+encodeURIComponent(id)),
    // The Clarity SDK records history navigation itself.
    stop() { window.clarity('consentv2',{ad_Storage:'denied',analytics_Storage:'denied'}); },
  };
}

function umami(settings, active) {
  const {id,performance,replay} = settings;
  const attributes = {
    'data-website-id':id,'data-exclude-search':'true','data-exclude-hash':'true','data-auto-pageview':'false',
    ...(performance ? {'data-performance':'true'} : {'data-auto-track':'false'}),
  };
  const ready = script(settings.script,attributes).then(loaded => {
    if (loaded && active() && replay?.sample>0) {
      let block = '#comments';
      if (replay.block) {
        try {
          document.querySelector(replay.block);
          block += ','+replay.block;
        } catch { /* Keep the built-in comment mask for an invalid selector. */ }
      }
      void script(replay.script,{'data-website-id':id,'data-sample-rate':replay.sample,
        'data-mask-level':replay.mask,'data-max-duration':replay.duration,'data-block-selector':block});
    }
    return loaded;
  });
  return {
    ready,
    view(page) {
      const {pathname} = new URL(page.url);
      return window.umami?.track?.(props => ({...props,website:id,url:pathname,title:page.title,referrer:page.referrer}));
    },
    outbound(href) {
      return window.umami?.track?.('outbound-link-click',{url:href});
    },
  };
}

function la(settings) {
  let initialized = false;
  return {
    ready:script(settings.script,{id:'LA_COLLECT'}),
    view(page) {
      // LA.init reads location and reports a view. Hash mode also counts anchor changes.
      if (location.origin+location.pathname!==page.url || location.search || !window.LA?.init) return;
      window.LA.init({id:settings.id,ck:settings.ck,hashMode:false,
        prefix:new URL('.',new URL(settings.script,location.href)).href,
        autoTrack:!initialized && settings.events,screenRecord:!initialized && settings.record});
      initialized = true;
    },
  };
}

const adapters = {google,clarity,umami,la};

export function analyticsProviders(config, active) {
  const providers = Object.fromEntries(Object.entries(config).map(([key,settings])=>[key,adapters[key](settings,active)]));
  function whenReady(provider, action, value) {
    void provider.ready.then(loaded=>{
      if (loaded && active()) return provider[action]?.(value);
    }).catch(()=>{ /* A failed provider cannot interrupt the page or the other providers. */ });
  }
  return {
    view(page) {
      for (const provider of Object.values(providers)) whenReady(provider,'view',page);
    },
    outbound(url) {
      if (config.umami?.outbound) whenReady(providers.umami,'outbound',url);
    },
    stop() {
      for (const provider of Object.values(providers)) provider.stop?.();
    },
  };
}

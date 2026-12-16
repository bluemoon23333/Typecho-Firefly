export function enhanceAppearance(appearance,scope) {
  const mode = document.querySelector('.mode-switch');
  const modeChoices = [...(mode?.querySelectorAll('[data-scheme-choice]') || [])];
  const panel = document.querySelector('.appearance');
  const postList = panel && document.querySelector('.posts');
  const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
  const inputs = [...(panel?.querySelectorAll('input[data-pref]') || [])];
  const choices = [...(panel?.querySelectorAll('button[data-pref]') || [])];
  const resets = [...(panel?.querySelectorAll('[data-reset]') || [])];
  const panes = [...(panel?.querySelectorAll('[data-appearance-pane]') || [])];
  const tabs = [...(panel?.querySelectorAll('[data-appearance-tab]') || [])];
  const banner = panel?.querySelector('[data-appearance-section=banner]');
  const overlay = panel?.querySelector('[data-appearance-section=overlay]');
  const fullscreen = panel?.querySelector('[data-appearance-section=fullscreen]');
  const overlayInputs = inputs.filter(input=>input.closest('[data-wall-scope]'));
  const bannerInputs = inputs.filter(input=>banner?.contains(input));
  const hueValue = panel?.querySelector('[data-hue-value]');
  const keyFor = key => key === 'layout' ? appearance.layoutKey() : key;
  let pendingLayout;
  let layoutTimer;
  const selected = key => pendingLayout?.key===key
    ? (pendingLayout.value ?? appearance.defaultValue(key)) : appearance.wallValue(key);
  const resetGroups = {
    cards: ['border','color'].filter(key=>inputs.some(input=>input.dataset.pref===key)),
    banner: bannerInputs.map(input=>input.dataset.pref),
    overlay: overlayInputs.map(input=>input.dataset.pref),
  };
  const resetKeys = reset => (resetGroups[reset.dataset.reset] ?? [reset.dataset.reset]).map(keyFor);

  function sync() {
    const {values} = appearance;
    for (const button of modeChoices) button.setAttribute('aria-pressed',String(values.mode===button.dataset.schemeChoice));
    for (const button of choices) button.setAttribute('aria-pressed',String(selected(keyFor(button.dataset.pref))===button.dataset.value));
    for (const input of inputs) {
      const value = appearance.wallValue(input.dataset.pref);
      if (input.type==='checkbox') input.checked = value==='on';
      else input.value = value;
    }
    if (hueValue) hueValue.value = values.hue;
    const hero = values.wall==='fullscreen' && values.fullscreen==='hero';
    const classic = values.wall==='fullscreen' && values.fullscreen==='classic';
    for (const input of bannerInputs) {
      input.closest('label').hidden = ['waves','gradient'].includes(input.dataset.pref) && !(values.wall==='banner' || classic);
    }
    if (banner) banner.hidden = !['banner','fullscreen'].includes(values.wall) || bannerInputs.every(input=>input.closest('label').hidden);
    if (fullscreen) fullscreen.hidden = values.wall!=='fullscreen';
    for (const input of overlayInputs) {
      const row = input.closest('[data-wall-scope]');
      row.hidden = values.wall!=='overlay' && !(row.dataset.wallScope==='translucent' && hero);
      const output = row.querySelector('output');
      const value = input.dataset.pref === 'wallBlur' ? Number(input.value).toFixed(1) : input.value;
      output.value = value + output.dataset.wallUnit;
      input.style.setProperty('--range-progress',100*(input.value-input.min)/(input.max-input.min)+'%');
    }
    if (overlay) overlay.hidden = overlayInputs.every(input=>input.closest('[data-wall-scope]').hidden);
    for (const reset of resets) {
      reset.disabled = resetKeys(reset).every(key=>selected(key)===appearance.defaultValue(key));
    }
  }

  function showPane(key) {
    for (const pane of panes) pane.hidden = pane.dataset.appearancePane!==key;
    for (const tab of tabs) tab.setAttribute('aria-pressed',String(tab.dataset.appearanceTab===key));
  }

  function finishLayoutChange() {
    if (!pendingLayout) return;
    clearTimeout(layoutTimer);
    layoutTimer = undefined;
    const {key,value} = pendingLayout;
    pendingLayout = undefined;
    appearance.set(key,value);
    postList?.removeAttribute('data-layout-changing');
  }

  function chooseLayout(value) {
    const key = appearance.layoutKey();
    pendingLayout = {key,value};
    if (!postList || reducedMotion.matches || selected(key)===appearance.values[key]) {
      finishLayoutChange();
      sync();
      return;
    }
    // Pages opened during the fade should read the visitor's new preference.
    appearance.storePreference(key,value);
    if (!layoutTimer) {
      postList.setAttribute('data-layout-changing','');
      layoutTimer = setTimeout(finishLayoutChange,200);
    }
    sync();
  }

  for (const button of modeChoices) button.addEventListener('click',() => {
    appearance.set('mode',button.dataset.schemeChoice);
  });
  for (const input of inputs) input.addEventListener(input.type==='checkbox' ? 'change' : 'input',() => {
    appearance.set(input.dataset.pref,input.type==='checkbox' ? (input.checked ? 'on' : 'off') : input.value);
    sync();
  });
  for (const button of choices) button.addEventListener('click',() => {
    if (button.dataset.pref==='layout') chooseLayout(button.dataset.value);
    else appearance.set(button.dataset.pref,button.dataset.value);
  });
  for (const reset of resets) reset.addEventListener('click',() => {
    const section = reset.closest('section');
    if (reset.dataset.reset==='layout') chooseLayout(null);
    else for (const key of resetKeys(reset)) appearance.set(key,null);
    sync();
    (section.querySelector('[data-pref][aria-pressed=true],input[data-pref]') || panel.querySelector('summary')).focus({preventScroll:true});
  });
  for (const tab of tabs) tab.addEventListener('click',()=>showPane(tab.dataset.appearanceTab));

  scope.listen(window,'firefly:appearance',sync);
  scope.listen(appearance.desktop,'change',finishLayoutChange);
  scope.listen(reducedMotion,'change',finishLayoutChange);
  scope.listen(window,'pagehide',finishLayoutChange);
  scope.listen(appearance.desktop,'change',sync);
  scope.listen(appearance.wallDesktop,'change',sync);
  scope.dispose(finishLayoutChange);
  showPane(panes[0]?.dataset.appearancePane);
  sync();
  if (mode) mode.hidden = false;
  if (panel) panel.hidden = false;
}

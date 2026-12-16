import { drawPetals } from './sakura-draw.js';

let renderer;
let options;
let paused = false;
self.addEventListener('message',async ({data})=>{
  if (typeof data.paused==='boolean') {
    paused = data.paused;
    renderer?.setPaused(paused);
    return;
  }
  options = data.options;
  if (!data.canvas) {
    renderer?.resize(options);
    return;
  }
  try {
    const response = await fetch(data.src);
    if (!response.ok) throw new Error('Petal image unavailable');
    const image = await createImageBitmap(await response.blob());
    renderer = drawPetals(data.canvas,image);
    renderer.setPaused(paused);
    renderer.resize(options);
    self.postMessage('ready');
  } catch {
    self.postMessage('error');
  }
});

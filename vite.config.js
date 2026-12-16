import { gzipSync } from 'node:zlib';
import { defineConfig } from 'vite';
import tailwindcss from '@tailwindcss/vite';

function compressedMermaidWasm() {
  return {
    name: 'compressed-mermaid-wasm',
    apply: 'build',
    enforce: 'post',
    generateBundle(_options,bundle) {
      const wasm = Object.values(bundle).find(asset=>
        asset.type==='asset' && /(?:^|\/)merman_wasm_bg-[^/]+\.wasm$/.test(asset.fileName));
      if (!wasm) this.error('Missing the bundled Mermaid WebAssembly renderer');
      this.emitFile({type:'asset',fileName:wasm.fileName+'.gz',source:gzipSync(wasm.source,{level:9})});
    },
  };
}

export default defineConfig({
  base: './',
  publicDir: false,
  plugins: [tailwindcss(),compressedMermaidWasm()],
  build: {
    outDir: 'usr/themes/firefly/assets/build',
    emptyOutDir: true,
    manifest: 'manifest.json',
    rollupOptions: { input: 'frontend/main.js' },
  },
});

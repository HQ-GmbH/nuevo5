// SPDX-License-Identifier: MIT-0
// Builds storefront-src/ to one file with its own copy of Vue. The theme compiler adds it to the script of the shop.
import vue from '@vitejs/plugin-vue';
import { defineConfig } from 'vite';

export default defineConfig({
  plugins: [vue()],
  publicDir: false,
  define: { 'process.env.NODE_ENV': '"production"' },
  build: {
    outDir: 'Resources/frontend',
    // The directory also has other files of the plugin
    emptyOutDir: false,
    sourcemap: false,
    lib: {
      entry: 'storefront-src/main.js',
      formats: ['iife'],
      name: 'acme_example_box',
      fileName: () => 'js/acme-example-box.js',
      cssFileName: 'css/acme-example-box',
    },
  },
});

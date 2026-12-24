// SPDX-License-Identifier: MIT-0
// Builds admin-src/ to Resources/admin/. Nothing here needs a change for another plugin.
import { writeFileSync } from 'node:fs';
import { join } from 'node:path';
import vue from '@vitejs/plugin-vue';
import { defineConfig, type Plugin } from 'vite';

/**
 * Browsers keep files without a hash in the name for weeks. Therefore index.js, the entry named in extension.json, only
 * points to the real one; no other file may import index.js, it would run a second time.
 */
const pointer: Plugin = {
  name: 'acme-entry',
  writeBundle({ dir }, bundle) {
    const main = Object.values(bundle).find((file) => file.type === 'chunk' && file.isEntry);
    if (dir !== undefined && main !== undefined) {
      writeFileSync(join(dir, 'index.js'), `export { default } from './${main.fileName}';\n`);
    }
  },
};

export default defineConfig({
  root: 'admin-src',
  base: './',
  plugins: [vue(), pointer],
  resolve: {
    // The backend shares its own Vue; a second copy would not work together with it
    alias: [{ find: /^(vue|vue-router|vue-i18n)$/, replacement: '@nuevo5/admin-sdk/shims/$1.js' }],
  },
  build: {
    outDir: '../Resources/admin',
    emptyOutDir: true,
    sourcemap: false,
    assetsInlineLimit: 0,
    modulePreload: false,
    // One file, named in extension.json: the Content-Security-Policy blocks styles a script adds
    cssCodeSplit: false,
    rollupOptions: {
      input: 'admin-src/main.ts',
      preserveEntrySignatures: 'strict',
      output: {
        // Only small letters, the backend refuses other names
        hashCharacters: 'base36',
        entryFileNames: 'main-[hash].js',
        chunkFileNames: 'part-[hash].js',
        assetFileNames: ({ names }) => (names.some((name) => name.endsWith('.css')) ? 'style.css' : 'asset-[hash][extname]'),
      },
    },
  },
});

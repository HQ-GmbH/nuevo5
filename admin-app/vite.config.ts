// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { fileURLToPath } from 'node:url';
import vue from '@vitejs/plugin-vue';
import { defineConfig } from 'vitest/config';
import { thirdPartyLicenses } from './build/third-party-licenses.ts';

// Relative base: the server rewrites the asset paths in index.html to "<base URL>/web/admin/assets/"
// (Nuevo5\AdminApi\Http\AdminPageHandler). Chunks load each other relative to their own URL.
export default defineConfig({
  base: './',
  plugins: [
    vue(),
    thirdPartyLicenses(
      fileURLToPath(new URL('../.github/license-policy.json', import.meta.url)),
      fileURLToPath(new URL('./node_modules', import.meta.url)),
    ),
  ],
  build: {
    outDir: fileURLToPath(new URL('../web/admin', import.meta.url)),
    emptyOutDir: true,
    assetsDir: 'assets',
    sourcemap: false,
    // No inline data URLs, so the Content-Security-Policy can stay without "data:" for scripts.
    assetsInlineLimit: 0,
  },
  test: {
    environment: 'node',
    // for tests that draw components: "@vitest-environment client-templates" at the top of the file
    alias: { 'vitest-environment-client-templates': fileURLToPath(new URL('./tests/support/clientTemplates.ts', import.meta.url)) },
    include: ['tests/**/*.test.ts'],
  },
});

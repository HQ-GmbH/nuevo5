// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import { allowedLicense, packageDirectory } from '../build/third-party-licenses.ts';

describe('packageDirectory', () => {
  it('finds plain and scoped packages, also nested ones', () => {
    expect(packageDirectory('/a/node_modules/vue/dist/vue.mjs', '/a/node_modules')).toBe('/a/node_modules/vue');
    expect(packageDirectory('/a/node_modules/@vue/shared/dist/x.js?v=1', '/a/node_modules')).toBe('/a/node_modules/@vue/shared');
    expect(packageDirectory('/a/node_modules/x/node_modules/y/i.js', '/a/node_modules')).toBe('/a/node_modules/x/node_modules/y');
  });

  it('ignores own sources and maps helpers of the Vue plugin', () => {
    expect(packageDirectory('/a/src/main.ts', '/a/node_modules')).toBeNull();
    expect(packageDirectory('\0plugin-vue:export-helper', '/a/node_modules')).toBe('/a/node_modules/@vitejs/plugin-vue');
  });
});

describe('allowedLicense', () => {
  const allowed = new Set(['MIT', 'Apache-2.0']);

  it('accepts allowed identifiers and alternatives', () => {
    expect(allowedLicense('MIT', allowed)).toBe(true);
    expect(allowedLicense('(GPL-2.0-only OR MIT)', allowed)).toBe(true);
  });

  it('rejects other and missing licences', () => {
    expect(allowedLicense('SSPL-1.0', allowed)).toBe(false);
    expect(allowedLicense('', allowed)).toBe(false);
    expect(allowedLicense('MIT AND SSPL-1.0', allowed)).toBe(false);
  });
});

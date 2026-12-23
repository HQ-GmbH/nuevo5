// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Writes the replacement modules plugin-sdk/admin/shims/ from the lists of shared names in plugin-sdk/admin/index.d.ts:
// "npm run sdk-shims" after a change of the lists. tests/extension-contract.test.ts fails while they differ.
import { readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const FOLDER = new URL('../../plugin-sdk/admin/', import.meta.url);

/** File name, name in the shared object, lists of index.d.ts */
const MODULES = [
  ['vue.js', 'vue', ['SharedVue', 'SharedVueHelper']],
  ['vue-router.js', 'vueRouter', ['SharedVueRouter']],
  ['vue-i18n.js', 'vueI18n', ['SharedVueI18n']],
] as const;

/** Names of a list, a type of string literals. */
export function sharedNames(list: string, types = readFileSync(new URL('index.d.ts', FOLDER), 'utf8')): string[] {
  return [...(new RegExp(`type ${list} =([^;]*);`).exec(types)?.[1] ?? '').matchAll(/'(\w+)'/g)].map(([, name]) => name ?? '');
}

export function sdkShims(): Map<string, string> {
  return new Map(MODULES.map(([file, key, lists]) => [file, `// SPDX-License-Identifier: MIT
// Copyright (c) 2026 HQ GmbH and contributors
// Made by admin-app/build/sdk-shims.ts from the lists in index.d.ts, do not edit.
const shared = globalThis[Symbol.for('nuevo5.admin-sdk.1')];
if (!shared) throw new Error('This module only runs inside the nuevo5 backend.');
const { ${key} } = shared;
${lists.flatMap((list) => sharedNames(list)).map((name) => `export const ${name} = ${key}.${name};\n`).join('')}`]));
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
  for (const [file, content] of sdkShims()) {
    writeFileSync(new URL(`shims/${file}`, FOLDER), content);
  }
}

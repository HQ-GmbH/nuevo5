// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Snapshot of the interface for plugins (build/plugin-api.ts, plugin-sdk/api/README.md)
import { describe, expect, it } from 'vitest';
import { describeTypes, differences, keysOf, problem, snapshot } from '../build/plugin-api';

describe('snapshot of the interface for plugins', () => {
  it('fits the code', () => {
    expect(problem()).toBeNull();
  });

  it('has the components, colours and versions plugins may use', () => {
    const { components, colors, libraries } = snapshot();
    expect(components).toContain('VTextField');
    expect(colors).toEqual(expect.arrayContaining(['primary', 'on-primary', 'on-selection']));
    expect(colors).not.toContain('bar');
    expect(Object.keys(libraries ?? {})).toEqual(['vue', 'vue-router', 'vue-i18n', 'vuetify']);
    expect(Object.values(libraries ?? {}).every((major) => /^\d+$/.test(String(major)))).toBe(true);
  });

  it('describes types member by member, without comments and in a fixed order', () => {
    const types = describeTypes(`
      import type { Ref } from 'vue';
      type Kind = 'b' | 'a';
      /** comment */
      export interface Page extends Base { title: string; /** why */ icon?: string; 'on:x'?: () => void; menu: { b: Ref<Kind>; a?: 1 }; get<T>(path: string): T }
      export interface Parts { readonly Field: SdkComponent<Props<string> & { max?: number }, { bulk?: Slot }> }`);
    expect(types).toEqual({
      Kind: ["'a'", "'b'"],
      Page: { extends: ['Base'], get: '<T>(path: string): T', 'icon?': 'string', menu: { 'a?': '1', b: 'Ref<Kind>' }, 'on:x?': '() => void', title: 'string' },
      Parts: { Field: { props: { '&': ['Props<string>'], 'max?': 'number' }, slots: { 'bulk?': 'Slot' } } },
    });
    expect(describeTypes('export interface A { b: 1; a: 2 }')).toEqual(describeTypes('// other\nexport interface A {\n  a: 2;\n  b: 1;\n}'));
  });

  it('keeps every signature of a method and refuses a type in two parts', () => {
    expect(describeTypes('interface A { get(b: 2): 2; get(a: 1): 1 }')).toEqual({ A: { get: ['(a: 1): 1', '(b: 2): 2'] } });
    expect(() => describeTypes('interface A { a: 1 } interface A { b: 1 }')).toThrow('"A" stands twice');
  });

  it('refuses types plugins do not get', () => {
    expect(() => describeTypes("import type { Store } from 'pinia';")).toThrow('pinia');
  });

  it('finds the names of object literals', () => {
    expect(keysOf('colors', "const a = { light: { colors: { x: '1', 'on-x': '2' } }, dark: { colors: { x: '3' } } };")).toEqual([['x', 'on-x'], ['x']]);
  });

  it('names every difference', () => {
    expect(differences({ A: { x: 'string', y: '1' }, B: ["'a'"] }, { A: { x: 'number', 'z?': '2' }, B: ["'a'", "'b'"] })).toEqual([
      '  changed  A.x\n             from: string\n             to:   number', '  removed  A.y   (was: 1)', '  added    A.z?   (2)', "  added    B.'b'",
    ]);
    expect(differences({ A: 'x' }, { A: 'x' })).toEqual([]);
    expect(differences({ A: 'x' }, { A: 'x', B: {} })).toEqual(['  added    B   ({})']);
  });
});

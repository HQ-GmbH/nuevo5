// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// The contract with the plugins (plugin-sdk/admin/index.d.ts): shared names, replacement modules and types.
import { readdirSync, readFileSync } from 'node:fs';
import { describe, expect, it, vi } from 'vitest';
import type { AdminSdk, EmotionElement, EmotionFormProps as SharedFormProps, SdkComponents } from '../../plugin-sdk/admin/index';
import { sdkShims, sharedNames } from '../build/sdk-shims';
import type CodeField from '../src/components/CodeField.vue';
import type ConfigForm from '../src/components/ConfigForm.vue';
import type DataChart from '../src/components/DataChart.vue';
import type DateRange from '../src/components/DateRange.vue';
import type EntityField from '../src/components/EntityField.vue';
import type HtmlEditor from '../src/components/HtmlEditor.vue';
import type InfoHint from '../src/components/InfoHint.vue';
import type MediaField from '../src/components/MediaField.vue';
import type PageHeader from '../src/components/PageHeader.vue';
import type ShopSelect from '../src/components/ShopSelect.vue';
import type TranslationButton from '../src/components/TranslationButton.vue';
import type { EmotionElementType, EmotionFormProps } from '../src/features/emotion-designer/registry';

type IsAny<T> = 0 extends 1 & T ? true : false;
type Fits<TShared, TOwn> = TShared extends TOwn ? true : false;
type Shared<K extends keyof SdkComponents> = InstanceType<SdkComponents[K]>['$props'];
/** What a plugin passes must fit the component; listeners and fields the wrapper completes are left out */
type Accepts<K extends keyof SdkComponents, T extends abstract new (...args: never) => { $props: object }, Completed extends string = never> =
  Fits<Omit<Shared<K>, `on${string}` | Completed>, Partial<InstanceType<T>['$props']>>;

// Checked by the type check, not when the tests run. Without the paths in tsconfig.json these types would be any.
export const types: [IsAny<AdminSdk['vue']['ref']>, IsAny<AdminSdk['vueRouter']['useRoute']>, IsAny<AdminSdk['vueI18n']['useI18n']>, IsAny<ReturnType<AdminSdk['pageLink']>>] = [false, false, false, false];
export const properties: [
  Accepts<'PageHeader', typeof PageHeader>, Accepts<'ConfigForm', typeof ConfigForm, 'fields' | 'groups'>, Accepts<'EntityField', typeof EntityField>, Accepts<'MediaField', typeof MediaField>,
  Accepts<'HtmlEditor', typeof HtmlEditor>, Accepts<'CodeField', typeof CodeField>, Accepts<'DateRange', typeof DateRange>, Accepts<'ShopSelect', typeof ShopSelect>,
  Accepts<'DataChart', typeof DataChart>, Accepts<'TranslationButton', typeof TranslationButton>, Accepts<'InfoHint', typeof InfoHint>,
] = [true, true, true, true, true, true, true, true, true, true, true];
/** The designer gives the forms of plugins what the contract promises */
export const designer: [Fits<EmotionFormProps, SharedFormProps>, Fits<Omit<EmotionElement, 'form'>, Omit<EmotionElementType, 'form'>>] = [true, true];

describe('contract with the plugins', () => {
  it('has the replacement modules that belong to the lists of shared names (npm run sdk-shims)', () => {
    const folder = new URL('../../plugin-sdk/admin/shims/', import.meta.url);
    const files = sdkShims();
    expect(readdirSync(folder).sort()).toEqual([...files.keys()].sort());
    for (const [file, content] of files) {
      expect(readFileSync(new URL(file, folder), 'utf8'), file).toBe(content);
    }
  });

  it('shares exactly the names of the lists, before the first plugin is loaded', async () => {
    vi.stubGlobal('document', { createElement: () => ({}), querySelector: () => null });
    await import('../src/extensions/facade');
    vi.unstubAllGlobals();
    const shared = (globalThis as Record<symbol, unknown>)[Symbol.for('nuevo5.admin-sdk.1')] as Record<string, Record<string, unknown>>;
    expect(Object.keys(shared)).toEqual(['vue', 'vueRouter', 'vueI18n']);
    expect(Object.keys(shared.vue ?? {}).sort()).toEqual([...sharedNames('SharedVue'), ...sharedNames('SharedVueHelper')].sort());
    expect(Object.keys(shared.vueRouter ?? {}).sort()).toEqual(sharedNames('SharedVueRouter').sort());
    expect(Object.keys(shared.vueI18n ?? {}).sort()).toEqual(sharedNames('SharedVueI18n').sort());
    // a name that a new version of the library no longer has
    expect(Object.values(shared).flatMap((names) => Object.entries(names).filter(([, value]) => value === undefined))).toEqual([]);
  });
});

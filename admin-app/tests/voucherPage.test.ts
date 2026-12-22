// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Page of a voucher: defaults of the free text fields are no input of the user. No browser and no template, see
// taxesCustomerGroupsPages.test.ts; the test uses the state of setup().
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createRenderer, h, ssrContextKey } from 'vue';
import { createMemoryHistory, createRouter, RouterView } from 'vue-router';
import type { AdminApiClient } from '../src/api/client';
import type { AttributeField } from '../src/api/types/common';
import module from '../src/features/vouchers/module';
import type { VoucherEdit } from '../src/features/vouchers/vouchers';
import { i18n, loadModuleMessages } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';

const element = (): object => ({ getRootNode: () => null });
const { createApp } = createRenderer<object, object>({
  createElement: element,
  createText: element,
  createComment: element,
  setText: () => undefined,
  setElementText: () => undefined,
  insert: () => undefined,
  remove: () => undefined,
  parentNode: element,
  nextSibling: () => null,
  patchProp: () => undefined,
});

interface PageState {
  edit: VoucherEdit;
  dirty: boolean;
  body: Record<string, unknown>;
  fieldsLoaded: (fields: AttributeField[]) => void;
}

const FIELD = { name: 'attr1', label: 'Feld', type: 'boolean' } as unknown as AttributeField;

beforeEach(async () => {
  setActivePinia(createPinia());
  i18n.global.locale.value = 'de';
  await loadModuleMessages('vouchers');
  vi.stubGlobal('window', { addEventListener: vi.fn(), removeEventListener: vi.fn() });
});
afterEach(() => vi.unstubAllGlobals());

describe('a new voucher', () => {
  it('has nothing to save until the user enters something, and sends the defaults then', async () => {
    const get = vi.fn().mockResolvedValue({ currency: 'EUR', defaultTaxRate: 19, taxes: [] });
    useSessionStore().use({ get } as unknown as AdminApiClient);
    const router = createRouter({ history: createMemoryHistory(), routes: module.routes });
    await router.push('/vouchers/new');
    const app = createApp({ render: () => h(RouterView) });
    app.config.warnHandler = () => undefined;
    app.provide(ssrContextKey, {});
    app.use(router).use(i18n).mount(element());
    const state = (): PageState => (router.currentRoute.value.matched[0]?.instances.default?.$ as unknown as { setupState: PageState }).setupState;

    await vi.waitFor(() => expect(state().edit.description).toBe(''));
    state().fieldsLoaded([FIELD]);
    expect(state().edit.attributes).toEqual({ attr1: false });
    expect(state().dirty).toBe(false);

    state().edit.description = 'Sommer';
    expect(state().dirty).toBe(true);
    expect(state().body).toMatchObject({ description: 'Sommer', attributes: { attr1: false } });
    app.unmount();
  });
});

// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Creating a record and going on with it: the router keeps the component when "new" becomes the page of the record, so
// the next saving must change the record and not create another one. The tests have no browser and compile templates for
// the server only, so the pages run without their template and the tests use the state of setup().
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { type ComponentInternalInstance, createRenderer, h, ssrContextKey } from 'vue';
import { createMemoryHistory, createRouter, RouterView } from 'vue-router';
import type { AdminApiClient } from '../src/api/client';
import module from '../src/features/taxes-customer-groups/module';
import { i18n, loadModuleMessages, loadSharedMessages } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';

/** Shows nothing; the router asks for the root of an element */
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

/** What the pages offer to their templates, as far as it is used here */
interface PageState {
  name: string;
  edit: { name: string };
  body: object;
  save: () => Promise<void>;
  saver: { save: (body: object) => Promise<boolean> };
}

const RECORDS = {
  taxes: { id: 5, name: 'Test', rate: 7, changed: 'h:1', articleCount: 0, sameRate: [], rules: [] },
  'customer-groups': {
    id: 5, key: 'T', name: 'Test', showGross: true, enterGross: true, discountActive: false, discount: 0, minimumOrder: 0, minimumOrderSurcharge: 0, basketDiscounts: [],
    attributes: {}, changed: 'h:1', default: false, keyLocked: false, keyUsages: [], customerCount: 0, pendingCustomerCount: 0, taxRules: { active: 0, activeOfOthers: 0 },
  },
  'price-groups': { id: 5, name: 'Test', discounts: [], changed: 'h:1', articleCount: 0 },
};
const GROUPS = [{ id: 1, key: 'EK', name: 'Shopkunden', showGross: true, discount: 0, minimumOrder: 0, customerCount: 1 }];

const addEventListener = vi.fn<(type: string, listener: (event: object) => void) => void>();

beforeEach(async () => {
  setActivePinia(createPinia());
  i18n.global.locale.value = 'de';
  await loadSharedMessages();
  await loadModuleMessages('taxes-customer-groups');
  addEventListener.mockClear();
  vi.stubGlobal('window', { addEventListener, removeEventListener: vi.fn() });
});
afterEach(() => vi.unstubAllGlobals());

describe('a new record', () => {
  it.each(Object.entries(RECORDS))('is changed, not created again, by the second saving (%s)', async (path, record) => {
    const get = vi.fn((url: string): Promise<unknown> => Promise.resolve(
      url === `/${path}/5` ? record
        : url.startsWith('/customer-groups?') ? { data: GROUPS, meta: { total: 1, page: 1, limit: 500, next: null } }
          : url.startsWith('/attributes/') ? { table: 'x', fields: [], unsupported: [] }
            : { data: [] },
    ));
    const post = vi.fn().mockResolvedValue(record);
    const put = vi.fn().mockResolvedValue({ ...record, name: 'Neu', changed: 'h:2' });
    useSessionStore().use({ get, post, put } as unknown as AdminApiClient);

    const router = createRouter({ history: createMemoryHistory(), routes: module.routes });
    await router.push(`/${path}/new`);
    const app = createApp({ render: () => h(RouterView) });
    app.config.warnHandler = () => undefined;
    app.provide(ssrContextKey, {});
    app.use(router).use(i18n).mount(element());

    const instance = (): ComponentInternalInstance | undefined => router.currentRoute.value.matched[0]?.instances.default?.$;
    const state = (): PageState => (instance() as unknown as { setupState: PageState }).setupState;
    const fields = (): { name: string } => (path === 'customer-groups' ? state().edit : state());
    const save = (): Promise<unknown> => (path === 'taxes' ? state().save() : state().saver.save(state().body));

    await vi.waitFor(() => expect(fields().name).toBe(''));
    const first = instance();
    fields().name = 'Test';
    await save();
    await vi.waitFor(() => expect(get).toHaveBeenCalledWith(`/${path}/5`));
    await vi.waitFor(() => expect(fields().name).toBe('Test'));
    expect(router.currentRoute.value.path).toBe(`/${path}/5`);
    expect(post).toHaveBeenCalledWith(`/${path}`, expect.objectContaining({ name: 'Test' }));
    expect(instance(), 'the reason for this test').toBe(first);

    fields().name = 'Neu';
    // unsaved input of the new record is protected again
    const event = { preventDefault: vi.fn() };
    addEventListener.mock.calls.forEach(([, listener]) => listener(event));
    expect(event.preventDefault).toHaveBeenCalled();
    await save();
    expect(put).toHaveBeenCalledWith(`/${path}/5`, expect.objectContaining({ name: 'Neu', changed: 'h:1' }));
    expect(post).toHaveBeenCalledTimes(1);
    app.unmount();
  });
});

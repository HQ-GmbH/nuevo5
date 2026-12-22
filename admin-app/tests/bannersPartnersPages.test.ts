// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Pages of banners and partners: what was deleted before an error, and the tab with the wrong field. No browser and no
// template, see shippingMethodPage.test.ts; the tests use the state of setup().
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { createRenderer, h, ssrContextKey } from 'vue';
import { createMemoryHistory, createRouter, RouterView } from 'vue-router';
import { type AdminApiClient, ApiError } from '../src/api/client';
import module from '../src/features/banners-partners/module';
import { i18n, loadModuleMessages } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';

const ask = vi.hoisted(() => vi.fn());
// Vuetify loads style sheets, which Node cannot read
vi.mock('vuetify/components', () => ({ VExpansionPanel: {}, VExpansionPanels: {}, VExpansionPanelText: {}, VExpansionPanelTitle: {} }));
vi.mock('../src/composables/confirm', async (original) => ({ ...await original<object>(), useConfirm: () => ask }));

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

async function open<T>(path: string, client: Record<string, unknown>): Promise<() => T> {
  useSessionStore().use(client as unknown as AdminApiClient);
  const router = createRouter({ history: createMemoryHistory(), routes: module.routes });
  await router.push(path);
  const app = createApp({ render: () => h(RouterView) });
  app.config.warnHandler = () => undefined;
  app.provide(ssrContextKey, {});
  app.use(router).use(i18n).mount(element());
  const instance = router.currentRoute.value.matched[0]?.instances.default?.$ as unknown as { setupState: T };

  return () => instance.setupState;
}

beforeEach(async () => {
  setActivePinia(createPinia());
  i18n.global.locale.value = 'de';
  await loadModuleMessages('banners-partners');
  ask.mockReset();
  vi.stubGlobal('window', { addEventListener: vi.fn(), removeEventListener: vi.fn() });
});
afterEach(() => vi.unstubAllGlobals());

it('says how many banners were deleted before an error', async () => {
  const post = vi.fn(async (_path: string, body: { ids: number[] }) => {
    if (body.ids.includes(101)) {
      throw new ApiError({ status: 500 } as never);
    }

    return { deleted: body.ids, notFound: [] };
  });
  const state = await open<{ selected: unknown[]; messages: Array<{ type: string; text: string }>; deleteSelected: () => Promise<void> }>('/banners', { get: vi.fn(async () => ({ data: [], meta: { total: 0, page: 1, limit: 25, next: null } })), post });
  state().selected = Array.from({ length: 101 }, (_, index) => index + 1);
  ask.mockResolvedValueOnce(true);
  await state().deleteSelected();
  expect(state().messages.map(({ type }) => type)).toEqual(['success', 'error']);
  expect(state().messages[0]?.text).toContain('100');
  expect(state().selected).toEqual([]);
});

it('shows the tab with the wrong field of a partner', async () => {
  const partner = {
    id: 7, company: 'Blog', trackingCode: 'BLOG', active: true, percent: 5, cookieLifeTime: 0, customerId: null, contact: null, street: null, zipCode: null, city: null, country: null,
    phone: null, fax: null, email: null, web: null, profile: null, date: null, orderCount: 0, links: [], attributes: {}, changed: 'v1',
  };
  const put = vi.fn(async () => {
    throw new ApiError({ status: 422, errors: [{ field: 'percent', code: 'max' }] } as never);
  });
  const state = await open<{ data: object | null; tab: string; edit: { percent: string }; submit: () => Promise<void> }>('/partners/7', { get: vi.fn(async () => partner), put });
  await vi.waitFor(() => expect(state().data).not.toBeNull());
  state().edit.percent = '101';
  state().tab = 'statistic';
  await state().submit();
  await vi.waitFor(() => expect(state().tab).toBe('partner'));
});

// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Page of a customer stream that cannot be loaded. No browser and no template, see taxesCustomerGroupsPages.test.ts; the
// test uses the state of setup().
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createRenderer, h, ssrContextKey } from 'vue';
import { createMemoryHistory, createRouter, RouterView } from 'vue-router';
import { type AdminApiClient, ApiError } from '../src/api/client';
import module from '../src/features/customer-streams/module';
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
  dirty: boolean;
  heading: string;
  message: { type: string; text: string } | null;
}

beforeEach(async () => {
  setActivePinia(createPinia());
  i18n.global.locale.value = 'de';
  await loadModuleMessages('customer-streams');
  vi.stubGlobal('window', { addEventListener: vi.fn(), removeEventListener: vi.fn() });
  vi.stubGlobal('document', { addEventListener: vi.fn(), removeEventListener: vi.fn() });
});
afterEach(() => vi.unstubAllGlobals());

describe('a customer stream that does not exist', () => {
  it('has no unsaved changes', async () => {
    const get = vi.fn((path: string) => (path.endsWith('/form-options')
      ? Promise.resolve({ attributes: { fields: [] }, conditions: [] })
      : Promise.reject(new ApiError({ type: 'about:blank', title: 'Not Found', status: 404 }))));
    useSessionStore().use({ get } as unknown as AdminApiClient);
    const router = createRouter({ history: createMemoryHistory(), routes: module.routes });
    await router.push('/customer-streams/99999');
    const app = createApp({ render: () => h(RouterView) });
    app.config.warnHandler = () => undefined;
    app.provide(ssrContextKey, {});
    app.use(router).use(i18n).mount(element());
    const state = (): PageState => (router.currentRoute.value.matched[0]?.instances.default?.$ as unknown as { setupState: PageState }).setupState;

    await vi.waitFor(() => expect(state().message?.text).toBe('Der Stream wurde nicht gefunden.'));
    expect(state().dirty).toBe(false);
    expect(state().heading).toBe('Customer Streams');
    app.unmount();
  });
});

// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Text for the logo of the documents: per shop, with the state of the last read. The component runs without its template,
// as in document-settings-page.test.ts.
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { createRenderer, ssrContextKey } from 'vue';
import type { AdminApiClient } from '../src/api/client';
import LogoTextSettings from '../src/features/document-settings/LogoTextSettings.vue';
import { i18n, loadModuleMessages, loadSharedMessages } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';

vi.mock('../src/composables/confirm', () => ({ useConfirm: () => vi.fn() }));
vi.mock('../src/composables/useUnsavedChanges', () => ({ useUnsavedChanges: () => ({ confirmLeave: () => Promise.resolve(true) }) }));

const element = (): object => ({ getRootNode: () => null });
const { createApp } = createRenderer<object, object>({
  createElement: element, createText: element, createComment: element, setText: () => undefined, setElementText: () => undefined,
  insert: () => undefined, remove: () => undefined, parentNode: element, nextSibling: () => null, patchProp: () => undefined,
});

interface State {
  shopId: number | null;
  data: { text: string; shopName: string } | null;
  text: string;
  dirty: boolean;
  save: (body: { text: string }) => Promise<boolean>;
}

let unmount = (): void => undefined;
beforeEach(async () => {
  setActivePinia(createPinia());
  i18n.global.locale.value = 'de';
  await loadSharedMessages();
  await loadModuleMessages('document-settings');
});
afterEach(() => unmount());

it('reads and saves the text of the chosen shop', async () => {
  const get = vi.fn((url: string): Promise<unknown> => Promise.resolve(url === '/shops'
    ? { data: [{ id: 1, name: 'A', default: true, mainId: null }, { id: 2, name: 'B', default: false, mainId: null }] }
    : { shopId: Number(url.slice(-1)), text: '', shopName: `Shop ${url.slice(-1)}`, changed: `c${url.slice(-1)}` }));
  const put = vi.fn((_url: string, body: { text: string }) => Promise.resolve({ shopId: 2, text: body.text, shopName: 'Shop 2', changed: 'd' }));
  useSessionStore().use({ get, put } as unknown as AdminApiClient);
  const app = createApp(LogoTextSettings);
  app.config.warnHandler = () => undefined;
  app.provide(ssrContextKey, {});
  const instance = app.use(i18n).mount(element());
  unmount = () => app.unmount();
  const state = (instance.$ as unknown as { setupState: State }).setupState;

  await vi.waitFor(() => expect(state.data?.shopName).toBe('Shop 1'));
  state.shopId = 2;
  await vi.waitFor(() => expect(state.data?.shopName).toBe('Shop 2'));
  expect(state.dirty).toBe(false);
  state.text = 'Muster GmbH';
  expect(state.dirty).toBe(true);
  await state.save({ text: 'Muster GmbH' });
  expect(put).toHaveBeenCalledWith('/document-types/logo-text/2', { text: 'Muster GmbH', changed: 'c2' });
  expect(state.dirty).toBe(false);
});

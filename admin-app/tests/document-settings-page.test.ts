// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Saving the texts of a shop on the page of a document type: the API for translations does not check them, so the page
// must. The tests have no browser, the page runs without its template (see taxesCustomerGroupsPages.test.ts).
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { createRenderer, h, ssrContextKey } from 'vue';
import { createMemoryHistory, createRouter, RouterView } from 'vue-router';
import { type AdminApiClient, ApiError, type FieldError } from '../src/api/client';
import module from '../src/features/document-settings/module';
import { i18n, loadModuleMessages, loadSharedMessages } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';

const ask = vi.hoisted(() => vi.fn<(question: { text: string }) => Promise<boolean>>());
vi.mock('../src/composables/confirm', () => ({ useConfirm: () => ask }));

/** Shows nothing; the router asks for the root of an element */
const element = (): object => ({ getRootNode: () => null });
const { createApp } = createRenderer<object, object>({
  createElement: element, createText: element, createComment: element, setText: () => undefined, setElementText: () => undefined,
  insert: () => undefined, remove: () => undefined, parentNode: element, nextSibling: () => null, patchProp: () => undefined,
});

interface PageState {
  shopId: number | null;
  texts: Record<string, string | null>;
  translation: object | null;
  errors: FieldError[];
  store: () => Promise<void>;
}

const TYPE = {
  id: 7, name: 'Rechnung', key: 'invoice', numbers: 'doc_0', template: 'index.tpl', left: 1, right: 1, top: 1, bottom: 1, pageBreak: 10,
  elements: [{ name: 'Footer', value: 'x', style: '', standard: true }], delivered: true, documentCount: 0, deletable: false, keyEditable: false, sharesInvoiceNumber: false, changed: 'a',
};
const text = (original: string) => ({ original, fallback: null, value: null });
const TEXTS = { changed: 't', shopId: 2, canSave: true, attributes: {}, values: { name: text('Rechnung'), Footer_Value: text('x'), Footer_Style: text('') } };
const post = vi.fn();
const put = vi.fn();
let unmount = (): void => undefined;

async function page(): Promise<PageState> {
  const get = vi.fn((url: string): Promise<unknown> => Promise.resolve(
    url === '/shops' ? { data: [{ id: 1, name: 'A', default: true, mainId: null }, { id: 2, name: 'B', default: false, mainId: null }] }
      : url === '/document-types/7' ? TYPE
        : url === '/document-types/options' ? { numberRanges: [], templates: [], placeholders: [] }
          : TEXTS,
  ));
  useSessionStore().use({ get, post, put } as unknown as AdminApiClient);
  const router = createRouter({ history: createMemoryHistory(), routes: module.routes });
  await router.push('/document-types/7');
  const app = createApp({ render: () => h(RouterView) });
  app.config.warnHandler = () => undefined;
  app.provide(ssrContextKey, {});
  app.use(router).use(i18n).mount(element());
  unmount = () => app.unmount();
  const state = (): PageState => (router.currentRoute.value.matched[0]?.instances.default?.$ as unknown as { setupState: PageState }).setupState;
  await vi.waitFor(() => expect(state().shopId).toBe(1));
  state().shopId = 2;
  await vi.waitFor(() => expect(state().translation).not.toBeNull());

  return state();
}

beforeEach(async () => {
  setActivePinia(createPinia());
  i18n.global.locale.value = 'de';
  await loadSharedMessages();
  await loadModuleMessages('document-settings');
  vi.stubGlobal('window', { addEventListener: vi.fn(), removeEventListener: vi.fn() });
  [ask, post, put].forEach((mock) => mock.mockReset());
  put.mockResolvedValue(TEXTS);
});
afterEach(() => {
  unmount();
  vi.unstubAllGlobals();
});

const preview = (error: object | null) => ({ html: error === null ? 'x' : null, error });

it('asks before a text is saved that Smarty cannot process', async () => {
  const state = await page();
  state.texts.Footer_Value = '{if';
  post.mockResolvedValue(preview({ field: 'elements.Footer.value', code: 'syntax', line: 1, message: 'unclosed' }));

  ask.mockResolvedValueOnce(false);
  await state.store();
  expect(post).toHaveBeenCalledWith('/document-types/7/preview', { shopId: 2, translation: { Footer_Value: '{if' } });
  expect(ask.mock.calls[0]?.[0].text).toContain('Fußzeile, Zeile 1: unclosed');
  expect(put).not.toHaveBeenCalled();

  ask.mockResolvedValueOnce(true);
  await state.store();
  expect(put).toHaveBeenCalledWith('/translations/document-type/7/2', { values: { Footer_Value: '{if' }, changed: 't' });
});

it('does not ask for what only the preview forbids, for mistakes elsewhere, or for the name', async () => {
  const state = await page();
  state.texts.Footer_Value = '{action}';
  post.mockResolvedValueOnce(preview({ field: 'elements.Footer.value', code: 'blocked', line: 1, message: 'x' }));
  await state.store();
  state.texts.Footer_Value = 'fine';
  post.mockResolvedValueOnce(preview({ field: 'elements.Logo.value', code: 'syntax', line: 1, message: 'x' }));
  await state.store();
  expect(post).toHaveBeenCalledTimes(2);
  state.texts.Footer_Value = null;
  state.texts.name = 'Invoice';
  await state.store();
  expect(post).toHaveBeenCalledTimes(2);
  expect(put).toHaveBeenCalledTimes(3);
  expect(ask).not.toHaveBeenCalled();
});

it('shows CSS the server does not accept at its field and saves nothing', async () => {
  const state = await page();
  state.texts.Footer_Style = '</style>';
  post.mockRejectedValueOnce(new ApiError({ type: 'about:blank', title: 'x', status: 422, errors: [{ field: 'translation.Footer_Style', code: 'invalid' }] }));
  await state.store();
  expect(put).not.toHaveBeenCalled();
  expect(state.errors).toEqual([{ field: 'elements.Footer.style', code: 'invalid' }]);
});

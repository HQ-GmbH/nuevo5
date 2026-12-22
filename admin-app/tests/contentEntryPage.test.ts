// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Pages of the entries: creating and going on, conflicts, rights, deleting several. No browser and no template, see
// taxesCustomerGroupsPages.test.ts; the tests use the state of setup().
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createRenderer, h, ssrContextKey } from 'vue';
import { createMemoryHistory, createRouter, type Router, RouterView } from 'vue-router';
import { type AdminApiClient, ApiError } from '../src/api/client';
import type { SessionData } from '../src/api/types/common';
import type { ContentEntry, ContentEntryForm } from '../src/api/types/content-entries';
import module from '../src/features/content-entries/module';
import { i18n, loadModuleMessages, loadSharedMessages } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';

const ask = vi.fn(() => Promise.resolve(true));
vi.mock('../src/composables/confirm', () => ({ useConfirm: () => ask }));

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

const FORM: ContentEntryForm = {
  name: 'faq', label: 'FAQ', recordType: 'content-type-faq', showInFrontend: true, titleField: 'question', menuId: null, translatable: false, groups: [],
  fields: [{ name: 'question', label: 'Frage', type: 'text', help: null, required: true, scope: 'record', default: null, value: null, inherited: false, readOnly: false, group: null, listed: true }],
  classicFields: [{ name: 'special', label: 'Spezial', type: 'n5-kind', known: true, required: true, listed: false }],
};
const ENTRY: ContentEntry = { id: 5, label: 'Wie?', values: { question: 'Wie?' }, classicFilled: ['special'], addresses: [], createdAt: null, updatedAt: null, changed: 'one' };

interface PageState {
  title: string;
  values: Record<string, unknown>;
  dirty: boolean;
  readonly: boolean;
  conflict: boolean;
  classicMissing: string[];
  mayManage: boolean;
  problem: ApiError | null;
  form: ContentEntryForm | null;
  submit: (force?: boolean) => Promise<void>;
  selected: unknown[];
  messages: Array<{ type: string; text: string }>;
  deleteSelected: () => Promise<void>;
}

const close: Array<() => void> = [];
beforeEach(async () => {
  setActivePinia(createPinia());
  i18n.global.locale.value = 'de';
  await loadSharedMessages();
  await loadModuleMessages('content-entries');
  vi.stubGlobal('window', { addEventListener: vi.fn(), removeEventListener: vi.fn() });
});
afterEach(() => {
  close.splice(0).forEach((unmount) => unmount());
  vi.unstubAllGlobals();
});

async function open(path: string, api: object, rights: string[] = ['read', 'create', 'edit', 'delete']): Promise<{ state: () => PageState; router: Router }> {
  const session = useSessionStore();
  session.use(api as AdminApiClient);
  session.session = { privileges: { customfaq: rights } } as unknown as SessionData;
  const router = createRouter({ history: createMemoryHistory(), routes: module.routes });
  await router.push(path);
  const app = createApp({ render: () => h(RouterView) });
  app.config.warnHandler = () => undefined;
  app.config.errorHandler = () => undefined;
  app.provide(ssrContextKey, {});
  app.use(router).use(i18n).mount(element());
  close.push(() => app.unmount());

  return { router, state: () => (router.currentRoute.value.matched[0]?.instances.default?.$ as unknown as { setupState: PageState }).setupState };
}

const conflict = (code: string, status = 409): ApiError => new ApiError({ type: 'about:blank', title: 'x', status, code });

describe('page of an entry', () => {
  it('creates once and changes the entry from then on', async () => {
    const get = vi.fn((path: string) => Promise.resolve(path.endsWith('/form') ? FORM : ENTRY));
    const post = vi.fn().mockResolvedValue(ENTRY);
    const put = vi.fn().mockResolvedValue({ ...ENTRY, label: 'Wo?', values: { question: 'Wo?' }, changed: 'two' });
    const { state, router } = await open('/content-entries/faq/new', { get, post, put });
    await vi.waitFor(() => expect(state().title).toBe('FAQ: neuer Eintrag'));
    // a required field of a plugin: said before the user types everything
    expect(state().classicMissing).toEqual(['„Spezial“']);
    state().values = { question: 'Wie?' };
    await state().submit();
    expect(post).toHaveBeenCalledWith('/content-entries/faq', { values: { question: 'Wie?' } });
    await vi.waitFor(() => expect(router.currentRoute.value.fullPath).toBe('/content-entries/faq/5'));
    expect(state().title).toBe('FAQ: Wie?');
    expect(get).not.toHaveBeenCalledWith('/content-entries/faq/5');
    // nothing changed: nothing is sent
    await state().submit();
    expect(put).not.toHaveBeenCalled();
    state().values = { question: 'Wo?' };
    await state().submit();
    expect(put).toHaveBeenCalledWith('/content-entries/faq/5', { values: { question: 'Wo?' }, changed: 'one' });
    expect(state().dirty).toBe(false);
  });

  it('asks before it overwrites the change of someone else', async () => {
    const put = vi.fn().mockRejectedValueOnce(conflict('changed')).mockResolvedValue(ENTRY);
    const { state } = await open('/content-entries/faq/5', { get: (path: string) => Promise.resolve(path.endsWith('/form') ? FORM : ENTRY), put });
    await vi.waitFor(() => expect(state().title).toBe('FAQ: Wie?'));
    state().values = { question: 'Neu?' };
    await state().submit();
    expect([state().conflict, state().dirty]).toEqual([true, true]);
    await state().submit(true);
    expect(put).toHaveBeenLastCalledWith('/content-entries/faq/5', { values: { question: 'Neu?' }, changed: 'one', force: true });
    expect(state().conflict).toBe(false);
  });

  it('only shows the entry without the right to change it', async () => {
    const put = vi.fn();
    const { state } = await open('/content-entries/faq/5', { get: (path: string) => Promise.resolve(path.endsWith('/form') ? FORM : ENTRY), put }, ['read']);
    await vi.waitFor(() => expect(state().title).toBe('FAQ: Wie?'));
    expect(state().readonly).toBe(true);
    await state().submit();
    expect(put).not.toHaveBeenCalled();
  });
});

describe('list of the entries', () => {
  it('loads the other type when the menu leads there, and keeps the reason of a failure', async () => {
    const get = vi.fn((path: string) => (path.includes('/broken/') ? Promise.reject(conflict('table_missing')) : path.endsWith('/form') ? Promise.resolve(FORM) : new Promise(() => undefined)));
    const { state, router } = await open('/content-entries/faq', { get });
    await vi.waitFor(() => expect(state().form?.name).toBe('faq'));
    await router.push('/content-entries/broken');
    await vi.waitFor(() => expect(state().problem?.problem.code).toBe('table_missing'));
    expect(state().form).toBeNull();
  });

  it('explains a name that does not exist and links nothing that is missing too', async () => {
    const { state } = await open('/content-entries/nuevo5-not-there', { get: () => Promise.reject(conflict('', 404)) });
    useSessionStore().session = { privileges: { contenttypemanager: ['read'] } } as unknown as SessionData;
    await vi.waitFor(() => expect(state().problem?.status).toBe(404));
    expect(state().mayManage).toBe(false);
  });

  it('only accepts names of types in the address', () => {
    const router = createRouter({ history: createMemoryHistory(), routes: module.routes });
    expect(['/content-entries/n5_faq-2', '/content-entries/faq/new', '/content-entries/faq/12', '/content-entries/-x', '/content-entries/faq/x'].map((path) => router.resolve(path).name))
      .toEqual(['content-entries', 'content-entry-new', 'content-entry', undefined, undefined]);
  });

  it('says what was deleted before an error ended it', async () => {
    const ids = Array.from({ length: 150 }, (_, index) => index + 1);
    const get = vi.fn((path: string) => Promise.resolve(path.endsWith('/form') ? FORM : { data: [] }));
    const post = vi.fn().mockResolvedValueOnce({ deleted: ids.slice(0, 100), notFound: [], inUse: [] }).mockRejectedValue(conflict('', 500));
    const { state } = await open('/content-entries/faq', { get, post });
    await vi.waitFor(() => expect(state().form?.name).toBe('faq'));
    state().selected = ids;
    await state().deleteSelected();
    expect(post).toHaveBeenNthCalledWith(1, '/content-entries/faq/delete', { ids: ids.slice(0, 100), force: false });
    expect(state().messages.map((message) => message.type)).toEqual(['success', 'error']);
    expect(state().messages[0]?.text).toBe('100 Einträge gelöscht.');
  });
});

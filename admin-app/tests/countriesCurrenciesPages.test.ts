// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Creating a record and going on with it: the second saving must change the record, not create another one (see
// taxesCustomerGroupsPages.test.ts for how the pages run without a browser). Consequences are confirmed before saving.
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { type ComponentInternalInstance, createRenderer, h, ssrContextKey } from 'vue';
import { createMemoryHistory, createRouter, RouterView } from 'vue-router';
import { type AdminApiClient, ApiError } from '../src/api/client';
import module from '../src/features/countries-currencies/module';
import type { RecordPage } from '../src/features/countries-currencies/record';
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

interface PageState {
  edit: Record<string, unknown>;
  page: RecordPage<{ id: number; changed: string }>;
}

const RECORDS = {
  countries: {
    id: 5, name: 'Test', isoName: '', iso: 'QX', iso3: 'QXX', areaId: 2, position: 0, description: '', active: true, allowShipping: true, taxFree: false, taxFreeUstId: false,
    displayStateInRegistration: true, forceStateInRegistration: true, attributes: {}, changed: 'h:1', states: [], euMember: false, usage: { shippingMethods: 0, paymentMethods: 0, taxRules: 0 },
  },
  'country-areas': { id: 5, name: 'Test', active: true, changed: 'h:1', countries: [], taxRuleCount: 0 },
  currencies: { id: 5, name: 'Test', code: 'QXB', symbol: 'Q', symbolPosition: 16, factor: 1.5, position: 0, standard: false, changed: 'h:1', codeLocked: false, shops: [] },
  locales: { id: 5, code: 'qx_QX', language: 'Test', territory: 'Test', changed: 'h:1', base: false, codeLocked: false, shops: [], userCount: 0, snippetCount: 0 },
  units: { id: 5, name: 'Test', unit: 't', articleCount: 0, changed: 'h:1' },
  'number-ranges': {
    id: 5, name: 'n5', description: 'Test', number: 100, kind: 'unknown', documentTypes: [], accounting: false, changed: 'h:1', deletable: true,
    check: { number: 100, next: 101, nextLabel: '101', highest: null, issuedAbove: 0, nextTaken: false, complete: false, decision: 'allowed' },
  },
};

async function open(path: string, api: object): Promise<{ state: () => PageState; path: () => string; close: () => void }> {
  useSessionStore().use(api as AdminApiClient);
  const router = createRouter({ history: createMemoryHistory(), routes: module.routes });
  await router.push(path);
  const app = createApp({ render: () => h(RouterView) });
  app.config.warnHandler = () => undefined;
  app.provide(ssrContextKey, {});
  app.use(router).use(i18n).mount(element());
  const state = (): PageState => (router.currentRoute.value.matched[0]?.instances.default?.$ as unknown as ComponentInternalInstance & { setupState: PageState }).setupState;
  await vi.waitFor(() => expect(state()?.page).toBeDefined());

  return { state, path: () => router.currentRoute.value.path, close: () => app.unmount() };
}

// Once and with time: loading the pages for the first time takes long on a busy machine
beforeAll(async () => {
  await Promise.all(module.routes.map(({ component }) => component()));
}, 60_000);

beforeEach(async () => {
  setActivePinia(createPinia());
  i18n.global.locale.value = 'de';
  await loadSharedMessages();
  await loadModuleMessages('countries-currencies');
  vi.stubGlobal('window', { addEventListener: vi.fn(), removeEventListener: vi.fn() });
});
afterEach(() => vi.unstubAllGlobals());

describe('a new record', () => {
  it.each(Object.entries(RECORDS))('is changed, not created again, by the second saving (%s)', async (path, record) => {
    const get = vi.fn((url: string): Promise<unknown> => Promise.resolve(url === `/${path}/5` ? record : { data: [], fields: [], unsupported: [] }));
    const post = vi.fn().mockResolvedValue(record);
    const put = vi.fn().mockResolvedValue({ ...record, changed: 'h:2' });
    const page = await open(`/${path}/new`, { get, post, put });
    const field = path === 'locales' ? 'language' : path === 'number-ranges' ? 'description' : 'name';

    page.state().edit[field] = 'Test';
    expect(await page.state().page.save()).toBe(true);
    expect(post).toHaveBeenCalledWith(`/${path}`, expect.objectContaining({ [field]: 'Test' }));
    await vi.waitFor(() => expect(page.path()).toBe(`/${path}/5`));
    await vi.waitFor(() => expect(get).toHaveBeenCalledWith(`/${path}/5`));
    await vi.waitFor(() => expect(page.state().page.record.value).not.toBeNull());
    expect(page.state().page.dirty.value).toBe(false);

    page.state().edit[field] = 'Neu';
    expect(page.state().page.dirty.value).toBe(true);
    await page.state().page.save();
    expect(put).toHaveBeenCalledWith(`/${path}/5`, expect.objectContaining({ [field]: 'Neu', changed: 'h:1' }));
    expect(post).toHaveBeenCalledTimes(1);
    page.close();
  });
});

describe('a country', () => {
  it('is saved with its consequences only after the question', async () => {
    const refused = new ApiError({ type: '', title: '', status: 409, code: 'confirm_changes', consequences: [{ type: 'risk_rules', effect: 'adjusted', count: 1, examples: ['Rechnung'] }] } as never);
    const put = vi.fn().mockRejectedValueOnce(refused).mockResolvedValue({ ...RECORDS.countries, iso: 'QY', changed: 'h:2' });
    const page = await open('/countries/5', { get: vi.fn((url: string) => Promise.resolve(url === '/countries/5' ? RECORDS.countries : { data: [], fields: [], unsupported: [] })), put });
    await vi.waitFor(() => expect(page.state().edit.iso).toBe('QX'));
    expect(page.state().edit.stateMode).toBe('required');

    page.state().edit.iso = 'QY';
    const saved = page.state().page.save();
    await vi.waitFor(() => expect(page.state().page.question.value).not.toBeNull());
    page.state().page.question.value!.answer(true);
    expect(await saved).toBe(true);
    expect(put.mock.calls[0]![1]).not.toHaveProperty('confirmed');
    expect(put.mock.calls[1]![1]).toMatchObject({ iso: 'QY', confirmed: true, changed: 'h:1', displayStateInRegistration: true, forceStateInRegistration: true });
    expect(page.state().page.message.value?.type).toBe('success');
    page.close();
  });
});

describe('a number range that documents miss', () => {
  it('can be created at once with the suggested name', async () => {
    const page = await open('/number-ranges/new?name=doc_3&description=Storno', { get: vi.fn().mockResolvedValue({ data: [] }), post: vi.fn() });
    expect(page.state().edit).toEqual({ name: 'doc_3', description: 'Storno', number: 0 });
    expect(page.state().page.dirty.value).toBe(true);
    page.close();
  });
});

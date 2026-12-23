// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Shops: address as typed, request and texts; the page asks for consequences before it saves (see
// countriesCurrenciesPages.test.ts for how the pages run without a browser).
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { type ComponentInternalInstance, createRenderer, h, ssrContextKey } from 'vue';
import { createMemoryHistory, createRouter, RouterView } from 'vue-router';
import { AdminApiClient, ApiError } from '../src/api/client';
import type { ShopConsequence, ShopDetail } from '../src/api/types/shops';
import texts from '../src/features/shops/i18n';
import module from '../src/features/shops/module';
import { aliasList, bodyOf, checkUrl, consequenceText, editOf, normalizeHost, normalizePath, shopProblemKey, shopUrl, themeLabel } from '../src/features/shops/shopForm';
import { i18n, loadModuleMessages, loadSharedMessages } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';

const SHOP: ShopDetail = {
  id: 5, mainId: null, name: 'Test', title: '', position: 0, active: true, host: 'Alt.example', basePath: '', baseUrl: '/en/', aliases: ['WWW.alt.example'], secure: true,
  templateId: 1, documentTemplateId: 1, categoryId: 3, localeId: 1, currencyId: 1, customerGroupId: 1, fallbackId: null, customerScope: false, currencyIds: [], pageGroupIds: [],
  attributes: {}, changed: 'h:1', default: false, protected: false, url: 'https://Alt.example/en/', languageShops: [], notices: [],
};
const change = (type: string, values: Partial<ShopConsequence> = {}): ShopConsequence => ({ type, critical: false, from: null, to: null, count: 0, names: [], ...values });

describe('the theme', () => {
  it('has its folder in the choice only if that says more than the name', () => {
    expect(themeLabel({ id: 1, name: 'nuevo5', directory: 'Nuevo5' })).toBe('nuevo5');
    expect(themeLabel({ id: 2, name: 'Mein Theme', directory: 'MyTheme' })).toBe('Mein Theme (MyTheme)');
  });
});

describe('the address', () => {
  it('takes the host out of what was pasted', () => {
    expect(['https://www.Shop.example/en?x=1', ' shop.example ', 'shop.example:8080/', 'https://shop.example:443', 'münchen.example', 'two words', ''].map(normalizeHost))
      .toEqual(['www.shop.example', 'shop.example', 'shop.example:8080', 'shop.example', 'xn--mnchen-3ya.example', 'two words', '']);
    expect(aliasList('a.example\n\nhttps://b.example/, a.example')).toEqual(['a.example', 'b.example']);
    expect(['en', '/en/', '/', '', ' //shop/en '].map(normalizePath)).toEqual(['/en', '/en', '', '', '/shop/en']);
  });

  it('is shown as customers see it', () => {
    const owner = { host: 'shop.example', basePath: '/shop', secure: true };
    expect([shopUrl(owner, ''), shopUrl(owner, '/shop/en'), shopUrl({ ...owner, secure: false, basePath: '' }, 'en'), shopUrl({ ...owner, host: '' }, ''), shopUrl(null, '')])
      .toEqual(['https://shop.example/shop/', 'https://shop.example/shop/en/', 'http://shop.example/en/', null, null]);
    expect(checkUrl({ ...owner, basePath: '' }, { host: 'x', basePath: '', secure: true, adminPath: 'admin' })).toBe('https://shop.example/admin/');
  });
});

describe('the request', () => {
  it('leaves stored values alone and adds the default currency', () => {
    const edit = editOf(SHOP);
    expect(bodyOf(edit, SHOP)).toMatchObject({ host: 'Alt.example', baseUrl: '/en/', aliases: ['WWW.alt.example'], currencyIds: [] });
    edit.host = 'https://neu.example/';
    edit.currencyIds = [2];
    edit.position = '7';
    expect(bodyOf(edit, SHOP)).toMatchObject({ host: 'neu.example', baseUrl: '/en/', currencyIds: [1, 2], position: 7, mainId: null });
    // The server says that this is no whole number, instead of a silent 0
    edit.position = '1.5';
    expect(bodyOf(edit, SHOP).position).toBe(1.5);
  });

  it('has no fields of a main shop for a language shop', () => {
    const body = bodyOf({ ...editOf(SHOP), languageShop: true, mainId: 1 }, SHOP);
    expect(body.mainId).toBe(1);
    expect(Object.keys(body)).toEqual(expect.arrayContaining(['name', 'baseUrl', 'fallbackId', 'pageGroupIds']));
    ['host', 'basePath', 'aliases', 'secure', 'templateId', 'documentTemplateId', 'customerScope', 'currencyIds'].forEach((field) => expect(body).not.toHaveProperty(field));
  });

  it('gives a language shop that becomes a shop of its own https', () => {
    expect(editOf({ ...SHOP, mainId: 1, secure: false }).secure).toBe(true);
    expect(editOf({ ...SHOP, secure: false }).secure).toBe(false);
  });
});

describe('texts', () => {
  it('names an empty path as "/" and knows the other address', () => {
    expect(consequenceText(change('base_url', { from: '', to: '/en' }))).toEqual(['shopForm.consequence.base_url', { from: '/', to: '/en', count: 0, names: '' }]);
    expect(consequenceText(change('current_host', { from: 'a.example' }))[0]).toBe('shopForm.consequence.current_host_none');
    expect([change('deactivated'), change('deactivated', { to: 'A' })].map((item) => consequenceText(item)[0])).toEqual(['shopForm.consequence.deactivated', 'shopForm.consequence.deactivated_language']);
    expect(shopProblemKey({ type: '', title: '', status: 422, conflict: { id: 1, name: 'A', value: 'https://a.example/' } } as never)).toEqual(['shopForm.problem.conflict', { name: 'A', value: 'https://a.example/' }]);
    expect(shopProblemKey({ type: '', title: '', status: 409, code: 'confirm_changes' })).toBeNull();
  });

  it('exist for every consequence of the API', () => {
    const yaml = Object.values(import.meta.glob<string>('../../docs/admin-api/openapi/shops.yaml', { query: '?raw', import: 'default', eager: true }))[0] ?? '';
    const types = /ShopConsequence:[\s\S]*?enum: \[([^\]]+)\]/.exec(yaml)?.[1]?.split(', ') ?? [];
    expect(types.length).toBeGreaterThan(20);
    types.forEach((type) => expect(texts.de.shopForm.consequence).toHaveProperty(type));
  });
});

const element = (): object => ({ getRootNode: () => null });
const { createApp } = createRenderer<object, object>({
  createElement: element, createText: element, createComment: element, setText: () => undefined, setElementText: () => undefined, insert: () => undefined, remove: () => undefined,
  parentNode: element, nextSibling: () => null, patchProp: () => undefined,
});

interface PageState {
  edit: ReturnType<typeof editOf>;
  shop: ShopDetail | null;
  dirty: boolean;
  question: { consequences: ShopConsequence[]; answer: (confirmed: boolean) => void } | null;
  notices: string[];
  saver: { message: { value: unknown } };
  save: () => Promise<boolean>;
  deactivate: () => Promise<void>;
}

async function open(path: string, api: object): Promise<{ state: () => PageState; path: () => string; close: () => void }> {
  useSessionStore().use(api as AdminApiClient);
  const router = createRouter({ history: createMemoryHistory(), routes: module.routes });
  await router.push(path);
  const app = createApp({ render: () => h(RouterView) });
  app.config.warnHandler = () => undefined;
  app.provide(ssrContextKey, {});
  app.use(router).use(i18n).mount(element());
  const state = (): PageState => (router.currentRoute.value.matched[0]?.instances.default?.$ as unknown as ComponentInternalInstance & { setupState: PageState }).setupState;
  await vi.waitFor(() => expect(state()?.edit).toBeDefined());

  return { state, path: () => router.currentRoute.value.path, close: () => app.unmount() };
}

const OPTIONS = {
  defaults: { templateId: 11, documentTemplateId: 12, localeId: 1, currencyId: 1, customerGroupId: 1 }, templates: [], pageGroups: [],
  installation: { host: 'alt.example', basePath: '', secure: true, adminPath: 'admin' },
};
const get = vi.fn((url: string): Promise<unknown> => Promise.resolve(url === '/shops/form-options' ? OPTIONS : /^\/shops\/\d+$/.test(url) ? SHOP : { data: [], fields: [], unsupported: [] }));

// Once and with time: loading the pages for the first time takes long on a busy machine
beforeAll(async () => {
  await Promise.all(module.routes.map(({ component }) => component()));
}, 60_000);

describe('the page of a shop', () => {
  beforeEach(async () => {
    setActivePinia(createPinia());
    i18n.global.locale.value = 'de';
    await loadSharedMessages();
    await loadModuleMessages('shops');
    vi.stubGlobal('window', { addEventListener: vi.fn(), removeEventListener: vi.fn() });
  });
  afterEach(() => vi.unstubAllGlobals());

  it('starts a new shop inactive with the values of the default shop and goes on as its page', async () => {
    const post = vi.fn(() => Promise.resolve(SHOP));
    const put = vi.fn(() => Promise.resolve(SHOP));
    const page = await open('/shops/new', { get, post, put });
    await vi.waitFor(() => expect(page.state().edit.templateId).toBe(11));
    expect(page.state().dirty).toBe(false);
    useSessionStore().can = () => true;
    page.state().edit.name = 'Test';
    expect(await page.state().save()).toBe(true);
    expect(post).toHaveBeenCalledWith('/shops', expect.objectContaining({ name: 'Test', active: false, documentTemplateId: 12 }));
    await vi.waitFor(() => expect(page.path()).toBe('/shops/5'));
    page.state().edit.name = 'Test 2';
    await page.state().save();
    expect(put).toHaveBeenCalledWith('/shops/5', expect.objectContaining({ name: 'Test 2', changed: 'h:1' }));
    expect(post).toHaveBeenCalledTimes(1);
    page.close();
  });

  it('shows what applies then and saves only after the user agrees', async () => {
    const put = vi.fn((_path: string, body: { confirmed?: boolean }) => (body.confirmed
      ? Promise.resolve({ ...SHOP, active: false, notices: ['seo_urls'] })
      : Promise.reject(new ApiError({ type: '', title: '', status: 409, code: 'confirm_changes', consequences: [change('deactivated', { critical: true })] } as never))));
    const page = await open('/shops/5', { get, put });
    useSessionStore().can = () => true;
    await vi.waitFor(() => expect(page.state().shop).not.toBeNull());

    const refused = page.state().deactivate();
    await vi.waitFor(() => expect(page.state().question).not.toBeNull());
    expect(page.state().saver.message.value).toBeNull();
    page.state().question?.answer(false);
    await refused;
    expect(put).toHaveBeenCalledTimes(1);
    expect(page.state().edit.active).toBe(true);

    const agreed = page.state().deactivate();
    await vi.waitFor(() => expect(page.state().question).not.toBeNull());
    page.state().question?.answer(true);
    await agreed;
    expect(put).toHaveBeenLastCalledWith('/shops/5', expect.objectContaining({ active: false, confirmed: true, changed: 'h:1' }));
    expect(page.state().notices).toEqual(['seo_urls']);
    expect(page.state().dirty).toBe(false);
    page.close();
  });

  it('explains and asks again after the password was not confirmed', async () => {
    let confirmed = false;
    const saved: unknown[] = [];
    const json = (status: number, data: unknown): Response => new Response(JSON.stringify(data), { status });
    const client = new AdminApiClient({ baseUrl: '', apiPath: 'admin-api' } as never, (url, init) => {
      if (init?.method !== 'PUT') {
        return get(url.replace(/^.*\/v1/, '')).then((data) => json(200, data));
      }
      const body = JSON.parse(String(init.body)) as { confirmed?: boolean };
      if (!body.confirmed) {
        return Promise.resolve(json(409, { type: '', title: '', status: 409, code: 'confirm_changes', consequences: [change('base_url', { critical: true })] }));
      }
      if (!confirmed) {
        return Promise.resolve(json(403, { type: '', title: '', status: 403, code: 'password_required' }));
      }
      saved.push(body);

      return Promise.resolve(json(200, { ...SHOP, baseUrl: '/neu' }));
    });
    const ask = vi.fn(() => Promise.resolve(confirmed));
    client.setPasswordPrompt(ask);
    const page = await open('/shops/5', client);
    useSessionStore().can = () => true;
    await vi.waitFor(() => expect(page.state().shop).not.toBeNull());
    page.state().edit.baseUrl = '/neu';
    for (const password of [false, false, true]) {
      ask.mockImplementationOnce(() => {
        confirmed = password;
        return Promise.resolve(password);
      });
      const saving = page.state().save();
      await vi.waitFor(() => expect(page.state().question).not.toBeNull());
      page.state().question?.answer(true);
      expect(await saving).toBe(password);
      expect(page.state().edit.baseUrl).toBe('/neu');
      expect(page.state().dirty).toBe(!password);
    }
    expect(saved).toEqual([expect.objectContaining({ baseUrl: '/neu', confirmed: true, changed: 'h:1' })]);
    page.close();
  });
});

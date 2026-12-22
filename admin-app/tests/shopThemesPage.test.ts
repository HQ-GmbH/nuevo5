// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Pages of the themes: a shop changes its theme only after a yes, a failed design is explained, settings send only what
// was changed. No browser and no template, see paymentMethodPage.test.ts; the tests use the state of setup().
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createRenderer, h, ssrContextKey } from 'vue';
import { createMemoryHistory, createRouter, RouterView } from 'vue-router';
import { type AdminApiClient, ApiError } from '../src/api/client';
import type { ShopTheme, ShopThemeConfig, ShopThemeList, ThemeField } from '../src/api/types/shop-themes';
import module from '../src/features/shop-themes/module';
import { i18n, loadModuleMessages, loadSharedMessages } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';

const ask = vi.hoisted(() => vi.fn());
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

const THEME: ShopTheme = {
  id: 24, key: 'Nuevo5', name: 'nuevo5', description: '', author: '', license: '', parentId: null, parentName: null, bundled: true, plugin: null, directory: null,
  available: true, supported: true, configurable: true, hasImage: false, usedBy: [], childNames: [], deletable: false,
};
const LIST: ShopThemeList = {
  data: [THEME, { ...THEME, id: 30, key: 'Own', name: 'Eigenes', bundled: false }],
  shops: [{ id: 1, name: 'Shop', active: true, default: true, themeId: 24, documentThemeId: 24, changed: 'v1' }],
  unregistered: [],
  filesBlocked: null,
};
const FIELD: Omit<ThemeField, 'name' | 'label' | 'default'> = { type: 'color', unit: null, support: null, help: null, required: false, options: [], maxLength: null, min: null, max: null };
const CONFIG: ShopThemeConfig = {
  id: 24, key: 'Nuevo5', name: 'nuevo5', shopId: 1, usage: 'active', info: null, hasConfigSets: false, changed: 'c1', colors: { text: '#111111', body: '#FFFFFF' }, contrast: [],
  tabs: [
    { name: 'one', title: 'One', groups: [{ name: 'g', title: null, section: null, fields: [{ ...FIELD, name: 'text', label: 'Text', default: '#111111' }] }] },
    { name: 'two', title: 'Two', groups: [{ name: 'h', title: null, section: null, fields: [{ ...FIELD, name: 'body', label: 'Body', default: '#FFFFFF' }] }] },
  ],
  values: { text: null, body: null },
};

const get = vi.fn();
const put = vi.fn();
const post = vi.fn();
let app: ReturnType<typeof createApp>;

async function open<T>(path: string): Promise<() => T> {
  const router = createRouter({ history: createMemoryHistory(), routes: module.routes });
  await router.push(path);
  app = createApp({ render: () => h(RouterView) });
  app.config.warnHandler = () => undefined;
  app.provide(ssrContextKey, {});
  app.use(router).use(i18n).mount(element());

  return () => (router.currentRoute.value.matched[0]?.instances.default?.$ as unknown as { setupState: T }).setupState;
}

function problem(status: number, code: string, values: object = {}): ApiError {
  return new ApiError({ type: 'about:blank', title: '', status, code, ...values } as never);
}

beforeEach(async () => {
  setActivePinia(createPinia());
  i18n.global.locale.value = 'de';
  await loadSharedMessages();
  await loadModuleMessages('shop-themes');
  ask.mockReset().mockResolvedValue(true);
  put.mockReset();
  post.mockReset();
  get.mockReset().mockImplementation((path: string) => Promise.resolve(path === '/shop-themes' ? LIST : path.startsWith('/shop-themes/24/config') ? CONFIG : { data: [] }));
  vi.stubGlobal('window', { addEventListener: vi.fn(), removeEventListener: vi.fn() });
  useSessionStore().use({ get, put, post } as unknown as AdminApiClient);
});
afterEach(() => {
  app.unmount();
  vi.unstubAllGlobals();
});

describe('overview', () => {
  interface State {
    list: ShopThemeList | null;
    message: { type: string; text: string } | null;
    assign: (theme: ShopTheme) => Promise<void>;
  }

  it('changes the theme only after a yes and says why a design failed', async () => {
    const state = await open<State>('/shop-themes');
    await vi.waitFor(() => expect(state().list).not.toBeNull());
    ask.mockResolvedValueOnce(false);
    await state().assign(LIST.data[1]!);
    expect(put).not.toHaveBeenCalled();

    put.mockRejectedValueOnce(problem(422, 'compile_failed', { reason: 'variable @x is undefined' }));
    await state().assign(LIST.data[1]!);
    expect(put).toHaveBeenLastCalledWith('/shop-themes/assignments/1', { themeId: 30, changed: 'v1' });
    expect(state().message?.type).toBe('error');
    expect(state().message?.text).toContain('variable @x is undefined');

    put.mockResolvedValueOnce({ compiledShopIds: [1], cachesCleared: false });
    await state().assign(LIST.data[1]!);
    expect(state().message?.type).toBe('warning');
    expect(state().message?.text).toContain('Caches');
  });

  it('asks again if somebody else has changed the theme', async () => {
    const state = await open<State>('/shop-themes');
    await vi.waitFor(() => expect(state().list).not.toBeNull());
    put.mockRejectedValueOnce(problem(409, 'changed')).mockResolvedValueOnce({ compiledShopIds: [1], cachesCleared: true });

    await state().assign(LIST.data[1]!);

    expect(ask).toHaveBeenCalledTimes(2);
    expect(put).toHaveBeenLastCalledWith('/shop-themes/assignments/1', { themeId: 30, changed: 'v1', force: true });
    expect(state().message?.type).toBe('success');
  });
});

describe('settings of a theme', () => {
  interface State {
    data: ShopThemeConfig | null;
    edit: Record<string, unknown>;
    dirty: boolean;
    tab: string | null;
    colors: { colors: Record<string, string> };
    submit: () => Promise<void>;
  }

  it('sends only what was changed and opens the tab with the wrong field', async () => {
    const state = await open<State>('/shop-themes/24');
    await vi.waitFor(() => expect(state().data).not.toBeNull());
    expect(state().dirty).toBe(false);
    expect(state().tab).toBe('one');

    state().edit.body = 'reddish';
    put.mockRejectedValueOnce(problem(422, 'x', { errors: [{ field: 'body', code: 'theme_color' }] }));
    await state().submit();
    expect(put).toHaveBeenLastCalledWith('/shop-themes/24/config?shopId=1', { values: { body: 'reddish' }, changed: 'c1' });
    expect(state().tab).toBe('two');

    state().edit.body = '#EEEEEE';
    put.mockResolvedValueOnce({ ...CONFIG, values: { text: null, body: '#EEEEEE' }, changed: 'c2', compiledShopIds: [1], cachesCleared: true });
    await state().submit();
    expect(state().dirty).toBe(false);
  });

  it('checks the contrast while choosing', async () => {
    const state = await open<State>('/shop-themes/24?shop=1');
    await vi.waitFor(() => expect(state().data).not.toBeNull());
    post.mockResolvedValue({ colors: { text: '#EEEEEE', body: '#FFFFFF' }, contrast: [] });

    state().edit.text = '#EEEEEE';

    await vi.waitFor(() => expect(state().colors.colors.text).toBe('#EEEEEE'), { timeout: 3000 });
    expect(post).toHaveBeenCalledWith('/shop-themes/24/config/check?shopId=1', { values: { text: '#EEEEEE' } });
    state().edit.text = null;
    await vi.waitFor(() => expect(state().colors.colors.text).toBe('#111111'));

    // also while another field stays changed
    state().edit.text = '#EEEEEE';
    await vi.waitFor(() => expect(state().colors.colors.text).toBe('#EEEEEE'), { timeout: 3000 });
    state().edit.note = 'new';
    state().edit.text = null;
    await vi.waitFor(() => expect(state().colors.colors.text).toBe('#111111'));
    expect(put).not.toHaveBeenCalled();
  });
});

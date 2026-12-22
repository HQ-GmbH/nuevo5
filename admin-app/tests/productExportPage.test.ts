// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Page of a product export: what does not come from the form (address, last file) never touches the input, and a draft
// with a mistake is only saved after a question. No browser and no template, see shippingMethodPage.test.ts.
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createRenderer, h, ssrContextKey } from 'vue';
import { createMemoryHistory, createRouter, RouterView } from 'vue-router';
import { type AdminApiClient, ApiError, type Problem } from '../src/api/client';
import type { Run } from '../src/api/types/common';
import type { ProductExport } from '../src/api/types/product-exports';
import module from '../src/features/product-exports/module';
import type { ExportEdit } from '../src/features/product-exports/productExports';
import { i18n, loadModuleMessages } from '../src/i18n';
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

interface PageState {
  data: ProductExport | null;
  edit: ExportEdit;
  dirty: boolean;
  runProblem: { reason: string } | null;
  generateHint: string | null;
  store: () => Promise<void>;
  renewKey: () => Promise<void>;
  finished: (run: Run) => Promise<void>;
}

const EXPORT = {
  id: 3, name: 'Portal', active: true, fileName: 'portal.csv', formatId: 1, encodingId: 2, interval: 3600, shopId: null, categoryId: null, customerGroupId: null, currencyId: null, partnerId: '',
  allVariants: false, activeOnly: true, withImageOnly: false, aboveMinStock: false, minStock: null, minPrice: null, limit: null, ownFilter: null, header: '', body: 'x', footer: '',
  blockedCategoryIds: [5], blockedManufacturerIds: [], blockedArticleIds: [], attributes: {}, hasOwnFilter: false, ownFilterEditable: true, url: 'https://shop.example/?hash=old', lastExport: null,
  articleCount: 0, shopInactive: false, categoryMissing: false, customerGroupMissing: false, currencyMissing: false, runId: null, changed: 'abc',
} satisfies ProductExport;

const api = { get: vi.fn(), post: vi.fn(), put: vi.fn() };
let unmount: () => void;

beforeEach(async () => {
  setActivePinia(createPinia());
  i18n.global.locale.value = 'de';
  await loadModuleMessages('product-exports');
  vi.stubGlobal('window', { addEventListener: vi.fn(), removeEventListener: vi.fn() });
  Object.values(api).forEach((method) => method.mockReset());
  ask.mockReset().mockResolvedValue(true);
});
afterEach(() => {
  unmount();
  vi.unstubAllGlobals();
});

async function open(): Promise<PageState> {
  api.get.mockResolvedValue(EXPORT);
  useSessionStore().use(api as unknown as AdminApiClient);
  const router = createRouter({ history: createMemoryHistory(), routes: module.routes });
  await router.push('/product-exports/3');
  const app = createApp({ render: () => h(RouterView) });
  app.config.warnHandler = () => undefined;
  app.provide(ssrContextKey, {});
  app.use(router).use(i18n).mount(element());
  unmount = () => app.unmount();
  const state = (router.currentRoute.value.matched[0]?.instances.default?.$ as unknown as { setupState: PageState }).setupState;
  await vi.waitFor(() => expect(state.data).not.toBeNull());

  return state;
}

describe('page of a product export', () => {
  it('keeps the input when the address is renewed or the file is ready', async () => {
    const page = await open();
    expect(page.generateHint).toBeNull();
    page.edit.name = 'Neu';
    expect(page.generateHint).not.toBeNull();

    api.post.mockResolvedValue({ ...EXPORT, url: 'https://shop.example/?hash=new' });
    await page.renewKey();
    expect(api.post).toHaveBeenCalledWith('/product-exports/3/renew-key', {});
    expect([page.data?.url, page.edit.name, page.dirty]).toEqual(['https://shop.example/?hash=new', 'Neu', true]);

    api.get.mockResolvedValue({ ...EXPORT, articleCount: 7, lastExport: '2026-12-22 10:00:00' });
    await page.finished({ status: 'failed', result: { exportId: 3, error: { reason: 'template', templateError: null } } } as unknown as Run);
    expect([page.data?.articleCount, page.edit.name, page.runProblem?.reason]).toEqual([7, 'Neu', 'template']);
  });

  it('does not renew the address without a yes', async () => {
    const page = await open();
    ask.mockResolvedValue(false);
    await page.renewKey();
    expect(api.post).not.toHaveBeenCalled();
  });

  it('saves a draft with a mistake only after a question, and not at all for an active export', async () => {
    const page = await open();
    const refuse = (ignorable: boolean): ApiError => new ApiError({ type: '', title: '', status: 409, code: 'template_error', templateErrors: [{ field: 'body', code: 'syntax', line: 1, message: 'x' }], ignorable } as Problem);
    page.edit.body = '{if';
    api.put.mockRejectedValueOnce(refuse(false));
    await page.store();
    expect(ask).not.toHaveBeenCalled();
    expect(api.put).toHaveBeenCalledTimes(1);

    api.put.mockRejectedValueOnce(refuse(true)).mockResolvedValueOnce({ ...EXPORT, body: '{if' });
    await page.store();
    expect(ask).toHaveBeenCalledTimes(1);
    // the lists are not part of it: they were not changed
    expect(api.put).toHaveBeenLastCalledWith('/product-exports/3', { body: '{if', changed: 'abc', ignoreTemplateErrors: true });
    expect(page.dirty).toBe(false);
  });
});

// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Keyboard focus after saving a customer and after starting an import with a wrong name. No browser and no template, see
// voucherPage.test.ts; focus.test.ts checks where the functions put the focus.
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { h, ssrContextKey } from 'vue';
import { createMemoryHistory, createRouter, RouterView } from 'vue-router';
import { type AdminApiClient, ApiError } from '../src/api/client';
import customers from '../src/features/customers/module';
import transfer from '../src/features/emotion-transfer/module';
import { focusFirstError, focusIfDisabled } from '../src/focus';
import { i18n, loadModuleMessages } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';
import { createApp, TreeNode } from './support/nodeTree';

vi.mock('../src/focus', async (original) => ({ ...await original<object>(), focusFirstError: vi.fn(), focusIfDisabled: vi.fn() }));

const pages = import.meta.glob<string>(['../src/features/customers/CustomerDetailView.vue', '../src/features/emotion-transfer/EmotionImportPage.vue'], { query: '?raw', import: 'default', eager: true });
const invalid = (field: string, code: string): ApiError => new ApiError({ type: 'about:blank', title: 'Invalid', status: 422, errors: [{ field, code }] });

beforeEach(() => {
  setActivePinia(createPinia());
  i18n.global.locale.value = 'de';
  vi.clearAllMocks();
  vi.stubGlobal('window', { addEventListener: vi.fn(), removeEventListener: vi.fn() });
  vi.stubGlobal('document', { addEventListener: vi.fn(), removeEventListener: vi.fn(), activeElement: null });
});
afterEach(() => vi.unstubAllGlobals());

async function open<State>(module: 'customers' | 'emotion-transfer', address: string, api: object): Promise<State> {
  await loadModuleMessages(module);
  const session = useSessionStore();
  session.use(api as AdminApiClient);
  vi.spyOn(session, 'can').mockReturnValue(true);
  const router = createRouter({ history: createMemoryHistory(), routes: (module === 'customers' ? customers : transfer).routes });
  await router.push(address);
  const app = createApp({ render: () => h(RouterView) });
  app.config.warnHandler = () => undefined;
  app.provide(ssrContextKey, {});
  app.use(router).use(i18n).mount(new TreeNode('root'));

  const instance = (): { setupState: State } | undefined => router.currentRoute.value.matched[0]?.instances.default?.$ as unknown as { setupState: State } | undefined;
  await vi.waitFor(() => expect(instance()).toBeDefined());

  return instance()!.setupState;
}

describe('customer', () => {
  const customer = {
    id: 5, number: '20005', email: 'a@example.org', active: true, guest: false, customerGroupKey: 'EK', languageShopId: 1, salutation: 'mr', title: null, firstname: 'A', lastname: 'B',
    birthday: null, internalComment: '', newsletter: false, changed: null, stats: { orderCount: 0, amount: 0, paymentFailureAmount: 0 }, streams: [], paymentId: 1, paymentData: [], attributes: {}, canLoginAs: false,
  };
  const options = { customerGroups: [], shops: [], countries: [], salutations: [], payments: [], paymentSettings: {}, settings: {}, attributes: { fields: [], unsupported: [] } };
  interface State { customer: object | null; loading: boolean; password: string; edit: { firstname: string }; message: { type: string } | null; save: () => Promise<void> }

  it('puts the focus on the message after saving, and on the field after an error', async () => {
    const put = vi.fn().mockResolvedValueOnce(customer).mockRejectedValueOnce(invalid('email', 'invalid'));
    const page = await open<State>('customers', '/customers/5', { get: async (path: string) => (path === '/customers/form-options' ? options : customer), put });
    await vi.waitFor(() => expect([page.customer !== null, page.loading]).toEqual([true, false]));

    page.edit.firstname = 'C';
    await page.save();
    expect(page.message?.type).toBe('success');
    expect([vi.mocked(focusIfDisabled).mock.calls.length, vi.mocked(focusFirstError).mock.calls.length]).toEqual([1, 0]);

    page.edit.firstname = 'D';
    await page.save();
    expect([vi.mocked(focusIfDisabled).mock.calls.length, vi.mocked(focusFirstError).mock.calls.length]).toEqual([1, 1]);

    page.password = 'only once';
    await page.save();
    expect(put).toHaveBeenCalledTimes(2);
    expect(focusFirstError).toHaveBeenCalledTimes(2);
    expect(pages['../src/features/customers/CustomerDetailView.vue']).toMatch(/<v-alert v-if="message" ref="messageBox" tabindex="-1"/);
  });
});

describe('import of a shopping world', () => {
  interface State { run: object | null; target: { name: string }; busy: string | null; start: () => Promise<void> }

  it('puts the focus on the name if it is missing or refused', async () => {
    const post = vi.fn().mockRejectedValue(invalid('name', 'characters'));
    const run = { id: 3, status: 'checked', startable: true, name: 'World', fileName: 'a.zip', landingPage: false, warnings: [], plugins: [], shops: [], translations: [], elementCount: 1, assetCount: 0, components: null };
    const page = await open<State>('emotion-transfer', '/emotion-import?id=3', { get: async () => run, post, delete: async () => undefined });
    await vi.waitFor(() => expect([page.run !== null, page.busy]).toEqual([true, null]));

    page.target.name = ' ';
    await page.start();
    expect(post).not.toHaveBeenCalled();
    expect(focusFirstError).toHaveBeenCalledTimes(1);

    page.target.name = 'World';
    await page.start();
    expect(post).toHaveBeenCalledTimes(1);
    expect(focusFirstError).toHaveBeenCalledTimes(2);
    expect(pages['../src/features/emotion-transfer/EmotionImportPage.vue']).toContain('ref="form" tag="form"');
  });
});

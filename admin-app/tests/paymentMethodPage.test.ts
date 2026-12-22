// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Page of a payment method: asks before it applies everywhere, and saves only after a yes. No browser and no template,
// see taxesCustomerGroupsPages.test.ts; the test uses the state of setup().
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createRenderer, h, ssrContextKey } from 'vue';
import { createMemoryHistory, createRouter, RouterView } from 'vue-router';
import { type AdminApiClient, ApiError } from '../src/api/client';
import module from '../src/features/payment-methods/module';
import type { PaymentEdit } from '../src/features/payment-methods/payment';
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

interface PageState {
  data: object | null;
  edit: PaymentEdit;
  dirty: boolean;
  submit: () => Promise<void>;
}

const METHOD = {
  id: 5, name: 'invoice', description: 'Rechnung', additionalDescription: '', active: true, position: 1, esdActive: false, mobileInactive: false, surcharge: 0, debitPercent: 0,
  countryIds: [2], shopIds: [], countrySurcharges: [], class: '', template: '', table: '', embedIFrame: '', owner: 'own', plugin: null, action: '', lockedFields: [], deletable: true,
  fallbackShops: [], shippingMethods: { count: 1, examples: ['Standard'] }, riskRuleCount: 0, currency: 'EUR', attributes: {}, changed: 'v1',
};

beforeEach(async () => {
  setActivePinia(createPinia());
  i18n.global.locale.value = 'de';
  await loadModuleMessages('payment-methods');
  ask.mockReset();
  vi.stubGlobal('window', { addEventListener: vi.fn(), removeEventListener: vi.fn() });
});
afterEach(() => vi.unstubAllGlobals());

describe('removing the last country', () => {
  it('saves only after the user has agreed', async () => {
    const put = vi.fn(async (_path: string, body: Record<string, unknown>) => {
      if (body.confirmed !== true) {
        throw new ApiError({ status: 409, code: 'confirm_changes', consequences: [{ type: 'all_countries', effect: 'check', count: 1, examples: [] }] } as never);
      }

      return { ...METHOD, countryIds: [], changed: 'v2' };
    });
    useSessionStore().use({ get: vi.fn().mockResolvedValue(METHOD), put } as unknown as AdminApiClient);
    const router = createRouter({ history: createMemoryHistory(), routes: module.routes });
    await router.push('/payment-methods/5');
    const app = createApp({ render: () => h(RouterView) });
    app.config.warnHandler = () => undefined;
    app.provide(ssrContextKey, {});
    app.use(router).use(i18n).mount(element());
    const state = (): PageState => (router.currentRoute.value.matched[0]?.instances.default?.$ as unknown as { setupState: PageState }).setupState;
    await vi.waitFor(() => expect(state().data).not.toBeNull());

    // a choice without a country is not sent at all
    state().edit.countryIds = [];
    await state().submit();
    expect(put).not.toHaveBeenCalled();

    state().edit.limitCountries = false;
    ask.mockResolvedValueOnce(false);
    await state().submit();
    expect(ask.mock.calls[0]?.[0].text).toContain('in allen Ländern');
    expect(put).toHaveBeenCalledTimes(1);
    expect(state().dirty).toBe(true);

    ask.mockResolvedValueOnce(true);
    await state().submit();
    expect(put).toHaveBeenLastCalledWith('/payment-methods/5', expect.objectContaining({ countryIds: [], confirmed: true, changed: 'v1' }));
    expect(state().dirty).toBe(false);
    app.unmount();
  });
});

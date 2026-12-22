// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Page of a shipping method: asks before customers lose their shipping method and before the cost table is emptied, and
// shows hidden SQL only as a hint. No browser and no template,
// see taxesCustomerGroupsPages.test.ts; the test uses the state of setup().
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createRenderer, h, ssrContextKey } from 'vue';
import { createMemoryHistory, createRouter, RouterView } from 'vue-router';
import { type AdminApiClient, ApiError } from '../src/api/client';
import module from '../src/features/shipping-methods/module';
import type { ShippingEdit } from '../src/features/shipping-methods/shipping';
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
  edit: ShippingEdit;
  dirty: boolean;
  summary: string[];
  submit: () => Promise<void>;
  changeCalculation: (calculation: number) => Promise<void>;
  remove: (methods: Array<{ id: number; name: string }>) => Promise<void>;
}

const METHOD = {
  id: 9, name: 'Standard', description: '', comment: '', statusLink: '', active: true, position: 1, type: 0, calculation: 0, surchargeCalculation: 0, taxId: null, shippingFreeFrom: null,
  shopId: null, customerGroupId: null, countryIds: [2], paymentIds: [5], categoryIds: [], holidayIds: [], bindShippingFree: 0, bindInStock: 0, bindLastStock: false, timeFrom: null, timeTo: null,
  weekdayFrom: null, weekdayTo: null, weightFrom: null, weightTo: null, priceFrom: null, priceTo: null, costs: [{ from: 0, to: null, value: 4.9, factor: 0 }],
  bindSql: null, calculationSql: null, hasBindSql: true, hasCalculationSql: false, sqlEditable: false, shopMissing: false, customerGroupMissing: false, currency: 'EUR', attributes: {}, changed: 'v1',
};
const refused = (): ApiError => new ApiError({ status: 409, code: 'confirm_changes', consequences: [{ type: 'countries_without_shipping', effect: 'check', count: 1, examples: ['Deutschland'] }] } as never);

async function open(client: Record<string, unknown>): Promise<() => PageState> {
  useSessionStore().use({ get: vi.fn(async (path: string) => (path.startsWith('/usages/') ? { data: [{ id: 9, usages: [], suggestion: null, forceable: true }] } : METHOD)), ...client } as unknown as AdminApiClient);
  const router = createRouter({ history: createMemoryHistory(), routes: module.routes });
  await router.push('/shipping-methods/9');
  const app = createApp({ render: () => h(RouterView) });
  app.config.warnHandler = () => undefined;
  app.provide(ssrContextKey, {});
  app.use(router).use(i18n).mount(element());
  const instance = router.currentRoute.value.matched[0]?.instances.default?.$ as unknown as { setupState: PageState };
  await vi.waitFor(() => expect(instance.setupState.data).not.toBeNull());

  return () => instance.setupState;
}

beforeEach(async () => {
  setActivePinia(createPinia());
  i18n.global.locale.value = 'de';
  await loadModuleMessages('shipping-methods');
  ask.mockReset();
  vi.stubGlobal('window', { addEventListener: vi.fn(), removeEventListener: vi.fn() });
});
afterEach(() => vi.unstubAllGlobals());

describe('page of a shipping method', () => {
  it('saves a country less only after the user has agreed', async () => {
    const put = vi.fn(async (_path: string, body: Record<string, unknown>) => {
      if (body.confirmed !== true) {
        throw refused();
      }

      return { ...METHOD, countryIds: [], changed: 'v2' };
    });
    const state = await open({ put });
    expect(state().summary.join(' ')).toContain('eigene SQL-Bedingung');

    state().edit.countryIds = [];
    expect(state().summary.join(' ')).toContain('nie');
    ask.mockResolvedValueOnce(false);
    await state().submit();
    expect(ask.mock.calls[0]?.[0].text).toContain('Deutschland');
    expect(put).toHaveBeenCalledTimes(1);
    expect(state().dirty).toBe(true);

    ask.mockResolvedValueOnce(true);
    await state().submit();
    // the SQL the user may not see is never sent
    expect(put).toHaveBeenLastCalledWith('/shipping-methods/9', { countryIds: [], confirmed: true, changed: 'v1' });
    expect(state().dirty).toBe(false);
  });

  it('empties the cost table only after a yes', async () => {
    const state = await open({});
    ask.mockResolvedValueOnce(false);
    await state().changeCalculation(1);
    expect([state().edit.calculation, state().edit.costs[0]?.value]).toEqual([0, '4,90']);

    ask.mockResolvedValueOnce(true);
    await state().changeCalculation(1);
    expect([state().edit.calculation, state().edit.costs]).toEqual([1, [{ from: '0,00', value: '0,00', factor: '0,00' }]]);
    // nothing is lost by going back
    await state().changeCalculation(0);
    expect([ask.mock.calls.length, state().dirty]).toEqual([2, false]);
  });

  it('asks a second time before deleting the last shipping method of a country', async () => {
    const remove = vi.fn(async (path: string) => {
      if (!path.includes('confirmed=1')) {
        throw refused();
      }
    });
    const state = await open({ delete: remove });
    ask.mockResolvedValueOnce(true).mockResolvedValueOnce(false);
    await state().remove([{ id: 9, name: 'Standard' }]);
    expect(remove.mock.calls).toEqual([['/shipping-methods/9']]);

    ask.mockResolvedValue(true);
    await state().remove([{ id: 9, name: 'Standard' }]);
    expect(remove).toHaveBeenLastCalledWith('/shipping-methods/9?confirmed=1');
  });
});

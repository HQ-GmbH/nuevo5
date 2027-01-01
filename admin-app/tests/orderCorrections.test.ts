// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Dialog for cancellations and credit notes over parts of an invoice; used through the state of setup(), without a browser.
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { type Component, type ComponentInternalInstance, createRenderer, h, nextTick, ssrContextKey } from 'vue';
import { type AdminApiClient, ApiError } from '../src/api/client';
import type { CorrectionInvoice, CorrectionOverview, CorrectionPosition } from '../src/api/types/orders';
import { blockedProblem, correctionPositions, correctionProblem, entryError, everythingOpen, hasEntries, withdrawalEntries } from '../src/features/orders/corrections';
import OrderCorrectionDialog from '../src/features/orders/OrderCorrectionDialog.vue';
import { documentCreateError } from '../src/features/orders/orders';
import { i18n, loadModuleMessages, loadSharedMessages } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';

vi.mock('../src/composables/confirm', () => ({ useConfirm: () => () => Promise.resolve(true) }));
vi.mock('vuetify', async (original) => ({ ...(await original<object>()), useDisplay: () => ({ smAndDown: false }) }));

const element = (): object => ({ getRootNode: () => null });
const { createApp } = createRenderer<object, object>({
  createElement: element, createText: element, createComment: element, setText: () => undefined, setElementText: () => undefined,
  insert: () => undefined, remove: () => undefined, parentNode: element, nextSibling: () => null, patchProp: () => undefined,
});

interface State {
  entries: Record<number, string>;
  overview: CorrectionOverview | null;
  message: string | null;
  prefilled: string | null;
  typeId: number | null;
  ready: boolean;
  wholeOnly: boolean;
  decimals: (amount: number) => string;
  takeAll: () => void;
  create: () => Promise<void>;
}
const created = vi.fn();
const closed = vi.fn();
function mount(): State {
  let instance: ComponentInternalInstance | null = null;
  const props = { orderId: 7, currency: 'EUR', modelValue: true, onCreated: created, 'onUpdate:modelValue': closed };
  const app = createApp({ render: () => h(OrderCorrectionDialog as Component, { ...props, onVnodeMounted: (node: { component: ComponentInternalInstance | null }) => { instance = node.component; } }) });
  app.config.warnHandler = () => undefined;
  app.provide(ssrContextKey, {});
  app.use(i18n).mount(element());

  return (instance as unknown as { setupState: State }).setupState;
}

const position = (changes: Partial<CorrectionPosition>): CorrectionPosition => ({ position: 1, kind: 'product', number: 'SW1', name: 'Becher', taxRate: 19, quantity: 3, unitPrice: 19.99, amount: 59.97, openQuantity: 2, openAmount: 39.98, ...changes });
const voucher = position({ position: 2, kind: 'discount', quantity: 1, unitPrice: -10, amount: -10, openQuantity: 1, openAmount: -7.54 });
const shipping = position({ position: 3, kind: 'shipping', quantity: 1, unitPrice: 4.9, amount: 4.9, openQuantity: 1, openAmount: 4.9 });
const invoice = (changes: Partial<CorrectionInvoice> = {}): CorrectionInvoice => ({
  id: 5, number: '20005', date: '2027-01-02', amount: 54.87, currency: 'EUR', net: false, derived: false, problem: null, open: true, openAmount: 37.34, state: 'abc', corrections: [], positions: [position({}), voucher, shipping], ...changes,
});
const overview = (changes: Partial<CorrectionOverview> = {}): CorrectionOverview => ({
  invoices: [invoice()], withdrawals: [], types: [{ id: 4, key: 'cancellation', name: 'Stornorechnung', nextNumber: '12' }, { id: 3, key: 'credit', name: 'Gutschrift', nextNumber: '8' }], ...changes,
});
const withdrawal = { id: 1, receivedAt: '2027-01-03 10:00:00', scope: '', everything: false, invoices: [{ invoiceId: 5, positions: [{ position: 1, quantity: 1 }] }] };
const proposal = { positions: [{ position: 1, quantity: 1, amount: 19.99 }, { position: 2, quantity: 1, amount: -2.46 }], net: 14.73, gross: 17.53, taxes: [{ rate: 19, net: 14.73, tax: 2.8 }], left: 19.81 };
const refused = (status: number, code?: string): ApiError => new ApiError({ type: 'about:blank', title: '', status, code });
const wait = (ms = 0): Promise<void> => new Promise((resolve) => setTimeout(resolve, ms));

const get = vi.fn();
const post = vi.fn();
beforeEach(async () => {
  setActivePinia(createPinia());
  i18n.global.locale.value = 'de';
  await loadSharedMessages();
  await loadModuleMessages('orders');
  get.mockReset().mockResolvedValue(overview());
  post.mockReset().mockResolvedValue(proposal);
  created.mockReset();
  closed.mockReset();
  useSessionStore().use({ get, post } as unknown as AdminApiClient);
});

describe('entries', () => {
  it('stay within what is left', () => {
    expect(entryError(position({}), '2')).toBeNull();
    expect(entryError(position({}), '')).toBeNull();
    expect(entryError(position({}), '3')).toBe('exceeds');
    expect(entryError(position({}), '-1')).toBe('exceeds');
    expect(entryError(position({}), '1.5')).toBe('whole');
    expect(entryError(position({}), 'x')).toBe('whole');
    expect(entryError(voucher, '-7.54')).toBeNull();
    expect(entryError(voucher, '-7,55')).toBe('exceeds');
    expect(entryError(voucher, '1')).toBe('exceeds');
    expect(entryError(shipping, '4.9')).toBeNull();
    expect(entryError(shipping, '1.234')).toBe('decimals');
  });

  it('are sent as quantity or amount; an empty amount is left to the proposal', () => {
    expect(correctionPositions(invoice(), { 1: '1', 2: '', 3: '0' })).toEqual([{ position: 1, quantity: 1 }, { position: 3, amount: 0 }]);
    expect(correctionPositions(invoice(), everythingOpen(invoice()))).toEqual([{ position: 1, quantity: 2 }, { position: 2, amount: -7.54 }, { position: 3, amount: 4.9 }]);
    expect(hasEntries(invoice(), { 1: '0', 3: '0' })).toBe(false);
    expect(hasEntries(invoice(), { 3: '1' })).toBe(true);
  });

  it('come from the newest withdrawal that names articles of the invoice', () => {
    expect(withdrawalEntries(overview(), 5)).toBeNull();
    expect(withdrawalEntries(overview({ withdrawals: [{ ...withdrawal, invoices: [{ invoiceId: 5, positions: [] }] }, withdrawal] }), 5)).toEqual({ receivedAt: '2027-01-03 10:00:00', entries: { 1: '1' } });
  });

  it('problems have a text', () => {
    expect(correctionProblem({ type: '', title: '', status: 409, code: 'correction_changed' })).toBe('orderCorrection.problem.changed');
    expect(correctionProblem({ type: '', title: '', status: 403 })).toBe('order.forbidden');
    expect(correctionProblem(null)).toBe('orderCorrection.problem.failed');
    expect(documentCreateError({ type: '', title: '', status: 422, code: 'correction_positions_unknown' }, 'credit').key).toBe('orderCorrection.problem.positionsUnknown');
    expect(documentCreateError({ type: '', title: '', status: 422, code: 'correction_invoice_missing' }, 'cancellation').key).toBe('orderCorrection.problem.invoiceMissing');
    expect(documentCreateError({ type: '', title: '', status: 422, code: 'correction_negative_amount' }, 'invoice').key).toBe('orderCorrection.problem.negativeAmount');
    expect(correctionProblem({ type: '', title: '', status: 422, code: 'correction_corrections_changed' })).toBe('orderCorrection.problem.correctionsChanged');
    expect(['positions_unknown', 'positions_changed', 'corrections_changed'].map((problem) => blockedProblem(problem as CorrectionInvoice['problem'])))
      .toEqual(['positionsUnknown', 'positionsChanged', 'correctionsChanged'].map((key) => `orderCorrection.problem.${key}`));
    expect(documentCreateError({ type: '', title: '', status: 409, code: 'accounting_document_exists', documents: ['8'] }, 'credit').key).toBe('orderDocument.correctionExists');
  });
});

describe('dialog', () => {
  it('fills in the withdrawal, asks for the amounts and creates the document once', async () => {
    get.mockResolvedValue(overview({ withdrawals: [withdrawal] }));
    const state = mount();
    await wait();
    expect(state.entries).toEqual({ 1: '1' });
    expect(state.prefilled).toBe('2027-01-03 10:00:00');
    expect(state.ready).toBe(false);
    await wait(350);
    expect(post).toHaveBeenLastCalledWith('/orders/7/corrections/proposal', { invoiceId: 5, state: 'abc', positions: [{ position: 1, quantity: 1 }] });
    expect(state.ready).toBe(true);

    let finish: (value: unknown) => void = () => undefined;
    post.mockReset().mockImplementation(() => new Promise((resolve) => { finish = resolve; }));
    const first = state.create();
    const second = state.create();
    finish({ document: { id: 9 }, items: [] });
    await Promise.all([first, second]);
    expect(post).toHaveBeenCalledTimes(1);
    expect(post.mock.calls[0]?.[0]).toBe('/orders/7/corrections');
    expect(post.mock.calls[0]?.[1]).toMatchObject({ typeId: 4, invoiceId: 5, state: 'abc', positions: [{ position: 1, quantity: 1 }] });
    expect(created).toHaveBeenCalledWith({ id: 9 }, []);
    expect(closed).toHaveBeenCalledWith(false);
  });

  it('shows the proposed amounts with the separator of the language', async () => {
    const state = mount();
    await wait();
    expect(state.decimals(-2)).toBe('-2,00');
    i18n.global.locale.value = 'en';
    expect(state.decimals(-1234.5)).toBe('-1234.50');
  });

  it('sends everything that is left as such', async () => {
    const state = mount();
    await wait();
    state.takeAll();
    await wait(350);
    post.mockResolvedValue({ document: null, items: [] });
    await state.create();
    expect(post).toHaveBeenLastCalledWith('/orders/7/corrections', expect.objectContaining({ everything: true, positions: [] }));
  });

  it('loads again if another document was created meanwhile', async () => {
    const state = mount();
    await wait();
    state.entries = { 1: '1' };
    await wait(350);
    post.mockReset().mockRejectedValue(refused(409, 'correction_changed'));
    await state.create();
    await nextTick();
    expect(get).toHaveBeenCalledTimes(2);
    expect(state.message).toContain('inzwischen ein weiterer Beleg');
    expect(state.entries).toEqual({});
    expect(created).not.toHaveBeenCalled();
  });

  it.each(['positions_unknown', 'positions_changed', 'corrections_changed'] as const)('creates nothing for an invoice with the problem %s', async (problem) => {
    get.mockResolvedValue(overview({ invoices: [invoice({ problem, positions: [] })] }));
    const state = mount();
    await wait(350);
    expect([state.wholeOnly, state.ready]).toEqual([false, false]);
    expect(post).not.toHaveBeenCalled();
  });

  it('offers only the whole of an invoice whose positions do not add up', async () => {
    get.mockResolvedValue(overview({ invoices: [invoice({ problem: 'whole_only', positions: [] })] }));
    const state = mount();
    await wait();
    expect([state.wholeOnly, state.ready]).toEqual([true, true]);
    post.mockReset().mockResolvedValue({ document: null, items: [] });
    await state.create();
    expect(post.mock.calls[0]).toEqual(['/orders/7/documents', expect.objectContaining({ typeId: 4, invoiceNumber: '20005', taxFree: false })]);
  });
});

// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Pages of cancelled orders. The tests have no browser: pages are rendered as HTML with plain elements instead of the
// components of Vuetify, dialogs are used through the state of setup().
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { type Component, type ComponentInternalInstance, type VNode, createRenderer, createSSRApp, defineComponent, h, nextTick, ssrContextKey } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { createMemoryHistory, createRouter, RouterView } from 'vue-router';
import { type AdminApiClient, ApiError, type Problem } from '../src/api/client';
import type { CancelledOrderDetail, ContactVoucher } from '../src/api/types/cancelled-orders';
import type { Shop } from '../src/api/types/common';
import type { ConfirmQuestion } from '../src/composables/confirm';
import { contactError, convertError, customerName, shopName, tabOf, voucherTitle } from '../src/features/cancelled-orders/cancelledOrders';
import CancelledOrderList from '../src/features/cancelled-orders/CancelledOrderList.vue';
import ContactDialog from '../src/features/cancelled-orders/ContactDialog.vue';
import ConvertDialog from '../src/features/cancelled-orders/ConvertDialog.vue';
import module from '../src/features/cancelled-orders/module';
import { i18n, loadModuleMessages, loadSharedMessages } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';
import { withoutComments } from './withoutComments';

const ask = vi.hoisted(() => vi.fn());
vi.mock('../src/composables/confirm', () => ({ useConfirm: () => ask }));

/** Shows nothing */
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

/** Mounts a component; returns what it offers to its template. */
function mount<T>(component: Component, props: Record<string, unknown>): T {
  let instance: ComponentInternalInstance | null = null;
  const app = createApp({ render: () => h(component, { ...props, onVnodeMounted: (node: { component: ComponentInternalInstance | null }) => { instance = node.component; } }) });
  app.config.warnHandler = () => undefined;
  app.provide(ssrContextKey, {});
  app.use(i18n).use(router()).mount(element());

  return (instance as unknown as { setupState: T }).setupState;
}

const plain = (tag: string): Component => defineComponent((_, { slots }) => () => h(tag, [slots.prepend?.(), slots.default?.(), slots.append?.()]));
function router(): ReturnType<typeof createRouter> {
  const page = (path: string, name: string): { path: string; name: string; component: Component } => ({ path, name, component: plain('div') });
  return createRouter({ history: createMemoryHistory(), routes: [...module.routes, page('/orders/:id', 'order'), page('/customers/:id', 'customer'), page('/articles/:id', 'article'), page('/vouchers', 'vouchers'), page('/mail-templates', 'mail-templates'), page('/legacy/:id', 'legacy')] });
}

async function page(path: string, content: () => VNode = () => h(RouterView)): Promise<string> {
  const pages = router();
  await pages.push(path);
  const app = createSSRApp({ render: content });
  // The page asks the server while it is set up; the answer is there before it is rendered
  app.mixin({ serverPrefetch: () => new Promise((resolve) => setTimeout(resolve)) });
  for (const [name, tag] of Object.entries({ VCard: 'div', VCardTitle: 'h2', VCardText: 'div', VCardActions: 'div', VCheckbox: 'input', VAlert: 'div', VBtn: 'button', VBtnToggle: 'div', VSelect: 'select', VTextField: 'input', VMenu: 'div', VList: 'ul', VListItem: 'li', VSpacer: 'i', VProgressLinear: 'progress', VIcon: 'i', VChip: 'i', VTable: 'table', VTabs: 'div', VTab: 'button', VDataTableServer: 'table' })) {
    app.component(name, plain(tag));
  }
  // Closed dialogs show nothing
  app.component('VDialog', defineComponent({ props: { modelValue: Boolean }, setup: (props, { slots }) => () => (props.modelValue ? h('aside', slots.default?.()) : null) }));
  app.config.warnHandler = () => undefined;
  return withoutComments(await renderToString(app.use(i18n).use(pages))).replace(/ data-v-\w+(="")?/g, '').replace(/[\u00a0\u202f]/g, ' ');
}

const order = (changes: Partial<CancelledOrderDetail> = {}): CancelledOrderDetail => ({
  id: 5, orderTime: '2026-12-20 10:00:00', invoiceAmount: 119, currency: 'EUR', payment: { id: 5, name: 'Vorkasse' }, shop: { id: 1, name: 'Hauptshop' },
  customer: { id: 7, email: 'max@example.org', company: null, firstname: 'Max', lastname: 'Muster' }, positions: 1, transactionId: '', deviceType: 'mobile', contact: 'none', questionSent: false, voucherSent: false,
  shipping: 0, net: false, items: [{ id: 1, number: 'SW1', name: 'Becher', articleId: 3, quantity: 2, price: 59.5, total: 119 }], comment: '', customerComment: '', running: false,
  possibleContacts: ['question', 'voucher'], otherContactedOrders: 0, ...changes,
});
const voucher = (changes: Partial<ContactVoucher> = {}): ContactVoucher => ({ id: 4, name: 'Comeback', value: 10, percental: true, minimumCharge: 0, validFrom: null, validTo: null, free: true, ...changes });
const mail = { to: 'max@example.org', subject: 'Ihre Bestellung', fromMail: 'shop@example.org', fromName: 'Shop', text: 'Hallo', html: null, error: null, fixedDetails: [] as string[] };
const refused = (status: number, code?: string): ApiError => new ApiError({ type: 'about:blank', title: '', status, code });
const settled = async (): Promise<void> => {
  for (let i = 0; i < 6; i += 1) {
    await nextTick();
    await Promise.resolve();
  }
};

const get = vi.fn();
const post = vi.fn();
let rights: (resource: string, privilege: string) => boolean = () => true;

beforeEach(async () => {
  setActivePinia(createPinia());
  i18n.global.locale.value = 'de';
  await loadSharedMessages();
  await loadModuleMessages('cancelled-orders');
  rights = () => true;
  ask.mockReset().mockResolvedValue(true);
  get.mockReset().mockResolvedValue(order());
  post.mockReset().mockResolvedValue(mail);
  const session = useSessionStore();
  session.use({ get: (path: string) => (path === '/shops' ? Promise.resolve({ data: [] }) : get(path)), post } as unknown as AdminApiClient);
  vi.spyOn(session, 'can').mockImplementation((resource: string, privilege: string) => rights(resource, privilege));
});

describe('texts and tabs', () => {
  it('explains why converting failed', () => {
    const problem = (status: number, code?: string): Problem => ({ type: 'about:blank', title: '', status, code });
    expect(convertError({ ...problem(409, 'not_enough_stock'), numbers: ['SW1', 'SW2'] })).toEqual({ key: 'cancelledOrders.notEnoughStock', params: { numbers: 'SW1, SW2' } });
    expect(convertError(problem(409, 'customer_missing')).key).toBe('cancelledOrders.customerMissing');
    expect(convertError(problem(409, 'negative_amount')).key).toBe('cancelledOrders.negativeAmount');
    expect(convertError(problem(403)).key).toBe('cancelledOrders.forbidden');
    expect(convertError(problem(404)).key).toBe('cancelledOrders.gone');
    expect(convertError(null).key).toBe('cancelledOrders.convertFailed');
    expect(contactError(problem(502, 'send_failed'))).toBe('cancelledOrders.contact.error.send_failed');
    expect(contactError(problem(404))).toBe('cancelledOrders.gone');
    expect(contactError(problem(500))).toBeNull();
  });

  it('finds the tab of a report', () => {
    expect(tabOf('baskets-monthly')).toBe('baskets');
    expect(tabOf('exit-pages')).toBe('exits');
    expect(tabOf('month')).toBe('orders');
    expect(tabOf(undefined)).toBe('orders');
  });

  it('names the shop as everywhere in the backend', () => {
    const shop = (id: number, localeName: string, mainId: number | null = null): Shop => ({ id, name: 'Hauptshop', localeName, mainId } as Shop);
    const shops = [shop(1, 'Deutsch (Deutschland)'), shop(2, 'Englisch (Vereinigtes Königreich)', 1)];
    expect(shopName({ id: 1, name: 'Hauptshop' }, shops)).toBe('Hauptshop (Deutsch, Deutschland)');
    expect(shopName({ id: 2, name: 'Hauptshop' }, shops)).toBe('– Hauptshop (Englisch, Vereinigtes Königreich)');
    expect(shopName({ id: 9, name: 'Alt' }, shops)).toBe('Alt');
    expect(shopName(null, shops)).toBe('');
  });

  it('names customers and vouchers', () => {
    const customer = { id: 1, email: 'a@example.org', company: 'Muster GmbH', firstname: 'Max', lastname: 'Muster' };
    expect(customerName(customer)).toBe('Muster GmbH (Max Muster)');
    expect(customerName({ ...customer, company: null, firstname: '', lastname: '' })).toBe('a@example.org');
    expect(customerName(null)).toBe('');
    const title = (changes: Partial<ContactVoucher>): string => voucherTitle(voucher(changes), 'EUR', 'de', (key, values) => i18n.global.t(key, values ?? {})).replace(/[\u00a0\u202f]/g, ' ');
    expect(title({})).toBe('Comeback (10 %)');
    expect(title({ percental: false, validTo: '2027-01-31' })).toBe('Comeback (10,00 €, bis 31.01.2027)');
  });
});

describe('figures', () => {
  it('shows a report inside the page, with one heading and the step', async () => {
    get.mockImplementation(() => Promise.resolve({
      report: { name: 'baskets-daily', plugin: null, label: 'Warenkörbe', hint: '', note: null, group: 'visitors', shops: false, amounts: true, maxDays: 731, listed: false, searchable: true },
      from: '2026-12-01', to: '2026-12-02', shops: [], amount: 'gross', currency: 'EUR', columns: [], rows: [], totals: {}, sort: null, chart: null, drills: [], path: [], page: 1, limit: 25, total: 0,
    }));
    const html = await page('/orders/cancelled?report=baskets-daily&from=2026-12-01&to=2026-12-02');
    expect(get).toHaveBeenCalledWith('/reports/baskets-daily?from=2026-12-01&to=2026-12-02&amount=gross&page=1&limit=25&chart=1');
    expect(html.match(/<h1/g)).toHaveLength(1);
    expect(html).toContain('Je Monat');
    expect(html).toContain('type="search"');
    expect(html).toContain('CSV-Datei');
  });

  it('offers the export only with the right to export', async () => {
    get.mockResolvedValue({ data: [], columns: [], filters: [], meta: { total: 0, page: 1, limit: 25, next: null } });
    expect(await page('/orders/cancelled')).toContain('Exportieren</button>');
    rights = (resource, privilege) => !(resource === 'canceledorder' && privilege === 'export');
    expect(await page('/orders/cancelled')).not.toContain('Exportieren</button>');
  });
});

describe('one order', () => {
  it('shows what can be done', async () => {
    get.mockResolvedValue(order({ transactionId: 'TX1', running: true, otherContactedOrders: 2 }));
    const html = await page('/orders/cancelled/5');
    expect(get).toHaveBeenCalledWith('/orders/cancelled/5');
    expect(html).toContain('href="/articles/3"');
    expect(html).toContain('Smartphone');
    expect(html).toContain('Vielleicht bestellt der Kunde gerade noch');
    expect(html).toContain('zu 2 anderen abgebrochenen Bestellungen');
    expect(html).toContain('Werbung per E-Mail zugestimmt');
    expect(html).toContain('Nach dem Grund fragen');
    expect(html).toContain('In Bestellung umwandeln');
  });

  it('offers only what the role may do and what is still possible', async () => {
    rights = (resource, privilege) => resource === 'canceledorder' && privilege === 'read';
    expect(await page('/orders/cancelled/5')).not.toMatch(/Nach dem Grund fragen|Rabattcode senden|In Bestellung umwandeln|Löschen/);
    rights = () => true;
    get.mockResolvedValue(order({ contact: 'question', possibleContacts: ['voucher'] }));
    const html = await page('/orders/cancelled/5');
    expect(html).not.toContain('Nach dem Grund fragen');
    expect(html).toContain('Gutschein- oder Rabattcode senden');
  });

  it('says that an order is gone', async () => {
    get.mockRejectedValue(refused(404));
    expect(await page('/orders/cancelled/5')).toContain('gibt es nicht mehr');
  });
});

describe('dialogs', () => {
  interface Contact { voucherId: number | null; consent: boolean; ready: boolean; problem: string | null; send: () => Promise<void> }
  const contact = (type: 'question' | 'voucher', events: Record<string, unknown> = {}): Contact => mount<Contact>(ContactDialog, { order: order(), type, open: true, ...events });

  it('sends the question only with the confirmed consent', async () => {
    const onSent = vi.fn();
    const dialog = contact('question', { onSent });
    await settled();
    expect(post).toHaveBeenCalledWith('/orders/cancelled/5/contact/preview', { type: 'question' });
    expect(dialog.ready).toBe(false);
    await dialog.send();
    expect(post).toHaveBeenCalledTimes(1);
    dialog.consent = true;
    await Promise.all([dialog.send(), dialog.send()]);
    expect(post).toHaveBeenCalledTimes(2);
    expect(post).toHaveBeenLastCalledWith('/orders/cancelled/5/contact', { type: 'question', consent: true });
    expect(onSent).toHaveBeenCalledTimes(1);
  });

  it('chooses the only voucher and explains a refusal', async () => {
    get.mockResolvedValue({ data: [voucher()], currency: 'EUR' });
    const dialog = contact('voucher');
    await settled();
    expect(dialog.voucherId).toBe(4);
    expect(post).toHaveBeenCalledWith('/orders/cancelled/5/contact/preview', { type: 'voucher', voucherId: 4 });
    dialog.consent = true;
    post.mockRejectedValue(refused(502, 'send_failed'));
    await dialog.send();
    expect(dialog.problem).toContain('Mailserver');
  });

  it('points out what the template states whatever voucher is chosen', async () => {
    const html = (): Promise<string> => page('/vouchers', () => h(ContactDialog, { order: order(), type: 'question', open: true }));
    expect(await html()).not.toContain('feste Angaben');
    post.mockResolvedValue({ ...mail, fixedDetails: ['5,00 €', '2 Monate'] });
    const shown = await html();
    expect(shown).toContain('feste Angaben: 5,00 €, 2 Monate.');
    expect(shown).toContain('href="/mail-templates"');
    rights = (resource) => resource !== 'mail';
    expect(await html()).not.toContain('href="/mail-templates"');
    expect(i18n.global.t('cancelledOrders.contact.fixed.voucher', { details: '2 Monate' })).toContain('2 Monate. Sie richten sich nicht nach deiner Auswahl');
  });

  it('converts and reports the number', async () => {
    const onConverted = vi.fn();
    post.mockRejectedValueOnce(refused(409, 'customer_missing')).mockResolvedValueOnce({ id: 5, number: '20099' });
    const dialog = mount<{ convert: () => Promise<void>; problem: string | null }>(ConvertDialog, { order: order(), open: true, onConverted });
    await dialog.convert();
    expect(dialog.problem).toContain('Kundenkonto');
    expect(onConverted).not.toHaveBeenCalled();
    await dialog.convert();
    expect(post).toHaveBeenLastCalledWith('/orders/cancelled/5/convert', { refreshInStock: true });
    expect(onConverted).toHaveBeenCalledWith({ id: 5, number: '20099' });
  });

  it('asks before several orders are deleted', async () => {
    const list = mount<{ selected: unknown[]; message: { type: string; text: string } | null; deleteSelected: () => Promise<void> }>(CancelledOrderList, {});
    list.selected = Array.from({ length: 101 }, (_, index) => index + 1);
    ask.mockResolvedValueOnce(false);
    await list.deleteSelected();
    expect(post).not.toHaveBeenCalled();
    expect((ask.mock.calls[0]?.[0] as ConfirmQuestion).title).toContain('101 abgebrochene Bestellungen');
    post.mockResolvedValueOnce({ deleted: 99, kept: [7] }).mockResolvedValueOnce({ deleted: 1, kept: [] });
    await list.deleteSelected();
    expect(post).toHaveBeenCalledTimes(2);
    expect(list.message).toEqual({ type: 'warning', text: expect.stringContaining('Gelöscht: 100. Nicht gelöscht: 1') });
  });
});

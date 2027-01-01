// @vitest-environment client-templates
// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Tabs, cards and actions of plugins on the pages of customers, orders, articles and categories. No browser: the pages
// are drawn into plain objects, Vuetify's components stay elements with their properties.
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { type Component, h, onMounted, ref } from 'vue';
import { createMemoryHistory, createRouter, type Router, RouterView } from 'vue-router';
import type { CardKind, RecordKind } from '../../plugin-sdk/admin/index';
import { type AdminApiClient, ApiError } from '../src/api/client';
import { pageIsDirty } from '../src/dirtyPages';
import { clearRegistry, commit, emptyRegistration } from '../src/extensions/registry';
import type { Registration } from '../src/extensions/types';
import * as validate from '../src/extensions/validate';
import articles from '../src/features/articles/module';
import categories from '../src/features/categories/module';
import customers from '../src/features/customers/module';
import orders from '../src/features/orders/module';
import { i18n, loadModuleMessages } from '../src/i18n';
import '../src/components/HtmlEditor.vue';
import { missingRecord } from '../src/missingRecord';
import { useSessionStore } from '../src/stores/session';
import { createApp, page, TreeNode } from './support/nodeTree';
import { settled } from './support/settled';

const ask = vi.hoisted(() => vi.fn());
vi.mock('../src/composables/confirm', () => ({ useConfirm: () => ask }));
vi.mock('vuetify', () => ({ useDisplay: () => ({ xs: ref(false), smAndDown: ref(false), mobile: ref(false) }) }));

const address = { countries: [], salutations: [], settings: {} };
const attributes = { fields: [], unsupported: [] };
const customer = { id: 5, number: '20001', firstname: 'Max', lastname: 'Muster', email: 'max@example.com', active: true, customerGroupKey: 'EK', stats: { orderCount: 0, amount: 0, paymentFailureAmount: 0 }, streams: [], paymentData: [], attributes: {}, internalComment: '' };
const order = { id: 5, number: '20002', currency: 'EUR', currencyFactor: 1, invoiceAmount: 1, invoiceAmountNet: 1, shippingTaxes: [], orderStatus: { id: 0, name: 'Offen' }, paymentStatus: { id: 0, name: 'Offen' }, customer: { id: 1, deleted: false }, attributes: {}, trackingCode: '', comment: '', customerComment: '', internalComment: '', shop: null, languageShop: null, payment: null, dispatch: null, billingAddress: null, shippingAddress: null };
const article = { id: 5, name: 'Hemd', supplierId: 1, supplierName: 'Acme', taxId: 1, taxRate: 19, active: true, mainVariant: { id: 9, number: 'SW1' }, prices: [], priceWarnings: [], attributes: {}, hiddenForCustomerGroups: [], variantCount: 1, configurator: false, canSave: true, descriptionLong: '', template: '', pseudoSales: 0 };
const category = { id: 5, parentId: 3, name: 'Hemden', active: true, blog: false, path: [], childCount: 0, descendantCount: 0, articleCount: 0, mainCategoryOf: [], emotions: [], links: [], runId: null, copyRunId: null, attributes: {}, shopIds: [], blockedCustomerGroupIds: [] };

/** What the page shows; a second answer has another time of change */
const PAGES: Record<RecordKind, { module: typeof customers; record: Record<string, unknown>; answers: Record<string, unknown>; /** A field with input: its label */ field: string }> = {
  customer: { module: customers, record: customer, field: 'Vorname', answers: { '/customers/form-options': { ...address, customerGroups: [], shops: [], payments: [], paymentSettings: {}, attributes } } },
  order: { module: orders as unknown as typeof customers, record: order, field: 'Interner Kommentar', answers: { '/orders/form-options': { ...address, attributes: { billingAddress: attributes, shippingAddress: attributes } }, '/attributes/s_order_attributes': attributes } },
  article: { module: articles as unknown as typeof customers, record: article, field: 'Artikelname', answers: { '/articles/form-options': { suppliers: [{ id: 1, name: 'Acme' }], taxes: [{ id: 1, name: '19 %', rate: 19 }], customerGroups: [], priceGroups: [], units: [], templates: [], numberSuggestion: null, attributes, classicModuleId: null } } },
  category: { module: categories as unknown as typeof customers, record: category, field: 'Bezeichnung *', answers: { '/categories/form-options': { templates: [], boxLayouts: [], customerGroups: [] } } },
};
const KINDS = Object.keys(PAGES) as RecordKind[];
// Compiling these pages takes several seconds if other tests run as well. Done here, no test has to wait for it.
for (const { module } of Object.values(PAGES)) {
  await Promise.all(module.routes.map(({ component }) => (component as () => Promise<unknown>)()));
}
const owner = { plugin: 'AcmeSize', label: 'Größenberater', prefix: 'acme-size' };

/** Address of the list, also the name of the module */
const path = (kind: RecordKind): string => (kind === 'category' ? '/categories' : `/${kind}s`);

let changed = 1;
let server: Record<string, unknown> = {};
let close = (): void => undefined;
let events: { emit: (name: string, ...values: unknown[]) => void; props: Record<string, unknown> } | null = null;
let mounted = 0;

/** A part of a plugin with a field of its own */
const Part: Component = {
  props: ['recordId', 'changed', 'readonly'],
  emits: ['saved', 'reload', 'dirty'],
  setup(props: Record<string, unknown>, { emit }: { emit: (name: string, ...values: unknown[]) => void }) {
    const typed = ref('');
    onMounted(() => { mounted += 1; });
    events = { emit, props };
    return () => h('plugin-part', { typed: typed.value, onClick: () => { typed.value = 'mine'; emit('dirty', true); } });
  },
};
const load = () => Promise.resolve({ default: Part });

function plugin(kind: RecordKind, add: { tab?: boolean; cards?: boolean; run?: (target: { id: number }) => unknown }): void {
  const registration: Registration = emptyRegistration();
  if (add.tab) {
    registration.tabs.push(validate.tab(kind, { name: 'sizes', title: 'title', component: load }, owner, []));
  }
  if (add.cards) {
    for (const position of ['main', 'side'] as const) {
      registration.cards.push(validate.card(kind as CardKind, { name: position, title: position, position, component: load }, owner, registration));
    }
  }
  if (add.run) {
    registration.actions.push(validate.action({ place: 'record', on: kind, name: 'clear', label: 'clear', run: add.run } as never, owner, registration));
  }
  commit(registration);
}

async function open(kind: RecordKind, address_ = `${path(kind)}/5`): Promise<{ root: TreeNode; router: Router; field: () => TreeNode; type: (value: string) => Promise<void> }> {
  const { module, field } = PAGES[kind];
  await loadModuleMessages(path(kind).slice(1));
  const router = createRouter({ history: createMemoryHistory(), routes: [...module.routes, { path: '/:rest(.*)*', name: 'other', component: { render: () => null } }] as never });
  await router.push(address_);
  const app = createApp({ render: () => h('app-page', [h(RouterView)]) });
  app.config.warnHandler = () => undefined;
  app.config.errorHandler = () => undefined;
  // the content of a menu is drawn at once
  app.component('v-menu', { setup: (_props: object, { slots }: { slots: Record<string, ((given: object) => unknown) | undefined> }) => () => h('v-menu', [slots.activator?.({ props: {} }), slots.default?.({})] as never) });
  const root = new TreeNode('root');
  app.use(router).use(i18n).mount(root);
  close = () => app.unmount();
  const found = (): TreeNode => ['v-text-field', 'v-textarea'].flatMap((tag) => root.all(tag)).find((node) => node.props.label === field) ?? new TreeNode('missing');
  await settled();
  expect(found().tag).not.toBe('missing');
  return { root, router, field: found, type: async (value) => { (found().props['onUpdate:modelValue'] as (value: string) => void)(value); await settled(); } };
}
/** Whether the element and everything around it is shown (v-show) */
const shown = (node: TreeNode | null): boolean => node === null || (node.style.display !== 'none' && shown(node.parentNode));
const tabs = (root: TreeNode): TreeNode | undefined => root.all('v-tabs').find((node) => node.all('v-tab').some((tab) => tab.props.value === 'acme-size.sizes'));
const select = async (root: TreeNode, key: string): Promise<void> => { (tabs(root)?.props['onUpdate:modelValue'] as (key: string) => void)(key); await settled(); };

beforeEach(() => {
  setActivePinia(createPinia());
  [changed, mounted, events] = [1, 0, null];
  ask.mockReset();
  vi.stubGlobal('document', Object.assign(page, { addEventListener: () => undefined, removeEventListener: () => undefined, querySelector: () => null, getElementById: () => null }));
  vi.stubGlobal('window', { addEventListener: () => undefined, removeEventListener: () => undefined });
  vi.spyOn(console, 'error').mockImplementation(() => undefined);
  vi.spyOn(console, 'warn').mockImplementation(() => undefined);
  const get = (address_: string): Promise<unknown> => {
    for (const kind of KINDS) {
      const { record, answers } = PAGES[kind];
      if (address_ in answers) {
        return Promise.resolve(answers[address_]);
      }
      if (address_ === `${path(kind)}/5`) {
        return Promise.resolve({ ...record, changed: `t${changed}`, ...server });
      }
    }
    return Promise.reject(address_.endsWith('/99999') ? new ApiError({ type: 'about:blank', title: 'Not Found', status: 404 }, address_) : new Error(`no answer for ${address_}`));
  };
  server = {};
  useSessionStore().use({ get, post: get, put: get } as unknown as AdminApiClient);
  i18n.global.locale.value = 'de';
  i18n.global.mergeLocaleMessage('de', { plugin: { 'acme-size': { title: 'Größen', main: 'Links', side: 'Rechts', clear: 'Leeren', cleared: 'Geleert' } } } as never);
});
afterEach(() => {
  close();
  missingRecord.value = null;
  clearRegistry();
  vi.restoreAllMocks();
  vi.unstubAllGlobals();
});

describe.each(KINDS)('page of a record that does not exist (%s)', (kind) => {
  it('is reported, and is no new record with unsaved input', async () => {
    const { root, router } = await open(kind);
    expect(missingRecord.value).toBe(null);
    await router.push(`${path(kind)}/99999`);
    await settled();
    expect(missingRecord.value).toBe(`${path(kind)}/99999`);
    expect(pageIsDirty.value).toBe(false);
    expect(root.all('h1')[0]?.text).not.toMatch(/^Neue|anlegen$/);
  });
});

describe.each(KINDS)('page of a record (%s)', (kind) => {
  it('is the same as before without plugins', async () => {
    const { root } = await open(kind);
    expect(tabs(root)).toBeUndefined();
    expect(root.text).not.toMatch(/Übersicht\b.*Größen|Größenberater/);
    expect(root.all('v-btn').filter((node) => node.text === 'Weitere Aktionen')).toEqual([]);
    expect(root.all('div').filter((node) => node.props.role === 'tabpanel')).toEqual([]);
  });

  it('keeps the input of the page and of the tab when the tab changes', async () => {
    plugin(kind, { tab: true });
    const { root, router, field, type } = await open(kind);
    await type('Neuer Text');
    const before = field();
    await select(root, 'acme-size.sizes');
    expect([router.currentRoute.value.query.tab, shown(before), mounted]).toEqual(['acme-size.sizes', false, 1]);
    expect(events?.props).toEqual({ recordId: 5, changed: 't1', readonly: false });
    root.all('plugin-part')[0]!.click();
    await settled();
    await select(root, kind === 'category' ? 'master' : 'overview');
    // the same field, not a new one with the same text
    expect([router.currentRoute.value.query.tab, shown(before), field() === before, field().props.modelValue]).toEqual([undefined, true, true, 'Neuer Text']);
    expect(tabs(root)?.text).toContain('Größen (nicht gespeichert)');
    await select(root, 'acme-size.sizes');
    expect([root.all('plugin-part')[0]?.props.typed, mounted]).toEqual(['mine', 1]);
  });

  it('opens the tab in the address and names its panel', async () => {
    plugin(kind, { tab: true });
    const { root } = await open(kind, `${path(kind)}/5?tab=acme-size.sizes`);
    const tab = root.all('v-tab').find((node) => node.props.value === 'acme-size.sizes');
    const panel = root.all('plugin-part')[0]?.parentNode;
    let area = panel ?? null;
    while (area !== null && area.props.role !== 'tabpanel') {
      area = area.parentNode;
    }
    expect([tab?.props['aria-controls'], tab?.props.id]).toEqual([area?.props.id, area?.props['aria-labelledby']]);
    expect(tab?.props.id).toBeTruthy();
  });

  it('counts unsaved input of a tab that is not open, until it is saved', async () => {
    plugin(kind, { tab: true });
    const { root } = await open(kind);
    await select(root, 'acme-size.sizes');
    const { emit } = events!;
    emit('dirty', true);
    await select(root, kind === 'category' ? 'master' : 'overview');
    expect(pageIsDirty.value).toBe(true);
    // saving ends when the tab is no longer shown
    emit('dirty', false);
    expect(pageIsDirty.value).toBe(false);
  });

  it('asks before unsaved input of a plugin is lost', async () => {
    plugin(kind, { tab: true });
    const { root, router } = await open(kind);
    await select(root, 'acme-size.sizes');
    await router.push('/other');
    expect(ask).not.toHaveBeenCalled();
    await router.push(`${path(kind)}/5?tab=acme-size.sizes`);
    await settled();
    expect(root.all('plugin-part')).toHaveLength(1);
    root.all('plugin-part')[0]!.click();
    await select(root, kind === 'category' ? 'master' : 'overview');
    ask.mockResolvedValueOnce(false);
    await router.push('/other');
    expect([ask.mock.calls.length, router.currentRoute.value.path]).toEqual([1, `${path(kind)}/5`]);
    ask.mockResolvedValueOnce(true);
    await router.push('/other');
    expect(router.currentRoute.value.path).toBe('/other');
  });

  it('loads the record again after a plugin has saved, and keeps what is typed', async () => {
    plugin(kind, { tab: true });
    const { root, field, type } = await open(kind);
    await select(root, 'acme-size.sizes');
    const name = { customer: 'firstname', order: 'internalComment', article: 'name', category: 'name' }[kind];
    [changed, server] = [2, { [name]: 'Vom Plugin' }];
    events!.emit('saved');
    await settled();
    expect([field().props.modelValue, events!.props.changed, mounted]).toEqual(['Vom Plugin', 't2', 1]);
    await type('Meins');
    [changed, server] = [3, { [name]: 'Noch einmal' }];
    events!.emit('reload');
    await settled();
    expect([field().props.modelValue, events!.props.changed, mounted]).toEqual(['Meins', 't3', 1]);
  });

  it('offers actions, shows their message and loads the record again', async () => {
    const run = vi.fn(() => ({ message: 'cleared', reload: true }));
    plugin(kind, { run });
    const { root } = await open(kind);
    const entry = root.all('v-list-item').find((node) => node.props.title === 'Leeren');
    expect(entry?.props.disabled).toBe(false);
    changed = 2;
    entry?.click();
    await settled();
    expect(run).toHaveBeenCalledWith({ id: 5 });
    expect(root.all('v-alert').find((node) => node.props.role === 'status')?.text).toBe('Geleert');
  });

  it.skipIf(kind === 'category')('shows cards at the end of both columns', async () => {
    plugin(kind, { cards: true });
    const { root } = await open(kind);
    const columns = root.all('v-row').filter((row) => row.all('plugin-part').length === 2).at(0)?.children.filter((node) => node.tag === 'v-col') ?? [];
    expect(columns.map((column) => column.children.filter((node) => node.tag === 'v-card').at(-1)?.all('v-card-title')[0]?.text)).toEqual(['Links', 'Rechts']);
    root.all('plugin-part')[1]?.click();
    expect(pageIsDirty.value).toBe(true);
  });
});

it.each([['/customers/new', 'customer'], ['/articles/new', 'article'], ['/categories/new', 'category']] as const)('has nothing of plugins on the page of a new record (%s)', async (address_, kind) => {
  plugin(kind, { tab: true, cards: kind !== 'category', run: () => undefined });
  const { root } = await open(kind, address_);
  expect([tabs(root), root.all('plugin-part').length, root.all('v-list-item').filter((node) => node.props.title === 'Leeren').length]).toEqual([undefined, 0, 0]);
});

it('goes back to the fields of the customer if the passwords differ', async () => {
  plugin('customer', { tab: true });
  const { root, router } = await open('customer');
  const input = root.all('v-text-field').find((node) => node.props.label === 'Neues Passwort');
  (input?.props['onUpdate:modelValue'] as (value: string) => void)('geheim-1');
  await select(root, 'acme-size.sizes');
  root.all('v-btn').find((node) => node.text === 'Speichern')?.click();
  await settled();
  expect([router.currentRoute.value.query.tab, shown(input!)]).toEqual([undefined, true]);
  expect(root.all('v-text-field').some((node) => (node.props['error-messages'] as string[] | undefined)?.length)).toBe(true);
});

it('puts entries with an address into list items of the menu of a category', async () => {
  server = { links: [{ shopId: 1, shopName: 'Deutsch', url: 'https://shop.example/hemden' }] };
  vi.spyOn(useSessionStore(), 'can').mockReturnValue(true);
  const { root } = await open('category');
  const entries = root.all('v-menu').flatMap((menu) => menu.all('v-list-item'));
  const links = entries.filter((node) => node.props.to !== undefined || node.props.href !== undefined);
  expect(links.map((node) => node.props.title)).toEqual(['Im Shop ansehen: Deutsch', 'Unterkategorie anlegen']);
  expect(links.map((node) => node.parentNode?.props.role)).toEqual(['listitem', 'listitem']);
  expect(entries.length).toBeGreaterThan(links.length);
});

// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Withdrawals without an order: list, state and assignment. The tests have no browser: pages are rendered as HTML with
// plain elements instead of the components of Vuetify, dialogs are used through the state of setup().
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { type Component, type ComponentInternalInstance, createRenderer, createSSRApp, defineComponent, h, nextTick, ref, ssrContextKey } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { createMemoryHistory, createRouter, RouterView } from 'vue-router';
import { type AdminApiClient, ApiError } from '../src/api/client';
import type { OrderWithdrawal, UnassignedWithdrawal, WithdrawalOrderSuggestion } from '../src/api/types/orders';
import AssignWithdrawalDialog from '../src/features/orders/AssignWithdrawalDialog.vue';
import module from '../src/features/orders/module';
import OrderWithdrawals from '../src/features/orders/OrderWithdrawals.vue';
import { assignProblem } from '../src/features/orders/withdrawals';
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
  return createRouter({ history: createMemoryHistory(), routes: module.routes });
}

async function page(path: string): Promise<string> {
  const pages = router();
  await pages.push(path);
  const app = createSSRApp({ render: () => h(RouterView) });
  // The page asks the server while it is set up; the answer is there before it is rendered
  app.mixin({ serverPrefetch: () => new Promise((resolve) => setTimeout(resolve)) });
  for (const [name, tag] of Object.entries({ VCard: 'div', VAlert: 'div', VBtn: 'button', VBtnToggle: 'div', VSelect: 'select', VTextField: 'input', VMenu: 'div', VList: 'ul', VListItem: 'li', VSpacer: 'i', VProgressLinear: 'progress', VIcon: 'i', VChip: 'i', VTabs: 'div', VTab: 'button', VDataTableServer: 'table' })) {
    app.component(name, plain(tag));
  }
  // Closed dialogs show nothing
  app.component('VDialog', defineComponent({ props: { modelValue: Boolean }, setup: (props, { slots }) => () => (props.modelValue ? h('aside', slots.default?.()) : null) }));
  app.config.warnHandler = () => undefined;
  return withoutComments(await renderToString(app.use(i18n).use(pages))).replace(/ data-v-\w+(="")?/g, '');
}

const withdrawal = (changes: Partial<UnassignedWithdrawal> = {}): UnassignedWithdrawal => ({
  id: 5, receivedAt: '2026-12-20 10:00:00', orderNumber: '2000l', name: 'Max Muster', email: 'max@example.org', scope: '', positions: [], shopId: 1, shop: 'Hauptshop',
  receiptSentAt: '2026-12-20 10:00:01', processed: false, processedAt: null, processedBy: null, ...changes,
});
const suggestion: WithdrawalOrderSuggestion = { id: 7, number: '20001', orderTime: '2026-12-10 09:00:00', customer: 'Max Muster', email: 'max@example.org', numberMatches: false, emailMatches: true };
const refused = (status: number, code?: string, errors?: Array<{ field: string; code: string }>): ApiError => new ApiError({ type: 'about:blank', title: '', status, code, errors });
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
  await loadModuleMessages('orders');
  rights = () => true;
  ask.mockReset().mockResolvedValue(true);
  get.mockReset().mockResolvedValue({ items: [suggestion] });
  post.mockReset().mockResolvedValue({});
  const session = useSessionStore();
  session.use({ get, post } as unknown as AdminApiClient);
  vi.spyOn(session, 'can').mockImplementation((resource: string, privilege: string) => rights(resource, privilege));
});

interface Dialog {
  orderId: number | null;
  suggestions: WithdrawalOrderSuggestion[] | null;
  suggestionsFailed: boolean;
  error: string | null;
  missing: boolean;
  label: (order: WithdrawalOrderSuggestion) => string;
  save: () => Promise<void>;
}

/** Opens the dialog as the page does: the withdrawal is chosen first. */
async function openDialog(onAssigned: (orderId: number) => void = () => undefined): Promise<{ dialog: Dialog; open: { value: boolean } }> {
  const open = ref(false);
  let instance: ComponentInternalInstance | null = null;
  const app = createApp({ render: () => h(AssignWithdrawalDialog, {
    open: open.value, withdrawal: withdrawal(), 'onUpdate:open': (value: boolean) => { open.value = value; }, onAssigned,
    onVnodeMounted: (node: { component: ComponentInternalInstance | null }) => { instance = node.component; },
  }) });
  app.config.warnHandler = () => undefined;
  app.provide(ssrContextKey, {});
  app.use(i18n).use(router()).mount(element());
  open.value = true;
  await settled();

  return { dialog: (instance as unknown as { setupState: Dialog }).setupState, open };
}

describe('withdrawals without an order', () => {
  it('have an own page in the area of the orders, for who may read orders', () => {
    expect(module.routes.find((route) => route.name === 'unassigned-withdrawals')?.path).toBe('/orders/withdrawals');
    expect(module.navPages.find((entry) => entry.route === 'unassigned-withdrawals')).toMatchObject({ area: 'orders', rights: [['order', 'read']] });
    expect(router().resolve('/orders/withdrawals').name).toBe('unassigned-withdrawals');
  });

  it('explains the list', async () => {
    get.mockImplementation((path: string) => Promise.resolve(path.endsWith('/schema') ? { columns: [], defaultSort: '-receivedAt', maxLimit: 500 } : { data: [], meta: { total: 0, page: 1, limit: 25, next: null } }));
    const html = await page('/orders/withdrawals');
    expect(html).toContain('Widerrufe ohne Bestellung');
    expect(html).toContain('Sie gelten trotzdem');
    expect(html).not.toContain('<aside>');
  });

  it('suggests orders and assigns the chosen one', async () => {
    const assigned = vi.fn();
    const { dialog, open } = await openDialog(assigned);
    expect(get).toHaveBeenCalledWith('/orders/withdrawals/5/suggestions');
    expect(dialog.suggestions).toEqual([suggestion]);
    expect(dialog.label(suggestion)).toMatch(/^20001, .*, Max Muster \(gleiche E-Mail-Adresse\)$/);

    await dialog.save();
    expect(dialog.missing).toBe(true);
    expect(post).not.toHaveBeenCalled();

    dialog.orderId = 7;
    await dialog.save();
    expect(post).toHaveBeenCalledWith('/orders/withdrawals/5/assign', { orderId: 7 });
    expect(assigned).toHaveBeenCalledWith(7);
    expect(open.value).toBe(false);
  });

  it('says why an order is refused and stays open', async () => {
    const { dialog, open } = await openDialog();
    dialog.orderId = 7;
    post.mockRejectedValueOnce(refused(409, 'already_assigned'));
    await dialog.save();
    expect(dialog.error).toBe('Der Widerruf wurde inzwischen schon zugeordnet.');
    expect(open.value).toBe(true);
    expect(assignProblem(refused(422, undefined, [{ field: 'orderId', code: 'not_found' }]).problem)).toBe('unassignedWithdrawals.assign.unknownOrder');
    expect(assignProblem(refused(403).problem)).toBeNull();
  });

  it('can be assigned by search if the suggestions cannot be loaded', async () => {
    get.mockRejectedValue(refused(500));
    const { dialog } = await openDialog();
    expect(dialog.suggestionsFailed).toBe(true);
    dialog.orderId = 8;
    await dialog.save();
    expect(post).toHaveBeenCalledWith('/orders/withdrawals/5/assign', { orderId: 8 });
  });
});

describe('withdrawals of an order', () => {
  it('leave the order when the assignment is undone', async () => {
    const assignedByHand: OrderWithdrawal = { id: 5, receivedAt: '2026-12-20 10:00:00', name: 'Max', email: 'max@example.org', orderNumber: '2000l', scope: '', positions: [], receiptSentAt: null, processedAt: null, processedBy: null, assignedAt: '2026-12-21 08:00:00', assignedBy: 'Demo' };
    get.mockResolvedValue({ items: [assignedByHand] });
    const card = mount<{ items: OrderWithdrawal[]; unassign: (item: OrderWithdrawal) => Promise<void> }>(OrderWithdrawals, { orderId: 7, statusId: 0, paymentStatusId: 17, canUpdate: true });
    await settled();
    expect(card.items).toHaveLength(1);

    ask.mockResolvedValueOnce(false);
    await card.unassign(assignedByHand);
    expect(post).not.toHaveBeenCalled();

    await card.unassign(assignedByHand);
    expect(post).toHaveBeenCalledWith('/orders/7/withdrawals/5/unassign');
    expect(card.items).toHaveLength(0);
  });
});

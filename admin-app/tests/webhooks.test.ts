// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Webhooks: state, form, and the pages with their requests; the secret is shown once and never stored.
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { type Component, createRenderer, h, ssrContextKey } from 'vue';
import { createMemoryHistory, createRouter, type Router, RouterView } from 'vue-router';
import { type AdminApiClient, ApiError } from '../src/api/client';
import type { IntegrationToken } from '../src/api/types/integration-tokens';
import type { WebhookDetail, WebhookSettings } from '../src/api/types/webhooks';
import { pageOf } from '../src/features/system-check/checks';
import DeliveryList from '../src/features/webhooks/DeliveryList.vue';
import module from '../src/features/webhooks/module';
import { eventGroups, tokenChoices, webhookBody, type WebhookEdit, webhookEdit, webhookState } from '../src/features/webhooks/webhooks';
import WebhookSwitch from '../src/features/webhooks/WebhookSwitch.vue';
import { i18n, loadModuleMessages } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';

const ask = vi.fn<(question: { title: string; text?: string; warning?: string }) => Promise<boolean>>();
vi.mock('../src/composables/confirm', () => ({ useConfirm: () => ask }));
/** The router registers no guards while templates are compiled for the server, so the page hands its question to the test. */
const guard = vi.hoisted(() => ({ dirty: (): boolean => false, ask: (_question: { title: string }): Promise<boolean> => Promise.resolve(true) }));
vi.mock('../src/composables/useUnsavedChanges', () => ({ useUnsavedChanges: (dirty: typeof guard.dirty, question: typeof guard.ask) => Object.assign(guard, { dirty, ask: question }) }));

const webhook: WebhookDetail = {
  id: 7, name: 'ERP', host: 'erp.example', url: 'https://erp.example/hook', events: ['order.created', 'article.updated'], ignoreTokenId: null, active: true, disabledReason: null, failures: 0, failingSince: null,
  pausedUntil: null, open: 0, createdAt: '2026-12-24T10:00:00+01:00', changedAt: '2026-12-24T10:00:00+01:00', previousSecretUntil: null, changed: 'h:1',
};
const SECRET = 'whsec_dGVzdA==';
const TYPES = [
  { type: 'order.created', entity: 'order', label: 'Bestellung angelegt' },
  { type: 'order.updated', entity: 'order', label: 'Bestellung geändert' },
  { type: 'article.updated', entity: 'article', label: 'Artikel geändert' },
];

describe('webhook', () => {
  it('tells apart why nothing is sent', () => {
    const now = new Date('2026-12-24T12:00:00+01:00');
    expect(webhookState(webhook, now)).toBe('on');
    expect(webhookState({ ...webhook, failures: 2 }, now)).toBe('failing');
    expect(webhookState({ ...webhook, failures: 2, pausedUntil: '2026-12-24T12:30:00+01:00' }, now)).toBe('paused');
    expect(webhookState({ ...webhook, failures: 2, pausedUntil: '2026-12-24T11:30:00+01:00' }, now)).toBe('failing');
    expect(webhookState({ ...webhook, active: false }, now)).toBe('off');
    expect(webhookState({ ...webhook, active: false, disabledReason: 'gone' }, now)).toBe('disabled');
  });

  it('sends the same for the same choice', () => {
    const edit = webhookEdit(webhook);
    expect(webhookBody({ ...edit, name: ' ERP ', events: [...edit.events].reverse() })).toEqual(webhookBody(edit));
    expect(webhookBody(edit)).toEqual({ name: 'ERP', url: 'https://erp.example/hook', events: ['article.updated', 'order.created'], ignoreTokenId: null, active: true });
  });

  it('is where the finding of the system check leads', () => {
    expect(pageOf('webhooks-disabled')).toEqual({ to: { name: 'webhooks', query: { 'f.active': 'false' } }, right: ['webhooks', 'read'] });
  });

  it('groups the events by the kind of record', () => {
    expect(eventGroups(TYPES).map(({ entity, types }) => [entity, types.length])).toEqual([['order', 2], ['article', 1]]);
  });

  it('offers valid access tokens and keeps the chosen one', () => {
    const token = (id: number, values: Partial<IntegrationToken> = {}): IntegrationToken => ({ id, name: 'T', prefix: 'x', role: { id: 1, name: 'R' }, createdBy: 1, createdAt: '2026-01-01T00:00:00Z', expiresAt: null, revokedAt: null, lastUsedAt: null, ...values });
    const tokens = [token(1), token(2, { revokedAt: '2026-02-01T00:00:00Z' }), token(3, { expiresAt: '2026-02-01T00:00:00Z' })];
    const now = new Date('2026-12-24T12:00:00Z');
    expect(tokenChoices(tokens, null, now).map(({ id }) => id)).toEqual([1]);
    expect(tokenChoices(tokens, 2, now).map(({ id }) => id)).toEqual([1, 2]);
  });
});

// Pages without browser and template, see shopFormPage.test.ts; the tests use the state of setup()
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

const get = vi.fn<(path: string) => Promise<unknown>>();
const post = vi.fn<(path: string, body?: unknown) => Promise<unknown>>();
const put = vi.fn<(path: string, body?: unknown) => Promise<unknown>>();
let record: WebhookDetail;
let close = (): void => undefined;

beforeEach(async () => {
  setActivePinia(createPinia());
  i18n.global.locale.value = 'de';
  await loadModuleMessages('webhooks');
  ask.mockReset().mockResolvedValue(true);
  record = structuredClone(webhook);
  get.mockReset().mockImplementation((path) => Promise.resolve(
    path === '/webhooks/7' ? structuredClone(record) : path === '/webhooks/settings' ? { enabled: true, allowed: true, changed: 's:1' } : path === '/webhooks/event-types' ? { data: TYPES } : { items: [] },
  ));
  post.mockReset();
  put.mockReset().mockImplementation((_path, body) => Promise.resolve({ ...record, ...(body as object), disabledReason: null, changed: 'h:2' }));
  useSessionStore().use({ get, post, put } as unknown as AdminApiClient);
});
afterEach(() => {
  close();
});

/** State of setup() of the component */
function mount<T>(component: Component, router: Router, props: Record<string, unknown> = {}): T {
  const app = createApp(component, props);
  app.config.warnHandler = () => undefined;
  app.provide(ssrContextKey, {});
  app.use(router).use(i18n);
  app.mount(element());
  close = () => app.unmount();

  return (app as unknown as { _instance: { setupState: T } })._instance.setupState;
}

interface PageState {
  data: WebhookDetail | null;
  edit: WebhookEdit;
  body: WebhookEdit;
  loading: boolean;
  secret: { value: string; createdId: number | null } | null;
  test: { type: string; text: string } | null;
  message: { type: string; text: string } | null;
  settings: WebhookSettings;
  save: (body: WebhookEdit) => Promise<boolean>;
  urlErrors: () => string[];
  closeSecret: () => void;
  switchOn: () => Promise<void>;
  renew: () => Promise<void>;
  sendTest: () => Promise<void>;
}

async function openPage(path: string): Promise<{ state: () => PageState; router: Router }> {
  const router = createRouter({ history: createMemoryHistory(), routes: module.routes });
  await router.push(path);
  mount({ render: () => h(RouterView) }, router);
  const state = (): PageState => (router.currentRoute.value.matched[0]?.instances.default?.$ as unknown as { setupState: PageState }).setupState;
  await vi.waitFor(() => expect(state().loading).toBe(false));

  return { state, router };
}

const refused = (status: number, code: string, errors?: Array<{ field: string; code: string }>): ApiError => new ApiError({ type: 'about:blank', title: 'x', status, code, errors } as ConstructorParameters<typeof ApiError>[0]);

describe('page of a webhook', () => {
  it('shows the secret once after creating, protects it and goes on with the record', async () => {
    post.mockResolvedValue({ id: 7, secret: SECRET });
    const { state, router } = await openPage('/webhooks/new');
    expect(guard.dirty()).toBe(false);
    Object.assign(state().edit, { name: 'ERP', url: 'https://erp.example/hook', events: ['order.created'] });
    await state().save(state().body);
    expect(post).toHaveBeenCalledWith('/webhooks', { name: 'ERP', url: 'https://erp.example/hook', events: ['order.created'], ignoreTokenId: null, active: true });
    expect(state().secret).toEqual({ value: SECRET, createdId: 7 });
    expect(guard.dirty()).toBe(true);

    state().closeSecret();
    await vi.waitFor(() => expect(router.currentRoute.value.fullPath).toBe('/webhooks/7'));
    await vi.waitFor(() => expect(state().data?.id).toBe(7));
    expect(ask).not.toHaveBeenCalled();
    expect(state().secret).toBeNull();
    expect(JSON.stringify([state().data, state().edit, state().message])).not.toContain('whsec_');

    state().edit.name = 'ERP 2';
    await state().save(state().body);
    expect(put).toHaveBeenCalledWith('/webhooks/7', expect.objectContaining({ name: 'ERP 2', changed: 'h:1' }));
    expect(post).toHaveBeenCalledTimes(1);
  });

  it('asks in its own words before the secret is lost', async () => {
    post.mockResolvedValue({ id: 7, secret: SECRET });
    ask.mockResolvedValue(false);
    const { state } = await openPage('/webhooks/new');
    state().edit.name = 'ERP';
    expect(await guard.ask({ title: 'Änderungen verwerfen?' })).toBe(false);
    expect(ask).toHaveBeenLastCalledWith({ title: 'Änderungen verwerfen?' });
    await state().save(state().body);
    expect(guard.dirty()).toBe(true);
    expect(await guard.ask({ title: 'Änderungen verwerfen?' })).toBe(false);
    expect(ask).toHaveBeenLastCalledWith(expect.objectContaining({ title: 'Geheimnis schon eingetragen?' }));
  });

  it('explains why an address is refused', async () => {
    post.mockRejectedValue(refused(422, 'invalid', [{ field: 'url', code: 'https' }]));
    const { state } = await openPage('/webhooks/new');
    await state().save(state().body);
    expect(state().urlErrors()).toEqual(['Die Adresse muss mit https:// beginnen.']);
    post.mockRejectedValue(refused(409, 'limit'));
    await state().save(state().body);
    expect(state().message?.text).toContain('höchstens 50 Webhooks');
  });

  it('switches on again what the shop has switched off', async () => {
    Object.assign(record, { active: false, disabledReason: 'failing' });
    const { state } = await openPage('/webhooks/7');
    await state().switchOn();
    expect(put).toHaveBeenCalledWith('/webhooks/7', { ...webhookBody(webhookEdit(webhook)), active: true, changed: 'h:1' });
    expect(state().data?.disabledReason).toBeNull();
  });

  it('renews the secret only after the question, and keeps the input', async () => {
    const until = '2026-12-25T10:00:00+01:00';
    post.mockResolvedValue({ secret: SECRET, previousSecretUntil: until });
    const { state, router } = await openPage('/webhooks/7');
    ask.mockResolvedValueOnce(false);
    await state().renew();
    expect(post).not.toHaveBeenCalled();
    state().edit.name = 'Neu';
    await state().renew();
    expect(post).toHaveBeenCalledWith('/webhooks/7/secret');
    expect(state().secret).toEqual({ value: SECRET, createdId: null });
    state().closeSecret();
    expect(router.currentRoute.value.path).toBe('/webhooks/7');
    expect(state().edit.name).toBe('Neu');
    // a second time within a day: the oldest secret ends at once
    await state().renew();
    expect(ask.mock.calls.map(([question]) => question.warning !== undefined)).toEqual([false, false, true]);
  });

  it('says what became of a test message', async () => {
    const { state } = await openPage('/webhooks/7');
    post.mockResolvedValueOnce({ delivered: true, status: 204, durationMs: 80, error: null });
    await state().sendTest();
    expect(state().test).toEqual({ type: 'success', text: 'Angekommen: Der Empfänger hat nach 80 Millisekunden mit Status 204 geantwortet.' });
    post.mockResolvedValueOnce({ delivered: false, status: 500, durationMs: 80, error: 'status' });
    await state().sendTest();
    expect(state().test?.text).toBe('Die Testnachricht ist nicht angekommen. Der Empfänger hat mit Status 500 abgelehnt. Erwartet wird 200 bis 299.');
    post.mockRejectedValueOnce(refused(409, 'off'));
    await state().sendTest();
    expect(state().test?.text).toContain('Schalte sie zuerst für den ganzen Shop ein.');
    // the result was about the address saved before
    await state().save(state().body);
    expect(state().test).toBeNull();
    state().settings.allowed = false;
    post.mockRejectedValueOnce(refused(409, 'off'));
    await state().sendTest();
    expect(state().test?.text).toContain('in der Datei config.php verboten');
  });
});

describe('parts of the page', () => {
  const router = (): Router => createRouter({ history: createMemoryHistory(), routes: module.routes });

  it('names the data that leave the shop before switching on', async () => {
    put.mockResolvedValue({ enabled: true, allowed: true, changed: 's:2' });
    const saved = vi.fn();
    const settings = { enabled: false, allowed: true, changed: 's:1' };
    const change = mount<{ change: () => Promise<void> }>(WebhookSwitch, router(), { settings, onSaved: saved });
    ask.mockResolvedValueOnce(false);
    await change.change();
    expect(put).not.toHaveBeenCalled();
    await change.change();
    expect(ask.mock.calls[1]?.[0].text).toContain('verlassen Daten deinen Shop');
    expect(ask.mock.calls[1]?.[0].warning).toContain('auf Personen beziehen');
    expect(put).toHaveBeenCalledWith('/webhooks/settings', { enabled: true, changed: 's:1' });
    expect(saved).toHaveBeenCalledWith({ enabled: true, allowed: true, changed: 's:2' });
  });

  it('sends chosen messages again, at most 500 at once', async () => {
    post.mockResolvedValueOnce({ count: 500 }).mockResolvedValueOnce({ count: 1 });
    const state = mount<{ selected: number[]; resend: () => Promise<void>; message: { text: string } | null }>(DeliveryList, router(), { types: TYPES });
    state.selected = Array.from({ length: 501 }, (_, index) => index + 1);
    await state.resend();
    expect(post.mock.calls.map(([path, body]) => [path, (body as { ids: number[] }).ids.length])).toEqual([['/webhook-deliveries/resend', 500], ['/webhook-deliveries/resend', 1]]);
    expect(state.message?.text).toBe('501 Zeilen warten wieder auf den Versand.');
    post.mockResolvedValueOnce({ count: 0 });
    state.selected = [1];
    await state.resend();
    expect(state.message?.text).toContain('Nichts davon lässt sich erneut senden.');
    expect(state.selected).toEqual([]);
  });

  it('keeps the messages ticked that were not sent because of an error', async () => {
    post.mockResolvedValueOnce({ count: 500 }).mockRejectedValueOnce(refused(0, 'offline'));
    const state = mount<{ selected: number[]; resend: () => Promise<void>; message: { type: string } | null }>(DeliveryList, router(), { types: TYPES });
    state.selected = Array.from({ length: 501 }, (_, index) => index + 1);
    await state.resend();
    expect(state.message?.type).toBe('error');
    expect(state.selected).toEqual([501]);
  });
});

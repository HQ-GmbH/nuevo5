// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// What the cards of the maintenance runs show and send. The tests have no browser and compile templates for the server
// only, so they use the rendered text and the state of setup().
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { type Component, type ComponentInternalInstance, createRenderer, createSSRApp, defineComponent, h, nextTick, reactive, ssrContextKey } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { type AdminApiClient, ApiError } from '../src/api/client';
import type { CategoryCheck, MaintenanceEntry, MaintenanceRun } from '../src/api/types/maintenance-runs';
import type { ConfirmQuestion } from '../src/composables/confirm';
import CategoriesCard from '../src/features/maintenance-runs/CategoriesCard.vue';
import RunCard from '../src/features/maintenance-runs/RunCard.vue';
import { i18n, loadModuleMessages, loadSharedMessages } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';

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
  app.use(i18n).mount(element());

  return (instance as unknown as { setupState: T }).setupState;
}

/** Text of a component; the parts of Vuetify show their content only. */
async function text(component: Component, props: Record<string, unknown>): Promise<string> {
  const app = createSSRApp({ render: () => h(component, props) });
  app.config.warnHandler = () => undefined;
  const plain = defineComponent((_, { slots }) => () => h('div', slots.default?.()));
  for (const name of ['VCard', 'VCardTitle', 'VCardText', 'VAlert', 'VBtn', 'VTable']) {
    app.component(name, plain);
  }
  return (await renderToString(app.use(i18n))).replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ');
}

const run = (changes: Partial<MaintenanceRun> = {}): MaintenanceRun => ({
  id: 9, kind: 'topseller', shopId: null, status: 'open', background: true, backgroundError: null, done: 1, total: 10, stage: null, failed: 0, removed: 0, failedShopIds: [], createdAt: '2026-12-22 10:00:00', finishedAt: null, ...changes,
});
const entry = (value: MaintenanceRun | null, kind = 'topseller'): MaintenanceEntry => ({ kind: kind as MaintenanceEntry['kind'], lastUpdate: null, run: value });
const check: CategoryCheck = {
  categories: 5, assignments: 40,
  orphans: { total: 3, articleMissing: 2, categoryMissing: 1, examples: [{ articleId: 77, article: null, categoryId: 4, category: 'Schuhe' }] },
  index: { missing: 0, superfluous: 0, paths: 0 }, withoutParent: { total: 0, examples: [] },
};
const get = vi.fn();
const post = vi.fn();
let allowed = true;

beforeEach(async () => {
  setActivePinia(createPinia());
  i18n.global.locale.value = 'de';
  await loadSharedMessages();
  await loadModuleMessages('maintenance-runs');
  allowed = true;
  ask.mockReset().mockResolvedValue(true);
  get.mockReset().mockImplementation((path: string) => Promise.resolve(path.endsWith('category-check') ? check : { data: [] }));
  post.mockReset().mockResolvedValue(run());
  const session = useSessionStore();
  session.use({ get, post } as unknown as AdminApiClient);
  vi.spyOn(session, 'canAny').mockImplementation(() => allowed);
});

describe('card of a maintenance run', () => {
  it('explains the run and offers the start', async () => {
    const shown = await text(RunCard, { kind: 'topseller', entry: entry(null) });
    expect(shown).toContain('Topseller neu berechnen');
    expect(shown).not.toContain('Fehlt');
  });

  it('shows a role without the privilege no button', async () => {
    allowed = false;
    const shown = await text(RunCard, { kind: 'topseller', entry: entry(null) });
    expect(shown).toContain('Dir fehlt das Recht, diesen Lauf zu starten.');
    expect(shown).not.toContain('Topseller neu berechnen');
  });

  it('offers to pause a run and to continue a stopped one', async () => {
    const working = await text(RunCard, { kind: 'topseller', entry: entry(run()) });
    expect(working).toContain('Anhalten');
    expect(working).not.toContain('Fortsetzen');
    const stopped = await text(RunCard, { kind: 'topseller', entry: entry(run({ background: false })) });
    expect(stopped).toContain('Fortsetzen');
  });

  it('names the result of the last run', async () => {
    const shown = await text(RunCard, { kind: 'categories', entry: entry(run({ kind: 'categories', status: 'done', removed: 3, finishedAt: '2026-12-22 10:05:00' }), 'categories') });
    expect(shown).toContain('Gelöschte Zuordnungen: 3');
  });

  it('starts only after the confirmation and shows the state after a refusal', async () => {
    const changed = vi.fn();
    const card = mount<{ start: () => Promise<void>; message: string | null }>(RunCard, { kind: 'seo', entry: entry(null, 'seo'), onChanged: changed });
    ask.mockResolvedValueOnce(false);
    await card.start();
    expect(post).not.toHaveBeenCalled();

    await card.start();
    expect(post).toHaveBeenCalledWith('/maintenance-runs', { kind: 'seo', shopId: null });
    expect(changed).toHaveBeenLastCalledWith(run());

    post.mockRejectedValueOnce(new ApiError({ type: 'about:blank', title: '', status: 409, code: 'running' }));
    await card.start();
    expect(changed).toHaveBeenLastCalledWith(null);
    expect(card.message).toContain('noch nicht fertig');
  });
});

describe('repair of the categories', () => {
  it('names what is deleted before it can start, and checks again if that changed', async () => {
    const props = reactive({ entry: entry(null, 'categories') });
    const card = mount<{ load: () => Promise<void>; check: CategoryCheck | null; clean: boolean; question: ConfirmQuestion; refused: (code?: string) => void; changed: (run: MaintenanceRun | null) => void }>(CategoriesCard, props);
    expect(card.check).toBeNull();
    await card.load();
    await nextTick();
    expect(card.question).toMatchObject({ danger: true, confirmLabel: 'Löschen und reparieren' });
    expect(card.question.text).toContain('3 Zuordnungen');

    card.refused('running');
    expect(get.mock.calls.filter(([path]) => String(path).endsWith('category-check'))).toHaveLength(1);
    card.refused('changed');
    expect(get.mock.calls.filter(([path]) => String(path).endsWith('category-check'))).toHaveLength(2);

    // Wrong lists or paths alone need the repair as well
    const healthy = { ...check, orphans: { total: 0, articleMissing: 0, categoryMissing: 0, examples: [] } };
    card.check = healthy;
    expect(card.clean).toBe(true);
    card.check = { ...healthy, index: { missing: 0, superfluous: 0, paths: 1 } };
    expect(card.clean).toBe(false);

    // After the start the old result says nothing any more
    await nextTick();
    card.changed(run({ kind: 'categories' }));
    expect(card.check).toBeNull();
  });
});

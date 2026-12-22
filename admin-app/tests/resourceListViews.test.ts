// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Views of a list: the number behind a name must belong to that view. No browser and no template, see
// voucherPage.test.ts; the test uses the state of setup().
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createRenderer, h, nextTick, reactive, ssrContextKey } from 'vue';
import { createMemoryHistory, createRouter, RouterView } from 'vue-router';
import type { AdminApiClient } from '../src/api/client';
import ResourceList from '../src/components/ResourceList.vue';
import { i18n } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';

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

interface ListState {
  hidden: string[];
  toggleColumn: (key: string) => void;
  views: Array<{ id: string }>;
  activeView: string | null;
  showsAll: boolean;
  loading: boolean;
  counts: Record<string, number>;
  showView: (view: { id: string } | null) => Promise<void>;
  viewTotal: (id: string, shown: boolean) => number | null;
}

const TOTALS: Record<string, number> = { '': 100, 0: 18, 5: 12 };
const PRESETS = [{ id: 'open', name: 'Offen', panel: { state: 0 } }, { id: 'ready', name: 'Bereit', panel: { state: 5 } }];
let hold: Promise<void> | null = null;
const get = vi.fn(async (address: string) => {
  if (address.endsWith('/schema')) {
    return { columns: [{ name: 'id', type: 'integer', sortable: true, filters: [], searchable: false }, { name: 'state', type: 'integer', sortable: false, filters: ['eq'], searchable: false }], defaultSort: '-id', maxLimit: 100 };
  }
  if (address.startsWith('/user-settings/')) {
    return { value: {}, stored: false };
  }
  const query = new URLSearchParams(address.split('?')[1]);
  if (query.get('limit') !== '1' && hold !== null) {
    await hold;
  }
  return { data: [], meta: { total: TOTALS[query.get('filter[state][eq]') ?? ''], page: 1, limit: 25 } };
});

beforeEach(() => {
  setActivePinia(createPinia());
  hold = null;
  get.mockClear();
  const session = useSessionStore();
  session.use({ get } as unknown as AdminApiClient);
});
afterEach(() => vi.unstubAllGlobals());

type Values = { viewBlocked: boolean; presets: ReadonlyArray<Record<string, unknown>> } & Record<string, unknown>;
async function open(values: Values): Promise<{ state: () => ListState; close: () => void }> {
  const List = ResourceList as unknown as Parameters<typeof h>[0];
  const page = { render: () => h(List as never, {
    resource: '/things', itemKey: 'id', columns: [{ key: 'id', title: 'Id' }], panel: { state: null }, panelEmpty: { state: null }, views: true, ...values,
    panelConditions: ({ state }: { state: number | null }) => (state === null ? {} : { state: { eq: state } }),
  } as never) };
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/things', name: 'things', component: page }] });
  await router.push('/things');
  const app = createApp({ render: () => h(RouterView) });
  app.config.warnHandler = () => undefined;
  app.provide(ssrContextKey, {});
  app.use(router).use(i18n).mount(element());
  const instance = router.currentRoute.value.matched[0]?.instances.default?.$ as unknown as { subTree: { component: { setupState: ListState } } };

  return { state: () => instance.subTree.component.setupState, close: () => app.unmount() };
}

const counted = (): string[] => get.mock.calls.map(([address]) => address).filter((address) => address.includes('limit=1&') || address.endsWith('limit=1'));

describe('numbers of views', () => {
  it('never shows the total of the view before while the list is loading', async () => {
    const { state, close } = await open({ viewBlocked: false, presets: PRESETS });
    await vi.waitFor(() => expect(state().counts).toEqual({ '': 100, open: 18, ready: 12 }));
    expect(state().viewTotal('', true)).toBe(100);

    let release = (): void => undefined;
    hold = new Promise((resolve) => { release = resolve; });
    const shown = state().showView(state().views[1] ?? null);
    await vi.waitFor(() => expect([state().loading, state().activeView]).toEqual([true, 'ready']));
    expect(state().viewTotal('ready', true)).toBe(12);
    release();
    await shown;
    expect(state().viewTotal('ready', true)).toBe(12);
    close();
  });

  it('asks only for the numbers of new views when the views arrive late', async () => {
    const values = reactive({ viewBlocked: false, presets: PRESETS.slice(0, 1) });
    const { state, close } = await open(values);
    await vi.waitFor(() => expect(Object.keys(state().counts)).toEqual(['', 'open']));
    expect(counted()).toHaveLength(2);
    values.presets = PRESETS;
    await vi.waitFor(() => expect(state().counts.ready).toBe(12));
    expect(counted()).toHaveLength(3);
    close();
  });

  it('marks no view while conditions beside the panel apply', async () => {
    const values = reactive({ viewBlocked: false, presets: PRESETS });
    const { state, close } = await open(values);
    await vi.waitFor(() => expect(state().showsAll).toBe(true));
    values.viewBlocked = true;
    await nextTick();
    expect([state().showsAll, state().activeView]).toEqual([false, null]);
    close();
  });
});

describe('views of the filter bar', () => {
  it('shows and counts a preset that sets filters', async () => {
    const values = { viewBlocked: false, presets: [{ id: 'ready', name: 'Bereit', filters: { state: 5 } }], filters: [{ key: 'state', title: 'Stand', type: 'select', options: [{ value: 5, label: 'Bereit' }] }] };
    const { state, close } = await open(values);
    await vi.waitFor(() => expect(state().counts).toEqual({ '': 100, ready: 12 }));
    await state().showView(state().views[0] ?? null);
    expect([state().activeView, state().viewTotal('ready', true)]).toEqual(['ready', 12]);
    close();
  });
});

describe('columns hidden by the page', () => {
  it('stay hidden until the user chooses, also if the choice is to show all', async () => {
    const { state, close } = await open({ viewBlocked: false, presets: [], columnChooser: true, columns: [{ key: 'id', title: 'Id' }, { key: 'note', title: 'Notiz' }], hiddenColumns: ['note'] });
    expect(state().hidden).toEqual(['note']);
    state().toggleColumn('note');
    await nextTick();
    expect(state().hidden).toEqual([]);
    close();
  });
});

// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Columns and actions of plugins in the lists: what is asked for, stored, exported and offered. No browser and no
// template, see resourceListViews.test.ts.
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createRenderer, h, nextTick, ssrContextKey } from 'vue';
import { createMemoryHistory, createRouter, RouterView } from 'vue-router';
import type { AdminApiClient } from '../src/api/client';
import type { ExtensionColumn } from '../src/api/types/common';
import ResourceList from '../src/components/ResourceList.vue';
import texts from '../src/extensions/i18nLists';
import { presentColumns, shownExtensions, toggleExtension } from '../src/extensions/listColumns';
import { clearRegistry, commit, emptyRegistration } from '../src/extensions/registry';
import type { ExtensionAction, Registration } from '../src/extensions/types';
import { action as validate } from '../src/extensions/validate';
import { withArticleFields } from '../src/features/articles/articleRowEdit';
import { i18n } from '../src/i18n';
import { showsView } from '../src/listViews';
import { useSessionStore } from '../src/stores/session';

const element = (): object => ({ getRootNode: () => null });
const { createApp } = createRenderer<object, object>({
  createElement: element, createText: element, createComment: element, setText: () => undefined, setElementText: () => undefined,
  insert: () => undefined, remove: () => undefined, parentNode: element, nextSibling: () => null, patchProp: () => undefined,
});

const column = (name: string, values: Partial<ExtensionColumn> = {}): ExtensionColumn => ({ key: `ext.acme-size.${name}`, label: name, type: 'text', plugin: 'AcmeSize', visible: false, ...values });
const SHOE = column('shoe', { type: 'integer' });
const RISK = column('risk', { visible: true });
const owner = { plugin: 'AcmeSize', label: 'Größenberater', prefix: 'acme-size' };

interface ListState {
  headers: Array<{ key: string; sortable: boolean; align?: string }>;
  hidden: string[];
  extensionColumns: Array<{ key: string; shown: boolean; disabled: boolean }>;
  toggleColumn: (key: string) => void;
  toggleExtensionColumn: (key: string) => void;
  views: Array<{ id: string; hidden?: string[]; extra?: string[] }>;
  activeView: string | null;
  showView: (view: { id: string } | null) => Promise<void>;
  saveView: (input: { name: string; columns: boolean; term: boolean; favorite: boolean }) => void;
  currentQuery: () => URLSearchParams;
  loading: boolean;
  options: { page: number; itemsPerPage: number; sortBy: Array<{ key: string; order?: string }> };
  update: (next: object) => void;
  goTo: (page: number) => void;
  selected: unknown[];
  selectedIds: number[];
  canSelect: boolean;
  broken: { plugins: string[]; columns: string[] };
  brokenText: string;
  isBroken: (key: string, value: unknown) => boolean;
  nameOf: (id: number) => string | undefined;
  pluginCells: Record<string, { plugin: string; component: unknown }>;
  text: (column: object, item: object, value: unknown) => string;
}

let offered: ExtensionColumn[] = [];
let settings: Record<string, unknown> = {};
let meta: Record<string, unknown> = {};
/** Another user in each test: the settings are kept as long as the user stays the same */
let user = 0;
const requests: string[] = [];
const get = vi.fn(async (address: string) => {
  if (address.endsWith('/schema')) {
    return { columns: [{ name: 'id', type: 'integer', sortable: true, filters: [], searchable: false }], defaultSort: '-id', maxLimit: 100, extensionColumns: offered };
  }
  if (address.startsWith('/user-settings/')) {
    const value = settings[decodeURIComponent(address.slice('/user-settings/'.length))];
    return { value: value ?? {}, stored: value !== undefined };
  }
  requests.push(address);
  return { data: [{ id: 11, articleId: 4, number: 'A-1' }, { id: 12, articleId: 4, number: 'A-2' }, { id: 13, articleId: 5, number: 'B' }], meta: { total: 3, page: 1, limit: 25, ...meta } };
});

beforeEach(() => {
  setActivePinia(createPinia());
  clearRegistry();
  offered = [SHOE, RISK];
  settings = {};
  meta = {};
  requests.length = 0;
  i18n.global.locale.value = 'de';
  i18n.global.mergeLocaleMessage('de', texts.de as never);
  const session = useSessionStore();
  session.use({ get, put: vi.fn(async () => ({})) } as unknown as AdminApiClient);
  session.session = { user: { id: ++user }, privileges: {} } as never;
});
afterEach(() => vi.restoreAllMocks());

async function open(values: Record<string, unknown> = {}): Promise<{ state: ListState; close: () => void }> {
  const page = { render: () => h(ResourceList as never, {
    resource: '/articles', itemKey: 'id', columns: [{ key: 'id', title: 'Id' }, { key: 'number', title: 'Nummer' }], columnChooser: true, views: true, extensions: 'articles', recordKey: 'articleId', ...values,
  } as never) };
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/articles', name: 'articles', component: page }] });
  await router.push('/articles');
  const app = createApp({ render: () => h(RouterView) });
  app.config.warnHandler = () => undefined;
  app.provide(ssrContextKey, {});
  app.use(router).use(i18n).mount(element());
  const instance = router.currentRoute.value.matched[0]?.instances.default?.$ as unknown as { subTree: { component: { setupState: ListState } } };
  const state = instance.subTree.component.setupState;
  await vi.waitFor(() => expect([requests.length > 0, state.loading]).toEqual([true, false]));
  return { state, close: () => app.unmount() };
}

const asked = (): Array<string | null> => requests.filter((address) => !/limit=1(&|$)/.test(address)).map((address) => new URLSearchParams(address.split('?')[1]).get('with'));
const keys = (state: ListState): string[] => state.headers.map((header) => header.key);
const add = (place: 'row' | 'selection' | 'toolbar', extra: object = {}): ExtensionAction => validate({ place, on: 'articles', name: 'assign', label: 'assign', run: () => undefined, ...extra } as never, owner, emptyRegistration());
const register = (parts: Partial<Registration>): void => commit({ ...emptyRegistration(), ...parts });

describe('pages of a list', () => {
  it('are asked for once, although the table reports what it was given', async () => {
    const { state, close } = await open({ extensions: undefined });
    const pages = (): Array<string | null> => requests.filter((address) => !/limit=1(&|$)/.test(address)).map((address) => new URLSearchParams(address.split('?')[1]).get('page'));
    state.goTo(2);
    state.update({ ...state.options, groupBy: [], search: undefined });
    await vi.waitFor(() => expect(state.loading).toBe(false));
    expect([state.options.page, pages().length]).toEqual([2, 2]);
    // the table itself changes the sorting
    state.update({ ...state.options, sortBy: [{ key: 'id', order: 'asc' }] });
    await vi.waitFor(() => expect(state.loading).toBe(false));
    expect(pages()).toHaveLength(3);
    close();
  });
});

describe('columns of plugins', () => {
  it('ask only for what is shown and never change the list without plugins', async () => {
    offered = [];
    const { state, close } = await open();
    expect([keys(state), asked(), state.extensionColumns, state.canSelect]).toEqual([['id', 'number'], [null], [], false]);
    close();
  });

  it('are shown at once or when the user switches them on, and exported with the same keys', async () => {
    const { state, close } = await open();
    expect([keys(state), asked()]).toEqual([['id', 'number', RISK.key], [RISK.key]]);
    state.toggleExtensionColumn(SHOE.key);
    await vi.waitFor(() => expect(asked()).toEqual([RISK.key, `${SHOE.key},${RISK.key}`]));
    expect(state.currentQuery().get('with')).toBe(`${SHOE.key},${RISK.key}`);
    expect(state.headers[2]).toMatchObject({ key: SHOE.key, sortable: false, align: 'end' });
    // switching off needs no new values
    state.toggleExtensionColumn(RISK.key);
    await nextTick();
    expect([keys(state), asked().length]).toEqual([['id', 'number', SHOE.key], 2]);
    close();
  });

  it('stand in front of the buttons of the list', async () => {
    const { state, close } = await open({ columns: [{ key: 'id', title: 'Id' }, { key: 'actions', title: 'Aktionen' }], columnChooser: false });
    expect(keys(state)).toEqual(['id', RISK.key, 'actions']);
    close();
  });

  it('keep the choice for plugins that are off at the moment', async () => {
    settings = { 'nuevo5.lists': { hidden: { '/articles': ['number', 'ext.gone.a'] }, extra: { '/articles': ['ext.gone.b', SHOE.key] } } };
    const { state, close } = await open();
    expect([keys(state), asked()]).toEqual([['id', SHOE.key, RISK.key], [`${SHOE.key},${RISK.key}`]]);
    state.toggleColumn('number');
    state.toggleExtensionColumn(SHOE.key);
    state.saveView({ name: 'Meine', columns: true, term: true, favorite: false });
    await nextTick();
    expect(state.views[0]).toMatchObject({ hidden: ['ext.gone.a'], extra: ['ext.gone.b'] });
    expect(state.activeView).toBe(state.views[0]?.id);
    close();
  });

  it('come and go with a view', async () => {
    settings = { 'nuevo5.views': { lists: { '/articles': [{ id: 'a1', name: 'Schuhe', path: '/articles', query: {}, hidden: [RISK.key], extra: [SHOE.key, 'ext.gone.b'] }] } } };
    const { state, close } = await open();
    await state.showView(state.views[0] ?? null);
    expect([state.activeView, keys(state), asked().at(-1)]).toEqual(['a1', ['id', 'number', SHOE.key], SHOE.key]);
    state.toggleExtensionColumn(SHOE.key);
    await nextTick();
    expect(state.activeView).toBeNull();
    await state.showView(null);
    expect(keys(state)).toEqual(['id', 'number', RISK.key]);
    close();
  });

  it('say which plugin failed and mark only its empty cells', async () => {
    meta = { extensionErrors: ['AcmeSize'] };
    const { state, close } = await open();
    expect(state.brokenText).toContain('AcmeSize');
    expect([state.isBroken(RISK.key, null), state.isBroken(RISK.key, 0), state.isBroken('id', null)]).toEqual([true, false, false]);
    // hiding the column loads again, so that the hint goes
    meta = {};
    state.toggleExtensionColumn(RISK.key);
    await vi.waitFor(() => expect([state.broken, asked()]).toEqual([{ plugins: [], columns: [] }, [RISK.key, null]]));
    close();
  });

  it('load their own display once; one that fails leaves the value as text', async () => {
    const error = vi.spyOn(console, 'error').mockImplementation(() => undefined);
    const load = vi.fn(async () => ({ default: { render: () => null } }));
    offered = [RISK, column('bad', { visible: true }), column('money', { visible: true, type: 'money' })];
    register({ cells: [
      { owner, list: 'articles', column: RISK.key, component: load },
      { owner, list: 'articles', column: 'ext.acme-size.bad', component: () => Promise.reject(new Error('gone')) },
    ] });
    const { state, close } = await open();
    await vi.waitFor(() => expect(error).toHaveBeenCalled());
    expect(Object.entries(state.pluginCells).map(([key, cell]) => [key, cell.plugin])).toEqual([[RISK.key, 'Größenberater']]);
    expect(load).toHaveBeenCalledTimes(1);
    expect(state.text({ format: 'money' }, {}, 3)).toBe('3,00');
    close();
  });
});

describe('actions of plugins', () => {
  it('make rows selectable and get the ids of the articles, not of the variants', async () => {
    register({ actions: [add('selection')] });
    const { state, close } = await open();
    expect([state.canSelect, keys(state)]).toEqual([true, ['id', 'number', RISK.key]]);
    state.selected = [11, 12, 13];
    await nextTick();
    expect([state.selectedIds, state.nameOf(5)]).toEqual([[4, 5], 'B']);
    close();
  });

  it('get a column only if the list has no buttons itself', async () => {
    register({ actions: [add('row')] });
    const own = await open();
    expect(keys(own.state)).toEqual(['id', 'number', RISK.key, 'plugin-actions']);
    own.close();
    const other = await open({ columns: [{ key: 'id', title: 'Id' }, { key: 'actions', title: 'Aktionen' }], columnChooser: false });
    expect(keys(other.state)).toEqual(['id', RISK.key, 'actions']);
    other.close();
  });

  it('stay away without the right', async () => {
    register({ actions: [add('selection', { rights: [['acme_size', 'write']] })] });
    const { state, close } = await open();
    expect(state.canSelect).toBe(false);
    close();
  });
});

describe('choice of columns', () => {
  it('never exceeds ten', () => {
    const many = Array.from({ length: 12 }, (_, index) => column(`c${index}`, { visible: true }));
    expect(shownExtensions(many, { hidden: [], extra: [] })).toHaveLength(10);
  });

  it('stores what differs from the default of the plugin', () => {
    const start = { hidden: [], extra: [] };
    expect(toggleExtension([SHOE, RISK], start, RISK.key)).toEqual({ hidden: [RISK.key], extra: [] });
    expect(toggleExtension([SHOE, RISK], toggleExtension([SHOE, RISK], start, SHOE.key), SHOE.key)).toEqual(start);
    expect(presentColumns(['id', RISK.key, 'ext.gone.a'], [RISK])).toEqual(['id', RISK.key]);
    expect([showsView({ query: {}, hidden: [], extra: [SHOE.key] }, {}, [], []), showsView({ query: {}, hidden: [], extra: [SHOE.key] }, {}, [], [SHOE.key])]).toEqual([false, true]);
  });

  it('keeps the values in a row that was edited', () => {
    const row = { id: 1, articleId: 2, ext: { 'acme-size': { risk: 'x' } } } as never;
    expect(withArticleFields(row, { id: 1, articleId: 2, name: 'Neu' } as never)).toMatchObject({ name: 'Neu', ext: { 'acme-size': { risk: 'x' } } });
  });
});

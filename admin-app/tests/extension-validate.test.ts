// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Checks of what plugins add. Plugins without TypeScript can pass anything.
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { ActionDefinition, PageDefinition, TabDefinition } from '../../plugin-sdk/admin/index';
import { cardsFor, cellFor, clearRegistry, commit, emotionElements, emptyRegistration, tabsFor, tileFor } from '../src/extensions/registry';
import * as validate from '../src/extensions/validate';

const owner = { plugin: 'AcmeSize', label: 'Größenberater', prefix: 'acme-size' };
const view = { render: () => null };
const component = (): Promise<typeof view> => Promise.resolve(view);
const none = emptyRegistration();
const page = (values: object): ReturnType<typeof validate.page> => validate.page({ name: 'a', path: 'a', title: 'title', component, ...values } as PageDefinition, owner, none);

beforeEach(() => { vi.spyOn(console, 'error').mockImplementation(() => undefined); });
afterEach(() => { vi.restoreAllMocks(); clearRegistry(); });

describe('pages', () => {
  it('get their address below the plugin', () => {
    expect([page({ path: '' }).path, page({ path: 'tables/:id(\\d+)/rows' }).path, page({}).route]).toEqual(['/ext/acme-size', '/ext/acme-size/tables/:id(\\d+)/rows', 'ext.acme-size.a']);
  });

  it.each(['/a', 'a/', 'a//b', '..', 'A', 'a/engine', 'files', 'a/:id', 'a/:id(.*)', ':id(\\d+)/:id(\\d+)', undefined, 5])('refuse the path %s', (path) => {
    expect(() => page({ path })).toThrow('path');
  });

  it.each([
    ['name', { name: 'A b' }], ['title', { title: '' }], ['component', { component: view }], ['rights', { rights: [] }], ['rights', { rights: ['acme', 'read'] }], ['rights', { rights: [['acme']] }],
    ['menu.area', { menu: { area: 'help', label: 'a' } }], ['menu.label', { menu: { area: 'own' } }], ['icon', { menu: { area: 'own', label: 'a', icon: '"/><script>' } }], ['order', { menu: { area: 'own', label: 'a', order: '5' } }],
    ['menu', { path: ':id(\\d+)', menu: { area: 'own', label: 'a' } }], ['replaces', { replaces: {} }],
  ])('name the mistake (%s)', (what, values) => {
    expect(() => page(values)).toThrow(what);
  });

  it('refuse a name or an address that is used already', () => {
    const known = { ...none, pages: [page({ name: 'a', path: 'x/:id(\\d+)' })] };
    const add = (name: string, path: string) => () => validate.page({ name, path, title: 'title', component }, owner, known);
    expect(add('a', 'y')).toThrow('name');
    expect(add('b', 'x/:nr(\\d+)')).toThrow('path');
    expect(add('b', 'y')).not.toThrow();
  });

  it('take a component as well as a module, always with the same function', async () => {
    const own = page({});
    expect([await own.component(), await page({ component: () => Promise.resolve({ default: view }) }).component()]).toEqual([{ default: view }, { default: view }]);
    expect(own.component).toBe(own.component);
  });
});

describe('parts of pages', () => {
  const tab = (values: Partial<TabDefinition> = {}): ReturnType<typeof validate.tab> => validate.tab('article', { name: 'a', title: 't', component, ...values }, owner, []);

  it('are sorted and hidden by right, by the plugin and after an error in visible()', () => {
    commit({ ...emptyRegistration(), tabs: [
      tab({ name: 'late', order: 300 }), tab({ name: 'first', order: 1 }), tab({ name: 'right', rights: [['acme', 'read']] }),
      tab({ name: 'five', visible: ({ id }) => id === 5 }), tab({ name: 'error', visible: () => { throw new Error('x'); } }),
    ] });
    const names = (id: number, may: boolean): string[] => tabsFor('article', id, () => may).map((item) => item.key.replace('acme-size.', ''));
    expect([names(5, true), names(6, false), tabsFor('order', 5, () => true)]).toEqual([['first', 'right', 'five', 'late'], ['first', 'late'], []]);
  });

  it('have cards beside the pages of records, but not for categories', () => {
    const card = (kind: string, position: string) => () => validate.card(kind as never, { name: 'a', title: 't', component, position } as never, owner, none);
    commit({ ...emptyRegistration(), cards: [card('order', 'side')()] });
    expect([cardsFor('order', 'side', 1, () => true).length, cardsFor('order', 'main', 1, () => true).length]).toEqual([1, 0]);
    expect(card('category', 'side')).toThrow('kind');
    expect(card('order', 'top')).toThrow('position');
  });

  it('have actions with a result the backend can show', async () => {
    const action = (values: object) => validate.action({ place: 'selection', on: 'articles', name: 'a', label: 'l', run: () => undefined, ...values } as unknown as ActionDefinition, owner, none);
    const run = vi.fn().mockResolvedValue({ message: { key: 'done', values: { count: 2 } }, failed: [{ id: 5, reason: 'x' }], reload: true });
    expect(await action({ run }).run({ ids: [5, 6] })).toEqual({ message: { key: 'plugin.acme-size.done', values: { count: 2 } }, failed: [{ id: 5, reason: 'x' }], reload: true });
    expect([await action({}).run({ ids: [1] }), action({}).max, action({ max: 20 }).max, action({ max: 9000 }).max]).toEqual([{}, 500, 20, 500]);
    expect(action({ confirm: { title: 'a', confirmLabel: 'b', danger: true } }).confirm).toEqual({ title: { key: 'plugin.acme-size.a', values: {} }, text: null, confirmLabel: { key: 'plugin.acme-size.b', values: {} }, danger: true });
    for (const values of [{ place: 'top' }, { on: 'article' }, { place: 'record' }, { run: null }, { max: 0 }, { confirm: {} }]) {
      expect(() => action(values)).toThrow();
    }
  });

  it('have cells, tiles and elements of the plugin', () => {
    commit({ ...emptyRegistration(), cells: [validate.cell('articles', 'table', component, owner, none)], tiles: [validate.tile('acme-size-missing', component, owner, none)], elements: [validate.element({ xType: 'emotion-acme', form: component, icon: 'M0 0' }, owner, none)] });
    expect([cellFor('articles', 'ext.acme-size.table')?.owner.plugin, cellFor('orders', 'ext.acme-size.table'), tileFor('acme-size-missing')?.owner.plugin, tileFor('sales')]).toEqual(['AcmeSize', null, 'AcmeSize', null]);
    expect(emotionElements()[0]?.element).toMatchObject({ xType: 'emotion-acme', icon: 'M0 0' });
    expect(() => validate.tile('sales', component, owner, none)).toThrow('begin');
    expect(() => validate.cell('articles', 'a b', component, owner, none)).toThrow('column');
    expect(() => validate.element({ xType: '' }, owner, none)).toThrow('xType');
  });
});

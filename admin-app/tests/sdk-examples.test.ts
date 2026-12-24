// @vitest-environment client-templates
// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Examples and templates of the plugin SDK (plugin-sdk/): they pass the type check, their build has the files the backend
// accepts, and the backend takes everything they add. The server part: tests/Functional/PluginSdk/PluginSdkExampleTest.php.
import { execFile } from 'node:child_process';
import { cpSync, mkdirSync, mkdtempSync, readdirSync, readFileSync, rmSync, symlinkSync } from 'node:fs';
import { join } from 'node:path';
import { promisify } from 'node:util';
import { runInNewContext } from 'node:vm';
import { afterAll, afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { type Component, h } from 'vue';
import { createMemoryHistory, createRouter, RouterView } from 'vue-router';
import { parts } from '../src/extensions/files';
import { useOpenTabsStore } from '../src/stores/openTabs';
import { actionsFor, cardsFor, cellFor, clearRegistry, emotionElements, extensionPages, tabsFor, tileFor } from '../src/extensions/registry';
import { extensions } from '../src/extensions/state';
import { i18n } from '../src/i18n';
import { problem, type World, world } from './support/extensions';
import { createApp, TreeNode } from './support/nodeTree';

// import.meta.url is the address of a page in this environment
const app = process.cwd();
const sdk = join(app, '../plugin-sdk');
const own = JSON.parse(readFileSync(join(app, 'package.json'), 'utf8')) as { dependencies: Record<string, string>; devDependencies: Record<string, string> };
// Below admin-app/, so that the packages of the plugin find their own dependencies as after "npm install"
const work = mkdtempSync(join(app, '.sdk-examples-'));
const errors = vi.spyOn(console, 'error');
const run = promisify(execFile);
// the import of Node.js itself, without Vite
const native = 'data:text/javascript,export default (url) => import(url)';

afterAll(() => { rmSync(work, { recursive: true, force: true }); });
beforeEach(() => { errors.mockReset(); });
afterEach(() => {
  clearRegistry();
  vi.unstubAllGlobals();
});

/** Copy of a plugin with its packages from admin-app/ */
function install(folder: string): string {
  const target = join(work, folder.replaceAll('/', '-'));
  cpSync(join(sdk, folder), target, { recursive: true });
  const { devDependencies } = JSON.parse(readFileSync(join(target, 'package.json'), 'utf8')) as { devDependencies: Record<string, string> };
  for (const [name, version] of Object.entries(devDependencies)) {
    if (name !== '@nuevo5/admin-sdk') {
      expect(`${name} ${version}`).toBe(`${name} ${own.dependencies[name] ?? own.devDependencies[name]}`);
    }
    const link = join(target, 'node_modules', name);
    mkdirSync(join(link, '..'), { recursive: true });
    symlinkSync(name === '@nuevo5/admin-sdk' ? join(sdk, 'admin') : join(app, 'node_modules', name), link);
  }
  return target;
}

async function tool(folder: string, file: string, ...args: string[]): Promise<void> {
  try {
    await run(process.execPath, [join(app, 'node_modules', file), ...args], { cwd: folder, env: { PATH: process.env.PATH, NODE_ENV: 'production' } });
  } catch (error) {
    const { stdout, stderr } = error as { stdout?: string; stderr?: string };
    throw new Error(`${file}: ${stdout ?? ''}${stderr ?? ''}`, { cause: error });
  }
}

/** Starts a built or plain plugin as the backend does. */
async function start(plugin: string, prefix: string, folder: string): Promise<World> {
  const used = world({ [plugin]: () => undefined });
  const { default: load } = await import(/* @vite-ignore */ native) as { default: (url: string) => Promise<{ default?: unknown }> };
  parts.importModule = (url) => load(`file://${folder}/${url.split('/Resources/admin/')[1]!}`);
  // the page itself needs a browser
  used.router.beforeEach(() => false);
  await used.router.push(`/ext/${prefix}`);
  expect(errors.mock.calls).toEqual([]);
  expect(extensions.loaded).toEqual([plugin]);
  return used;
}

/** Text and content of a component, drawn without a browser: Vuetify's components stay elements with their properties */
async function draw(load: (() => Promise<unknown>) | undefined, props: Record<string, unknown> = {}, address = '/drawn'): Promise<TreeNode> {
  const { default: component } = await load!() as { default: Component };
  const pages = extensionPages().map((page) => ({ path: page.path, name: page.route, component: page.component as () => Promise<Component> }));
  const router = createRouter({ history: createMemoryHistory(), routes: [...pages, { path: '/drawn', component, props: () => props }] });
  await router.push(address);
  const app = createApp({ render: () => h(RouterView) });
  app.config.warnHandler = () => undefined;
  const root = new TreeNode('root');
  app.use(router).use(i18n).mount(root);
  await new Promise((resolve) => { setTimeout(resolve, 20); });
  expect(errors.mock.calls).toEqual([]);
  return root;
}

describe('example with a build', () => {
  it('is built and adds everything to the backend', async () => {
    const folder = install('examples/AcmeSizeAdvisor');
    // one after the other, so that the tests running at the same time keep their processor
    await tool(folder, 'vite/bin/vite.js', 'build');
    await tool(folder, 'vue-tsc/bin/vue-tsc.js', '--noEmit');

    const built = join(folder, 'Resources/admin');
    const files = readdirSync(built);
    expect(files).toEqual(expect.arrayContaining(['extension.json', 'index.js', 'style.css']));
    expect(files.filter((file) => !/^(?:extension\.json|index\.js|style\.css|(?:main|part)-[a-z0-9_]{8,}\.js)$/.test(file))).toEqual([]);
    expect(readFileSync(join(built, 'index.js'), 'utf8')).toMatch(/^export \{ default \} from '\.\/main-[a-z0-9_]{8,}\.js';\n$/);
    const code = files.filter((file) => file.endsWith('.js')).map((file) => readFileSync(join(built, file), 'utf8')).join('\n');
    expect(code).not.toMatch(/from\s*["'](?:vue|@nuevo5)|\/index\.js["']|<style/);
    expect(code.length).toBeLessThan(250_000);

    const used = await start('AcmeSizeAdvisor', 'acme-size-advisor', built);
    expect(extensionPages().map(({ route }) => route)).toEqual(['tables', 'table-new', 'table', 'assign'].map((name) => `ext.acme-size-advisor.${name}`));
    const all = (): boolean => true;
    const actions = [actionsFor('record', 'article', all, 1), actionsFor('row', 'articles', all), actionsFor('selection', 'articles', all), actionsFor('toolbar', 'articles', all)];
    expect(actions.map((found) => found.map(({ key }) => key))).toEqual(['clear', 'clear', 'assign', 'tables'].map((name) => [`acme-size-advisor.${name}`]));
    const elements = emotionElements();
    expect(elements.map(({ element }) => element.xType)).toEqual(['acme-size-table']);
    // every component can be loaded and is one
    const components = [
      ...extensionPages(), ...tabsFor('article', 1, all), ...cardsFor('order', 'side', 1, all),
      cellFor('articles', 'ext.acme-size-advisor.table'), tileFor('acme-size-advisor-gaps'), { component: elements[0]?.element.form },
    ].map((item) => item?.component);
    expect(components).toHaveLength(9);
    for (const component of components) {
      expect(await component?.()).toHaveProperty('default.setup');
    }

    // and shows what the server answers
    i18n.global.locale.value = 'de';
    const table = { id: 7, name: 'Hemden', rows: [{ size: 'M', chest: [90, 96], waist: [74, 80], hip: [96, 102] }] };
    let assigned: number | null = 7;
    const answer = (path: string): unknown => {
      const route = path.replace('/plugins/acme-size-advisor', '').replace(/\?.*/, '');
      const answers: Record<string, unknown> = {
        '/tables': { data: [{ id: 7, name: 'Hemden', rows: 1, articles: 3 }] },
        '/tables/7': table,
        '/articles/5': { tableId: assigned, tables: [{ value: 7, label: 'Hemden' }] },
        '/orders/5': { data: [{ id: 1, number: 'SW1', name: 'Oxford', table: 'Hemden' }] },
      };
      if (!(route in answers)) {
        throw new Error(`no answer for ${path}`);
      }
      return answers[route];
    };
    used.server.answer = answer;
    const [tables, create, edit, assign, tab, card, cell, tile, form] = components;
    const record = { recordId: 5, changed: null, readonly: false };
    expect((await draw(tables)).text).toContain('Hemden');
    expect((await draw(create, {}, '/ext/acme-size-advisor/tables/new')).text).toContain('Neue Tabelle');
    const fields = (await draw(edit, {}, '/ext/acme-size-advisor/tables/7')).all('v-text-field');
    expect(fields.map(({ props }) => props['modelValue'] ?? props['model-value'])).toEqual(expect.arrayContaining(['Hemden', 'M']));
    // a table that is gone does not stay under the open records
    const tabs = useOpenTabsStore();
    tabs.open('/ext/acme-size-advisor/tables/7', 'Hemden');
    tabs.open('/ext/acme-size-advisor/tables/8', 'Hosen');
    used.server.answer = () => { throw problem(404); };
    await draw(edit, {}, '/ext/acme-size-advisor/tables/8');
    expect(tabs.tabs.map(({ title }) => title)).toEqual(['Hemden']);
    used.server.answer = answer;
    expect((await draw(assign, {}, '/ext/acme-size-advisor/assign?ids=5,6')).text).not.toBe('');
    const open = await draw(tab, record);
    const chosen = (): unknown => { const { props } = open.all('v-select')[0]!; return props['modelValue'] ?? props['model-value'] ?? null; };
    expect(chosen()).toBe(7);
    // the tab that is open follows the action "remove"
    assigned = null;
    used.server.answer = (path) => (path.endsWith('/assign') ? { done: 1, missing: [] } : answer(path));
    await actionsFor('record', 'article', all, 1)[0]!.run({ id: 5 });
    await new Promise((resolve) => { setTimeout(resolve, 20); });
    expect(chosen()).toBe(null);
    expect((await draw(card, record)).text).toContain('Oxford');
    expect((await draw(cell, { value: 'Hemden' })).text).toBe('Hemden');
    expect((await draw(cell, { value: null })).text).toBe('–');
    expect((await draw(tile, { data: { missing: 2, active: 8 } })).text).toMatch(/2.*8/);
    expect((await draw(form, { modelValue: { table_id: '7' }, fields: [], errors: {}, readonly: false })).text).toContain('M');
  }, 180_000);
});

describe('smallest plugin', () => {
  it('works without a build', async () => {
    i18n.global.locale.value = 'de';
    await start('AcmeHello', 'acme-hello', join(sdk, 'examples/AcmeHello/Resources/admin'));
    expect(extensionPages().map(({ path }) => path)).toEqual(['/ext/acme-hello']);
    const root = await draw(extensionPages()[0]!.component);
    expect(root.text).toContain('Diese Seite kommt aus einem Plugin.');
    const button = root.all('v-btn')[0] ?? root.all('VBtn')[0];
    expect(button?.text).toBe('Geklickt: 0');
    button?.click();
    await Promise.resolve();
    expect(button?.text).toBe('Geklickt: 1');
  });
});

describe('templates', () => {
  it('for the backend is built', async () => {
    const folder = install('templates/admin-extension');
    // one after the other, so that the tests running at the same time keep their processor
    await tool(folder, 'vite/bin/vite.js', 'build');
    await tool(folder, 'vue-tsc/bin/vue-tsc.js', '--noEmit');
    await start('AcmeExample', 'acme-example', join(folder, 'Resources/admin'));
    expect(extensionPages()).toHaveLength(1);
  }, 180_000);

  it('for the shop is built to one file with its own Vue', async () => {
    const folder = install('templates/storefront-vue');
    await tool(folder, 'vite/bin/vite.js', 'build');
    expect(readdirSync(join(folder, 'Resources/frontend/js'))).toEqual(['acme-example-box.js']);
    expect(readdirSync(join(folder, 'Resources/frontend/css'))).toEqual(['acme-example-box.css']);
    const code = readFileSync(join(folder, 'Resources/frontend/js/acme-example-box.js'), 'utf8');
    expect(code).not.toMatch(/process\.env|jQuery|^import /m);
    // runs without a page it could change
    const listeners: string[] = [];
    const document = { readyState: 'loading', addEventListener: (name: string) => listeners.push(name), createElement: () => ({}) };
    runInNewContext(code, { document, window: {}, console });
    expect(listeners).toEqual(['nuevo5:before-replace', 'nuevo5:after-replace', 'nuevo5:listing-changed', 'DOMContentLoaded']);
  }, 180_000);
});

describe('size advisor in the shop', () => {
  const status = { textContent: '' };
  const values = { chest: '', waist: '', hip: '' };
  const listeners = new Map<string, (event: unknown) => void>();
  const row = (size: string, chest: string, waist: string, hip: string): object => ({ dataset: { size, chest, waist, hip } });
  const section = { dataset: { match: 'Deine Größe:', noMatch: 'Keine', empty: 'Leer' }, querySelectorAll: () => [row('S', '90', '74', '96'), row('M', '96', '80', '102')] };
  const form = {
    hidden: true,
    elements: { chest: { get value() { return values.chest; } }, waist: { get value() { return values.waist; } }, hip: { get value() { return values.hip; } } },
    querySelector: () => status,
    closest: () => section,
  };
  const root = { querySelectorAll: () => [form] };

  beforeEach(() => {
    listeners.clear();
    form.hidden = true;
    const document = { readyState: 'complete', addEventListener: (name: string, listener: (event: unknown) => void) => { listeners.set(name, listener); }, ...root };
    runInNewContext(readFileSync(join(sdk, 'examples/AcmeSizeAdvisor/Resources/frontend/js/size-table.js'), 'utf8'), { document });
  });

  it('shows the form at the start and in parts of the page that are replaced', () => {
    expect(form.hidden).toBe(false);
    form.hidden = true;
    listeners.get('nuevo5:after-replace')?.({ detail: { element: root } });
    expect(form.hidden).toBe(false);
  });

  it.each([
    [{ chest: '88', waist: '', hip: '' }, 'Deine Größe: S'],
    [{ chest: '88', waist: '78', hip: '95' }, 'Deine Größe: M'],
    [{ chest: '120', waist: '', hip: '' }, 'Keine'],
    [{ chest: '', waist: '', hip: '' }, 'Leer'],
  ])('recommends for %o', (given, text) => {
    Object.assign(values, given);
    const preventDefault = vi.fn();
    listeners.get('submit')?.({ target: form, preventDefault });
    expect(preventDefault).toHaveBeenCalledOnce();
    expect(status.textContent).toBe(text);
  });
});

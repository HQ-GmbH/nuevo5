// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Start of the plugins with a part in the backend: a plugin that fails, hangs or changes never harms the backend.
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { AdminSdk } from '../../plugin-sdk/admin/index';
import { parts } from '../src/extensions/files';
import { scriptsChanged } from '../src/extensions/list';
import { actionsFor, extensionPages, tabsFor } from '../src/extensions/registry';
import { checkPlugins, extensions, hasNotice, pluginsChanged, startAgain } from '../src/extensions/state';
import { i18n } from '../src/i18n';
import { useOpenTabsStore } from '../src/stores/openTabs';
import { useSessionStore } from '../src/stores/session';
import { entry, problem, world } from './support/extensions';

const component = (): Promise<never> => new Promise(() => undefined);
const page = (sdk: AdminSdk, name = 'tables'): void => sdk.pages.add({ name, path: name, title: 'title', component });
const everything = (): boolean => true;
const errors = vi.fn();
const warnings = vi.fn();

beforeEach(() => {
  errors.mockReset();
  warnings.mockReset();
  vi.spyOn(console, 'error').mockImplementation(errors);
  vi.spyOn(console, 'warn').mockImplementation(warnings);
});
afterEach(() => {
  vi.useRealTimers();
  vi.restoreAllMocks();
  vi.unstubAllGlobals();
});

/** Opens the page although its component never arrives: only the way there is of interest */
async function open(used: ReturnType<typeof world>, address: string): Promise<string> {
  let reached = '';
  const remove = used.router.beforeEach((to) => { reached = `${String(to.name)} ${to.fullPath}`; return false; });
  await used.router.push(address);
  remove();
  return reached;
}

describe('start of the plugins', () => {
  it('opens a bookmark of a page a plugin adds', async () => {
    const used = world({ AcmeSize: page });
    expect(await open(used, '/ext/acme-size/tables?a=1#b')).toBe('ext.acme-size.tables /ext/acme-size/tables?a=1#b');
    expect(used.imported).toEqual(['/custom/plugins/AcmeSize/Resources/admin/index.js?v=9f3c2a71b0d4e856']);
    expect(await open(used, '/ext/acme-size/other')).toBe('not-found /ext/acme-size/other');
    expect(used.requests.filter((path) => path === '/extensions')).toHaveLength(1);
  });

  it('asks for nothing before the sign-in and on the emergency page', async () => {
    const used = world({ AcmeSize: page });
    useSessionStore().session = null;
    await used.router.push('/orders');
    expect(used.router.currentRoute.value.name).toBe('login');
    await open(used, '/plugin-rescue');
    expect(used.requests).toEqual([]);
  });

  it('does not even ask if the sign-in says that there are no plugins', async () => {
    const used = world({ AcmeSize: page });
    useSessionStore().session = { ...useSessionStore().session!, extensions: { enabled: false, sdk: '1.0', state: 'b', data: [] } };
    await open(used, '/orders');
    expect(used.requests).toEqual([]);
    expect([extensions.mode, extensions.enabled, extensions.known]).toEqual(['ready', false, 'b']);
  });

  it('loads nothing without a plugin that has a script', async () => {
    const used = world({}, { data: [entry('AcmeServer', { entry: null }), entry('AcmeOld', { status: 'sdk_too_old', baseUrl: null, entry: null, hash: null })] });
    await open(used, '/orders');
    expect([used.imported, extensions.mode, hasNotice.value]).toEqual([[], 'ready', true]);
  });

  it.each([['another host', { baseUrl: '//evil.example/' }], ['a scheme', { baseUrl: 'https://evil.example/' }], ['a script in the hash', { hash: '1&x' }], ['a path upwards', { entry: '../index.js' }]])('refuses a list with %s', async (_what, values) => {
    const used = world({ AcmeSize: page }, { data: [entry('AcmeSize', values)] });
    await open(used, '/orders');
    expect([used.imported, extensions.loaded]).toEqual([[], []]);
  });

  it('starts without plugins if the server does not answer, and says so', async () => {
    const used = world({ AcmeSize: page }, problem(500));
    expect(await open(used, '/orders')).toBe('orders /orders');
    expect([extensions.mode, hasNotice.value]).toEqual(['failed', true]);
    // an older server does not know them: nothing to say
    await open(world({}, problem(404)), '/orders');
    expect([extensions.mode, hasNotice.value]).toEqual(['ready', false]);
  });

  it('takes back everything a plugin has added before it fails', async () => {
    const used = world({
      AcmeBroken: (sdk) => { page(sdk); sdk.tabs.add('article', { name: 'a', title: 'a', component }); throw new Error('x'); },
      AcmeGone: new Error('404'),
      AcmeSize: page,
    }, { data: [entry('AcmeBroken', { styles: ['broken.css'] }), entry('AcmeGone'), entry('AcmeSize', { styles: ['style.css'] })] });
    await open(used, '/orders');
    expect(extensionPages().map((item) => item.route)).toEqual(['ext.acme-size.tables']);
    expect([tabsFor('article', 1, everything), used.router.hasRoute('ext.acme-broken.tables')]).toEqual([[], false]);
    expect([...used.styles].map((link) => link.href)).toEqual(['/custom/plugins/AcmeSize/Resources/admin/style.css?v=9f3c2a71b0d4e856']);
    expect(extensions.failed.map((item) => [item.plugin, item.reason])).toEqual([['AcmeBroken', 'error'], ['AcmeGone', 'error']]);
  });

  it('waits five seconds for a plugin and ignores what it adds later', async () => {
    vi.useFakeTimers();
    let answer = (): void => undefined;
    const used = world({
      AcmeSlow: async (sdk) => { page(sdk, 'early'); await new Promise<void>((resolve) => { answer = resolve; }); page(sdk, 'late'); },
      AcmeSize: page,
    });
    const opened = open(used, '/orders');
    await vi.waitFor(() => expect(used.imported).toHaveLength(2));
    await vi.advanceTimersByTimeAsync(4_900);
    expect(extensionPages()).toEqual([]);
    await vi.advanceTimersByTimeAsync(200);
    expect(await opened).toBe('orders /orders');
    answer();
    await vi.advanceTimersByTimeAsync(0);
    expect(extensionPages().map((item) => item.route)).toEqual(['ext.acme-size.tables']);
    expect(warnings.mock.calls.flat().join()).toContain('"late" is ignored');
    expect(extensions.failed).toEqual([{ plugin: 'AcmeSlow', label: 'AcmeSlow Label', reason: 'slow' }]);

    // the next start in this window does not wait again, until the plugin has other files or the user wants it
    const again = world({ AcmeSlow: page }, {}, used.storage);
    await open(again, '/orders');
    expect([again.imported, extensions.failed.length]).toEqual([[], 1]);
    const updated = world({ AcmeSlow: page }, { data: [entry('AcmeSlow', { hash: 'b2' })] }, used.storage);
    await open(updated, '/orders');
    expect(extensions.loaded).toEqual(['AcmeSlow']);
    startAgain();
    expect([used.storage.size, updated.reload.mock.calls.length]).toEqual([0, 1]);
  });

  it('does not count the time in which another plugin keeps the browser busy', async () => {
    vi.useFakeTimers();
    let answer = (): void => undefined;
    const used = world({ AcmeSize: async (sdk) => { await new Promise<void>((resolve) => { answer = resolve; }); page(sdk); } });
    const opened = open(used, '/orders');
    await vi.waitFor(() => expect(used.imported).toHaveLength(1));
    // no timer runs meanwhile
    vi.setSystemTime(Date.now() + 20_000);
    await vi.advanceTimersByTimeAsync(500);
    answer();
    await vi.advanceTimersByTimeAsync(0);
    expect(await opened).toBe('orders /orders');
    expect([extensions.loaded, extensions.failed]).toEqual([['AcmeSize'], []]);
  });

  it('never calls a plugin whose file arrives too late', async () => {
    vi.useFakeTimers();
    const used = world({ AcmeSize: page });
    const register = vi.fn();
    let arrive = (_module: { default: unknown }): void => undefined;
    parts.importModule = () => new Promise((resolve) => { arrive = resolve; });
    const opened = open(used, '/orders');
    await vi.advanceTimersByTimeAsync(5_100);
    await opened;
    arrive({ default: register });
    await vi.advanceTimersByTimeAsync(0);
    expect(register).not.toHaveBeenCalled();
  });

  it('leaves out only the addition that is wrong', async () => {
    const used = world({ AcmeSize: (sdk) => { page(sdk); page(sdk); sdk.tabs.add('nothing' as never, { name: 'a', title: 'a', component }); sdk.actions.add({ place: 'toolbar', on: 'orders', name: 'go', label: 'go', run: () => undefined }); } });
    await open(used, '/orders');
    expect([extensionPages().length, actionsFor('toolbar', 'orders', everything).length, errors.mock.calls.length]).toEqual([1, 1, 2]);
  });

  it('starts without plugins after a start that did not end, and names them', async () => {
    const used = world({ AcmeSize: () => { throw new Error('ends the test'); }, AcmeLoop: page });
    let marked: string | undefined;
    parts.importModule = (url) => { marked ??= used.storage.get('nuevo5.extensions.starting'); return Promise.resolve({ default: url.includes('Loop') ? page : () => undefined }); };
    await open(used, '/orders');
    expect(used.storage.size).toBe(0);
    expect(marked).toContain('AcmeLoop Label');

    // as if the window had frozen while loading
    const next = world({ AcmeLoop: page }, {}, new Map([['nuevo5.extensions.starting', marked ?? '']]));
    await open(next, '/orders');
    expect([extensions.mode, extensions.crashed, next.requests]).toEqual(['crashed', ['AcmeSize Label', 'AcmeLoop Label'], []]);
    startAgain();
    expect([next.storage.size, next.reload.mock.calls.length]).toEqual([0, 1]);
  });

  it('does not take a quick reload for a start that did not end', async () => {
    const used = world({ AcmeSize: new Promise<never>(() => undefined) });
    void open(used, '/orders');
    await vi.waitFor(() => expect(used.storage.has('nuevo5.extensions.starting')).toBe(true));
    used.leave();
    expect(used.storage.size).toBe(0);
  });

  it('switches the plugins off by the address, for this window', async () => {
    const used = world({ AcmeSize: page });
    expect(await open(used, '/?extensions=off&a=1')).toBe('home /?a=1');
    expect([extensions.mode, used.requests, used.storage.get('nuevo5.extensions.off')]).toEqual(['off', [], '1']);
    const again = world({ AcmeSize: page }, {}, used.storage);
    expect(await open(again, '/ext/acme-size/tables')).toBe('not-found /ext/acme-size/tables');
    expect(extensions.mode).toBe('off');
  });

  it('keeps the address through the sign-in', async () => {
    const used = world({ AcmeSize: page });
    useSessionStore().session = null;
    await used.router.push('/?extensions=off');
    expect(used.router.currentRoute.value.query.redirect).toBe('/?extensions=off');
  });

  it('loads the page anew for another user, as modules stay loaded', async () => {
    const used = world({ AcmeSize: page });
    await open(used, '/orders');
    used.signIn(2);
    await open(used, '/orders');
    expect(used.assign).toHaveBeenCalledWith('/orders');
    expect(used.requests.filter((path) => path === '/extensions')).toHaveLength(1);
  });

  it('runs the entry of a build once, and its parts use the same Vue', async () => {
    const used = world({ AcmeBuild: page });
    // the import of Node.js itself: like browsers, it keeps modules by their address with "?v="
    const native = 'data:text/javascript,export default (url) => import(url)';
    const { default: load } = await import(/* @vite-ignore */ native) as { default: (url: string) => Promise<{ default?: unknown }> };
    parts.importModule = (url) => load(new URL(`./fixtures/extension/${url.split('/').at(-1)}`, import.meta.url).href);
    await open(used, '/ext/acme-build');
    expect(errors.mock.calls).toEqual([]);
    expect(extensions.loaded).toEqual(['AcmeBuild']);
    i18n.global.locale.value = 'de';
    const { default: part } = await extensionPages()[0]!.component();
    expect((part as { render: () => { children: string } }).render().children).toBe('Tabellen 1');
    expect((globalThis as { extensionRuns?: string[] }).extensionRuns).toEqual(['main', 'part']);
  });
});

describe('plugins that change while somebody works', () => {
  it('are noticed with the menu; the page is never loaded anew by itself', async () => {
    const used = world({ AcmeSize: page });
    used.server.menuState = 'a';
    await open(used, '/orders');
    await useSessionStore().loadMenu();
    expect([pluginsChanged.value, hasNotice.value]).toEqual([false, false]);
    used.server.menuState = 'b';
    expect(await checkPlugins()).toBe(true);
    expect([hasNotice.value, used.reload.mock.calls.length, extensionPages().length]).toEqual([true, 0, 1]);
  });

  it('are not loaded from any more, and a missing route asks for the state', async () => {
    let sdk: AdminSdk | null = null;
    const used = world({ AcmeSize: (given) => { sdk = given; page(given); } });
    used.server.menuState = 'b';
    await open(used, '/orders');
    await expect(sdk!.api.get('/plugins/acme-size/tables')).rejects.toMatchObject({ name: 'SdkProblem', status: 404, code: null, fields: [] });
    await vi.waitFor(() => expect(pluginsChanged.value).toBe(true));
    const before = used.imported.length;
    await expect(sdk!.load('pages/other.js')).rejects.toThrow('changed');
    expect(used.imported).toHaveLength(before);
  });

  it('are noticed before the first file of a page is loaded, as the menu may be older', async () => {
    let sdk: AdminSdk | null = null;
    const used = world({ AcmeSize: (given) => { sdk = given; } });
    used.server.menuState = 'a';
    await open(used, '/orders');
    await useSessionStore().loadMenu();
    used.server.menuState = 'b';
    await expect(sdk!.load('pages/a.js')).rejects.toThrow('changed');
    expect(used.imported).toHaveLength(1);
  });

  it('need a reload after an own action only if a script changed', async () => {
    const used = world({ AcmeSize: page });
    used.server.menuState = 'b';
    await open(used, '/orders');
    await useSessionStore().loadMenu();
    // another plugin without a part in the backend was installed: nothing to tell
    used.server.list = { enabled: true, sdk: '1.0', state: 'b', data: [entry('AcmeSize'), entry('AcmeServer', { entry: null })] };
    expect([await scriptsChanged(), pluginsChanged.value]).toEqual([false, false]);
    used.server.list = { enabled: true, sdk: '1.0', state: 'c', data: [entry('AcmeSize', { hash: 'c3' })] };
    expect(await scriptsChanged()).toBe(true);
    used.server.list = { enabled: true, sdk: '1.0', state: 'd', data: [] };
    expect(await scriptsChanged()).toBe(true);
  });
});

describe('object of a plugin', () => {
  async function connected(): Promise<{ sdk: AdminSdk; used: ReturnType<typeof world> }> {
    let sdk: AdminSdk | null = null;
    const used = world({ AcmeSize: (given) => { sdk = given; } });
    await open(used, '/orders');
    return { sdk: sdk!, used };
  }

  it('keeps the texts in the namespace of the plugin and names those that are missing', async () => {
    const { sdk } = await connected();
    const own = i18n.global.t('nav.menu');
    sdk.texts({ de: { nav: { menu: 'Fremd' }, count: '{count} Tabelle | {count} Tabellen', only: 'Nur deutsch' }, en: { nav: { menu: 'Other' }, count: '{count} table | {count} tables' } });
    i18n.global.locale.value = 'en';
    expect([sdk.locale.value, sdk.t('nav.menu'), sdk.t('count', { count: 1 }), sdk.t('count', { count: 3 }), sdk.t('only')]).toEqual(['en', 'Other', '1 table', '3 tables', 'Nur deutsch']);
    i18n.global.locale.value = 'de';
    expect([i18n.global.t('nav.menu'), sdk.t('nav.menu')]).toEqual([own, 'Fremd']);
    expect(warnings.mock.calls.flat().join()).toContain('missing in one language: only');
  });

  it('has links, addresses and requests of this plugin', async () => {
    const { sdk, used } = await connected();
    expect(sdk.plugin).toEqual({ name: 'AcmeSize', label: 'AcmeSize Label', version: '1.0.0', prefix: 'acme-size' });
    expect(sdk.pageLink('tables', { id: '5' }, { a: 'b' })).toEqual({ name: 'ext.acme-size.tables', params: { id: '5' }, query: { a: 'b' } });
    for (const kind of ['customer', 'order', 'article', 'category'] as const) {
      expect(used.router.resolve(sdk.recordLink(kind, 5)).path).toMatch(/\/5$/);
    }
    expect([sdk.asset('icons/a.svg'), sdk.apiUrl(`${sdk.apiBase}/image`)]).toEqual(['/custom/plugins/AcmeSize/Resources/admin/icons/a.svg?v=9f3c2a71b0d4e856', '/admin-api/v1/plugins/acme-size/image']);
    const open_ = useOpenTabsStore();
    open_.open('/customers/5', 'Max Muster');
    open_.open('/orders/5', '20002');
    sdk.closeRecord(sdk.recordLink('customer', 5));
    sdk.closeRecord(sdk.recordLink('customer', 6));
    expect(open_.tabs.map(({ path }) => path)).toEqual(['/orders/5']);
    expect(() => sdk.asset('../../config.xml')).toThrow();
    await expect(sdk.api.get('//evil.example/x')).rejects.toThrow('one slash');
    used.server.answer = () => ({ data: [1] });
    expect(await sdk.api.delete(`${sdk.apiBase}/tables`, { ids: [1] })).toEqual({ data: [1] });
    used.server.answer = () => { throw problem(422, 'invalid'); };
    await expect(sdk.api.post('/orders/5')).rejects.toMatchObject({ status: 422, code: 'invalid' });
  });

  it('loads a file once, and anew after a failure under another address', async () => {
    const { sdk, used } = await connected();
    const view = { render: () => null };
    let fail = true;
    parts.importModule = (url) => { used.imported.push(url); return fail ? Promise.reject(new Error('offline')) : Promise.resolve({ default: (given: unknown) => ({ ...view, sdk: given === sdk }) }); };
    await expect(sdk.load('pages/a.js')).rejects.toThrow('offline');
    fail = false;
    const first = await sdk.load('pages/a.js');
    expect([first, await sdk.load('pages/a.js')]).toEqual([{ ...view, sdk: true }, first]);
    expect(used.imported.slice(1).map((url) => url.split('admin/')[1])).toEqual(['pages/a.js?v=9f3c2a71b0d4e856', 'pages/a.js?v=9f3c2a71b0d4e856&retry=1']);
  });
});

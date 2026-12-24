// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Plugin management: order of the requests, questions before them, texts for every answer, upload and emergency page.
// The pages run without a browser (see countriesCurrenciesPages.test.ts).
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { type ComponentInternalInstance, createRenderer, effectScope, h, ssrContextKey } from 'vue';
import { createMemoryHistory, createRouter, type Router, RouterView } from 'vue-router';
import { type AdminApiClient, ApiError, type Problem } from '../src/api/client';
import type { PluginDetails, PluginUpload } from '../src/api/types/plugins';
import { parseConfig } from '../src/config';
import { reportDirty } from '../src/dirtyPages';
import extensionTexts from '../src/extensions/i18n';
import { extensions, resetExtensions } from '../src/extensions/state';
import type { ExtensionEntry, ExtensionList } from '../src/extensions/types';
import { isAborted, nextStep, pluginProblemText, reinstallSteps } from '../src/features/plugins/management';
import texts from '../src/features/plugins/managementTexts';
import module from '../src/features/plugins/module';
import { i18n, loadModuleMessages } from '../src/i18n';
import { createAdminRouter } from '../src/router';
import { useSessionStore } from '../src/stores/session';
import { entry } from './support/extensions';

const { ask, askToClearCaches } = vi.hoisted(() => ({
  ask: vi.fn<(question: { title: string; text?: string; warning?: string; requireText?: string }) => Promise<boolean>>(),
  askToClearCaches: vi.fn<(caches: string[]) => Promise<void>>(),
}));
vi.mock('../src/composables/confirm', () => ({ useConfirm: () => ask }));
vi.mock('../src/clearCaches', async (original) => ({ ...await original<object>(), askToClearCaches }));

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

function problem(status: number, code?: string, more: Partial<Problem> = {}): ApiError {
  return new ApiError({ type: 'about:blank', title: 'Problem', status, ...(code === undefined ? {} : { code }), ...more });
}

function details(change: Partial<PluginDetails> = {}): PluginDetails {
  return {
    name: 'QxDemo', label: 'Demo', description: null, author: null, link: null, version: '1.0.0', updateVersion: null, format: 'plugin', core: false,
    active: true, installed: true, inSafeMode: false, installedAt: null, updatedAt: null, filesPresent: true, filesWritable: true, hasIcon: false, hasConfig: false,
    can: { install: false, activate: false, deactivate: true, update: false, uninstall: true, keepData: true, delete: false },
    changelog: [], requires: [], requiredBy: [], licence: null, packages: [],
    consequences: { shoppingWorldElements: 0, cronJobs: 2, menuEntries: 0, themes: 0, paymentMethods: 0, configValues: 0 },
    ...change,
  };
}

function uploaded(change: Partial<PluginUpload> = {}): PluginUpload {
  return {
    id: 'a1', plugin: 'QxDemo', label: { de: 'Demo', en: null }, format: 'plugin', version: '1.1.0', author: null, files: 3, exists: true, installed: true, active: true,
    installedVersion: '1.0.0', result: 'ok', checks: [], ...change,
  };
}

const result = { plugin: 'QxDemo', installed: true, active: true, message: null, caches: [], themes: null, loadCheck: null };

describe('requests', () => {
  it('reinstall keeps the data if possible and activates only what was active', () => {
    expect(reinstallSteps(details())).toEqual([
      { action: 'uninstall', body: { keepData: true, force: true } }, { action: 'install' }, { action: 'activate' },
    ]);
    const other = details({ active: false, can: { ...details().can, keepData: false } });
    expect(reinstallSteps(other)).toEqual([{ action: 'uninstall', body: { keepData: false, force: true } }, { action: 'install' }]);
  });

  it('an upload is followed by installing, by updating or by nothing', () => {
    const can = { ...details().can, install: true, update: true };
    expect(nextStep(uploaded({ installed: false }), { can })).toBe('install');
    expect(nextStep(uploaded(), { can })).toBe('update');
    expect(nextStep(uploaded(), { can: { ...can, update: false } })).toBeNull();
  });

  it('recognises an ended request and names every other problem', () => {
    expect(isAborted(problem(500, 'plugin_aborted').problem)).toBe(true);
    expect(isAborted(problem(500).problem)).toBe(true);
    expect(isAborted(problem(500, 'plugin_failed').problem)).toBe(false);
    expect(pluginProblemText(problem(409, 'busy').problem)).toBe('pluginProblem.busy');
    expect(pluginProblemText(problem(413).problem)).toBe('pluginProblem.size');
    expect(pluginProblemText(problem(403, 'password_cancelled').problem)).toBe('save.passwordCancelled');
    expect(pluginProblemText(problem(0).problem)).toBe('save.offline');
    expect(pluginProblemText(problem(422, 'archive_invalid', { archive: { reason: 'path', entry: '../a' } }).problem)).toEqual(['archive.path', { entry: '../a' }]);
    expect(pluginProblemText(problem(422, 'archive_invalid', { archive: { reason: 'new_reason', entry: null } }).problem)).toEqual(['archive.invalid', { entry: '–' }]);
    const inUse = { ...problem(409, 'theme_in_use').problem, usedBy: [{ shopName: 'Shop' }], childNames: ['Child'] };
    expect(pluginProblemText(inUse as Problem)).toEqual(['pluginProblem.theme_in_use', { names: 'Shop, Child' }]);
  });
});

describe('texts', () => {
  it('explain why the server cannot try plugins', () => {
    // Codes of PluginLoadObstacle
    expect(Object.keys(texts.de.pluginTrial.reason)).toEqual(['disabled', 'functions_blocked', 'no_php', 'not_started', 'other_version', 'missing_extensions', 'shop_fails', 'other']);
    expect(Object.keys(texts.en.pluginTrial.reason)).toEqual(Object.keys(texts.de.pluginTrial.reason));
  });

  // As PluginPackageInspector answers them: code and level
  const CHECKS = [
    'name_ok', 'name_reserved_error', 'name_core_error', 'name_taken_error', 'linked_error', 'writable_ok', 'writable_error', 'encrypted_warning', 'encrypted_error',
    'class_ok', 'class_error', 'manifest_ok', 'manifest_error', 'manifest_missing_warning', 'requirements_ok', 'requirements_error', 'syntax_ok', 'syntax_error',
    'syntax_foreign_warning', 'newer_version_ok', 'same_version_warning', 'older_version_warning', 'extension_error', 'extension_files_warning', 'sdk_ok', 'sdk_warning',
    'prefix_ok', 'prefix_error', 'rights_error', 'rights_taken_error', 'rights_new_ok', 'sdk_services_warning',
  ];

  it('explain every check and every problem', () => {
    expect(Object.keys(texts.de.pluginUpload.checks).sort()).toEqual([...CHECKS].sort());
    for (const code of Object.keys(texts.de.pluginProblem)) {
      expect([pluginProblemText(problem(409, code).problem)].flat()[0]).toBe(`pluginProblem.${code}`);
    }
  });
});

interface Page<T> {
  state: T;
  router: Router;
  close: () => void;
}

/** Opens the page; $state are the variables of its setup. */
async function open<T>(path: string, name: string, api: object, rights: string[] = ['read', 'install', 'update', 'upload'], router?: Router): Promise<Page<T>> {
  const session = useSessionStore();
  session.use(api as AdminApiClient);
  vi.spyOn(session, 'can').mockImplementation((_resource, privilege) => rights.includes(privilege ?? ''));
  vi.spyOn(session, 'loadMenu').mockResolvedValue(undefined);
  const used = router ?? createRouter({ history: createMemoryHistory(), routes: module.routes });
  await used.push(path);
  const app = createApp({ render: () => h(RouterView) });
  app.config.warnHandler = () => undefined;
  app.provide(ssrContextKey, {});
  app.use(used).use(i18n).mount(element());
  const instance = (): (ComponentInternalInstance & { setupState: T }) | undefined => used.currentRoute.value.matched.at(-1)?.instances.default?.$ as never;
  await vi.waitFor(() => expect(used.currentRoute.value.name).toBe(name));
  await vi.waitFor(() => expect(instance()?.setupState).toBeDefined());

  return { state: instance()!.setupState, router: used, close: () => app.unmount() };
}

beforeAll(async () => {
  await Promise.all([...module.routes.map(({ component }) => component()), import('../src/features/plugins/PluginRescueView.vue')]);
}, 60_000);

beforeEach(async () => {
  setActivePinia(createPinia());
  i18n.global.locale.value = 'de';
  await loadModuleMessages('plugins');
  ask.mockReset().mockResolvedValue(true);
  askToClearCaches.mockReset().mockResolvedValue(undefined);
  vi.stubGlobal('window', { addEventListener: vi.fn(), removeEventListener: vi.fn() });
});
afterEach(() => vi.unstubAllGlobals());

interface PluginPage {
  plugin: PluginDetails | null;
  message: { type: string; text: string; detail?: string | null; rescue?: string } | null;
  keepData: boolean;
  openUninstall: () => void;
  uninstall: () => Promise<void>;
  reinstall: () => Promise<void>;
  remove: () => Promise<void>;
  deactivate: () => Promise<void>;
  rescue: (name: string) => Promise<void>;
  activate: () => Promise<void>;
  update: () => Promise<void>;
}

/** Answers GET as the server does; $reason: why it cannot try plugins beforehand. */
const answers = (plugin: PluginDetails, reason: string | null) => vi.fn((path: string) => Promise.resolve(path === '/plugin-load-check' ? { possible: reason === null, reason } : plugin));

describe('plugins the server cannot try beforehand', () => {
  const off = details({ active: false, can: { ...details().can, activate: true, update: true } });

  async function page(plugin: PluginDetails, reason: string | null): Promise<Page<PluginPage> & { post: ReturnType<typeof vi.fn> }> {
    const post = vi.fn().mockResolvedValue(result);
    const opened = await open<PluginPage>('/plugins/QxDemo', 'plugin', { get: answers(plugin, reason), post });
    await vi.waitFor(() => expect(opened.state.plugin).not.toBeNull());
    return { ...opened, post };
  }

  it('switches on without a question if the server can try the plugin', async () => {
    const { state, post, close } = await page(off, null);
    await state.activate();
    expect(ask).not.toHaveBeenCalled();
    expect(post).toHaveBeenCalledWith('/plugins/QxDemo/activate', undefined);
    await state.update();
    expect(ask.mock.lastCall?.[0].warning).toBeUndefined();
    close();
  });

  it('warns beforehand with reason, backup and safe mode, and leaves the choice', async () => {
    const { state, post, close } = await page(off, 'functions_blocked');
    ask.mockResolvedValueOnce(false);
    await state.activate();
    const { warning } = ask.mock.lastCall![0];
    for (const part of [texts.de.pluginTrial.reason.functions_blocked, 'Datensicherung', 'abgesicherte Modus', '/plugin-rescue']) {
      expect(warning).toContain(part);
    }
    expect(post).not.toHaveBeenCalled();
    await state.activate();
    expect(post).toHaveBeenCalledWith('/plugins/QxDemo/activate', undefined);
    await state.update();
    expect(ask.mock.lastCall?.[0].warning).toBe(warning);
    close();
  });

  it('points to the system check for a reason it does not know, but only those who may open it', async () => {
    const { state, close } = await page(off, 'new_reason');
    await state.activate();
    expect(ask.mock.lastCall?.[0].warning).toContain(`${texts.de.pluginTrial.reason.other} `);
    expect(ask.mock.lastCall?.[0].warning).toContain(texts.de.pluginTrial.help);
    close();
    const other = await page(off, 'new_reason');
    vi.mocked(useSessionStore().can).mockImplementation((resource) => resource === 'pluginmanager');
    await other.state.activate();
    expect(ask.mock.lastCall?.[0].warning).toContain(texts.de.pluginTrial.helpOther);
    expect(ask.mock.lastCall?.[0].warning).not.toContain('Systemprüfung');
    other.close();
  });

  it('asks only once after a double click', async () => {
    const { state, post, close } = await page(off, 'functions_blocked');
    await Promise.all([state.activate(), state.activate(), state.update()]);
    expect(ask).toHaveBeenCalledTimes(1);
    expect(post).toHaveBeenCalledTimes(1);
    await state.activate();
    expect(ask).toHaveBeenCalledTimes(2);
    close();
  });

  it('warns before a reinstallation only if the plugin is switched on again, and never for plugins that are not tried', async () => {
    for (const [plugin, warns] of [[details(), true], [off, false], [details({ format: 'legacy' }), false]] as const) {
      const { state, close } = await page(plugin, 'disabled');
      await state.reinstall();
      expect(ask.mock.lastCall?.[0].warning !== undefined).toBe(warns);
      close();
    }
  });
});

describe('page of a plugin', () => {
  async function page(plugin: PluginDetails, post: ReturnType<typeof vi.fn>): Promise<Page<PluginPage>> {
    const opened = await open<PluginPage>('/plugins/QxDemo', 'plugin', { get: vi.fn().mockResolvedValue(plugin), post });
    await vi.waitFor(() => expect(opened.state.plugin).not.toBeNull());
    return opened;
  }

  it('says what became of the themes of the plugin', async () => {
    const post = vi.fn().mockResolvedValue({ ...result, themes: 'failed' });
    const { state, close } = await page(details(), post);
    await state.reinstall();
    expect(state.message).toMatchObject({ type: 'warning', themes: 'failed' });
    close();
  });

  it('uninstalls with or without the data, as chosen', async () => {
    const post = vi.fn().mockResolvedValue({ ...result, installed: false, active: false, caches: ['config', 'http'] });
    const { state, close } = await page(details(), post);
    state.openUninstall();
    expect(state.keepData).toBe(true);
    await state.uninstall();
    expect(post).toHaveBeenLastCalledWith('/plugins/QxDemo/uninstall', { keepData: true });
    expect(state.message?.text).toBe(texts.de.pluginManage.done.uninstallKept);
    expect(askToClearCaches).toHaveBeenCalledWith(['config', 'http']);

    state.openUninstall();
    state.keepData = false;
    await state.uninstall();
    expect(post).toHaveBeenLastCalledWith('/plugins/QxDemo/uninstall', { keepData: false });
    expect(state.message?.text).toBe(texts.de.pluginManage.done.uninstall);
    close();
  });

  it('says that elements in shopping worlds go only with the data', async () => {
    const consequences = { ...details().consequences, shoppingWorldElements: 3 };
    const asked = (): string => (ask.mock.lastCall as [{ text: string }])[0].text;
    const keeping = await page(details({ consequences }), vi.fn().mockResolvedValue(result));
    await keeping.state.reinstall();
    expect(asked()).not.toContain('Einkaufswelten');
    keeping.close();
    const losing = await page(details({ consequences, can: { ...details().can, keepData: false } }), vi.fn().mockResolvedValue(result));
    await losing.state.reinstall();
    expect(asked()).toContain('Auch seine Elemente in Einkaufswelten (3) werden mit ihren Inhalten gelöscht.');
    ask.mockResolvedValueOnce(false);
    await losing.state.remove();
    expect(asked()).toContain('Auch seine Elemente in Einkaufswelten (3)');
    losing.close();
  });

  it('never proposes to delete data, unless the plugin cannot keep it', async () => {
    const { state, close } = await page(details({ can: { ...details().can, keepData: false } }), vi.fn().mockResolvedValue(result));
    state.openUninstall();
    expect(state.keepData).toBe(false);
    await state.reinstall();
    expect(ask).toHaveBeenLastCalledWith(expect.objectContaining({ requireText: 'QxDemo', danger: true }));
    close();
  });

  it('asks before other plugins lose what they need, and does nothing without a yes', async () => {
    const post = vi.fn().mockResolvedValue(result);
    const { state, close } = await page(details({ requiredBy: [{ name: 'QxOther', label: 'Other' }] }), post);
    ask.mockResolvedValueOnce(false);
    await state.deactivate();
    expect(post).not.toHaveBeenCalled();
    await state.deactivate();
    expect(post).toHaveBeenCalledWith('/plugins/QxDemo/deactivate', { force: true });
    close();
  });

  it('stops a reinstallation at the first failure and shows the message of the plugin', async () => {
    const post = vi.fn((path: string) => (path.endsWith('/install') ? Promise.reject(problem(422, 'plugin_failed', { reason: 'Kaputt', plugin: 'QxDemo' })) : Promise.resolve(result)));
    const { state, close } = await page(details(), post);
    await state.reinstall();
    expect(post.mock.calls.map(([path]) => path)).toEqual(['/plugins/QxDemo/uninstall', '/plugins/QxDemo/install']);
    expect(state.message).toMatchObject({ type: 'error', detail: 'Kaputt' });
    expect(state.message?.text).toContain(texts.de.pluginManage.stopped);
    expect(state.message?.rescue).toBeUndefined();
    close();
  });

  it('explains why a plugin the shop does not start with stays off, and offers no emergency functions', async () => {
    const post = vi.fn().mockRejectedValue(problem(422, 'plugin_load_failed', { reason: 'Class "X" not found', plugin: 'QxDemo' }));
    const { state, close } = await page(details(), post);
    await state.deactivate();
    expect(state.message).toMatchObject({ type: 'error', text: texts.de.pluginProblem.plugin_load_failed, detail: 'Class "X" not found' });
    expect(state.message?.rescue).toBeUndefined();
    close();
  });

  it('says that the server could not try a plugin beforehand', async () => {
    const post = vi.fn().mockResolvedValueOnce({ ...result, loadCheck: 'skipped' }).mockResolvedValueOnce({ ...result, loadCheck: 'passed' });
    const { state, close } = await page(details(), post);
    await state.deactivate();
    expect(state.message).toMatchObject({ type: 'warning', untested: true });
    await state.deactivate();
    expect(state.message).toMatchObject({ type: 'success' });
    expect(state.message).not.toHaveProperty('untested');
    close();
  });

  it('offers the same if the plugin refuses to be switched off or the web server names no plugin', async () => {
    const post = vi.fn().mockRejectedValueOnce(problem(422, 'plugin_failed', { plugin: 'QxDemo' })).mockRejectedValueOnce(problem(502));
    const { state, close } = await page(details(), post);
    await state.deactivate();
    expect(state.message?.rescue).toBe('QxDemo');
    await state.deactivate();
    expect(state.message?.rescue).toBe('QxDemo');
    close();
  });

  it('offers to switch off a plugin that ended the request, through the emergency functions', async () => {
    const post = vi.fn((path: string) => (path.startsWith('/plugin-rescue') ? Promise.resolve({ result: 'deactivated' }) : Promise.reject(problem(500, 'plugin_aborted', { plugin: 'QxDemo' }))));
    const { state, close } = await page(details(), post);
    await state.deactivate();
    expect(state.message).toMatchObject({ type: 'error', rescue: 'QxDemo', text: texts.de.pluginProblem.plugin_aborted });
    await state.rescue('QxDemo');
    expect(post).toHaveBeenLastCalledWith('/plugin-rescue/QxDemo/deactivate');
    expect(state.message?.type).toBe('success');
    close();
  });
});

describe('scripts of plugins in the backend', () => {
  const reload = vi.fn();
  const storage = new Map<string, string>();
  const list = (state: string, data: ExtensionEntry[]): ExtensionList => ({ enabled: true, sdk: '1.0', state, data });

  async function deactivated(answer: ExtensionList): Promise<Page<PluginPage>> {
    const opened = await open<PluginPage>('/plugins/QxDemo', 'plugin', { get: vi.fn((path: string) => Promise.resolve(path === '/extensions' ? answer : details())), post: vi.fn().mockResolvedValue(result) });
    await vi.waitFor(() => expect(opened.state.plugin).not.toBeNull());
    await opened.state.deactivate();
    return opened;
  }

  beforeEach(() => {
    reload.mockReset();
    storage.clear();
    vi.stubGlobal('window', { addEventListener: vi.fn(), removeEventListener: vi.fn(), location: { reload } });
    vi.stubGlobal('sessionStorage', { getItem: (key: string) => storage.get(key) ?? null, setItem: (key: string, value: string) => { storage.set(key, value); }, removeItem: (key: string) => { storage.delete(key); } });
    Object.assign(extensions, { mode: 'ready', known: 'a', entries: [entry('QxDemo')] });
  });
  afterEach(resetExtensions);

  it('are gone only after a reload, which keeps the message', async () => {
    (await deactivated(list('b', []))).close();
    expect(reload).toHaveBeenCalledTimes(1);
    const again = await open<PluginPage>('/plugins/QxDemo', 'plugin', { get: vi.fn().mockResolvedValue(details()) });
    expect(again.state.message?.text).toBe(texts.de.pluginManage.done.deactivate);
    expect(storage.size).toBe(0);
    again.close();
  });

  it('need no reload if they stay the same', async () => {
    (await deactivated(list('b', [entry('QxDemo'), entry('QxServer', { entry: null })]))).close();
    expect([reload.mock.calls.length, extensions.known]).toEqual([0, 'b']);
  });

  it('wait for input that is not saved', async () => {
    const scope = effectScope();
    scope.run(() => reportDirty(() => true));
    ask.mockResolvedValue(false);
    const { close } = await deactivated(list('b', []));
    expect([ask.mock.lastCall?.[0].title, reload.mock.calls.length]).toEqual([extensionTexts.de.extensions.reloadTitle, 0]);
    scope.stop();
    close();
  });
});

describe('safe mode', () => {
  interface ListPage {
    safeMode: { enabled: boolean } | null;
    message: { type: string; text: string } | null;
    switchSafeMode: () => Promise<void>;
  }

  it('asks for every cache a plugin can change and says that the end was interrupted', async () => {
    const off = [{ name: 'QxDemo', label: 'Demo' }];
    const get = vi.fn((path: string) => Promise.resolve(path === '/plugin-load-check' ? { possible: false, reason: 'no_php' } : path === '/plugin-safe-mode' ? { enabled: true, switchedOff: off, active: [] } : { enabled: true, maxBytes: 1, data: [], meta: { total: 0 } }));
    const put = vi.fn().mockResolvedValue({ enabled: true, switchedOff: off, active: [], failed: [{ name: 'QxOther', label: 'Other', reason: null }], caches: [] });
    const { state, close } = await open<ListPage>('/plugins', 'plugins', { get, put, post: vi.fn().mockResolvedValue(undefined) });
    await vi.waitFor(() => expect(state.safeMode?.enabled).toBe(true));
    await state.switchSafeMode();
    expect(ask.mock.lastCall?.[0].warning).toContain(texts.de.pluginTrial.reason.no_php);
    expect(put).toHaveBeenCalledWith('/plugin-safe-mode', { enabled: false });
    expect(state.message?.type).toBe('warning');
    expect(state.message?.text).toContain(texts.de.pluginSafeMode.offPartly);
    expect(askToClearCaches).toHaveBeenCalledWith(['config', 'router', 'template', 'theme', 'http', 'proxy']);
    close();
  });
});

describe('upload', () => {
  interface UploadPage {
    file: File | null;
    upload: PluginUpload | null;
    placed: PluginDetails | null;
    next: string | null;
    message: { rescue?: string; rescuePage?: boolean; text: string } | null;
    check: () => Promise<void>;
    apply: () => Promise<void>;
    goOn: () => Promise<void>;
  }
  const get = (path: string): Promise<unknown> => Promise.resolve(path === '/plugin-uploads' ? { enabled: true, maxBytes: 1000 } : details({ can: { ...details().can, update: true } }));

  it('checks, puts in place, reads the plugins again and updates', async () => {
    const post = vi.fn((path: string) => Promise.resolve(path === '/plugin-uploads' ? uploaded({ result: 'warning' }) : result));
    const { state, router, close } = await open<UploadPage>('/plugin-upload', 'plugin-upload', { get: vi.fn(get), post, delete: vi.fn().mockResolvedValue(undefined) });
    state.file = new File(['x'], 'QxDemo.zip');
    await state.check();
    expect(state.upload?.id).toBe('a1');
    await state.apply();
    expect(post).toHaveBeenCalledWith('/plugin-uploads/a1/apply', { force: true });
    expect(post).toHaveBeenLastCalledWith('/plugins/refresh');
    expect(state.next).toBe('update');
    await state.goOn();
    expect(post).toHaveBeenLastCalledWith('/plugins/QxDemo/update');
    expect(router.currentRoute.value.path).toBe('/plugins/QxDemo');
    close();
  });

  it('points to the emergency functions if the shop cannot read the new files', async () => {
    const post = vi.fn((path: string) => (path === '/plugins/refresh' ? Promise.reject(problem(500)) : Promise.resolve(uploaded())));
    const { state, close } = await open<UploadPage>('/plugin-upload', 'plugin-upload', { get: vi.fn(get), post, delete: vi.fn().mockResolvedValue(undefined) });
    state.file = new File(['x'], 'QxDemo.zip');
    await state.check();
    await state.apply();
    expect(state.placed).toBeNull();
    expect(state.message).toMatchObject({ rescuePage: true, text: texts.de.pluginUpload.unreadable });
    expect(state.message?.rescue).toBeUndefined();
    close();
  });

  it('does not blame the plugin if only the list could not be read again', async () => {
    const post = vi.fn((path: string) => (path === '/plugins/refresh' ? Promise.reject(problem(409, 'busy')) : Promise.resolve(uploaded())));
    const { state, close } = await open<UploadPage>('/plugin-upload', 'plugin-upload', { get: vi.fn(get), post, delete: vi.fn().mockResolvedValue(undefined) });
    state.file = new File(['x'], 'QxDemo.zip');
    await state.check();
    await state.apply();
    expect(state.message).toEqual({ type: 'warning', text: texts.de.pluginUpload.notRead });
    close();
  });

  it('discards an upload that is not put in place', async () => {
    const remove = vi.fn().mockResolvedValue(undefined);
    const { state, close } = await open<UploadPage>('/plugin-upload', 'plugin-upload', { get: vi.fn(get), post: vi.fn().mockResolvedValue(uploaded()), delete: remove });
    state.file = new File(['x'], 'QxDemo.zip');
    await state.check();
    close();
    expect(remove).toHaveBeenCalledWith('/plugin-uploads/a1');
  });
});

describe('emergency page', () => {
  interface RescuePage {
    plugins: Array<{ name: string }> | null;
    works: boolean | null;
    message: string | null;
    signedOut: boolean;
    error: string | null;
    act: (plugin: object, action: string) => Promise<void>;
  }
  const entry = { name: 'QxDemo', label: 'Demo', version: '1', active: true, installed: true, changedAt: null, filesPresent: true, previousVersion: '0.9', writable: true };

  it('opens instead of a page when the shop answers with errors, and works without GET /me', async () => {
    const setCsrfToken = vi.fn();
    const post = vi.fn().mockResolvedValue({ plugin: 'QxDemo', result: 'restored' });
    const get = vi.fn((path: string) => (path === '/plugin-rescue' ? Promise.resolve({ csrfToken: 'token', plugins: [entry] }) : Promise.reject(problem(500))));
    const router = createAdminRouter(parseConfig(null), createMemoryHistory());
    const { state, close } = await open<RescuePage>('/orders', 'plugin-rescue', { get, post, setCsrfToken }, [], router);
    await vi.waitFor(() => expect(state.works).toBe(false));
    expect(setCsrfToken).toHaveBeenCalledWith('token');
    expect(state.plugins).toHaveLength(1);
    await state.act(entry, 'withdraw');
    expect(ask).toHaveBeenCalledTimes(1);
    expect(post).toHaveBeenCalledWith('/plugin-rescue/QxDemo/withdraw');
    expect(state.message).toContain('vorige Version');
    close();
  });

  it('explains the command on the server to those who are not signed in', async () => {
    const router = createAdminRouter(parseConfig(null), createMemoryHistory());
    const { state, close } = await open<RescuePage>('/plugin-rescue', 'plugin-rescue', { get: vi.fn().mockRejectedValue(problem(401)), setCsrfToken: vi.fn() }, [], router);
    await vi.waitFor(() => expect(state.signedOut).toBe(true));
    expect(state.error).toBe(texts.de.pluginRescue.signedOut);
    close();
  });
});

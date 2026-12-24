// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// System information, logs and cron jobs: helpers, and what the pages ask and send. The tests have no browser, so the
// pages run with a renderer that shows nothing.
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { type Component, type ComponentInternalInstance, createRenderer, h, nextTick, ssrContextKey } from 'vue';
import { createMemoryHistory, createRouter } from 'vue-router';
import { type AdminApiClient, ApiError } from '../src/api/client';
import type { Cronjob, ServerCheck, SystemLogEntry } from '../src/api/types/system-info';
import type { ConfirmQuestion } from '../src/composables/confirm';
import CronjobView from '../src/features/system-info/CronjobView.vue';
import { actionKey, fromInput, joinInterval, splitInterval, toInput } from '../src/features/system-info/cronjobs';
import texts from '../src/features/system-info/i18n';
import { areaLabel, collectEntries, levelColor, routeParts } from '../src/features/system-info/logs';
import { checkKey, isSwitch, sortChecks } from '../src/features/system-info/system';
import { i18n, loadModuleMessages, loadSharedMessages } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';

const ask = vi.hoisted(() => vi.fn());
vi.mock('../src/composables/confirm', () => ({ useConfirm: () => ask }));

const check = (name: string, changes: Partial<ServerCheck> = {}): ServerCheck => ({ name, group: 'config', required: '1', version: '1', maxVersion: null, status: 'ok', ...changes });

describe('server check', () => {
  it('shows first what needs attention', () => {
    const sorted = sortChecks([check('a'), check('b', { status: 'warning' }), check('c'), check('d', { status: 'error' })]);
    expect(sorted.map((item) => item.name)).toEqual(['d', 'b', 'a', 'c']);
  });

  it('knows switches and names with dots', () => {
    expect(isSwitch(check('curl_exec'))).toBe(true);
    expect(isSwitch(check('session.auto_start', { required: '0', version: '' }))).toBe(true);
    expect(isSwitch(check('memory_limit', { required: '256M', version: '1' }))).toBe(false);
    expect(checkKey('opcache.jit')).toBe('opcache_jit');
    expect(texts.de.systemInfo.check).toHaveProperty('opcache_jit');
  });
});

describe('logs', () => {
  const area = (key: string): string | null => (key === 'manufacturers' ? 'Hersteller' : null);
  const entry = (position: number): SystemLogEntry => ({ position, date: null, level: 'error', message: 'x', context: [] });

  it('names area and action of an entry', () => {
    expect(routeParts('manufacturers.create')).toEqual({ area: 'manufacturers', action: 'create' });
    expect(routeParts('articles.images.delete')).toEqual({ area: 'articles', action: 'part_delete' });
    expect(routeParts('users.api_key_delete').action).toBe('part_delete');
    expect(['articles.delete_many', 'shipping_methods.delete_many', 'media.trash', 'integration_tokens.revoke'].map((route) => routeParts(route).action)).toEqual(['delete', 'delete', 'delete', 'delete']);
    for (const language of [texts.de, texts.en]) {
      expect(Object.keys(language.sysLogs.action)).toEqual(expect.arrayContaining(['create', 'update', 'delete', 'part_create', 'part_delete', 'start', 'release']));
      expect(language.sysLogs.areas).toHaveProperty('system_log_viewed');
    }
    expect(routeParts('settings.save').action).toBe('update');
    expect(areaLabel({ route: 'manufacturers.update', module: 'Admin-API: manufacturers.update' }, area)).toBe('Hersteller');
    expect(areaLabel({ route: 'new_area.update', module: 'x' }, area)).toBe('new_area.update');
    expect(areaLabel({ route: null, module: 'Artikel' }, area)).toBe('Artikel');
    expect(areaLabel({ route: null, module: 'System log: viewed' }, (key) => (key === 'system_log_viewed' ? 'Angesehen' : null))).toBe('Angesehen');
  });

  it('marks errors and warnings', () => {
    expect([levelColor('critical'), levelColor('warning'), levelColor('info'), levelColor(null)]).toEqual(['error', 'warning', undefined, undefined]);
  });

  it('reads on while a part of the file has no hit, but not for ever', async () => {
    const pages = [{ entries: [], next: 90 }, { entries: [entry(80)], next: 70 }, { entries: [entry(60)], next: null }];
    const load = vi.fn(() => Promise.resolve(pages.shift() ?? { entries: [], next: 1 }));
    expect(await collectEntries(load, null, 1, 4)).toEqual({ entries: [entry(80)], next: 70 });
    expect(load.mock.calls).toEqual([[null], [90]]);
    pages.length = 0;
    expect(await collectEntries(load, 50, 1, 3)).toEqual({ entries: [], next: 1 });
    expect(load).toHaveBeenCalledTimes(5);
  });
});

describe('intervals and times of cron jobs', () => {
  it('finds the texts for both spellings of an action', () => {
    expect(actionKey('article_stock')).toBe('articlestock');
    expect(actionKey('Shopware_CronJob_ArticleStock')).toBe('articlestock');
    expect(actionKey('Shopware_Cronjob_MailLogCleanup')).toBe('maillogcleanup');
    expect(Object.keys(texts.de.cronjobs.known).filter((key) => key !== actionKey(key))).toEqual([]);
  });

  it('splits and joins without a loss', () => {
    for (const seconds of [1, 60, 90, 3600, 7200, 5400, 86400, 604800]) {
      const { amount, unit } = splitInterval(seconds);
      expect(joinInterval(amount, unit), String(seconds)).toBe(seconds);
    }
    expect(splitInterval(90)).toEqual({ amount: 90, unit: 'seconds' });
    expect([joinInterval('', 'days'), joinInterval('0', 'days'), joinInterval('1.5', 'days'), joinInterval('-1', 'days')]).toEqual([null, null, null, null]);
  });

  it('keeps the moment between server and input', () => {
    const input = toInput('2026-12-22T10:05:00+01:00');
    expect(input).toMatch(/^2026-12-2[123]T\d\d:\d5$/);
    expect(fromInput(input)).toBe('2026-12-22T09:05:00.000Z');
    expect([toInput(null), toInput('x'), fromInput('')]).toEqual(['', '', null]);
  });
});

/** Shows nothing */
const element = (): object => ({ getRootNode: () => null });
const { createApp } = createRenderer<object, object>({
  createElement: element, createText: element, createComment: element, setText: () => undefined, setElementText: () => undefined,
  insert: () => undefined, remove: () => undefined, parentNode: element, nextSibling: () => null, patchProp: () => undefined,
});

interface Page {
  edit: { name: string; action: string; active: boolean; amount: string | number; unit: string; everyCall: boolean; nextRunAt: string };
  actionError: string | null;
  actionDone: string | null;
  message: { type: string; text: string } | null;
  save: () => Promise<void>;
  release: () => Promise<void>;
  runNext: () => Promise<void>;
}

const job = (changes: Partial<Cronjob> = {}): Cronjob => ({
  id: 7, title: 'Aufräumen', name: 'Aufräumen', action: 'clearing', active: true, interval: 86400, nextRunAt: '2026-12-23T03:00:21+01:00', lastStartAt: '2026-12-22T03:00:00+01:00', lastEndAt: null,
  state: 'stuck', blocked: true, safeToRelease: true, error: null, origin: 'core', plugin: null, deletable: false, disableOnError: false, informTemplate: '', informMail: '', result: [], handled: true, changed: 'abc', ...changes,
});
const get = vi.fn();
const post = vi.fn();
const put = vi.fn();
const problem = (code: string): ApiError => new ApiError({ type: 'about:blank', title: 'Conflict', status: 409, code });

async function open(id?: string): Promise<Page> {
  const router = createRouter({ history: createMemoryHistory(), routes: ['cronjobs', 'cronjob', 'cronjob-new'].map((name) => ({ path: `/${name}/:id?`, name, component: { render: () => null } })) });
  let instance: ComponentInternalInstance | null = null;
  const app = createApp({ render: () => h(CronjobView as Component, { id, onVnodeMounted: (node: { component: ComponentInternalInstance | null }) => { instance = node.component; } }) });
  app.config.warnHandler = () => undefined;
  app.provide(ssrContextKey, {});
  app.use(router).use(i18n).mount(element());
  for (let round = 0; round < 5; round += 1) {
    await nextTick();
  }

  return (instance as unknown as { setupState: Page }).setupState;
}

describe('page of a cron job', () => {
  afterEach(() => vi.unstubAllGlobals());
  beforeEach(async () => {
    setActivePinia(createPinia());
    i18n.global.locale.value = 'de';
    await loadSharedMessages();
    await loadModuleMessages('system-info');
    vi.stubGlobal('window', { addEventListener: vi.fn(), removeEventListener: vi.fn() });
    ask.mockReset().mockResolvedValue(true);
    get.mockReset().mockImplementation((path: string) => Promise.resolve(path.endsWith('/actions') ? { data: [] } : job()));
    post.mockReset().mockResolvedValue(job({ state: 'waiting', blocked: false }));
    put.mockReset().mockResolvedValue(job());
    const session = useSessionStore();
    session.use({ get, post, put } as unknown as AdminApiClient);
    vi.spyOn(session, 'can').mockReturnValue(true);
  });

  it('releases a run that has ended after a simple question', async () => {
    const page = await open('7');
    await page.release();
    expect(ask).toHaveBeenCalledOnce();
    expect((ask.mock.calls[0]?.[0] as ConfirmQuestion).danger).toBeUndefined();
    expect(post).toHaveBeenCalledWith('/cronjobs/7/release', {});
    expect(page.actionDone).toContain('Freigegeben');
  });

  it('warns of a second start if the run may still work', async () => {
    get.mockImplementation(() => Promise.resolve(job({ state: 'unclear', safeToRelease: false })));
    const page = await open('7');
    ask.mockResolvedValueOnce(false);
    await page.release();
    expect((ask.mock.calls[0]?.[0] as ConfirmQuestion).text).toContain('doppelt');
    expect(post).not.toHaveBeenCalled();
    await page.release();
    expect(post).toHaveBeenCalledWith('/cronjobs/7/release', { confirmed: true });
  });

  it('asks again if the server is not sure any more, and never releases a working run', async () => {
    const page = await open('7');
    post.mockRejectedValueOnce(problem('unclear'));
    await page.release();
    expect(ask).toHaveBeenCalledTimes(2);
    expect(post.mock.calls.map((call) => call[1])).toEqual([{}, { confirmed: true }]);

    post.mockReset().mockRejectedValue(problem('running'));
    get.mockResolvedValue(job());
    const other = await open('7');
    await other.release();
    expect(post).toHaveBeenCalledOnce();
    expect(other.actionError).toContain('arbeitet gerade');
  });

  it('sends the time only if it was changed, and no action of the shop', async () => {
    const page = await open('7');
    page.edit.amount = '2';
    await page.save();
    expect(put).toHaveBeenCalledWith('/cronjobs/7', { name: 'Aufräumen', active: true, disableOnError: false, informTemplate: '', informMail: '', interval: 172800, changed: 'abc' });
    page.edit.nextRunAt = '2026-12-24T05:00';
    await page.save();
    expect((put.mock.calls[1]?.[1] as { nextRunAt: string }).nextRunAt).toBe(new Date(2026, 11, 24, 5).toISOString());
  });

  it('asks before the background processing is slowed down', async () => {
    const page = await open('7');
    put.mockRejectedValueOnce(problem('background_runs'));
    page.edit.active = false;
    await page.save();
    expect((ask.mock.calls[0]?.[0] as ConfirmQuestion).text).toContain('Massenänderungen');
    expect(put.mock.calls[1]?.[1]).toMatchObject({ active: false, confirmed: true });
    expect(page.message?.type).toBe('success');
  });

  it('creates a job', async () => {
    const page = await open();
    expect(get).toHaveBeenCalledWith('/cronjobs/actions');
    Object.assign(page.edit, { name: 'Lager', action: 'Shopware_CronJob_Lager', amount: '15', unit: 'minutes' });
    await page.save();
    expect(post).toHaveBeenCalledWith('/cronjobs', { name: 'Lager', active: true, disableOnError: false, informTemplate: '', informMail: '', action: 'Shopware_CronJob_Lager', interval: 900 });
  });
});

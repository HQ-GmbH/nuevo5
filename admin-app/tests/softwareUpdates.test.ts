// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Updates from the backend: order of the steps, what the page says in each state, and the way to the updater. The tests
// have no browser: they use the rendered text and the state of setup().
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { type Component, type ComponentInternalInstance, createRenderer, createSSRApp, defineComponent, h, ssrContextKey } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { type AdminApiClient, ApiError } from '../src/api/client';
import type { AvailableUpdate, SoftwareUpdateState, UpdateBlocker, UpdateCheck, UpdateCheckKey, UpdateCheckStatus, UpdateSearchResult } from '../src/api/types/software-updates';
import CheckList from '../src/features/software-updates/CheckList.vue';
import texts from '../src/features/software-updates/i18n';
import ManualUpdate from '../src/features/software-updates/ManualUpdate.vue';
import SearchResult from '../src/features/software-updates/SearchResult.vue';
import SoftwareUpdatesView from '../src/features/software-updates/SoftwareUpdatesView.vue';
import TurnOnCard from '../src/features/software-updates/TurnOnCard.vue';
import { missingStep, runSteps, searchProblem, worstStatus } from '../src/features/software-updates/updates';
import UpdateSteps from '../src/features/software-updates/UpdateSteps.vue';
import { i18n, loadModuleMessages, loadSharedMessages } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';

const ask = vi.hoisted(() => vi.fn());
vi.mock('../src/composables/confirm', () => ({ useConfirm: () => ask }));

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
const config = { baseUrl: '/shop', adminPath: 'admin', apiPath: 'admin-api', legacyBackendPath: 'backend' };

function mount<T>(component: Component, props: Record<string, unknown>): T {
  let instance: ComponentInternalInstance | null = null;
  const app = createApp({ render: () => h(component, { ...props, onVnodeMounted: (node: { component: ComponentInternalInstance | null }) => { instance = node.component; } }) });
  app.config.warnHandler = () => undefined;
  app.provide(ssrContextKey, {});
  app.provide('config', config);
  app.use(i18n).mount(element());

  return (instance as unknown as { setupState: T }).setupState;
}

async function text(component: Component, props: Record<string, unknown>): Promise<string> {
  const app = createSSRApp({ render: () => h(component, props) });
  app.config.warnHandler = () => undefined;
  app.provide('config', config);
  const plain = defineComponent((_, { slots }) => () => h('div', slots.default?.()));
  for (const name of ['VCard', 'VCardTitle', 'VCardText', 'VAlert', 'VBtn', 'VChip']) {
    app.component(name, plain);
  }
  return (await renderToString(app.use(i18n))).replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ');
}

const update = (changes: Partial<AvailableUpdate> = {}): AvailableUpdate => ({
  version: '1.2.0', preRelease: false, security: true, releasedAt: '2027-01-10T10:00:00+01:00', size: 1000, notes: { de: 'Schneller', en: 'Faster' }, downloadedBytes: 0, downloaded: false, unpacked: false, ...changes,
});
const check = (key: UpdateCheckKey, status: UpdateCheckStatus, changes: Partial<UpdateCheck> = {}): UpdateCheck => ({ key, status, params: {}, items: [], more: 0, ...changes });
const post = vi.fn();
let allowed = true;

interface Steps {
  download: () => Promise<void>;
  install: () => Promise<void>;
  missing: string | null;
  error: string | null;
  downloaded: boolean;
  backupDone: boolean;
  restoreKnown: boolean;
  acceptWarnings: boolean;
}

beforeEach(async () => {
  vi.unstubAllGlobals();
  setActivePinia(createPinia());
  await loadSharedMessages();
  await loadModuleMessages('software-updates');
  i18n.global.locale.value = 'de';
  post.mockReset();
  ask.mockReset().mockResolvedValue(true);
  allowed = true;
  const session = useSessionStore();
  session.use({ post } as unknown as AdminApiClient);
  vi.spyOn(session, 'can').mockImplementation(() => allowed);
});

describe('order of the steps', () => {
  const ready = { update: update({ downloaded: true }), checks: [check('php', 'ok')], backupDone: true, restoreKnown: true, acceptWarnings: false };

  it('names the first step that is missing', () => {
    expect(missingStep({ ...ready, update: null })).toBe('download');
    expect(missingStep({ ...ready, update: update() })).toBe('download');
    expect(missingStep({ ...ready, checks: null })).toBe('checks');
    expect(missingStep({ ...ready, checks: [check('php', 'error')], acceptWarnings: true })).toBe('errors');
    expect(missingStep({ ...ready, checks: [check('plugins', 'warning')] })).toBe('warnings');
    expect(missingStep({ ...ready, checks: [check('plugins', 'warning')], acceptWarnings: true })).toBeNull();
    expect(missingStep({ ...ready, restoreKnown: false })).toBe('backup');
    expect(missingStep(ready)).toBeNull();
    // What cannot be checked does not stop the update
    expect(worstStatus([check('files', 'unknown'), check('php', 'ok')])).toBe('unknown');
    expect(missingStep({ ...ready, checks: [check('files', 'unknown')] })).toBeNull();
  });

  it('explains only the results that are a problem', () => {
    expect(searchProblem(null)).toBeNull();
    expect(searchProblem('current')).toBeNull();
    expect(searchProblem('available')).toBeNull();
    expect(searchProblem('limited')).toBe('limited');
  });

  it('repeats a step until it is complete, and stops without progress or after leaving the page', async () => {
    const answers = [{ n: 1, complete: false }, { n: 2, complete: false }, { n: 3, complete: true }];
    const step = vi.fn(() => Promise.resolve(answers.shift()!));
    const seen: number[] = [];
    await expect(runSteps(step, ({ n }) => n, ({ n }) => { seen.push(n); }, () => false)).resolves.toBe(true);
    expect(seen).toEqual([1, 2, 3]);
    await expect(runSteps(() => Promise.resolve({ n: 1, complete: false }), ({ n }) => n, () => undefined, () => false)).rejects.toThrow('No progress');
    step.mockClear();
    await expect(runSteps(step, ({ n }) => n, () => undefined, () => true)).resolves.toBe(false);
    expect(step).not.toHaveBeenCalled();
  });
});

describe('texts', () => {
  it('explains every status a check can have, in both languages', () => {
    const possible: Record<UpdateCheckKey, UpdateCheckStatus[]> = {
      version: ['ok', 'error'], php: ['ok', 'error'], database: ['ok', 'error'], config: ['ok', 'error'], linked: ['ok', 'error'], writable: ['ok', 'error'], space: ['ok', 'warning', 'error'], plugins: ['ok', 'warning'], files: ['ok', 'warning', 'unknown'],
    };
    for (const language of ['de', 'en'] as const) {
      const checks = texts[language].softwareUpdates.checks as unknown as Record<string, Record<string, string>>;
      for (const [key, statuses] of Object.entries(possible)) {
        expect(Object.keys(checks[key] ?? {}).sort(), `${language} ${key}`).toEqual(['title', ...statuses].sort());
      }
    }
  });

  it('shows problems first, with sizes and the names of the plugins', async () => {
    const shown = await text(CheckList, { checks: [
      check('php', 'ok', { params: { found: '8.4.1', needed: '8.3.0' } }),
      check('plugins', 'warning', { params: { count: 2 }, items: ['Eins', 'Zwei'], more: 1 }),
      check('config', 'error', { params: { file: 'config_production.php' } }),
      check('space', 'error', { params: { found: 1048576, needed: 5242880 } }),
    ] });
    expect(shown).toContain('Nur 1 MB frei, gebraucht werden etwa 5 MB.');
    expect(shown).toContain('Verschiebe „config_production.php“ danach aus dem Ordner des Shops');
    expect(shown).toContain('2 Plugins anderer Hersteller');
    expect(shown).toContain('und ein weiterer Eintrag');
    expect(shown.indexOf('Freier Speicher')).toBeLessThan(shown.indexOf('Plugins'));
    expect(shown.indexOf('Plugins')).toBeLessThan(shown.indexOf('PHP'));
  });
});

describe('page of an update', () => {
  it('shows the version, the changes and what is missing', async () => {
    const shown = await text(UpdateSteps, { update: update(), installedVersion: '1.1.0' });
    expect(shown).toContain('1. Version 1.2.0 herunterladen');
    expect(shown).toContain('Sicherheitsupdate');
    expect(shown).toContain('Schneller');
    expect(shown).toContain('Lade zuerst das Paket herunter.');
    expect(shown).toContain('Öffne diese Seite in der Kopie');
  });

  it('names a pre-release as such', async () => {
    expect(await text(UpdateSteps, { update: update(), installedVersion: '1.1.0' })).not.toContain('Vorabversion');
    const shown = await text(UpdateSteps, { update: update({ version: '1.2.0-beta.1', preRelease: true }), installedVersion: '1.1.0' });
    expect(shown).toContain('Das ist eine Vorabversion zum Testen.');
  });

  it('only shows a role without the right to update', async () => {
    allowed = false;
    const shown = await text(UpdateSteps, { update: update(), installedVersion: '1.1.0' });
    expect(shown).toContain('Jetzt prüfen');
    expect(shown).not.toContain('Version 1.2.0 installieren');
  });

  it('downloads in steps and checks afterwards', async () => {
    post
      .mockResolvedValueOnce({ bytes: 500, size: 1000, complete: false })
      .mockResolvedValueOnce({ bytes: 1000, size: 1000, complete: true })
      .mockResolvedValueOnce({ version: '1.2.0', checks: [check('php', 'ok')] });
    const page = mount<Steps>(UpdateSteps, { update: update(), installedVersion: '1.1.0' });
    await page.download();
    expect(post.mock.calls.map(([path]) => path as string)).toEqual(['/software-updates/download', '/software-updates/download', '/software-updates/check']);
    expect(page.missing).toBe('backup');
    page.backupDone = true;
    page.restoreKnown = true;
    expect(page.missing).toBeNull();
  });

  it('says that a wrong package was deleted and starts again with the download', async () => {
    post.mockRejectedValueOnce(new ApiError({ type: 'about:blank', title: '', status: 409, code: 'package' }));
    const page = mount<Steps>(UpdateSteps, { update: update({ downloadedBytes: 900 }), installedVersion: '1.1.0' });
    await page.download();
    expect(page.error).toContain('wurde gelöscht');
    expect(page.downloaded).toBe(false);
    expect(post).toHaveBeenCalledTimes(1);
  });

  it('unpacks, starts and sends the code by POST, never in the address', async () => {
    const field: Record<string, unknown> = {};
    const form: Record<string, unknown> = { append: vi.fn(), submit: vi.fn() };
    vi.stubGlobal('document', { createElement: (tag: string) => (tag === 'form' ? form : field), body: { append: vi.fn() } });
    post.mockResolvedValueOnce({ version: '1.2.0', checks: [check('plugins', 'warning', { params: { count: 1 } })] });
    const page = mount<Steps & { runChecks: () => Promise<void> }>(UpdateSteps, { update: update({ downloaded: true }), installedVersion: '1.1.0' });
    await page.runChecks();
    page.backupDone = true;
    page.restoreKnown = true;
    await page.install();
    expect(ask).not.toHaveBeenCalled();

    page.acceptWarnings = true;
    post.mockResolvedValueOnce({ done: 3, total: 3, complete: true }).mockResolvedValueOnce({ path: '/recovery/update/index.php', accessCode: 'geheim' });
    await page.install();
    expect(ask).toHaveBeenCalledTimes(1);
    expect(post).toHaveBeenLastCalledWith('/software-updates/start', { version: '1.2.0', backupDone: true, restoreKnown: true, acceptWarnings: true });
    expect([form.method, form.action, field.name, field.value]).toEqual(['post', '/shop/recovery/update/index.php', 'accessCode', 'geheim']);
    expect(form.submit).toHaveBeenCalledTimes(1);
  });
});

describe('page in each state', () => {
  const STATE: SoftwareUpdateState = {
    installedVersion: '1.0.0', blockers: [], repository: 'HQ-GmbH/nuevo5', enabled: false, dailySearch: false, preReleases: false, usesPreReleases: false, enabledBy: null, enabledAt: null, changed: 'a', searchedAt: null, searchResult: null, running: false, update: null, history: [],
  };

  it('switches updates and daily search on with one click and searches at once', async () => {
    const shown = await text(TurnOnCard, { state: STATE });
    expect(shown).toContain('HQ-GmbH/nuevo5');
    expect(shown).toContain('IP-Adresse');

    const put = vi.fn().mockResolvedValue({ ...STATE, enabled: true, dailySearch: true });
    useSessionStore().use({ get: vi.fn().mockResolvedValue(STATE), put, post } as unknown as AdminApiClient);
    const saved = vi.fn();
    mount<{ turnOn: () => void }>(TurnOnCard, { state: STATE, onSaved: saved }).turnOn();
    await vi.waitFor(() => expect(saved).toHaveBeenCalled());
    expect(put).toHaveBeenCalledWith('/software-updates/settings', { enabled: true, dailySearch: true, preReleases: false, changed: 'a' });

    const page = mount<{ state: SoftwareUpdateState | null; turnedOn: (state: SoftwareUpdateState) => void }>(SoftwareUpdatesView, {});
    await vi.waitFor(() => expect(page.state).not.toBeNull());
    expect(post).not.toHaveBeenCalled();
    post.mockResolvedValue({ ...STATE, enabled: true, dailySearch: true, searchResult: 'current' });
    page.turnedOn({ ...STATE, enabled: true, dailySearch: true });
    expect(post).toHaveBeenCalledWith('/software-updates/search', {});
    await vi.waitFor(() => expect(page.state?.searchResult).toBe('current'));
  });

  it('names one time after which the shop asks again, the one that fits the result', async () => {
    const times: Record<UpdateSearchResult, string> = { current: 'fünf Minuten', available: 'fünf Minuten', invalid: 'fünf Minuten', unreachable: 'eine Minute', limited: 'eine Stunde' };
    for (const [result, time] of Object.entries(times)) {
      const shown = await text(SearchResult, { state: { ...STATE, enabled: true, searchedAt: '2027-01-10T10:00:00+01:00', searchResult: result } });
      expect(shown.match(/fragt frühestens [^.]*/g), result).toEqual([`fragt frühestens ${time} danach erneut nach`]);
    }
    // Never searched, or the result of an earlier version
    for (const searchedAt of [null, '2027-01-10T10:00:00+01:00']) {
      expect(await text(SearchResult, { state: { ...STATE, enabled: true, searchedAt } })).not.toContain('frühestens');
    }
  });

  it('has a text for every reason and every result, in both languages', () => {
    const blockers: UpdateBlocker[] = ['locked', 'no_version', 'no_source', 'no_zip'];
    const problems: UpdateSearchResult[] = ['unreachable', 'limited', 'invalid'];
    for (const language of ['de', 'en'] as const) {
      const { blocked, search } = texts[language].softwareUpdates;
      expect(Object.keys(blocked)).toEqual(['title', ...blockers, 'byHand']);
      expect(problems.filter((problem) => !(problem in search))).toEqual([]);
    }
  });

  it('names the copy before the shop in the steps by hand, in both languages', async () => {
    const german = await text(ManualUpdate, { open: true });
    expect(german.indexOf('In der Kopie einspielen')).toBeGreaterThan(german.indexOf('Kopie des Shops anlegen'));
    expect(german.indexOf('Im Shop einspielen')).toBeGreaterThan(german.indexOf('Prüfen'));
    expect(german).toContain('/recovery/update/');
    i18n.global.locale.value = 'en';
    expect(await text(ManualUpdate, { open: false })).toContain('Install it in the shop');
  });
});

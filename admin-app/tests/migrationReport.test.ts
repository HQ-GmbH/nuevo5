// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Report after the change from Shopware 5: a text in both languages for everything the server can find, and the page
// itself (state of setup(), no browser, see setupChecklist.test.ts).
import { existsSync, readFileSync } from 'node:fs';
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createRenderer, h, ssrContextKey } from 'vue';
import { createMemoryHistory, createRouter, RouterView } from 'vue-router';
import { type AdminApiClient, ApiError } from '../src/api/client';
import type { MigrationFinding, MigrationPlugin, MigrationReport, MigrationShop } from '../src/api/types/migration-report';
import texts from '../src/features/migration-report/i18n';
import module from '../src/features/migration-report/module';
import { i18n, loadModuleMessages, loadSharedMessages } from '../src/i18n';
import { MODULES } from '../src/modules';
import { useSessionStore } from '../src/stores/session';

describe('texts', () => {
  const read = (file: string): string => readFileSync(`../engine/Nuevo5/AdminApi/${file}`, 'utf8');

  // The test run without the PHP part of the repository has nothing to compare with
  it.skipIf(!existsSync('../engine/Nuevo5/AdminApi/Migration/MigrationReport.php'))('has a text for everything the server finds', () => {
    const report = read('Migration/MigrationReport.php');
    const codes = [...report.matchAll(/'((?:no|payment)_[a-z_]+)' =>|'code' => '([a-z]+_[a-z_]*[a-z])'/g)].map((match) => match[1] ?? match[2]).filter((code) => code !== 'leftover_');
    const leftovers = [...read('Migration/MigrationState.php').matchAll(/'([a-z]+)' => \[(?:'nuevo5|self)/g)].map((match) => `leftover_${match[1]}`);
    const figures = [...read('Migration/KeyFigures.php').matchAll(/'([a-z_]+)' => 'SELECT/g)].map((match) => match[1]);
    const reasons = [...read('Maintenance/PageRequests.php').matchAll(/'(shop_[a-z]+)'/g)].map((match) => match[1] ?? '');
    for (const language of ['de', 'en'] as const) {
      const messages = texts[language].migrationReport;
      expect([...new Set([...codes, ...leftovers])].sort()).toEqual(Object.keys(messages.finding).sort());
      expect(figures).toEqual(Object.keys(messages.figures.keys));
      expect([...new Set(reasons)].filter((reason) => !(reason in messages.shops.problem))).toEqual([]);
    }
  });
});

describe('page', () => {
  interface State {
    report: MigrationReport | null;
    shops: MigrationShop[] | null;
    error: string | null;
    shopError: string | null;
    message: string | null;
    orderFindings: MigrationFinding[];
    openFindings: MigrationFinding[];
    allSame: boolean;
    next: { key: string; to: { name: string } }[];
    load: (announce?: boolean) => Promise<void>;
    facts: (plugin: MigrationPlugin) => string;
    pageOf: (finding: MigrationFinding) => { key: string; to: { name: string } } | null;
    amount: (figure: MigrationReport['figures'][number], value: string | null) => string;
  }

  const PLUGIN: MigrationPlugin = { name: 'Example', label: 'Example', version: '1.0', outcome: 'adaptable', license: 'MIT', reasons: [], active: true, installed: true };
  const REPORT: MigrationReport = {
    migration: { version: '1.0.0', startedAt: '2026-12-26T10:00:00+01:00' },
    findings: [{ code: 'no_payment', severity: 'problem', names: [] }, { code: 'leftover_backup', severity: 'hint', names: ['files/backup/x'] }],
    orders: 0,
    figures: [{ key: 'articles', before: '5', after: '5', result: 'same' }, { key: 'settings', before: '5', after: '6', result: 'more' }],
    plugins: [PLUGIN],
    coreFiles: [],
    notes: [],
  };
  const SHOPS: MigrationShop[] = [{ id: 1, name: 'Deutsch', url: 'https://example.org/', problem: null, theme: true }];
  const element = (): object => ({ getRootNode: () => null, focus: () => undefined });
  const { createApp } = createRenderer<object, object>({
    createElement: element, createText: element, createComment: element, setText: () => undefined, setElementText: () => undefined,
    insert: () => undefined, remove: () => undefined, parentNode: element, nextSibling: () => null, patchProp: () => undefined,
  });
  const get = vi.fn();
  const post = vi.fn();
  let app: ReturnType<typeof createApp>;

  async function open(): Promise<() => State> {
    const router = createRouter({ history: createMemoryHistory(), routes: module.routes });
    await router.push('/migration-report');
    app = createApp({ render: () => h(RouterView) });
    app.config.warnHandler = () => undefined;
    app.provide(ssrContextKey, {});
    app.use(router).use(i18n).mount(element());

    return () => (router.currentRoute.value.matched[0]?.instances.default?.$ as unknown as { setupState: State }).setupState;
  }

  beforeEach(async () => {
    setActivePinia(createPinia());
    i18n.global.locale.value = 'de';
    await loadSharedMessages();
    await loadModuleMessages('migration-report');
    get.mockReset().mockResolvedValue(REPORT);
    post.mockReset().mockResolvedValue({ shops: SHOPS });
    vi.stubGlobal('window', { addEventListener: vi.fn(), removeEventListener: vi.fn() });
    useSessionStore().use({ get, post } as unknown as AdminApiClient);
    vi.spyOn(useSessionStore(), 'can').mockReturnValue(true);
  });
  afterEach(() => {
    app.unmount();
    vi.unstubAllGlobals();
  });

  it('separates what prevents orders from what is left to do', async () => {
    const state = await open();
    await vi.waitFor(() => expect(state().shops).toEqual(SHOPS));
    expect(post).toHaveBeenCalledWith('/migration-report/shops/check', {});
    expect(state().orderFindings.map(({ code }) => code)).toEqual(['no_payment']);
    expect(state().openFindings.map(({ code }) => code)).toEqual(['leftover_backup']);
    expect(state().allSame).toBe(true);

    const names = MODULES.flatMap(({ routes }) => (routes ?? []).map(({ name }) => name));
    const pages = [...state().next.map(({ to }) => to.name), ...['no_shipping', 'no_payment', 'payment_without_plugin'].map((code) => state().pageOf({ code, severity: 'problem', names: [] })?.to.name)];
    expect(pages.filter((name) => !names.includes(name ?? ''))).toEqual([]);
  });

  it('writes plugins and numbers', async () => {
    const state = await open();
    await vi.waitFor(() => expect(state().report).not.toBeNull());
    expect(state().facts(PLUGIN)).toBe('Version 1.0 · geht nach Anpassung · Lizenz: MIT · inzwischen wieder aktiv');
    expect(state().facts({ ...PLUGIN, outcome: null, license: null, active: false, installed: false })).toBe('Version 1.0 · inzwischen deinstalliert');
    expect(state().amount({ key: 'order_total', before: null, after: null, result: 'same' }, '1234.5')).toBe('1.234,50');
    expect(state().amount({ key: 'orders', before: null, after: null, result: 'same' }, '1234')).toBe('1.234');
    expect(state().amount({ key: 'orders', before: null, after: null, result: 'unknown' }, null)).toBe('nicht lesbar');
  });

  it('shows the report even if the shops cannot be opened', async () => {
    post.mockRejectedValue(new ApiError({ type: 'about:blank', title: '', status: 500 } as never));
    const state = await open();
    await vi.waitFor(() => expect(state().shopError).not.toBeNull());
    expect(state().report).toEqual(REPORT);
    expect(state().error).toBeNull();

    post.mockResolvedValue({ shops: SHOPS });
    await vi.waitFor(async () => { await state().load(true); expect(state().message).not.toBeNull(); });
    expect(state().shopError).toBeNull();
  });
});

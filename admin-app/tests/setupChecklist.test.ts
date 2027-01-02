// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Setup checklist: where the items lead, a text in both languages for everything the server can find, and the page itself
// (state of setup(), no browser, see shopThemesPage.test.ts).
import { existsSync, readFileSync } from 'node:fs';
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createRenderer, h, ssrContextKey } from 'vue';
import { createMemoryHistory, createRouter, RouterView } from 'vue-router';
import { type AdminApiClient, ApiError } from '../src/api/client';
import type { DemoDataKept, DemoDataState, SetupChecklist, SetupItem } from '../src/api/types/setup-checklist';
import dashboard from '../src/features/dashboard/i18n';
import texts from '../src/features/setup-checklist/i18n';
import DemoData from '../src/features/setup-checklist/DemoData.vue';
import module from '../src/features/setup-checklist/module';
import { itemPages, MORE, morePages, progress } from '../src/features/setup-checklist/setup';
import { i18n, loadModuleMessages, loadSharedMessages } from '../src/i18n';
import { MODULES } from '../src/modules';
import { useSessionStore } from '../src/stores/session';

const question = vi.hoisted(() => vi.fn());
vi.mock('../src/composables/confirm', () => ({ useConfirm: () => question }));

const item = (key: string, changes: Partial<SetupItem> = {}): SetupItem => ({ key, status: 'open', restricted: false, findings: [], facts: [], factCount: 0, skipped: null, ...changes });
const found = (code: string, check: string | null = null, count = 1): SetupItem['findings'][number] => ({ code, count, check, shops: [] });
const all = (_resource: string, _privilege: string): boolean => true;
const names = (entry: SetupItem, can = all): string[] => itemPages(entry, can).map(({ page }) => page);

const german = texts.de.setupChecklist;
const itemsOf = (language: 'de' | 'en') => texts[language].setupChecklist.items as Record<string, { title: string; finding: Record<string, string> }>;

describe('setup checklist', () => {
  it('leads to the pages that solve what was found', () => {
    expect(names(item('mail', { findings: [found('only_file'), found('example_form')] }))).toEqual(['mailSettings', 'forms']);
    expect(names(item('payment', { findings: [found('no_bank_account')] }))).toEqual(['masterData']);
    expect(names(item('payment', { findings: [found('bank_placeholder')] }))).toEqual(['mailTemplates']);
    expect(names(item('articles', { findings: [found('no_article')] }))).toEqual(['newArticle']);
    expect(names(item('mail', { status: 'done' }))).toEqual(['masterData']);
    expect(names(item('software-updates', { findings: [found('off')] }))).toEqual(['turnOnUpdates']);
    expect(names(item('software-updates', { status: 'done' }))).toEqual(['softwareUpdates']);
    expect(names(item('something-new'))).toEqual([]);
  });

  it('adds the system check if the finding comes from there', () => {
    const pages = itemPages(item('https', { findings: [found('https-shop', 'https-shop')] }), all);
    expect(pages.map(({ page }) => page)).toEqual(['shops', 'systemCheck']);
    expect(pages[1]?.to).toEqual({ name: 'system-checks', query: { tab: 'security' } });
    expect(itemPages(item('payment', { findings: [found('payment-unusable', 'payment-unusable')] }), all)[1]?.to).toEqual({ name: 'system-checks', query: { tab: 'data' } });
  });

  it('leaves out pages without a right', () => {
    const can = (resource: string): boolean => resource === 'config';
    expect(names(item('mail', { findings: [found('example_address'), found('example_form')] }), can)).toEqual(['masterData']);
    expect(morePages(can).map(({ page }) => page)).toEqual(['documents', 'locales', 'migration']);
  });

  it('counts what is not needed as finished', () => {
    expect(progress({ open: 3, done: 5, skipped: 1, unknown: 1 })).toEqual({ finished: 6, total: 10, percent: 60 });
    expect(progress({ open: 0, done: 0, skipped: 0, unknown: 0 }).percent).toBe(0);
  });

  it('knows only pages that exist', () => {
    const routes = MODULES.flatMap(({ routes: list }) => (list ?? []).map(({ name }) => name));
    const entries = [...Object.entries(itemsOf('de')).map(([key, { finding }]) => item(key, { findings: Object.keys(finding).map((code) => found(code)) })), ...Object.keys(itemsOf('de')).map((key) => item(key, { status: 'done' }))];
    const pages = [...entries.flatMap((entry) => itemPages(entry, all)), ...morePages(all)];
    for (const { page, to } of pages) {
      expect(routes, page).toContain((to as { name: string }).name);
      expect(german.page, page).toHaveProperty(page);
    }
    for (const entry of entries) {
      expect(itemPages(entry, all).length, entry.key).toBeGreaterThan(0);
    }
    expect(MORE.filter((page) => !(page in german.more))).toEqual([]);
  });
});

describe('texts', () => {
  it('has the same findings and plurals in both languages', () => {
    const english = itemsOf('en');
    expect(Object.keys(english)).toEqual(Object.keys(itemsOf('de')));
    for (const [key, { finding }] of Object.entries(itemsOf('de'))) {
      for (const [code, text] of Object.entries(finding)) {
        expect((english[key]?.finding[code] ?? '').split(' | ').length, `${key}.${code}`).toBe(text.split(' | ').length);
      }
    }
  });

  it('uses the same names on the start page', () => {
    for (const language of ['de', 'en'] as const) {
      expect(dashboard[language].dashboard.setup.item).toEqual(Object.fromEntries(Object.entries(itemsOf(language)).map(([key, { title }]) => [key, title])));
    }
  });

  // The test run without the PHP part of the repository has nothing to compare with
  const file = '../engine/Nuevo5/AdminApi/Setup/SetupItems.php';
  it.skipIf(!existsSync(file))('has a text for every item and finding of the server', () => {
    const source = readFileSync(file, 'utf8');
    expect([...source.matchAll(/new SetupItem\('([a-z-]+)'/g)].map((match) => match[1])).toEqual(Object.keys(itemsOf('de')));
    const codes = [
      ...[...source.matchAll(/(?:SetupFinding|counted|inShops)\('([a-z_]+)'/g)].map((match) => match[1]),
      ...[...source.matchAll(/(?<!\[)'((?:no|not|none|default|example|only|never)_[a-z_]+)'/g)].map((match) => match[1]),
      ...[...source.matchAll(/'(shipping-incomplete|country-without-shipping|payment-unusable|https-shop)'/g)].map((match) => match[1]),
    ];
    const known = Object.values(itemsOf('de')).flatMap(({ finding }) => Object.keys(finding));
    expect(codes.filter((code) => !known.includes(code ?? ''))).toEqual([]);
    expect(known.filter((code) => !codes.includes(code))).toEqual([]);
  });
});

describe('page', () => {
  interface State {
    list: SetupChecklist | null;
    error: string | null;
    message: string | null;
    dialog: boolean;
    dialogError: string | null;
    ask: (entry: SetupItem) => void;
    skip: (reason: string) => Promise<void>;
    restore: (entry: SetupItem) => Promise<void>;
    finding: (entry: SetupItem, value: SetupItem['findings'][number]) => string;
    facts: (entry: SetupItem) => string;
    affected: (value: SetupItem['findings'][number]) => string;
  }

  const element = (): object => ({ getRootNode: () => null, focus: () => undefined });
  const { createApp } = createRenderer<object, object>({
    createElement: element, createText: element, createComment: element, setText: () => undefined, setElementText: () => undefined,
    insert: () => undefined, remove: () => undefined, parentNode: element, nextSibling: () => null, patchProp: () => undefined,
  });
  const LIST: SetupChecklist = { complete: false, counts: { open: 1, done: 0, skipped: 0, unknown: 0 }, items: [item('mail', { findings: [found('example_address')] })] };
  const SKIPPED: SetupChecklist = { complete: true, counts: { open: 0, done: 0, skipped: 1, unknown: 0 }, items: [item('mail', { status: 'skipped', skipped: { reason: 'x', user: null, createdAt: '2026-12-23T10:00:00+01:00' } })] };
  const DEMO: DemoDataState = { present: false, unrecorded: false, incomplete: true, articles: 0, articleCount: 24, own: { articles: 0, orders: 0 }, themeName: 'Responsive', themeChanges: true, allowed: { install: true, remove: true }, run: null };
  const get = vi.fn();
  const post = vi.fn();
  let app: ReturnType<typeof createApp>;

  async function open(): Promise<() => State> {
    const router = createRouter({ history: createMemoryHistory(), routes: module.routes });
    await router.push('/setup-checklist');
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
    await loadModuleMessages('setup-checklist');
    question.mockReset().mockResolvedValue(true);
    get.mockReset().mockImplementation((path: string) => Promise.resolve(path.endsWith('/demo-data') ? DEMO : LIST));
    post.mockReset();
    vi.stubGlobal('window', { addEventListener: vi.fn(), removeEventListener: vi.fn() });
    useSessionStore().use({ get, post } as unknown as AdminApiClient);
  });
  afterEach(() => {
    app.unmount();
    vi.unstubAllGlobals();
  });

  it('marks an item as not needed and takes it back', async () => {
    const state = await open();
    await vi.waitFor(() => expect(state().list).toEqual(LIST));

    state().ask(LIST.items[0]!);
    expect(state().dialog).toBe(true);
    post.mockRejectedValueOnce(new ApiError({ type: 'about:blank', title: '', status: 422, errors: [{ field: 'reason', code: 'characters' }] } as never));
    await state().skip('emoji');
    expect(state().dialog).toBe(true);
    expect(state().dialogError).toContain('Emojis');

    post.mockResolvedValueOnce(SKIPPED);
    await state().skip('Kein Bedarf');
    expect(post).toHaveBeenLastCalledWith('/setup-checklist/items/mail/skip', { reason: 'Kein Bedarf' });
    expect(state().dialog).toBe(false);
    expect(state().list).toEqual(SKIPPED);
    expect(state().message).toContain('E-Mail-Absender');

    post.mockResolvedValueOnce(LIST);
    await state().restore(SKIPPED.items[0]!);
    expect(post).toHaveBeenLastCalledWith('/setup-checklist/items/mail/skip/delete', {});
    expect(state().list).toEqual(LIST);
  });

  it('writes numbers and names, and shows an error', async () => {
    const state = await open();
    await vi.waitFor(() => expect(state().list).not.toBeNull());
    expect(state().finding(item('legal-pages'), found('example_text', null, 12))).toContain('12 sichtbare Shopseiten');
    expect(state().finding(item('legal-pages'), found('example_text'))).toContain('Eine sichtbare Shopseite');
    expect(state().finding(item('mail'), found('something_new'))).toBe('something_new');
    expect(state().affected({ ...found('no_company'), shops: ['Deutsch'] })).toBe('Shop: Deutsch');
    expect(state().affected({ ...found('no_company', null, 7), shops: ['A', 'B'] })).toBe('Shops: A, B und 5 weitere');
    expect(state().facts(item('taxes', { facts: ['19 %', '7 %'], factCount: 2 }))).toBe('19 %, 7 %');
    expect(state().facts(item('taxes', { facts: ['a'], factCount: 3 }))).toBe('a und 2 weitere');

    post.mockRejectedValueOnce(new ApiError({ type: 'about:blank', title: '', status: 403 } as never));
    await state().restore(item('mail'));
    expect(state().error).not.toBeNull();
  });

  describe('sample data', () => {
    interface Demo {
      state: DemoDataState | null;
      error: string | null;
      message: string | null;
      hasOwn: boolean;
      complete: boolean;
      canRemove: boolean;
      left: { title: string; names: string }[];
      stopped: boolean;
      progress: unknown;
      install: () => Promise<void>;
      remove: () => Promise<void>;
      cancel: () => Promise<void>;
      finished: () => Promise<void>;
      stageText: (run: object) => string;
    }
    const RUN = { id: 4, action: 'install' as const, status: 'open' as const, background: true, backgroundError: null, failed: 0, kept: [], createdAt: '2026-12-31 12:00:00', finishedAt: null };
    const changed = vi.fn();
    let kept: DemoDataKept[] = [];
    afterEach(() => {
      kept = [];
    });

    async function demo(state: DemoDataState): Promise<Demo> {
      get.mockImplementation((path: string) => Promise.resolve(path.endsWith('/demo-data') ? state : path.endsWith('/removal') ? { kept } : { ...RUN, type: 'maintenance', done: 1, total: 9, finished: true, result: null, startedAt: null }));
      let instance: { setupState: Demo } | null = null;
      app = createApp({ render: () => h(DemoData, { onChanged: changed, onVnodeMounted: (node) => { instance = node.component as unknown as { setupState: Demo }; } }) });
      app.config.warnHandler = () => undefined;
      app.provide(ssrContextKey, {});
      app.use(i18n).mount(element());
      const found = instance as unknown as { setupState: Demo };
      await vi.waitFor(() => expect(found.setupState.state).not.toBeNull());

      return found.setupState;
    }

    it('starts nothing without the answer to the question', async () => {
      question.mockResolvedValue(false);
      const page = await demo(DEMO);
      await page.install();
      await page.remove();
      expect(question).toHaveBeenCalledTimes(2);
      expect(post).not.toHaveBeenCalled();
    });

    it('says what is created and that the theme changes', async () => {
      const page = await demo(DEMO);
      post.mockResolvedValueOnce({ ...DEMO, run: RUN });
      await page.install();
      const asked = question.mock.calls[0]?.[0] as { text: string; warning?: string; danger: boolean };
      expect(asked.text).toContain('24 Artikel');
      expect(asked.text).toContain('von „Responsive“ auf „nuevo5“');
      expect(asked).toMatchObject({ warning: undefined, danger: false, suggestCancel: false });
      expect(post).toHaveBeenCalledWith('/setup-checklist/demo-data/install', {});
    });

    it('warns in a shop with own data, and tells the server that the warning was read', async () => {
      const page = await demo({ ...DEMO, own: { articles: 5, orders: 1234 }, themeChanges: false });
      expect(page.hasOwn).toBe(true);
      post.mockResolvedValueOnce({ ...DEMO, run: RUN });
      await page.install();
      const asked = question.mock.calls[0]?.[0] as { text: string; warning: string };
      expect(asked.warning).toContain('Eigene Artikel: 5, Bestellungen: 1.234');
      expect(asked.text).not.toContain('Responsive');
      expect(asked).toMatchObject({ danger: true, suggestCancel: true });
      expect(post).toHaveBeenCalledWith('/setup-checklist/demo-data/install', { acceptOwnData: true });
    });

    it('shows the warning if the data of the shop are newer than the page', async () => {
      const page = await demo(DEMO);
      get.mockResolvedValue({ ...DEMO, own: { articles: 1, orders: 0 } });
      post.mockRejectedValueOnce(new ApiError({ type: 'about:blank', title: '', status: 409, code: 'own_data' } as never));
      await page.install();
      expect(page.hasOwn).toBe(true);
      expect(page.error).toBe(german.demo.ownTitle);
    });

    it('ends a run that waits because nothing works in the background', async () => {
      const page = await demo({ ...DEMO, run: { ...RUN, background: false } });
      post.mockResolvedValueOnce({ ...DEMO, run: { ...RUN, status: 'cancelled' } });
      await page.cancel();
      expect(post).toHaveBeenCalledWith('/setup-checklist/demo-data/cancel', {});
      expect(page.message).toBe(german.demo.cancelled);
    });

    it('checks the list again when the run is finished', async () => {
      const page = await demo({ ...DEMO, run: { ...RUN, background: false, backgroundError: 'error' } });
      get.mockResolvedValue({ ...DEMO, present: true, incomplete: false, articles: 24, run: { ...RUN, status: 'done', failed: 1 } });
      changed.mockReset();
      await page.finished();
      expect([page.message, page.error, page.complete]).toEqual([german.demo.installed, german.demo.themeFailed, true]);
      expect(changed).toHaveBeenCalled();
      expect(page.stageText({ result: { stage: 'search' } })).toBe('Suchindex aufbauen');
      expect(page.stageText({ result: { stage: 'article' } })).toBe('SEO-URLs erzeugen');
    });

    it('offers to complete as long as something is missing, also with all articles', async () => {
      expect((await demo({ ...DEMO, present: true, articles: 24 })).complete).toBe(false);
    });

    it('says in the question how much is deactivated or stays, and afterwards what and why', async () => {
      kept = [
        { type: 'article', name: 'N5-1001 Kissen', deactivated: true, reasons: [{ type: 'order', label: null }] },
        { type: 'article', name: 'N5-1002 Meins', deactivated: false, reasons: [{ type: 'changed', label: null }] },
        { type: 'emotion', name: 'Startseite', deactivated: false, reasons: [{ type: 'changed', label: null }, { type: 'free-text-field', label: 'Mein Feld' }, { type: 'category', label: null }] },
      ];
      question.mockResolvedValue(false);
      await (await demo({ ...DEMO, present: true })).remove();
      expect((question.mock.calls[0]?.[0] as { warning: string }).warning).toBe('Es bleiben: Bestellte Artikel, nur deaktiviert: 1; Artikel: 1; Einkaufswelten: 1. Namen und Gründe stehen danach auf dieser Seite.');
      expect(post).not.toHaveBeenCalled();
      const page = await demo({ ...DEMO, run: { ...RUN, action: 'remove', status: 'done', kept } });
      expect(page.left.map((line) => `${line.title}: ${line.names}`)).toEqual([
        'Bestellte Artikel, nur deaktiviert: N5-1001 Kissen',
        'Artikel: N5-1002 Meins (von dir geändert)',
        'Einkaufswelten: Startseite (von dir geändert, verwendet in: Mein Feld, Kategorien)',
      ]);
    });

    it('does not offer to remove articles without a record of their origin', async () => {
      expect((await demo({ ...DEMO, present: true })).canRemove).toBe(true);
      expect((await demo({ ...DEMO, unrecorded: true, incomplete: false, articles: 24 })).canRemove).toBe(false);
    });

    it('does not ask without knowing what stays', async () => {
      const page = await demo({ ...DEMO, present: true });
      get.mockRejectedValueOnce(new Error());
      await page.remove();
      expect(question).not.toHaveBeenCalled();
      expect(page.error).toBe(german.demo.removalFailed);
    });

    it('lists what has stayed, at most five names', async () => {
      const entries = Array.from({ length: 7 }, (_, index) => ({ type: 'media', name: `b${index}`, deactivated: false, reasons: [{ type: 'article', label: null }] }));
      const page = await demo({ ...DEMO, run: { ...RUN, action: 'remove', status: 'done', kept: entries } });
      expect(page.left).toHaveLength(1);
      expect(page.left[0]?.names).toContain('b4 (verwendet in: Artikel) und 2 weitere');
    });

    it('explains that the console is at work', async () => {
      const page = await demo(DEMO);
      post.mockRejectedValueOnce(new ApiError({ type: 'about:blank', title: '', status: 409, code: 'busy' } as never));
      await page.install();
      expect(page.error).toBe(german.demo.busy);
    });
  });
});

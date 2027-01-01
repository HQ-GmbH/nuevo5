// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// The pages of the reports as HTML, after their data has arrived; the components of Vuetify are replaced by plain elements.
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { type Component, createSSRApp, defineComponent, h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { createMemoryHistory, createRouter, RouterView } from 'vue-router';
import { type AdminApiClient, ApiError } from '../src/api/client';
import type { ReportColumn, ReportData, ReportEntry, ReportRow } from '../src/api/types/reports';
import module from '../src/features/reports/module';
import { i18n, loadModuleMessages, loadSharedMessages } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';
import { withoutComments } from './withoutComments';

const entry = (changes: Partial<ReportEntry> = {}): ReportEntry => ({
  name: 'month', plugin: null, label: 'Umsatz nach Monat', hint: 'Bestellungen je Monat', note: 'Ohne Storno.', group: 'turnover', shops: true, amounts: true, maxDays: 3660, listed: true, ...changes,
});
const column = (changes: Partial<ReportColumn>): ReportColumn => ({ name: 'name', type: 'text', label: 'Name', help: null, shopId: null, sortable: true, article: null, ...changes });
const report = (changes: Partial<ReportData> = {}): ReportData => ({
  report: entry(),
  from: '2026-11-01',
  to: '2026-12-22',
  shops: [],
  amount: 'gross',
  currency: 'EUR',
  columns: [column({ type: 'month', label: 'Monat' }), column({ name: 'turnover', type: 'money', label: 'Umsatz brutto', help: 'Mit Versandkosten.' })],
  rows: [{ name: '2026-12', turnover: 1234.5 }, { name: '2026-11', turnover: 0 }],
  totals: { turnover: 1234.5 },
  sort: '-name',
  chart: {
    type: 'columns', categoryType: 'month', categoryLabel: 'Monat', categories: ['2026-11', '2026-12'],
    measures: [{ label: 'Umsatz brutto', valueType: 'money', series: [{ name: 'turnover', label: 'Umsatz brutto', values: [0, 1234.5] }], shares: [] }],
  },
  drills: [],
  path: [],
  page: 1,
  limit: 25,
  total: 2,
  ...changes,
});

const get = vi.fn();

const plain = (tag: string): Component => defineComponent((_, { slots }) => () => h(tag, [slots.default?.(), slots.append?.()]));
/** Table with the cells of the slots, like v-data-table-server */
const table = defineComponent({
  props: { headers: { type: Array, required: true }, items: { type: Array, required: true } },
  setup: (props, { slots }) => () => h('table', [
    h('tr', (props.headers as Array<{ key: string; title: string }>).map((header) => h('th', header.title))),
    ...(props.items as ReportRow[]).map((item) => h('tr', (props.headers as Array<{ key: string }>).map((header) => h('td', slots[`item.${header.key}`]?.({ item }))))),
    props.items.length === 0 ? slots['no-data']?.() : null,
    slots.bottom?.(),
  ]),
});

async function page(path: string): Promise<string> {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [...module.routes, { path: '/articles/:id', name: 'article', component: plain('div') }, { path: '/legacy/:id', name: 'legacy', component: plain('div') }],
  });
  await router.push(path);
  const app = createSSRApp({ render: () => h(RouterView) });
  // The page asks the server while it is set up; the answer is there before it is rendered
  app.mixin({ serverPrefetch: () => new Promise((resolve) => setTimeout(resolve)) });
  for (const [name, tag] of Object.entries({ VCard: 'div', VCardTitle: 'h2', VCardText: 'div', VAlert: 'div', VBtn: 'button', VSelect: 'select', VTextField: 'input', VMenu: 'div', VList: 'ul', VListItem: 'li', VSpacer: 'i', VProgressLinear: 'progress', VIcon: 'i', VChip: 'i', VTable: 'table' })) {
    app.component(name, plain(tag));
  }
  app.component('VDataTableServer', table);
  app.config.warnHandler = (message) => {
    // Attributes of the plain elements
    if (!/Extraneous|injection/.test(message)) {
      throw new Error(message);
    }
  };
  const html = await renderToString(app.use(i18n).use(router));

  return withoutComments(html).replace(/ data-v-\w+(="")?/g, '').replace(/[\u00a0\u202f]/g, ' ');
}

describe('reports', () => {
  beforeEach(async () => {
    setActivePinia(createPinia());
    i18n.global.locale.value = 'de';
    await loadSharedMessages();
    await loadModuleMessages('reports');
    get.mockReset();
    const session = useSessionStore();
    session.use({ get } as unknown as AdminApiClient);
    vi.spyOn(session, 'can').mockReturnValue(true);
  });

  const answers = (data: ReportData | Error): void => {
    get.mockImplementation((path: string) => {
      if (path === '/shops') {
        return Promise.resolve({ data: [] });
      }
      if (path === '/reports') {
        return Promise.resolve({ groups: [{ name: 'turnover', label: 'Umsatz und Bestellungen', reports: [entry(), entry({ name: 'week', label: 'Umsatz nach Kalenderwoche' })] }] });
      }
      return data instanceof Error ? Promise.reject(data) : Promise.resolve(data);
    });
  };

  it('shows the key figures, the chart and the table', async () => {
    answers(report());
    const html = await page('/reports?report=month&from=2026-11-01&to=2026-12-22&amount=net');

    expect(get).toHaveBeenCalledWith('/reports/month?from=2026-11-01&to=2026-12-22&amount=net&page=1&limit=25&chart=1');
    expect(html).toContain('<h1>Umsatz nach Monat</h1>');
    expect(html).toMatch(/<dd[^>]*>1\.234,50 €<\/dd>/);
    // Only <dt> and <dd> directly in the list, not the elements of the card
    expect(html).toMatch(/<dl[^>]*>(<!--.*?-->)?<dt/);
    expect(html).toContain('Dezember 2026');
    expect(html).toContain('Mit Versandkosten.');
    expect(html).toContain('Ohne Storno.');
    expect(html).toContain('Als Tabelle anzeigen');
  });

  it('shows the overview of the days', async () => {
    answers(report({ report: entry({ name: 'daily' }) }));
    const html = await page('/reports/overview');

    expect(get).toHaveBeenCalledWith(expect.stringContaining('/reports/daily?'));
    expect(html).toContain('<h1>Übersicht</h1>');
  });

  it('explains a rate that cannot be right', async () => {
    const rate = column({ name: 'conversion', type: 'percent', label: 'Bestellquote' });
    answers(report({ columns: [column({ type: 'month' }), rate], rows: [{ name: '2026-12', conversion: 1200 }], totals: { conversion: 1200 }, chart: null, total: 1 }));
    const html = await page('/reports/overview');
    expect(html).not.toContain('1.200');
    expect(html).toContain('mehr Bestellungen als gezählte Besucher');
  });

  it('counts nothing in an empty table', async () => {
    answers(report({ rows: [], totals: {}, total: 0, chart: null }));
    const html = await page('/reports/overview');
    expect(html).toContain('In diesem Zeitraum gibt es keine Daten.');
    expect(html).not.toMatch(/0 bis 0|1 bis 0/);
  });

  it('links items, websites and further reports', async () => {
    const drill = { report: 'referrer-urls', label: 'Seiten', key: 'site', when: null };
    answers(report({
      columns: [column({ article: 'articleId' }), column({ name: 'site', type: 'url', label: 'Website' })],
      rows: [{ name: 'Becher', articleId: 7, site: 'https://example.org/a' }, { name: 'Weg', articleId: null, site: 'javascript:alert(1)' }],
      drills: [drill],
      chart: null,
    }));
    const html = await page('/reports?report=referrers&from=2026-11-01&to=2026-12-22');

    expect(html).toContain('href="/articles/7"');
    expect(html).toContain('href="https://example.org/a" target="_blank" rel="noopener noreferrer"');
    expect(html).not.toContain('href="javascript');
    expect(html).toContain('/reports?report=referrer-urls&amp;from=2026-11-01&amp;to=2026-12-22&amp;parent=https://example.org/a&amp;back=referrers');
  });

  it('leads back from a report that was opened from a row', async () => {
    answers(report({ report: entry({ name: 'referrer-urls', label: 'Seiten', listed: false }), path: [{ parent: 'example.org', label: 'example.org' }] }));
    const html = await page('/reports?report=referrer-urls&parent=example.org&back=week&from=2026-11-01&to=2026-12-22');

    expect(html).toContain('href="/reports?report=week&amp;from=2026-11-01&amp;to=2026-12-22"');
    expect(html).toContain('aria-current="page"');
  });

  it('explains why a report is missing', async () => {
    answers(new ApiError({ type: 'about:blank', title: '', status: 422, code: 'period_too_long', max: 3660 }));
    expect(await page('/reports?report=month')).toContain('höchstens 3.660 Tage');
    answers(new ApiError({ type: 'about:blank', title: '', status: 503, code: 'too_slow' }));
    expect(await page('/reports?report=month')).toContain('zu lange gedauert');
    answers(new ApiError({ type: 'about:blank', title: '', status: 403 }));
    expect(await page('/reports?report=month')).toContain('darf diesen Bericht nicht sehen');
  });
});

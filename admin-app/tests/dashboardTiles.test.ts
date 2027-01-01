// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Content of the tiles as HTML; the components of Vuetify are replaced by plain elements.
import { createPinia } from 'pinia';
import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest';
import { type Component, createSSRApp, defineComponent, h, ref } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { createMemoryHistory, createRouter } from 'vue-router';
import DemandTile from '../src/features/dashboard/tiles/DemandTile.vue';
import LastOrdersTile from '../src/features/dashboard/tiles/LastOrdersTile.vue';
import NewsTile from '../src/features/dashboard/tiles/NewsTile.vue';
import OnlineTile from '../src/features/dashboard/tiles/OnlineTile.vue';
import OssTile from '../src/features/dashboard/tiles/OssTile.vue';
import PluginTile from '../src/features/dashboard/tiles/PluginTile.vue';
import ReviewsTile from '../src/features/dashboard/tiles/ReviewsTile.vue';
import SalesTile from '../src/features/dashboard/tiles/SalesTile.vue';
import SetupTile from '../src/features/dashboard/tiles/SetupTile.vue';
import TodoTile from '../src/features/dashboard/tiles/TodoTile.vue';
import { i18n, loadModuleMessages } from '../src/i18n';
import { pageRoutes } from '../src/router';
import { withoutComments } from './withoutComments';

const xs = ref(false);
vi.mock('vuetify', () => ({ useDisplay: () => ({ xs }) }));

const element = (tag: string): Component => defineComponent((_, { slots }) => () => h(tag, slots.default?.()));
const STUBS: Record<string, string> = { VTable: 'table', VChip: 'i', VBtn: 'button', VAlert: 'div', VProgressLinear: 'progress' };

async function render(component: Component, props: Record<string, unknown>): Promise<string> {
  const app = createSSRApp({ render: () => h(component, props) });
  app.use(createPinia()).use(i18n).use(createRouter({ history: createMemoryHistory(), routes: [pageRoutes()] }));
  for (const [name, tag] of Object.entries(STUBS)) {
    app.component(name, element(tag));
  }
  // A missing component or a mistake in the template is only a warning otherwise
  app.config.warnHandler = (message) => {
    throw new Error(message);
  };
  return withoutComments(await renderToString(app)).replace(/ data-v-\w+(="")?/g, '').replace(/[\u00a0\u202f]/g, ' ');
}

const day = { turnover: 1234.56, orders: 3, newCustomers: 1, visitors: 20 };
const task = { plugin: null, failed: false, count: 2, details: {}, label: null, hint: null, action: null, link: null };

describe('tiles', () => {
  beforeAll(async () => {
    i18n.global.locale.value = 'de';
    await loadModuleMessages('dashboard');
  });
  afterEach(() => {
    xs.value = false;
  });

  it('shows the tasks with their number and leaves out finished ones', async () => {
    const html = await render(TodoTile, { data: { tasks: [
      { ...task, name: 'ship-orders' },
      { ...task, name: 'clarify-orders', count: 0 },
      { ...task, name: 'withdrawals', details: { oldest: '2020-01-01 10:00:00' } },
      { ...task, name: 'unassigned-withdrawals', details: { oldest: '2020-01-01 10:00:00' } },
      { ...task, name: 'low-stock', failed: true, count: 0 },
      { ...task, name: 'acme-x', plugin: 'Acme', label: 'Retouren <b>', hint: 'neu', action: 'Los' },
    ] } });
    expect(html).toContain('href="/orders?orderStatus=5&amp;paymentStatus=12"');
    expect(html).toContain('Versand vorbereiten');
    expect(html).toContain('href="/orders/withdrawals?view=open"');
    expect(html.match(/Der älteste ist vor \d{4} Tagen eingegangen/g)).toHaveLength(2);
    expect(html).not.toContain('Bestellungen klären');
    expect(html).toMatch(/Der älteste ist vor \d{4} Tagen eingegangen/);
    expect(html).toContain('Die Anzahl konnte nicht ermittelt werden.');
    expect(html).toContain('Retouren &lt;b&gt;');
    expect(html).toContain('>Plugin</i>');
    const webhooks = await render(TodoTile, { data: { tasks: [{ ...task, name: 'webhooks-disabled', details: { name: 'ERP' } }] } });
    expect(webhooks).toContain('Webhooks prüfen');
    expect(webhooks).toContain('href="/webhooks?f.active=false"');
    expect(await render(TodoTile, { data: { tasks: [] } })).toContain('Zurzeit ist nichts zu erledigen.');
  });

  it('shows how far the setup is and what comes next', async () => {
    const html = await render(SetupTile, { data: { complete: false, counts: { open: 4, done: 5, skipped: 1, unknown: 0 }, next: ['shop-data', 'legal-pages', 'mail'] } });
    expect(html).toContain('6 von 10 Punkten erledigt');
    expect(html).toContain('Als Nächstes: Shopdaten, Impressum und Rechtstexte, E-Mail-Absender und ein weiterer Punkt');
    expect(await render(SetupTile, { data: { complete: true, counts: { open: 0, done: 10, skipped: 0, unknown: 0 }, next: [] } })).not.toContain('Als Nächstes');
  });

  it('shows the figures as a table, on phones as a band', async () => {
    const data = { currency: 'EUR', shops: 2, today: day, yesterday: { ...day, turnover: 0 } };
    const html = await render(SalesTile, { data });
    expect(html).toContain('1.235 €');
    expect(html).toContain('<th scope="row" class="font-weight-regular">Neue Kundenkonten</th>');
    expect(html).toContain('Alle Shops zusammen');
    xs.value = true;
    const band = await render(SalesTile, { data });
    expect(band).toContain('Umsatz heute');
    expect(band).not.toContain('Kundenkonten');
  });

  it('shows lists as text', async () => {
    const orders = await render(LastOrdersTile, { data: { shops: 1, orders: [{ id: 5, number: '20047', orderTime: '2020-01-01 10:00:00', customer: '', amount: 148.9, currency: 'EUR', shop: 'Deutsch' }] } });
    expect(orders).toContain('href="/orders/5"');
    expect(orders).toContain('148,90 €');
    expect(orders).not.toContain('Deutsch');
    expect(await render(OnlineTile, { data: { visitors: 1, currency: 'EUR', customers: [{ id: 3, name: 'Beispiel GmbH', basket: 10 }] } })).toMatch(/Ein Besucher[^]*Beispiel GmbH[^]*Warenkorb 10,00 €/);
    expect(await render(OnlineTile, { data: { visitors: 0, currency: 'EUR', customers: [] } })).toContain('0 Besucher');
    expect(await render(ReviewsTile, { data: { total: 7, reviews: [{ id: 1, article: 'Becher', headline: '<script>', author: 'M', points: 4.5, date: '2026-12-01 10:00:00' }] } })).toMatch(/&lt;script&gt;[^]*4,5 Punkte[^]*1 von 7/);
    const demand = await render(DemandTile, { data: { articles: [{ articleId: 4, articleNumber: 'SW4', article: '<b>Becher', variant: 'rot', waiting: 12 }, { articleId: 5, articleNumber: 'SW5', article: 'Tasse', variant: null, waiting: 1 }] } });
    expect(demand).toMatch(/&lt;b&gt;Becher[^]*rot, SW4, 12 Personen warten[^]*SW5, eine Person wartet/);
    expect(await render(DemandTile, { data: { articles: [] } })).toContain('niemand');
    const news = await render(NewsTile, { data: { items: [{ title: 'Neu', link: 'javascript:alert(1)', date: null }, { title: 'Alt', link: 'https://example.com', date: '2026-12-01' }] } });
    expect(news).not.toContain('javascript:');
    expect(news).toContain('href="https://example.com"');
    expect(await render(PluginTile, { data: { rows: [{ label: '„becher“', value: '14-mal' }], empty: null, linkLabel: null, link: null } })).toContain('<dd>14-mal</dd>');
    expect(await render(PluginTile, { data: { rows: [], empty: 'Nichts.', linkLabel: null, link: null } })).toContain('Nichts.');
    expect(await render(OssTile, { data: { active: true, oss: { status: 'warning', percent: 85, thresholdCents: 1000000, currentYearCents: 850000, previousYearCents: 0, year: 2026 } } })).toContain('8.500,00 € von 10.000,00 € im Jahr 2026');
  });
});

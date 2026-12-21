// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import type { MenuItem } from '../src/api/types';
import { buildNavigation, classicPageRoute, type NavEntry } from '../src/navigation';

function item(id: number, label: string, controller: string | null, action: string | null, children: MenuItem[] = []): MenuItem {
  return { id, label, icon: null, controller, action, shortcut: null, target: 'legacy', hasLegacyHandler: false, children };
}

/** Menu of a standard installation (s_core_menu), shortened */
function menu(): MenuItem[] {
  return [
    item(1, 'Artikel', 'Article', null, [
      item(2, 'Anlegen', 'Article', 'Detail'),
      item(66, 'Übersicht', 'ArticleList', 'Index'),
      item(4, 'Kategorien', 'Category', 'Index'),
      item(6, 'Hersteller', 'Supplier', 'Index'),
    ]),
    item(7, 'Inhalte', 'Content', null, [item(127, 'Import/Export', 'PluginManager', 'ImportExport'), item(15, 'Shopseiten', 'Site', 'Index')]),
    item(20, 'Kunden', 'Customer', null, [
      item(21, 'Kundenliste', 'Customer', 'Index'),
      item(75, 'Anlegen', 'Customer', 'Detail'),
      item(22, 'Bestellungen', 'Order', 'Index'),
      item(128, 'Customer Streams', 'Customer', 'customer_stream'),
    ]),
    item(23, 'Einstellungen', 'ConfigurationMenu', null, [
      item(110, 'Grundeinstellungen', 'Config', 'Index'),
      item(25, 'Benutzerverwaltung', 'UserManager', 'Index'),
      item(27, 'Zahlungsarten', 'Payment', 'Index'),
      item(120, 'Plugin Manager', 'PluginManager', 'Index'),
    ]),
    item(30, 'Marketing', 'Marketing', null, [item(69, 'Auswertungen', 'AnalysisMenu', null, [item(59, 'Abbruch-Analyse', 'CanceledOrder', 'Index')])]),
    item(40, '', null, null, [item(114, 'Hilfe', 'HelpMenu', null, [{ ...item(41, 'Onlinehilfe aufrufen', 'Onlinehelp', null), hasLegacyHandler: true }])]),
  ];
}

const translate = (key: string): string => `t:${key}`;

function find(entries: NavEntry[], key: string): NavEntry | null {
  for (const entry of entries) {
    if (entry.key === key) {
      return entry;
    }
    const inner = find(entry.children, key);
    if (inner !== null) {
      return inner;
    }
  }
  return null;
}

function keys(entries: NavEntry[]): string[] {
  return entries.map((entry) => entry.key);
}

describe('main menu', () => {
  it('leads classic entries with a new page to that page, by controller and action', () => {
    expect(classicPageRoute(item(2, 'Anlegen', 'Article', 'Detail'))).toBe('article-new');
    expect(classicPageRoute(item(9, 'x', 'Article', 'detail'))).toBe('article-new');
    expect(classicPageRoute(item(66, 'Übersicht', 'ArticleList', 'Index'))).toBe('articles');
    expect(classicPageRoute(item(21, 'Kundenliste', 'Customer', 'Index'))).toBe('customers');
    expect(classicPageRoute(item(75, 'Anlegen', 'Customer', 'Detail'))).toBe('customer-new');
    expect(classicPageRoute(item(128, 'Streams', 'Customer', 'customer_stream'))).toBe('customer-streams');
    expect(classicPageRoute(item(22, 'Bestellungen', 'Order', 'Index'))).toBe('orders');
    expect(classicPageRoute(item(127, 'Import/Export', 'PluginManager', 'ImportExport'))).toBe('article-import');
    expect(classicPageRoute(item(500, 'Suche', 'HQGmbHEnterpriseSearch', 'Index'))).toBe('hq-enterprise-search');
  });

  it('keeps the embedded module for entries without a new page', () => {
    for (const entry of [item(120, 'Plugin Manager', 'PluginManager', 'Index'), item(59, 'Abbruch', 'CanceledOrder', 'Index'), item(110, 'Grund', 'Config', 'Index'), item(1, 'Artikel', 'Article', null)]) {
      expect(classicPageRoute(entry)).toBeNull();
    }
    const { entries } = buildNavigation(menu(), translate, { admin: true });
    expect(find(entries, 'menu-120')).toMatchObject({ route: null, legacyId: 120 });
    expect(find(entries, 'menu-59')).toMatchObject({ route: null, legacyId: 59 });
    expect(find(entries, 'menu-41')).toMatchObject({ route: null, legacyId: 41 });
    expect(find(entries, 'menu-2')).toMatchObject({ route: 'article-new', legacyId: null, label: 'Anlegen' });
    expect(find(entries, 'menu-66')).toMatchObject({ route: 'articles', legacyId: null });
  });

  it('places new pages without classic entry after the entry they belong to', () => {
    const { entries, others } = buildNavigation(menu(), translate, { admin: true });
    expect(others).toEqual([]);
    expect(keys(find(entries, 'menu-1')?.children ?? [])).toEqual(['menu-2', 'menu-66', 'page-gpsr', 'menu-4', 'menu-6']);
    expect(keys(find(entries, 'menu-20')?.children ?? [])).toEqual(['menu-21', 'menu-75', 'menu-22', 'page-cancelled-orders', 'page-datev-export', 'menu-128']);
    expect(keys(find(entries, 'menu-23')?.children ?? [])).toEqual([
      'menu-110', 'menu-25', 'page-integration-tokens', 'menu-27', 'page-datev-settings', 'menu-120', 'page-plugins', 'page-plugin-config', 'page-plugin-migration',
    ]);
    expect(find(entries, 'page-gpsr')).toMatchObject({ route: 'gpsr', label: 't:gpsr.nav' });
    // reached through "Inhalte > Import/Export" and "Kunden > Customer Streams": not a second time
    expect(find(entries, 'page-article-import')).toBeNull();
    expect(find(entries, 'page-customer-streams')).toBeNull();
    expect(find(entries, 'menu-127')).toMatchObject({ route: 'article-import' });
  });

  it('shows the migration of plugins to admins only', () => {
    const { entries } = buildNavigation(menu(), translate, { admin: false });
    expect(find(entries, 'page-plugin-migration')).toBeNull();
    expect(find(entries, 'page-plugins')).not.toBeNull();
  });

  it('follows the menu of the role: missing entries move pages to their next place or to "others"', () => {
    // A role that sees only the article overview and the orders
    const limited = [
      item(1, 'Artikel', 'Article', null, [item(66, 'Übersicht', 'ArticleList', 'Index')]),
      item(20, 'Kunden', 'Customer', null, [item(22, 'Bestellungen', 'Order', 'Index')]),
    ];
    const { entries, others } = buildNavigation(limited, translate, { admin: false });
    expect(keys(find(entries, 'menu-1')?.children ?? [])).toEqual(['menu-66', 'page-article-import', 'page-gpsr']);
    expect(keys(find(entries, 'menu-20')?.children ?? [])).toEqual(['menu-22', 'page-cancelled-orders', 'page-datev-export']);
    expect(keys(others)).toEqual(['page-customer-streams', 'page-datev-settings', 'page-plugins', 'page-plugin-config', 'page-integration-tokens']);
    expect(find(entries, 'menu-75')).toBeNull();
  });

  it('leaves out categories without entries and names the help menu', () => {
    const { entries } = buildNavigation([...menu(), item(99, 'Leer', 'Empty', null, [item(98, 'Nichts', null, null)])], translate, { admin: true });
    expect(find(entries, 'menu-99')).toBeNull();
    expect(find(entries, 'menu-40')?.label).toBe('t:shell.help');
    expect(find(entries, 'menu-1')?.icon).not.toBeNull();
    expect(find(entries, 'menu-2')?.icon).toBeNull();
  });
});

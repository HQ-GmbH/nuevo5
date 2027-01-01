// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Declarations of the modules (features/<module>/module.ts): new modules are checked here without changing this file.
import { describe, expect, it } from 'vitest';
import { createMemoryHistory, createRouter, type RouteRecordNormalized } from 'vue-router';
import { menuPages } from '../src/navigation';
import { MODULES } from '../src/modules';
import { pageRoutes } from '../src/router';
import { CLASSIC_MODULES } from './fixtures/classicMenu';

const router = createRouter({ history: createMemoryHistory(), routes: [pageRoutes()] });

/** Pages (without the layout around them), by name */
const pages: RouteRecordNormalized[] = router.getRoutes().filter((route) => route.name !== undefined && route.name !== 'shell');

/** Name of the page, path, address to try and module; addresses and names are used by links and bookmarks. */
const EXISTING: ReadonlyArray<[name: string, path: string, address: string, module: string | undefined]> = [
  ['home', '/', '/', 'dashboard'],
  ['home-settings', '/start-page', '/start-page', 'dashboard'],
  ['legacy', '/legacy/:id(\\d+)', '/legacy/22', undefined],
  ['not-found', '/:pathMatch(.*)*', '/unknown/page', undefined],
  ['integration-tokens', '/integration-tokens', '/integration-tokens', 'integration-tokens'],
  ['plugins', '/plugins', '/plugins', 'plugins'],
  ['plugin', '/plugins/:name([A-Za-z][A-Za-z0-9_]*)', '/plugins/HQTest_1', 'plugins'],
  ['plugin-upload', '/plugin-upload', '/plugin-upload', 'plugins'],
  ['plugin-config', '/plugin-config/:name([A-Za-z][A-Za-z0-9_]*)?', '/plugin-config/HQTest_1', 'plugins'],
  ['plugin-migration', '/plugin-migration/:id([0-9]{8}-[0-9]{6}-[0-9a-f]{16})?', '/plugin-migration/20261221-120000-0123456789abcdef', 'plugins'],
  ['customers', '/customers', '/customers', 'customers'],
  ['customer-new', '/customers/new', '/customers/new', 'customers'],
  ['customer', '/customers/:id(\\d+)', '/customers/5', 'customers'],
  ['customer-streams', '/customer-streams', '/customer-streams', 'customer-streams'],
  ['customer-stream-new', '/customer-streams/new', '/customer-streams/new', 'customer-streams'],
  ['customer-stream', '/customer-streams/:id(\\d+)', '/customer-streams/5', 'customer-streams'],
  ['orders', '/orders', '/orders', 'orders'],
  ['order', '/orders/:id(\\d+)', '/orders/5', 'orders'],
  ['cancelled-orders', '/orders/cancelled', '/orders/cancelled', 'cancelled-orders'],
  ['cancelled-order', '/orders/cancelled/:id(\\d+)', '/orders/cancelled/5', 'cancelled-orders'],
  ['articles', '/articles', '/articles', 'articles'],
  ['article-import', '/articles/import', '/articles/import', 'article-import'],
  ['article-new', '/articles/new', '/articles/new', 'articles'],
  ['article', '/articles/:id(\\d+)', '/articles/5', 'articles'],
  ['manufacturers', '/manufacturers', '/manufacturers', 'manufacturers'],
  ['manufacturer-new', '/manufacturers/new', '/manufacturers/new', 'manufacturers'],
  ['manufacturer', '/manufacturers/:id(\\d+)', '/manufacturers/5', 'manufacturers'],
  ['premiums', '/premiums', '/premiums', 'manufacturers'],
  ['premium-new', '/premiums/new', '/premiums/new', 'manufacturers'],
  ['premium', '/premiums/:id(\\d+)', '/premiums/5', 'manufacturers'],
  ['caches', '/caches', '/caches', 'caches'],
  ['performance-settings', '/performance', '/performance', 'caches'],
  ['sitemap', '/sitemap', '/sitemap', 'caches'],
  ['maintenance-runs', '/maintenance', '/maintenance', 'maintenance-runs'],
  ['gpsr', '/legal/gpsr', '/legal/gpsr', 'gpsr'],
  ['datev-export', '/datev', '/datev', 'datev'],
  ['datev-settings', '/datev/settings', '/datev/settings', 'datev'],
  ['datev-export-detail', '/datev/exports/:id(\\d+)', '/datev/exports/5', 'datev'],
  ['hq-enterprise-search', '/hq-enterprise-search', '/hq-enterprise-search', 'enterprise-search'],
  ['hq-synonym-group-new', '/hq-enterprise-search/synonym-groups/new', '/hq-enterprise-search/synonym-groups/new', 'enterprise-search'],
  ['hq-synonym-group', '/hq-enterprise-search/synonym-groups/:id(\\d+)', '/hq-enterprise-search/synonym-groups/5', 'enterprise-search'],
];

/** Pages that take the parameters of their path as props */
const WITH_PROPS = ['legacy', 'plugin', 'plugin-config', 'plugin-migration', 'customer', 'customer-stream', 'order', 'cancelled-order', 'article', 'hq-synonym-group', 'manufacturer', 'premium', 'datev-export-detail'];

function duplicates(values: readonly string[]): string[] {
  return values.filter((value, index) => values.indexOf(value) !== index);
}

describe('routes of the modules', () => {
  it.each(EXISTING)('keeps the page "%s" (%s)', (name, path, address, module) => {
    const page = pages.find((route) => route.name === name);
    expect(page?.path).toBe(path);
    expect(page?.props.default).toBe(WITH_PROPS.includes(name));
    const resolved = router.resolve(address);
    expect(resolved.name).toBe(name);
    expect(resolved.meta.module).toBe(module);
  });

  it('shows every page inside the common layout, the wide ones without margins', () => {
    for (const { name, path } of pages) {
      const { matched } = router.resolve(path.includes(':') ? EXISTING.find((entry) => entry[0] === name)?.[2] ?? '/' : path);
      expect(matched.length, String(name)).toBeGreaterThan(1);
    }
    expect(router.resolve('/articles').meta.fluid).toBe(true);
    expect(router.resolve('/legacy/22').meta.fluid).toBe(true);
    expect(router.resolve('/orders').meta.fluid).toBeUndefined();
  });

  it('opens the optional addresses without parameter', () => {
    expect(router.resolve('/plugin-config').name).toBe('plugin-config');
    expect(router.resolve('/plugin-migration').name).toBe('plugin-migration');
  });

  it('declares no name and no path twice', () => {
    // The declarations, as the router silently replaces a route with the same name
    const declared = MODULES.flatMap((module) => module.routes);
    expect(duplicates([...declared.map((route) => route.name), 'login', 'legacy'])).toEqual([]);
    expect(duplicates([...declared.map((route) => route.path), '/login'])).toEqual([]);
    expect(declared.filter((route) => !route.path.startsWith('/'))).toEqual([]);
  });

  it('names the modules after their folders in lower case with hyphens', () => {
    expect(MODULES.length).toBeGreaterThan(0);
    expect(MODULES.map((module) => module.name).filter((name) => !/^[a-z][a-z0-9]*(-[a-z0-9]+)*$/.test(name))).toEqual([]);
  });
});

describe('menu entries of the modules', () => {
  const { classicPages, navPages } = menuPages();
  const known = CLASSIC_MODULES.map((entry) => entry.toLowerCase());

  it('leads only to existing pages that need no parameter', () => {
    for (const { route } of [...classicPages, ...navPages]) {
      const page = pages.find((entry) => entry.name === route);
      expect(page, route).toBeDefined();
      expect(() => router.resolve({ name: route }), route).not.toThrow();
    }
  });

  it('uses entries of the classic menu as anchors', () => {
    const anchors = classicPages.flatMap((page) => (page.action === undefined ? [] : [`${page.controller}/${page.action}`]));
    expect(anchors.filter((anchor) => !known.includes(anchor.toLowerCase()))).toEqual([]);
  });

  it('omits the action only for entries of plugins', () => {
    const controllers = known.map((entry) => entry.split('/')[0]);
    expect(classicPages.filter((page) => page.action === undefined && controllers.includes(page.controller.toLowerCase()))).toEqual([]);
  });

  it('assigns each classic entry and each page of the menu once', () => {
    expect(duplicates(classicPages.map((page) => `${page.controller}/${page.action ?? '*'}`.toLowerCase()))).toEqual([]);
    expect(duplicates(navPages.map((page) => page.route))).toEqual([]);
  });

  it('gives every page that replaces a classic entry a place in the menu', () => {
    const placed = navPages.map((page) => page.route);
    expect(classicPages.map((page) => page.route).filter((route) => !placed.includes(route))).toEqual([]);
  });

  it('shows a page without classic entry only with a right', () => {
    const replacing = classicPages.map((page) => page.route);
    expect(navPages.filter((page) => page.rights === undefined && page.adminOnly !== true && !replacing.includes(page.route))).toEqual([]);
  });

  it('puts pages of the settings into a group and no others', () => {
    expect(navPages.filter((page) => (page.group !== undefined) !== (page.area === 'settings') && page.route !== 'settings')).toEqual([]);
  });
});

// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Pages of records that do not exist: when they are reported, and that no page of a record forgets it.
import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { h, ssrContextKey } from 'vue';
import { createMemoryHistory, createRouter, RouterView } from 'vue-router';
import { type AdminApiClient, ApiError } from '../src/api/client';
import emotions from '../src/features/emotions/module';
import shopPages from '../src/features/shop-pages/module';
import { i18n } from '../src/i18n';
import { isMissing, missingRecord, overviewPath } from '../src/missingRecord';
import { useSessionStore } from '../src/stores/session';
import { createApp, page as document_, TreeNode } from './support/nodeTree';

const FEATURES = join(dirname(fileURLToPath(import.meta.url)), '../src/features');
/** Pages with a parameter that also open without it, and a list */
const OPTIONAL = ['ContentEntriesView', 'OrderBatchRunsView', 'PluginConfigView', 'PluginMigrationView'];

const error = (status: number, path: string): ApiError => new ApiError({ type: 'about:blank', title: 'x', status }, path);

const OTHER = { path: '/:rest(.*)*', name: 'not-found', component: { render: () => null } };

describe('record that does not exist', () => {
  afterEach(() => {
    missingRecord.value = null;
    vi.unstubAllGlobals();
  });

  it('is the one in the address of the page', () => {
    const route = { params: { id: '5' } };
    expect(isMissing(error(404, '/articles/5?shopId=1'), route)).toBe(true);
    expect(isMissing(error(404, '/articles/4'), route)).toBe(false);
    expect(isMissing(error(404, '/articles/form-options'), route)).toBe(false);
    expect(isMissing(error(500, '/articles/5'), route)).toBe(false);
    expect(isMissing(new Error('x'), route)).toBe(false);
    expect(isMissing(error(404, '/articles/5'), { params: {} })).toBe(false);
  });

  it('is found with every parameter, also with encoded ones', () => {
    const route = { params: { table: 's_user', name: 'größe a' } };
    expect(isMissing(error(404, `/attribute-tables/s_user/fields/${encodeURIComponent('größe a')}`), route)).toBe(true);
    expect(isMissing(error(404, '/attribute-tables/s_user/fields'), route)).toBe(false);
  });

  it('is reported by every page of a record', () => {
    const pages = readdirSync(FEATURES).flatMap((feature) => {
      const file = join(FEATURES, feature, 'module.ts');
      const routes = existsSync(file) ? readFileSync(file, 'utf8').matchAll(/path: ['`][^'`]*:(?:id|name)\b.*?import\('\.\/(\w+)\.vue'\)/g) : [];
      return [...routes].map(([, page = '']) => ({ page, source: readFileSync(join(FEATURES, feature, `${page}.vue`), 'utf8') }));
    });
    expect(pages.length).toBeGreaterThan(40);
    const silent = pages.filter(({ page, source }) => !OPTIONAL.includes(page) && !/missingRecord'|from '\.\/(?:record|useRecordForm)'|RiskRuleEditor/.test(source));
    expect(silent.map(({ page }) => page)).toEqual([]);
  });

  it('is noticed by a group of shop pages, whose list has the other groups', async () => {
    setActivePinia(createPinia());
    vi.stubGlobal('document', Object.assign(document_, { addEventListener: () => undefined, removeEventListener: () => undefined, querySelector: () => null, getElementById: () => null }));
    vi.stubGlobal('window', { addEventListener: () => undefined, removeEventListener: () => undefined });
    const get = (address: string): Promise<unknown> => (address === '/page-groups' ? Promise.resolve({ data: [] }) : Promise.reject(error(404, address)));
    useSessionStore().use({ get } as unknown as AdminApiClient);
    const router = createRouter({ history: createMemoryHistory(), routes: [...shopPages.routes, OTHER] as never });
    await router.push('/shop-pages/groups/99999');
    const app = createApp({ render: () => h(RouterView) });
    app.config.warnHandler = () => undefined;
    app.provide(ssrContextKey, {});
    app.use(router).use(i18n).mount(new TreeNode('root'));
    await vi.waitFor(() => expect(missingRecord.value).toBe('/shop-pages/groups/99999'));
    app.unmount();
  });

  it('is told to screen readers', () => {
    const template = readFileSync(join(FEATURES, '../components/ErrorPage.vue'), 'utf8');
    const message = /<div class="error-page__message" role="alert">([\s\S]*?)<\/div>/.exec(template)?.[1] ?? '';
    expect(message).toContain('<h1>');
    expect(message).toContain('errorPage.text.');
  });

  it('leads to the list, also without an entry in the menu', () => {
    const router = createRouter({ history: createMemoryHistory(), routes: [...emotions.routes, { path: '/things/:id', name: 'thing', component: OTHER.component }, OTHER] as never });
    expect(overviewPath('/emotions/99999/settings', router)).toBe('/emotions');
    expect(overviewPath('/things/99999', router)).toBe(null);
  });
});

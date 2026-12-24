// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { AdminApiClient } from '../src/api/client';
import { parseConfig } from '../src/config';
import { closeDeleted, pagesOf } from '../src/deletedRecords';
import { SEARCH_API } from '../src/features/enterprise-search/enterpriseSearch';
import { pageRoutes } from '../src/router';
import { isRecordPage, useOpenTabsStore } from '../src/stores/openTabs';

const openapi = Object.values(import.meta.glob<string>('../../docs/admin-api/openapi.yaml', { query: '?raw', import: 'default', eager: true }))[0] ?? '';

/** Records that can be deleted but have no page of their own: rows of a list, parts of another record, files, runs. */
const WITHOUT_PAGE = [
  '/articles/import-templates/{id}', '/articles/import/runs/{id}', '/articles/export/runs/{id}', '/articles/filter-templates/{id}', '/articles/mass-edit/runs/{id}',
  '/articles/configurator/groups/{id}', '/articles/configurator/options/{id}', '/datev/runs/{id}', '/emotion-presets/{id}', '/emotion-imports/{id}', '/emotion-templates/{id}',
  '/holidays/{id}', '/integration-tokens/{id}', '/list-exports/{id}', '/media/albums/{id}', '/newsletters/groups/{id}', '/newsletters/senders/{id}', '/plugin-uploads/{id}',
  '/property-values/{id}', '/search-fields/{id}', '/snippets/imports/{id}', '/stock-notifications/{id}',
];

describe('tabs of deleted records', () => {
  let store: ReturnType<typeof useOpenTabsStore>;
  const left = (): string[] => store.tabs.map((tab) => tab.path);
  const open = (...paths: string[]): void => paths.forEach((path) => store.open(path, path));

  beforeEach(() => {
    setActivePinia(createPinia());
    store = useOpenTabsStore();
  });

  it('closes them after deleting one record, not those of others', () => {
    open('/emotions/5/settings', '/emotions/5/designer', '/emotions/55/settings', '/customers/5', '/orders/5');
    closeDeleted(store, 'DELETE', '/emotions/5?force=1', undefined, undefined);
    expect(left()).toEqual(['/emotions/55/settings', '/customers/5', '/orders/5']);
    closeDeleted(store, 'DELETE', '/customers/5/addresses/7', undefined, undefined);
    closeDeleted(store, 'DELETE', '/emotions/55/preview', undefined, undefined);
    closeDeleted(store, 'POST', '/orders/5/positions/delete', { ids: [5] }, { deleted: [5] });
    closeDeleted(store, 'POST', '/orders/5', undefined, undefined);
    expect(left()).toEqual(['/emotions/55/settings', '/customers/5', '/orders/5']);
  });

  it('reads the answers after deleting several', () => {
    open('/customers/1', '/customers/2', '/customers/3');
    closeDeleted(store, 'POST', '/customers/delete', { ids: [1, 2, 3] }, { deleted: [1], notFound: [2] });
    expect(left()).toEqual(['/customers/3']);

    store.end();
    open('/articles/1', '/articles/2', '/articles/3');
    closeDeleted(store, 'POST', '/articles/delete', { variantIds: [2, 9] }, { deletedArticles: [1], deletedVariants: [9], notFound: [3] });
    expect(left()).toEqual(['/articles/2', '/articles/3']);

    store.end();
    open('/emotions/1/settings', '/emotions/2/settings');
    closeDeleted(store, 'POST', '/emotions/batch-delete', { ids: [1, 2] }, { results: [{ id: 1, status: 'deleted' }, { id: 2, status: 'blocked' }] });
    expect(left()).toEqual(['/emotions/2/settings']);

    store.end();
    open('/orders/cancelled/1', '/orders/cancelled/2', '/shipping-methods/1', '/blog/4');
    closeDeleted(store, 'POST', '/orders/cancelled/delete', { ids: [1, 2] }, { deleted: 1, kept: [2] });
    closeDeleted(store, 'POST', '/shipping-methods/batch-delete', { ids: [1] }, undefined);
    closeDeleted(store, 'POST', '/blog/articles/delete', { ids: [4] }, { deleted: [4], notFound: [], inUse: [] });
    expect(left()).toEqual(['/orders/cancelled/2']);
  });

  it('knows the page of every record that can be deleted', () => {
    const router = createRouter({ history: createMemoryHistory(), routes: [pageRoutes()] });
    const paths = [...openapi.matchAll(/^ {2}\/v1(\/\S+\}):\n((?: {4}.*\n|\s*\n)*)/gm)].filter(([, , operations]) => /^ {4}delete:/m.test(operations ?? '')).map(([, path = '']) => path);
    expect(paths.length).toBeGreaterThan(60);
    const missing = paths
      // parts of a record: the page of the record stays
      .filter((path) => !/^\/(?!content-entries\/|attribute-tables\/)[^/]+\/\{[^}]+\}\//.test(path) && path !== '/shop-themes/previews/{shopId}')
      .filter((path) => {
        const address = path.replace('{table}', 's_articles_attributes').replace(/^\/plugin-migration.*/, '/plugin-migration/jobs/20261224-120000-0123456789abcdef').replace('{name}', 'Example').replace(/\{\w+\}/, '7');

        return !pagesOf(address).some((page) => ['', '/settings'].some((below) => isRecordPage(router.resolve(page + below)) && router.resolve(page + below).name !== 'not-found'));
      });
    expect(missing.sort()).toEqual([...WITHOUT_PAGE].sort());
  });

  it('closes the tab of a synonym group, whose API belongs to the plugin and is not in openapi.yaml', () => {
    open('/hq-enterprise-search/synonym-groups/5', '/hq-enterprise-search/synonym-groups/6');
    closeDeleted(store, 'DELETE', `${SEARCH_API}/synonym-groups/5`, undefined, undefined);
    expect(left()).toEqual(['/hq-enterprise-search/synonym-groups/6']);
  });

  it('is told by the API client, only after success', async () => {
    const told = vi.fn();
    const answers = [new Response(null, { status: 204 }), new Response('{"title":"x","status":409}', { status: 409 }), new Response('{"deleted":[1]}'), new Response('{}')];
    const client = new AdminApiClient(parseConfig('{"baseUrl":"/shop"}'), async () => answers.shift() ?? new Response('{}'));
    client.setDeletionListener(told);
    await client.delete('/customers/5');
    await expect(client.delete('/customers/6')).rejects.toThrow();
    await client.post('/customers/delete', { ids: [1] });
    await client.post('/customers', {});
    expect(told.mock.calls).toEqual([['DELETE', '/customers/5', undefined, undefined], ['POST', '/customers/delete', { ids: [1] }, { deleted: [1] }]]);
  });
});

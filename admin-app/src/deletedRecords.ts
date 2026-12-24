// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Closes the tabs of records that were deleted, whichever page did it: the API client reports every successful request
// that deletes (api/client.ts). Without it such a tab stays until it is clicked and turns out to be empty.
import type { OpenTab, useOpenTabsStore } from './stores/openTabs';

/** Pages of a record whose address differs from the one of the API; "$1" is the first group. All others are the same. */
const PAGES: ReadonlyArray<readonly [api: RegExp, pages: readonly string[]]> = [
  [/^\/blog\/articles\/([^/]+)$/, ['/blog/$1']],
  [/^\/property-(sets|groups)\/([^/]+)$/, ['/properties/$1/$2']],
  [/^\/search-facets\/([^/]+)$/, ['/search-settings/filters/$1']],
  [/^\/search-sortings\/([^/]+)$/, ['/search-settings/sortings/$1']],
  [/^\/page-groups\/([^/]+)$/, ['/shop-pages/groups/$1']],
  [/^\/content-types\/([^/]+)$/, ['/content-types/types/$1', '/content-entries/$1']],
  [/^\/attribute-tables\/([^/]+)\/fields\/([^/]+)$/, ['/attributes/$1/fields/$2']],
  [/^\/payment-methods\/([^/]+)$/, ['/payment-methods/$1', '/risk-rules/$1']],
  [/^\/plugins\/([^/]+)$/, ['/plugins/$1', '/plugin-config/$1']],
  [/^\/plugin-migration\/jobs\/([^/]+)$/, ['/plugin-migration/$1']],
  [/^\/plugins\/hq-enterprise-search\/synonym-groups\/([^/]+)$/, ['/hq-enterprise-search/synonym-groups/$1']],
  [/^\/orders\/batch\/runs\/([^/]+)$/, ['/orders/batch-runs/$1']],
];

/** Addresses of the pages of a record, by its address in the API. */
export function pagesOf(record: string): string[] {
  const entry = PAGES.find(([api]) => api.test(record));

  return entry !== undefined ? entry[1].map((page) => record.replace(entry[0], page)) : [record];
}

const numbers = (value: unknown): number[] => (Array.isArray(value) ? value.filter((item): item is number => typeof item === 'number') : []);
const fields = (value: unknown): Record<string, unknown> => (typeof value === 'object' && value !== null ? value as Record<string, unknown> : {});

/** Records that a request with several ids has deleted: every endpoint says what it did, in one of these forms. */
function deletedIds(body: Record<string, unknown>, answer: unknown): number[] {
  const { deleted, notFound, deletedArticles, results, kept } = fields(answer);
  if (deletedArticles !== undefined) {
    // the ids of the request and of "notFound" are variants
    return numbers(deletedArticles);
  }
  if (Array.isArray(results)) {
    return results.map(fields).filter(({ status }) => status === 'deleted' || status === 'not_found').flatMap(({ id }) => numbers([id]));
  }
  if (Array.isArray(deleted)) {
    return [...numbers(deleted), ...numbers(notFound)];
  }
  // only a number, or no content: all of them, except those named
  return numbers(body.ids).filter((id) => !numbers(kept).includes(id));
}

/** Addresses in the API of the records a successful request has deleted. */
export function deletedRecords(method: string, path: string, body: unknown, answer: unknown): string[] {
  const address = path.replace(/\?.*$/, '');
  if (method === 'DELETE') {
    return [address];
  }
  const list = method === 'POST' ? /^(.+)\/(?:batch-)?delete$/.exec(address)?.[1] : undefined;

  return list === undefined ? [] : deletedIds(fields(body), answer).map((id) => `${list}/${id}`);
}

/** Tabs of the pages, and of those below them, e.g. "/emotions/5/designer". */
export function tabsOf(pages: readonly string[], tabs: readonly OpenTab[]): string[] {
  return tabs.map(({ path }) => path).filter((path) => pages.some((page) => path === page || path.startsWith(`${page}/`)));
}

export function closeDeleted(store: Pick<ReturnType<typeof useOpenTabsStore>, 'tabs' | 'close'>, method: string, path: string, body: unknown, answer: unknown): void {
  tabsOf(deletedRecords(method, path, body, answer).flatMap(pagesOf), store.tabs).forEach((tab) => store.close(tab));
}

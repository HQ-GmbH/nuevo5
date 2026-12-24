// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// A page of a record that does not exist (deleted, or a wrong address): the layout shows the page for errors instead and
// removes the record from the open ones (layouts/ShellLayout.vue). A form without its record would look like a new one.
import { onScopeDispose, shallowRef } from 'vue';
import { type RouteLocationNormalizedLoaded, type Router, useRoute } from 'vue-router';
import { ApiError } from './api/client';

/** Path of the page whose record does not exist */
export const missingRecord = shallowRef<string | null>(null);

/** Whether $error says that the record in the address of the page is not there, and not another one or its form. */
export function isMissing(error: unknown, route: Pick<RouteLocationNormalizedLoaded, 'params'>): boolean {
  if (!(error instanceof ApiError) || error.status !== 404) {
    return false;
  }
  const parts = error.path.replace(/\?.*$/, '').split('/').map(decodeURIComponent);
  const params = Object.values(route.params).filter((value): value is string => typeof value === 'string' && value !== '');

  return params.length > 0 && params.every((value) => parts.includes(value));
}

/** List of a record whose pages are not in the menu, such as shopping worlds: what the address starts with, if there is such a page */
export function overviewPath(path: string, router: Pick<Router, 'resolve'>): string | null {
  const list = router.resolve(path.replace(/^(\/[^/]+).*$/, '$1'));

  return list.name === 'not-found' ? null : list.path;
}

/** To be called in setup() of the page. The function gets every error of loading; the others stay with the page. */
export function useMissingRecord(): (error: unknown) => void {
  const route = useRoute() as ReturnType<typeof useRoute> | undefined;
  let left = false;
  onScopeDispose(() => {
    left = true;
  });

  return (error) => {
    // an answer after the user has gone on belongs to another page
    if (!left && route !== undefined && isMissing(error, route)) {
      missingRecord.value = route.path;
    }
  };
}

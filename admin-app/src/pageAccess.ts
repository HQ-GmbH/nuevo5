// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { MODULES, type AdminModule } from './modules';

/**
 * Right that is missing for a page, as "resource / privilege"; null if the page may be opened or only the server can
 * tell. Pages with a classic entry are not judged: a role may have the right without seeing the entry. Only for showing
 * a page that explains it, the API checks every request itself.
 */
export function missingRight(
  route: string,
  role: { admin: boolean; canAny: (rights: ReadonlyArray<readonly [string, string]>) => boolean },
  modules: readonly AdminModule[] = MODULES,
): string | null {
  const page = modules.flatMap((module) => module.navPages ?? []).find((candidate) => candidate.route === route);
  if (page === undefined) {
    return null;
  }
  if (page.adminOnly === true && !role.admin) {
    return 'admin';
  }
  const classic = modules.some((module) => module.classicPages?.some((candidate) => candidate.route === route));

  return page.rights === undefined || classic || role.canAny(page.rights) ? null : page.rights.map((right) => right.join(' / ')).join(', ');
}

/** Rights the page of the menu names, for the message of a list that may not be seen. */
export function pageRights(route: string, modules: readonly AdminModule[] = MODULES): string | null {
  const rights = modules.flatMap((module) => module.navPages ?? []).find((page) => page.route === route)?.rights;

  return rights === undefined ? null : rights.map((right) => right.join(' / ')).join(', ');
}

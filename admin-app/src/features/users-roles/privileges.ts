// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Rights of a role: areas in groups, dependencies between rights and the preview of the changes, without display.
// Names of the areas and rights: i18nPrivileges.ts. The API adds needed rights itself, here the user sees it at once.
import type { RolePrivilege, RoleResource } from '../../api/types/users-roles';

export const GROUPS = ['products', 'sales', 'content', 'marketing', 'analysis', 'settings', 'system', 'other'] as const;
export type Group = (typeof GROUPS)[number];

/** ACL resources of the shop itself by group, in the order of the page. All others (plugins) are in "other". */
export const AREAS: Record<Exclude<Group, 'other'>, readonly string[]> = {
  products: ['article', 'articlelist', 'category', 'supplier', 'property', 'productstream', 'vote', 'notification'],
  sales: ['customer', 'customerstream', 'order', 'canceledorder', 'datev'],
  content: ['mediamanager', 'emotion', 'site', 'blog', 'form', 'contenttypemanager', 'mail', 'snippet'],
  marketing: ['banner', 'voucher', 'premium', 'newslettermanager', 'partner', 'productfeed'],
  analysis: ['overview', 'analytics', 'widgets', 'benchmark'],
  settings: ['config', 'payment', 'shipping', 'riskmanagement', 'theme', 'attributes'],
  system: ['usermanager', 'pluginmanager', 'performance', 'log', 'maillog', 'systeminfo', 'swagupdate', 'webhooks'],
};

/** Rights that lead to full access or to code and data of the whole shop: the page warns before giving them */
const POWERFUL = new Set([
  'usermanager:create', 'usermanager:update', 'usermanager:delete', 'pluginmanager:upload', 'pluginmanager:install', 'pluginmanager:update',
  'pluginmanager:download', 'theme:uploadTheme', 'theme:configureSystem', 'productfeed:sqli', 'shipping:sql_rule', 'swagupdate:update', 'config:update',
]);

export function isPowerful(resource: string, privilege: string): boolean {
  return POWERFUL.has(`${resource}:${privilege}`);
}

export interface Choice {
  /** Ids of whole areas */
  resources: ReadonlySet<number>;
  /** Ids of single rights */
  privileges: ReadonlySet<number>;
}

export interface Step extends Choice {
  /** Rights switched along with the chosen one, because of the dependencies */
  also: number[];
}

export interface Catalog {
  resources: readonly RoleResource[];
  resourceById: ReadonlyMap<number, RoleResource>;
  privilegeById: ReadonlyMap<number, RolePrivilege>;
  resourceOf: ReadonlyMap<number, RoleResource>;
  /** Right => rights that need it */
  neededBy: ReadonlyMap<number, readonly number[]>;
}

export function buildCatalog(resources: readonly RoleResource[]): Catalog {
  const privilegeById = new Map<number, RolePrivilege>();
  const resourceOf = new Map<number, RoleResource>();
  const neededBy = new Map<number, number[]>();
  for (const resource of resources) {
    for (const privilege of resource.privileges) {
      privilegeById.set(privilege.id, privilege);
      resourceOf.set(privilege.id, resource);
      for (const required of privilege.requires) {
        neededBy.set(required, [...neededBy.get(required) ?? [], privilege.id]);
      }
    }
  }

  return { resources, resourceById: new Map(resources.map((resource) => [resource.id, resource])), privilegeById, resourceOf, neededBy };
}

export function storedChoice(resources: readonly RoleResource[]): Choice {
  return {
    resources: new Set(resources.filter((resource) => resource.granted).map((resource) => resource.id)),
    privileges: new Set(resources.flatMap((resource) => resource.privileges.filter((privilege) => privilege.granted).map((privilege) => privilege.id))),
  };
}

export function sameChoice(a: Choice, b: Choice): boolean {
  const same = (one: ReadonlySet<number>, two: ReadonlySet<number>): boolean => one.size === two.size && [...one].every((id) => two.has(id));

  return same(a.resources, b.resources) && same(a.privileges, b.privileges);
}

/** Whether the role has the right: chosen, part of a whole area or from the parent role */
export function has(catalog: Catalog, choice: Choice, id: number): boolean {
  const resource = catalog.resourceOf.get(id);

  return choice.privileges.has(id) || (resource !== undefined && (choice.resources.has(resource.id) || resource.inherited))
    || catalog.privilegeById.get(id)?.inherited === true;
}

/** All rights reached over the given relation, without the start */
function reach(start: readonly number[], next: (id: number) => readonly number[]): number[] {
  const seen = new Set(start);
  const open = [...start];
  while (open.length > 0) {
    for (const id of next(open.pop()!)) {
      if (!seen.has(id)) {
        seen.add(id);
        open.push(id);
      }
    }
  }

  return [...seen].filter((id) => !start.includes(id));
}

function needs(catalog: Catalog, ids: readonly number[]): number[] {
  return reach(ids, (id) => catalog.privilegeById.get(id)?.requires ?? []).filter((id) => catalog.privilegeById.has(id));
}

/** Rights the user would have to have for giving these ones, but has not */
export function notGrantable(catalog: Catalog, choice: Choice, ids: readonly number[]): number[] {
  return [...ids, ...needs(catalog, ids)].filter((id) => !has(catalog, choice, id) && catalog.privilegeById.get(id)?.grantable !== true);
}

export function add(catalog: Catalog, choice: Choice, ids: readonly number[]): Step {
  const also = needs(catalog, ids).filter((id) => !has(catalog, choice, id));

  return { resources: choice.resources, privileges: new Set([...choice.privileges, ...ids.filter((id) => !has(catalog, choice, id)), ...also]), also };
}

/** Takes rights away, and all that need them. A whole area that loses a right this way becomes single rights. */
export function remove(catalog: Catalog, choice: Choice, ids: readonly number[]): Step {
  const also = reach(ids, (id) => catalog.neededBy.get(id) ?? []).filter((id) => has(catalog, choice, id) && !isInherited(catalog, id));
  const gone = new Set([...ids, ...also]);
  const resources = new Set(choice.resources);
  const privileges = new Set(choice.privileges);
  for (const id of gone) {
    const resource = catalog.resourceOf.get(id);
    if (resource !== undefined && resources.delete(resource.id)) {
      resource.privileges.forEach((privilege) => privileges.add(privilege.id));
    }
  }
  gone.forEach((id) => privileges.delete(id));

  return { resources, privileges, also };
}

function isInherited(catalog: Catalog, id: number): boolean {
  return catalog.privilegeById.get(id)?.inherited === true || catalog.resourceOf.get(id)?.inherited === true;
}

/** The whole area with everything that is added later, or its present rights as single ones */
export function setWhole(catalog: Catalog, choice: Choice, resourceId: number, whole: boolean): Step {
  const ids = (catalog.resourceById.get(resourceId)?.privileges ?? []).map((privilege) => privilege.id);
  const resources = new Set(choice.resources);
  const privileges = new Set(choice.privileges);
  if (!whole) {
    resources.delete(resourceId);
    ids.forEach((id) => privileges.add(id));

    return { resources, privileges, also: [] };
  }
  resources.add(resourceId);
  ids.forEach((id) => privileges.delete(id));

  return { ...add(catalog, { resources, privileges }, ids), resources };
}

export interface AreaChange {
  resource: RoleResource;
  whole: 'added' | 'removed' | null;
  added: RolePrivilege[];
  removed: RolePrivilege[];
}

/** What saving changes, by area */
export function changes(catalog: Catalog, before: Choice, now: Choice): AreaChange[] {
  return catalog.resources.map((resource): AreaChange => {
    const was = before.resources.has(resource.id);
    const is = now.resources.has(resource.id);

    return {
      resource,
      whole: was === is ? null : is ? 'added' : 'removed',
      added: resource.privileges.filter((privilege) => !has(catalog, before, privilege.id) && has(catalog, now, privilege.id)),
      removed: resource.privileges.filter((privilege) => has(catalog, before, privilege.id) && !has(catalog, now, privilege.id)),
    };
  }).filter((change) => change.whole !== null || change.added.length > 0 || change.removed.length > 0);
}

/** Areas by group in the order of the page; unknown ones by name at the end */
export function groupAreas(resources: readonly RoleResource[], label: (resource: RoleResource) => string): Array<{ group: Group; resources: RoleResource[] }> {
  const known = new Map(resources.map((resource) => [resource.name.toLowerCase(), resource]));
  const placed = new Set<number>();
  const groups = GROUPS.map((group) => {
    if (group === 'other') {
      const rest = resources.filter((resource) => !placed.has(resource.id));

      return { group, resources: rest.sort((a, b) => label(a).localeCompare(label(b))) };
    }
    const found = AREAS[group].map((name) => known.get(name)).filter((resource) => resource !== undefined);
    found.forEach((resource) => placed.add(resource.id));

    return { group, resources: found };
  });

  return groups.filter((entry) => entry.resources.length > 0);
}

/** Readable name for areas and rights without a text, e.g. "createSite" => "Create site" */
export function readable(name: string): string {
  const words = name.replace(/([a-z0-9])([A-Z])/g, '$1 $2').replace(/[-_.]+/g, ' ').trim().toLowerCase();

  return words === '' ? name : words.charAt(0).toUpperCase() + words.slice(1);
}

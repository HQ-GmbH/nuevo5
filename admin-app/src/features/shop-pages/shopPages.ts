// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Shop pages and page groups: tree of a group, form states and the changes to send, without Vue.
import type { FieldValue } from '../../api/types/common';
import type { PageGroup, ShopPage, ShopPageSummary, ShopPageTemplate } from '../../api/types/shop-pages';
import type { TreeLoader, TreeMove, TreeNode } from '../../trees';

/** Limits of the API, shown as counters */
export const LIMITS = { name: 255, link: 255, target: 255, pageTitle: 255, metaKeywords: 5000, metaDescription: 255, template: 255, key: 100 } as const;

export interface PageNode extends TreeNode {
  page: ShopPageSummary;
  /** Its parent page is not in this group: the shop shows neither here */
  lost: boolean;
}

/** Pages of a group on one level; null: main pages and those whose parent page is not in the group. */
export function pagesOf(pages: readonly ShopPageSummary[], groupId: number, parentId: number | null): PageNode[] {
  const inGroup = pages.filter((page) => page.groupIds.includes(groupId));
  const ids = new Set(inGroup.map((page) => page.id));

  return inGroup
    .filter((page) => (parentId === null ? page.parentId === null || !ids.has(page.parentId) : page.parentId === parentId))
    .map((page) => ({
      id: page.id,
      name: page.name,
      childCount: inGroup.filter((child) => child.parentId === page.id).length,
      page,
      lost: page.parentId !== null && !ids.has(page.parentId),
    }));
}

/** Loader of the tree of a group; $pages is read anew with every call. */
export function groupLoader(pages: () => readonly ShopPageSummary[], groupId: number): TreeLoader<PageNode> {
  return (parentId, offset) => {
    const items = pagesOf(pages(), groupId, parentId);

    return Promise.resolve({ items: items.slice(offset), total: items.length });
  };
}

/** Pages found by name, for "move to". */
export function searchGroup(pages: readonly ShopPageSummary[], groupId: number, text: string): Array<{ id: number; name: string; path: string[]; pathIds: number[] }> {
  const wanted = text.trim().toLocaleLowerCase();

  return pages.filter((page) => page.groupIds.includes(groupId) && page.name.toLocaleLowerCase().includes(wanted)).map((page) => {
    const above = ancestors(pages, page);

    return { id: page.id, name: page.name, path: above.map((item) => item.name), pathIds: above.map((item) => item.id) };
  });
}

/** Pages above a page, from the top. */
export function ancestors(pages: readonly ShopPageSummary[], page: ShopPageSummary): ShopPageSummary[] {
  const found: ShopPageSummary[] = [];
  let current = pages.find((item) => item.id === page.parentId);
  while (current !== undefined && !found.includes(current) && current.id !== page.id) {
    found.unshift(current);
    const { parentId } = current;
    current = pages.find((item) => item.id === parentId);
  }

  return found;
}

/**
 * The page before the new place among the pages with the same parent. On the first level of a group there can be pages
 * whose parent is not in the group; the API does not know them as neighbours.
 */
export function previousPage(pages: readonly ShopPageSummary[], groupId: number, move: Pick<TreeMove<TreeNode>, 'node' | 'parentId' | 'previousId'>): number | null {
  const level = pagesOf(pages, groupId, move.parentId).filter((item) => item.id !== move.node.id);
  const index = level.findIndex((item) => item.id === move.previousId);

  return level.slice(0, index + 1).reverse().find((item) => !item.lost)?.id ?? null;
}

/** Groups that contain the page but not its (new) parent: the shop no longer shows the page there. */
export function groupsWithoutParent(groups: readonly PageGroup[], groupIds: readonly number[], parent: Pick<ShopPageSummary, 'groupIds'> | null): PageGroup[] {
  return parent === null ? [] : groups.filter((group) => groupIds.includes(group.id) && !parent.groupIds.includes(group.id));
}

/** Pages that can be the parent of a page: not itself and nothing below it. In the order of the tree, with their depth. */
export function possibleParents(pages: readonly ShopPageSummary[], id: number | null): Array<{ page: ShopPageSummary; depth: number }> {
  const result: Array<{ page: ShopPageSummary; depth: number }> = [];
  const ids = new Set(pages.map((page) => page.id));
  const add = (level: ShopPageSummary[], depth: number): void => {
    for (const page of level) {
      if (page.id !== id && !result.some((item) => item.page.id === page.id)) {
        result.push({ page, depth });
        add(pages.filter((child) => child.parentId === page.id), depth + 1);
      }
    }
  };
  add(pages.filter((page) => page.parentId === null || !ids.has(page.parentId)), 0);

  return result;
}

export type GroupState = 'shown' | 'inactive' | 'noShop' | 'targetInactive';

/**
 * Whether the shop shows a group: a replacement only where it is assigned and only if the replaced group is active, all
 * others in every shop.
 */
export function groupState(group: Pick<PageGroup, 'active' | 'mappingId' | 'shopIds'>, groups: readonly PageGroup[]): GroupState {
  if (!group.active) {
    return 'inactive';
  }

  if (group.mappingId === null) {
    return 'shown';
  }
  if (group.shopIds.length === 0) {
    return 'noShop';
  }

  return groups.find((item) => item.id === group.mappingId)?.active === false ? 'targetInactive' : 'shown';
}

const TEXTS = ['name', 'html', 'link', 'target', 'pageTitle', 'metaKeywords', 'metaDescription'] as const;
type PageText = (typeof TEXTS)[number];

export type PageEdit = Record<PageText, string> & {
  active: boolean;
  /** Empty for a new page: the last place */
  position: number | null;
  parentId: number | null;
  groupIds: number[];
  shopIds: number[];
  templates: ShopPageTemplate[];
  attributes: Record<string, FieldValue>;
};

export type PageBody = Partial<Record<PageText, string> & Omit<PageEdit, PageText | 'position'> & { position: number }>;

export function pageState(data: ShopPage | null): PageEdit {
  const texts = Object.fromEntries(TEXTS.map((name) => [name, data?.[name] ?? ''])) as Record<PageText, string>;

  return {
    ...texts,
    active: data?.active ?? true,
    position: data?.position ?? null,
    parentId: data?.parentId ?? null,
    groupIds: [...(data?.groupIds ?? [])],
    shopIds: [...(data?.shopIds ?? [])],
    templates: (data?.templates ?? [0, 1, 2].map(() => ({ variable: '', path: '' }))).map((pair) => ({ ...pair })),
    attributes: { ...data?.attributes },
  };
}

function sameSet(a: readonly number[], b: readonly number[]): boolean {
  return a.length === b.length && a.every((id) => b.includes(id));
}

/** Empty text, empty list, "off" and no value are the same. */
function sameValue(a: FieldValue | undefined, b: FieldValue | undefined): boolean {
  const normal = (value: FieldValue | undefined): FieldValue => (value === undefined || value === '' || value === false || (Array.isArray(value) && value.length === 0) ? null : value);

  return JSON.stringify(normal(a)) === JSON.stringify(normal(b));
}

/** Only the changed fields: content nobody touched is never sent, and an old value does not block the others. */
export function pageBody(stored: PageEdit, edit: PageEdit): PageBody {
  const body: PageBody = {};
  for (const name of TEXTS) {
    // a cleared input can be null
    const value = (edit[name] as string | null) ?? '';
    if (value !== stored[name]) {
      body[name] = value;
    }
  }
  if (edit.active !== stored.active) {
    body.active = edit.active;
  }
  // a cleared number is an empty text
  if (typeof edit.position === 'number' && edit.position !== stored.position) {
    body.position = edit.position;
  }
  if (edit.parentId !== stored.parentId) {
    body.parentId = edit.parentId;
  }
  if (!sameSet(edit.groupIds, stored.groupIds)) {
    body.groupIds = [...edit.groupIds];
  }
  if (!sameSet(edit.shopIds, stored.shopIds)) {
    body.shopIds = [...edit.shopIds];
  }
  const templates = edit.templates.map((pair) => ({ variable: pair.variable ?? '', path: pair.path ?? '' }));
  if (JSON.stringify(templates) !== JSON.stringify(stored.templates.map(({ variable, path }) => ({ variable, path })))) {
    body.templates = templates;
  }
  const attributes = Object.entries(edit.attributes).filter(([name, value]) => !sameValue(value, stored.attributes[name]));
  if (attributes.length > 0) {
    body.attributes = Object.fromEntries(attributes);
  }

  return body;
}

export interface GroupEdit {
  name: string;
  key: string;
  active: boolean;
  mappingId: number | null;
  shopIds: number[];
}

export function groupForm(data: PageGroup | null): GroupEdit {
  return { name: data?.name ?? '', key: data?.key ?? '', active: data?.active ?? true, mappingId: data?.mappingId ?? null, shopIds: [...(data?.shopIds ?? [])] };
}

export function groupBody(stored: GroupEdit, edit: GroupEdit): Partial<GroupEdit> {
  const body: Partial<GroupEdit> = {};
  for (const name of ['name', 'key'] as const) {
    const value = ((edit[name] as string | null) ?? '').trim();
    if (value !== stored[name]) {
      body[name] = value;
    }
  }
  if (edit.active !== stored.active) {
    body.active = edit.active;
  }
  if (edit.mappingId !== stored.mappingId) {
    body.mappingId = edit.mappingId;
  }
  if (!sameSet(edit.shopIds, stored.shopIds)) {
    body.shopIds = [...edit.shopIds];
  }

  return body;
}

/** Groups a group can replace: not itself, none that replaces another one, and none at all if others replace this one. */
export function replaceableGroups(groups: readonly PageGroup[], id: number | null): PageGroup[] {
  return id !== null && groups.some((group) => group.mappingId === id) ? [] : groups.filter((group) => group.id !== id && group.mappingId === null && !group.protected);
}

/** Variable of a menu in templates; with "-" Smarty would subtract. */
export function menuVariable(key: string): string {
  return key.includes('-') ? `{$sMenu['${key}']}` : `{$sMenu.${key}}`;
}

/** Key proposed for the name of a new group, e.g. "Service & Hilfe" => "serviceHilfe". */
export function proposedKey(name: string): string {
  const words = name.replace(/ä/gi, 'ae').replace(/ö/gi, 'oe').replace(/ü/gi, 'ue').replace(/ß/g, 'ss')
    .normalize('NFD').replace(/[\u0300-\u036f]/g, '').split(/[^A-Za-z0-9]+/).filter((word) => word !== '');

  return words.map((word, index) => (index === 0 ? word.toLowerCase() : word.charAt(0).toUpperCase() + word.slice(1).toLowerCase())).join('').slice(0, LIMITS.key);
}

const MEDIA_TAGS = /\{media path=(['"])(media\/[^'"{}<>\\]+)\1\}/g;

/** Files of the media manager in the content, stored as {media path='…'}. */
export function mediaPaths(html: string): string[] {
  return [...new Set([...html.matchAll(MEDIA_TAGS)].map((match) => match[2] ?? ''))];
}

/** Content for the preview: with the addresses of the pictures; the stored text stays as it is. */
export function previewHtml(html: string, sources: ReadonlyMap<string, string>): string {
  return html.replace(MEDIA_TAGS, (tag, _quote, path: string) => sources.get(path) ?? tag);
}

/** Link to the page for texts, as the classic module offered it. */
export function embedCode(id: number, name: string): string {
  const title = name.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

  return `<a href="{url controller=custom sCustom=${id}}" title="${title}">${title}</a>`;
}

/** Text of a search result, cut like search engines do. */
export function cut(text: string, length: number): string {
  const value = text.replace(/\s+/gu, ' ').trim();

  return value.length > length ? `${value.slice(0, length).trimEnd()} …` : value;
}

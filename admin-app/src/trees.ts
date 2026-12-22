// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Trees loaded level by level (TreeView.vue): state of the nodes, moving them, and loaders for categories and albums.
// Without Vue, so it can be tested.
import type { AdminApiClient } from './api/client';
import type { MediaAlbum } from './api/types/common';
import { moveItem } from './sorting';

export interface TreeNode {
  id: number;
  name: string;
  childCount: number;
}

export interface TreeLevel<T> {
  items: T[];
  total: number;
}

/** Loads one level; parent null is the top level, offset skips the entries already loaded. */
export type TreeLoader<T> = (parent: number | null, offset: number) => Promise<TreeLevel<T>>;

/** Node with its state in the tree. */
export interface TreeEntry<T extends TreeNode = TreeNode> {
  node: T;
  parent: TreeEntry<T> | null;
  open: boolean;
  loading: boolean;
  /** Children were loaded, maybe not all of them (total) */
  loaded: boolean;
  children: Array<TreeEntry<T>>;
  /** Number of children on the server */
  total: number;
}

export function treeEntry<T extends TreeNode>(node: T, parent: TreeEntry<T> | null = null): TreeEntry<T> {
  return { node, parent, open: false, loading: false, loaded: false, children: [], total: node.childCount };
}

/** Entries of a level with the next part added; a node that is already there (moved in the meantime) is not added twice. */
export function addChildren<T extends TreeNode>(current: ReadonlyArray<TreeEntry<T>>, items: readonly T[], parent: TreeEntry<T> | null): Array<TreeEntry<T>> {
  const known = new Set(current.map((entry) => entry.node.id));

  return [...current, ...items.filter((item) => !known.has(item.id)).map((item) => treeEntry(item, parent))];
}

export function findEntry<T extends TreeNode>(entries: ReadonlyArray<TreeEntry<T>>, id: number): TreeEntry<T> | null {
  for (const entry of entries) {
    const found = entry.node.id === id ? entry : findEntry(entry.children, id);
    if (found !== null) {
      return found;
    }
  }

  return null;
}

/** IDs of the nodes above an entry, from the top. */
export function pathIds<T extends TreeNode>(entry: TreeEntry<T>): number[] {
  const ids: number[] = [];
  for (let current = entry.parent; current !== null; current = current.parent) {
    ids.unshift(current.node.id);
  }

  return ids;
}

/** Whether $target is the entry itself or lies below it: a node cannot be moved there. */
export function isWithin<T extends TreeNode>(target: TreeEntry<T> | null, entry: TreeEntry<T>): boolean {
  for (let current = target; current !== null; current = current.parent) {
    if (current.node.id === entry.node.id) {
      return true;
    }
  }

  return false;
}

export interface TreeMove<T> {
  node: T;
  parentId: number | null;
  /** Node before the new place, null: first one */
  previousId: number | null;
}

/** Move by one place within the level, null at its ends. */
export function moveStep<T extends TreeNode>(siblings: ReadonlyArray<TreeEntry<T>>, entry: TreeEntry<T>, step: -1 | 1): TreeMove<T> | null {
  const index = siblings.findIndex((item) => item.node.id === entry.node.id);
  const target = index + step;
  if (index < 0 || target < 0 || target >= siblings.length) {
    return null;
  }

  return {
    node: entry.node,
    parentId: entry.parent?.node.id ?? null,
    previousId: moveItem(siblings, index, target)[target - 1]?.node.id ?? null,
  };
}

/** Move to the place before or after another node, or into it as last child (previousId: its last child). */
export function moveBeside<T extends TreeNode>(siblings: ReadonlyArray<TreeEntry<T>>, entry: TreeEntry<T>, over: TreeEntry<T>, place: 'before' | 'after'): TreeMove<T> | null {
  if (isWithin(over, entry)) {
    return null;
  }
  const others = siblings.filter((item) => item.node.id !== entry.node.id);
  const index = others.findIndex((item) => item.node.id === over.node.id);
  if (index < 0) {
    return null;
  }
  const previous = place === 'after' ? over : others[index - 1];

  return { node: entry.node, parentId: over.parent?.node.id ?? null, previousId: previous?.node.id ?? null };
}

/** Whether a move changes nothing. */
export function isSamePlace<T extends TreeNode>(siblings: ReadonlyArray<TreeEntry<T>>, entry: TreeEntry<T>, move: TreeMove<T>): boolean {
  const index = siblings.findIndex((item) => item.node.id === entry.node.id);

  return move.parentId === (entry.parent?.node.id ?? null) && move.previousId === (siblings[index - 1]?.node.id ?? null);
}

export interface TreeState<T extends TreeNode> {
  entries: Array<TreeEntry<T>>;
  total: number;
}

/**
 * Carries out a move in the loaded part of the tree. A target whose children are not loaded only counts one child more;
 * they come from the server when it is opened.
 */
export function applyMove<T extends TreeNode>(tree: TreeState<T>, move: TreeMove<T>): void {
  const entry = findEntry(tree.entries, move.node.id);
  const target = move.parentId === null ? null : findEntry(tree.entries, move.parentId);
  if (entry === null || isWithin(target, entry)) {
    return;
  }
  const source = entry.parent;
  if (source === null) {
    tree.entries = tree.entries.filter((item) => item !== entry);
    tree.total -= 1;
  } else {
    source.children = source.children.filter((item) => item !== entry);
    source.total -= 1;
    source.node = { ...source.node, childCount: source.total };
    source.open = source.open && source.total > 0;
  }
  if (move.parentId !== null && target === null) {
    return;
  }
  const level = target === null ? tree.entries : target.children;
  if (target === null) {
    tree.total += 1;
  } else {
    target.total += 1;
    target.node = { ...target.node, childCount: target.total };
    if (!target.loaded && target.total > 1) {
      return;
    }
    target.loaded = true;
  }
  const index = move.previousId === null ? 0 : level.findIndex((item) => item.node.id === move.previousId) + 1;
  if (move.previousId !== null && index === 0) {
    // behind the part that is loaded: "load more" brings it
    return;
  }
  entry.parent = target;
  level.splice(index, 0, entry);
}

/** Node found by a search, for "move to". */
export interface TreeHit {
  id: number;
  name: string;
  /** Names of the nodes above, from the top */
  path: string[];
  pathIds: number[];
}

export interface CategoryNode extends TreeNode {
  active: boolean;
  blog: boolean;
}

type Api = Pick<AdminApiClient, 'get'>;

/** The root of all categories, it is never shown. */
const CATEGORY_ROOT = 1;

/** Loader for GET /categories/tree; blog: true only blog categories and those above them, false without them. */
export function loadCategories(api: () => Api, options: { blog?: boolean; root?: number } = {}): TreeLoader<CategoryNode> {
  return async (parent, offset) => {
    const query = new URLSearchParams({ parent: String(parent ?? options.root ?? CATEGORY_ROOT), offset: String(offset) });
    if (options.blog !== undefined) {
      query.set('blog', options.blog ? '1' : '0');
    }
    const answer = await api().get<{ items: CategoryNode[]; total: number }>(`/categories/tree?${query}`);

    return { items: answer.items, total: answer.total };
  };
}

/** Search for GET /categories/search, for "move to" of the category tree. */
export function searchCategories(api: () => Api): (text: string) => Promise<TreeHit[]> {
  return async (text) => (await api().get<{ items: TreeHit[] }>(`/categories/search?${new URLSearchParams({ q: text.slice(0, 100) })}`)).items;
}

export interface AlbumNode extends TreeNode {
  mediaCount: number;
  trash: boolean;
}

/**
 * Loader for GET /media/albums. The API sends the whole tree; only levels asked for at the same time share an answer. An
 * older one would hide what was moved or added in the meantime.
 */
export function loadAlbums(api: () => Api): TreeLoader<AlbumNode> {
  let albums: Promise<MediaAlbum[]> | null = null;
  const toNode = (album: MediaAlbum): AlbumNode => ({ id: album.id, name: album.name, childCount: album.children.length, mediaCount: album.mediaCount, trash: album.trash });

  return async (parent, offset) => {
    albums ??= api().get<{ data: MediaAlbum[] }>('/media/albums').then((answer) => answer.data).finally(() => {
      albums = null;
    });
    const tree = await albums;
    const level = parent === null ? tree : findAlbum(tree, parent)?.children ?? [];

    return { items: level.slice(offset).map(toNode), total: level.length };
  };
}

function findAlbum(albums: readonly MediaAlbum[], id: number): MediaAlbum | null {
  for (const album of albums) {
    const found = album.id === id ? album : findAlbum(album.children, id);
    if (found !== null) {
      return found;
    }
  }

  return null;
}

// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it, vi } from 'vitest';
import { dropPosition, moveItem } from '../src/sorting';
import {
  addChildren, applyMove, findEntry, isSamePlace, isWithin, loadAlbums, loadCategories, moveBeside, moveStep, pathIds, searchCategories, treeEntry, type TreeNode, type TreeState,
} from '../src/trees';
import albums from './fixtures/shared/media-albums.json';
import hits from './fixtures/shared/categories-search.json';
import level from './fixtures/shared/categories-tree.json';

const node = (id: number, childCount = 0): TreeNode => ({ id, name: `N${id}`, childCount });
/** 1 (11, 12, 13), 2, 3 (one child, not loaded) */
function tree(): TreeState<TreeNode> {
  const first = treeEntry(node(1, 3));
  first.children = addChildren([], [node(11), node(12), node(13)], first);
  first.loaded = true;
  first.open = true;
  return { entries: [first, treeEntry(node(2)), treeEntry(node(3, 1))], total: 3 };
}
const ids = (state: TreeState<TreeNode>, parent: number | null = null): number[] => (parent === null ? state.entries : findEntry(state.entries, parent)!.children).map((entry) => entry.node.id);

describe('order', () => {
  it('moves entries and keeps the list for places that do not exist', () => {
    expect(moveItem(['a', 'b', 'c'], 0, 2)).toEqual(['b', 'c', 'a']);
    expect(moveItem(['a', 'b'], 0, 5)).toEqual(['a', 'b']);
    expect([dropPosition(0, 2, false), dropPosition(0, 2, true), dropPosition(2, 0, false), dropPosition(1, 1, true)]).toEqual([1, 2, 0, 1]);
  });
});

describe('moving in a tree', () => {
  it('names the node before the new place', () => {
    const state = tree();
    const children = findEntry(state.entries, 1)!.children;
    expect(moveStep(children, children[1]!, -1)).toMatchObject({ parentId: 1, previousId: null });
    expect(moveStep(children, children[0]!, 1)).toMatchObject({ parentId: 1, previousId: 12 });
    expect(moveStep(children, children[2]!, 1)).toBeNull();
    expect(moveBeside(state.entries, children[0]!, state.entries[1]!, 'before')).toMatchObject({ parentId: null, previousId: 1 });
    expect(moveBeside(children, state.entries[0]!, children[0]!, 'after')).toBeNull();
    expect(isSamePlace(children, children[1]!, { node: children[1]!.node, parentId: 1, previousId: 11 })).toBe(true);
  });

  it('carries out a move within a level and to another one', () => {
    const state = tree();
    applyMove(state, { node: node(12), parentId: 1, previousId: null });
    expect(ids(state, 1)).toEqual([12, 11, 13]);
    applyMove(state, { node: node(11), parentId: null, previousId: 2 });
    expect(ids(state)).toEqual([1, 2, 11, 3]);
    expect([state.total, findEntry(state.entries, 1)!.node.childCount]).toEqual([4, 2]);
    applyMove(state, { node: node(13), parentId: 2, previousId: null });
    expect(ids(state, 2)).toEqual([13]);
    expect(pathIds(findEntry(state.entries, 13)!)).toEqual([2]);
  });

  it('only counts a node moved into a part that is not loaded', () => {
    const state = tree();
    applyMove(state, { node: node(2), parentId: 3, previousId: 99 });
    expect(ids(state)).toEqual([1, 3]);
    expect(findEntry(state.entries, 3)!).toMatchObject({ total: 2, loaded: false, children: [] });
  });

  it('never moves a node below itself', () => {
    const state = tree();
    applyMove(state, { node: node(1), parentId: 11, previousId: null });
    expect(ids(state)).toEqual([1, 2, 3]);
    expect(isWithin(findEntry(state.entries, 11), state.entries[0]!)).toBe(true);
  });

  it('does not add a node twice when loading more', () => {
    const state = tree();
    expect(addChildren(state.entries, [node(2), node(4)], null).map((entry) => entry.node.id)).toEqual([1, 2, 3, 4]);
  });
});

describe('loaders', () => {
  it('asks for categories level by level', async () => {
    const get = vi.fn().mockResolvedValue(level);
    const load = loadCategories(() => ({ get }), { blog: false });
    expect(await load(null, 0)).toEqual({ items: level.items, total: 1 });
    await load(3, 200);
    expect(get.mock.calls.map(([path]) => path)).toEqual(['/categories/tree?parent=1&offset=0&blog=0', '/categories/tree?parent=3&offset=200&blog=0']);
  });

  it('searches categories with their path', async () => {
    const get = vi.fn().mockResolvedValue(hits);
    expect((await searchCategories(() => ({ get }))('Som & mer'))[0]!.pathIds).toEqual([3, 8]);
    expect(get).toHaveBeenCalledWith('/categories/search?q=Som+%26+mer');
  });

  it('asks for the albums again for every level, but only once at a time', async () => {
    const get = vi.fn().mockResolvedValue(albums);
    const load = loadAlbums(() => ({ get }));
    expect((await load(null, 0)).items[0]).toMatchObject({ id: -1, childCount: 1, mediaCount: 340 });
    expect((await load(-1, 0)).items[0]).toMatchObject({ id: 7, childCount: 0 });
    expect(get).toHaveBeenCalledTimes(2);
    await Promise.all([load(null, 0), load(-1, 0)]);
    expect(get).toHaveBeenCalledTimes(3);
  });

  it('shows an album in its new place after it was moved', async () => {
    const album = (id: number, children: object[] = []): object => ({ id, name: `A${id}`, mediaCount: 0, trash: false, children });
    const get = vi.fn().mockResolvedValueOnce({ data: [album(1), album(2, [album(3)])] }).mockResolvedValue({ data: [album(2, [album(3), album(1)])] });
    const load = loadAlbums(() => ({ get }));
    await load(null, 0);
    expect((await load(2, 0)).items.map((item) => item.id)).toEqual([3, 1]);
  });
});

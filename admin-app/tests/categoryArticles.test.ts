// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import type { CategoryListing, ListingEntry } from '../src/api/types/category-articles';
import { assignProblem, chosenEntries, copyName, dropPlace, focusTarget, listingChanges, listingForm, parts, placeOf, positionsFrom, shownNames } from '../src/features/category-articles/categoryArticles';
import { articleProblemKey } from '../src/features/category-articles/problems';
import { CATEGORY_TABS } from '../src/features/categories/categoryTabs';

const entry = (id: number, name: string, active = true): ListingEntry => ({ id, name, active, inCategories: true });
const ENTRIES = [entry(1, 'Neu'), entry(2, 'Preis', false), entry(3, 'Position')];
const LISTING: CategoryListing = {
  id: 5, hideSortings: false, sortingIds: [3, 1], hideFilter: false, facetIds: [], changed: null, subcategoryCount: 0,
  sortings: ENTRIES, defaultSortingIds: [1, 3], facets: [], defaultFacetIds: [],
};

describe('assigning articles', () => {
  it('explains why it is not possible', () => {
    expect(assignProblem({ childCount: 0, streamId: null })).toBeNull();
    expect(assignProblem({ childCount: 2, streamId: null })).toBe('subcategories');
    expect(assignProblem({ childCount: 2, streamId: 4 })).toBe('stream');
  });

  it('splits what the API does not take at once', () => {
    expect(parts([1, 2, 3], 2)).toEqual([[1, 2], [3]]);
    expect(parts([])).toEqual([]);
  });

  it('names refusals', () => {
    const problem = { type: 'about:blank', title: '', status: 409 };
    expect(articleProblemKey({ ...problem, code: 'busy' })).toBe('categoryArticles.error.busy');
    expect(articleProblemKey({ ...problem, status: 422, errors: [{ field: 'positions', code: 'max' }] })).toBe('categoryArticles.error.gone');
  });
});

describe('order by hand', () => {
  it('puts several articles one after the other, within the list', () => {
    expect(positionsFrom([7, 9], 3, 10)).toEqual([{ articleId: 7, position: 3 }, { articleId: 9, position: 4 }]);
    expect(positionsFrom([7, 9], 10, 10).map(({ position }) => position)).toEqual([9, 10]);
    expect(positionsFrom([7, 9], 0, 2).map(({ position }) => position)).toEqual([1, 2]);
  });

  it('finds the place of dropped articles', () => {
    const page = [11, 12, 13, 14];
    expect(dropPlace(page, [11], 2, true, 0)).toBe(3);
    expect(dropPlace(page, [14], 0, false, 0)).toBe(1);
    expect(dropPlace(page, [12], 1, true, 0)).toBe(2);
    expect(dropPlace(page, [11, 13], 3, true, 25)).toBe(28);
  });

  it('keeps the focus at the article, or at its old place if it left the page', () => {
    expect(focusTarget([11, 12, 13], [12, 11, 13], 11)).toBe(11);
    expect(focusTarget([11, 12, 13], [12, 13, 14], 11)).toBe(12);
    expect(focusTarget([11, 12, 13], [11, 12], 13)).toBe(12);
    expect(focusTarget([11], [], 11)).toBeNull();
  });

  it('takes places of the list only', () => {
    expect(placeOf(' 12 ', 12)).toBe(12);
    expect(['0', '13', '1.5', '-1', 'x', ''].map((text) => placeOf(text, 12))).toEqual([null, null, null, null, null, null]);
  });
});

describe('listing', () => {
  it('sends changed fields only, the order counts', () => {
    const form = listingForm(LISTING);
    expect(listingChanges(form, listingForm(LISTING))).toEqual({});
    expect(listingChanges({ ...form, sortingIds: [1, 3], hideFilter: true }, listingForm(LISTING))).toEqual({ sortingIds: [1, 3], hideFilter: true });
  });

  it('keeps deleted entries visible and names what the shop shows', () => {
    expect(chosenEntries([9, 2], ENTRIES)).toEqual([{ id: 9, name: null, active: false }, { id: 2, name: 'Preis', active: false }]);
    expect(shownNames([9, 2, 3], [1], ENTRIES)).toEqual(['Position']);
    expect(shownNames([], [1, 3], ENTRIES)).toEqual(['Neu', 'Position']);
  });
});

describe('category pages', () => {
  it('proposes another name only beside the original', () => {
    expect(copyName('Schuhe', true, '(Kopie)')).toBe('Schuhe (Kopie)');
    expect(copyName('Schuhe', false, '(Kopie)')).toBe('Schuhe');
    expect(copyName('a'.repeat(255), true, '(Kopie)')).toHaveLength(255);
  });

  it('have the three tabs of this module', () => {
    expect(CATEGORY_TABS.filter((tab) => tab.module === 'category-articles').map((tab) => tab.key)).toEqual(['articles', 'listing', 'order']);
  });
});

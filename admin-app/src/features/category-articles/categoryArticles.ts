// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Helpers of the tabs, without Vue so they can be tested.
import type { Category } from '../../api/types/categories';
import type { CategoryListing, ListingEntry } from '../../api/types/category-articles';

/** Articles the API takes in one request */
export const MAX_ARTICLES = 100;

export function parts<T>(items: readonly T[], size = MAX_ARTICLES): T[][] {
  return Array.from({ length: Math.ceil(items.length / size) }, (_part, index) => items.slice(index * size, (index + 1) * size));
}

/** Why no articles can be assigned to a category; null: they can. */
export function assignProblem(category: Pick<Category, 'childCount' | 'streamId'>): 'stream' | 'subcategories' | null {
  if (category.streamId !== null) {
    return 'stream';
  }

  return category.childCount > 0 ? 'subcategories' : null;
}

export interface Position {
  articleId: number;
  position: number;
}

/** Positions that put the articles one after the other from a place on; the last one stays within the list. */
export function positionsFrom(articleIds: readonly number[], place: number, total: number): Position[] {
  const first = Math.max(1, Math.min(place, total - articleIds.length + 1));

  return articleIds.map((articleId, index) => ({ articleId, position: first + index }));
}

/**
 * Place the dragged articles start at after dropping them before or after the entry at $over of the page. They are taken
 * out first, so everything behind them moves up.
 */
export function dropPlace(order: readonly number[], dragged: readonly number[], over: number, after: boolean, offset: number): number {
  return offset + order.slice(0, after ? over + 1 : over).filter((id) => !dragged.includes(id)).length + 1;
}

/**
 * Entry of the page that gets the focus after a change: the article itself, or if it is on another page now, the one
 * that has taken its place.
 */
export function focusTarget(before: readonly number[], after: readonly number[], id: number): number | null {
  return after.includes(id) ? id : after[Math.min(Math.max(0, before.indexOf(id)), after.length - 1)] ?? null;
}

/** "12" to 12; null if it is no place of the list. */
export function placeOf(text: string, total: number): number | null {
  const trimmed = text.trim();
  const place = /^\d{1,9}$/.test(trimmed) ? Number(trimmed) : 0;

  return place >= 1 && place <= total ? place : null;
}

// Listing

export type ListingForm = Pick<CategoryListing, 'hideSortings' | 'sortingIds' | 'hideFilter' | 'facetIds'>;

export function listingForm(listing: CategoryListing): ListingForm {
  return { hideSortings: listing.hideSortings, sortingIds: [...listing.sortingIds], hideFilter: listing.hideFilter, facetIds: [...listing.facetIds] };
}

/** Changed fields only; the order of the lists counts. */
export function listingChanges(form: ListingForm, stored: ListingForm): Partial<ListingForm> {
  return Object.fromEntries(Object.entries(form).filter(([name, value]) => JSON.stringify(value) !== JSON.stringify(stored[name as keyof ListingForm])));
}

export interface ChosenEntry {
  id: number;
  /** null: deleted since */
  name: string | null;
  active: boolean;
}

export function chosenEntries(ids: readonly number[], entries: readonly ListingEntry[]): ChosenEntry[] {
  return ids.map((id) => {
    const entry = entries.find((item) => item.id === id);

    return { id, name: entry?.name ?? null, active: entry?.active ?? false };
  });
}

/** Names the shop shows for a choice, in its order: inactive and deleted ones are left out. */
export function shownNames(ids: readonly number[], defaults: readonly number[], entries: readonly ListingEntry[]): string[] {
  return chosenEntries(ids.length > 0 ? ids : defaults, entries).flatMap((entry) => (entry.active && entry.name !== null ? [entry.name] : []));
}

/** Name proposed for a copy: beside the original it needs another one. */
export function copyName(name: string, sameParent: boolean, suffix: string): string {
  return sameParent ? `${name.slice(0, 254 - suffix.length)} ${suffix}` : name;
}

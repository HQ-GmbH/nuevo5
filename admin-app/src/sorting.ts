// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Order of list entries (SortableList, TreeView, EntityField, MediaField), without Vue so it can be tested.

/** Copy of $items with the entry at $from moved to position $to; unchanged copy if a position does not exist. */
export function moveItem<T>(items: readonly T[], from: number, to: number): T[] {
  const result = [...items];
  if (from < 0 || from >= result.length || to < 0 || to >= result.length) {
    return result;
  }
  result.splice(to, 0, ...result.splice(from, 1));

  return result;
}

/**
 * Position an entry has after dropping it before or after the entry at $over. The entry itself is taken out first, so
 * everything behind it moves up by one.
 */
export function dropPosition(from: number, over: number, after: boolean): number {
  const target = after ? over + 1 : over;

  return target > from ? target - 1 : target;
}

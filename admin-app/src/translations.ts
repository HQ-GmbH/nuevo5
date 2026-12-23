// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Translations of a record per shop (TranslationDialog.vue), without Vue so they can be tested.
import type { FieldValue, TranslatedValue, TranslationData, TranslationOverview } from './api/types/common';

export type TranslationPart = 'values' | 'attributes';

/**
 * Translations with endpoints of their own instead of /translations/{type}/{id}, e.g. those of the elements of a shopping
 * world. Loading, conflicts and errors work as usual; errors name fields as "values.<name>".
 */
export interface TranslationSource {
  /** Shops and fields to offer */
  overview: () => Promise<TranslationOverview>;
  /** Address of GET and PUT for a shop */
  path: (shopId: number) => string;
  /** Answer of GET and PUT as the dialog needs it */
  read: (answer: unknown) => TranslationData;
  /** Body of PUT; "changed" and "force" are added */
  write: (changes: Partial<TranslationEdit>) => object;
  /** What to know before translating, shown in the dialog */
  note?: string;
}

/** Input of the dialog: null means "as the original" (no own translation). */
export interface TranslationEdit {
  values: Record<string, FieldValue>;
  attributes: Record<string, FieldValue>;
}

export function translationEdit(data: TranslationData): TranslationEdit {
  const own = (part: Readonly<Record<string, TranslatedValue>>): Record<string, FieldValue> =>
    Object.fromEntries(Object.entries(part).map(([name, item]) => [name, item.value]));

  return { values: own(data.values), attributes: own(data.attributes) };
}

function isEmpty(value: FieldValue | undefined): boolean {
  return value === null || value === undefined || value === '' || (Array.isArray(value) && value.length === 0);
}

function same(a: FieldValue, b: FieldValue): boolean {
  return (isEmpty(a) && isEmpty(b)) || JSON.stringify(a) === JSON.stringify(b);
}

function changes(part: Readonly<Record<string, TranslatedValue>>, edited: Readonly<Record<string, FieldValue>>): Record<string, FieldValue> {
  return Object.fromEntries(
    Object.entries(part)
      .filter(([name, item]) => !same(edited[name] ?? null, item.value))
      // an emptied field goes back to the original, so it is sent as null
      .map(([name]) => [name, isEmpty(edited[name]) ? null : edited[name]!]),
  );
}

/** Body of PUT /translations/…: only changed fields, without "changed"; null if nothing changed. */
export function translationChanges(data: TranslationData, edited: TranslationEdit): Partial<TranslationEdit> | null {
  const values = changes(data.values, edited.values);
  const attributes = changes(data.attributes, edited.attributes);
  const body = {
    ...(Object.keys(values).length > 0 ? { values } : {}),
    ...(Object.keys(attributes).length > 0 ? { attributes } : {}),
  };

  return Object.keys(body).length > 0 ? body : null;
}

/** What the shop shows without an own translation: the one of the fallback shop, else the original. */
export function inheritedValue(item: TranslatedValue): FieldValue {
  return item.fallback ?? item.original;
}

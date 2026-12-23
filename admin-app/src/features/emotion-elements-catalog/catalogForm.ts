// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Form of the elements that show records of the shop (CatalogForm.vue): order of the fields, and manufacturers as a
// choice of records although they are stored as rows with their names. Without Vue; the input is never changed.
import type { ConfigField, EntityItem, FieldValue } from '../../api/types/common';
import { isRequired, visibleFields } from '../../forms';
import type { ElementField, ElementValue, JsonRow } from '../emotion-designer/types';

type Values = Readonly<Record<string, ElementValue>>;

export const MANUFACTURERS = 'selected_manufacturers';

/** Rows of the forms, each with the fields side by side. The elements have no name in common but "no_border". */
const ROWS: ReadonlyArray<readonly string[]> = [
  ['article_type'], ['article'], ['variant'], ['article_category'], ['productImageOnly'],
  ['article_slider_type'], ['selected_articles'], ['selected_variants'], ['article_slider_category'], ['article_slider_stream'], ['article_slider_max_number'],
  ['article_slider_title'], ['article_slider_arrows'], ['article_slider_rotation'], ['article_slider_scrollspeed', 'article_slider_rotatespeed'],
  ['category_selection'], ['blog_category'], ['image_type'], ['image'],
  ['manufacturer_type'], ['manufacturer_category'], [MANUFACTURERS],
  ['manufacturer_slider_title'], ['manufacturer_slider_arrows'], ['manufacturer_slider_rotation'], ['manufacturer_slider_scrollspeed', 'manufacturer_slider_rotatespeed'],
  ['blog_entry_selection'], ['entry_amount'],
  ['content_type'], ['mode'], ['ids'],
  ['no_border'],
];

function describe(field: ElementField, fields: readonly ConfigField[], values: Readonly<Record<string, FieldValue>>): ConfigField {
  return {
    ...(field as unknown as ConfigField),
    // decided here, because ConfigForm sees one row only
    visibleWhen: undefined,
    requiredWhen: undefined,
    required: isRequired(field as unknown as ConfigField, fields, values),
    value: null,
    inherited: false,
    ...(field.format === 'manufacturers' ? { type: 'entity' as const, multiple: true, entity: { type: 'manufacturer', key: 'id' as const, sortable: true, filter: {} } } : {}),
  };
}

/** Visible fields in the order of the form; fields a plugin added follow. Those without a readable value are missing. */
export function formRows(elementFields: readonly ElementField[], elementValues: Values): ConfigField[][] {
  // Conditions compare simple values, no field depends on a list of rows
  const fields = elementFields as unknown as readonly ConfigField[];
  const values = elementValues as Readonly<Record<string, FieldValue>>;
  const visible = new Set(visibleFields(fields, values).map(({ name }) => name));
  const known = new Set(ROWS.flat());
  const names = [...ROWS, ...fields.filter(({ name }) => !known.has(name)).map(({ name }) => [name])];

  return names
    .map((row) => row.flatMap((name) => elementFields.filter((field) => field.name === name && visible.has(name) && name in elementValues
      // entries of a content type nobody has chosen yet
      && (field.type !== 'entity' || field.entity !== undefined)
      && (field.type !== 'json' || field.format === 'manufacturers'))))
    .filter((row) => row.length > 0)
    .map((row) => row.map((field) => describe(field, fields, values)));
}

// Manufacturers

function rowsOf(value: ElementValue | undefined): readonly JsonRow[] {
  return Array.isArray(value) ? (value as readonly unknown[]).filter((row): row is JsonRow => typeof row === 'object' && row !== null) : [];
}

/** Old rows have the ID as text. */
function idOf(row: JsonRow): number | null {
  const id = String(row.supplierId ?? '');
  return /^[1-9]\d{0,9}$/.test(id) ? Number(id) : null;
}

/** Each manufacturer once: the shop shows it once as well. */
export function manufacturerIds(value: ElementValue | undefined): number[] {
  return [...new Set(rowsOf(value).map(idOf).filter((id) => id !== null))];
}

/** Stored names by ID, for manufacturers that do not exist any more. */
export function manufacturerNamesById(value: ElementValue | undefined): Record<number, string> {
  return Object.fromEntries(rowsOf(value).flatMap((row): Array<[number, string]> => {
    const id = idOf(row);
    return id !== null && typeof row.name === 'string' && row.name.trim() !== '' ? [[id, row.name]] : [];
  }));
}

/**
 * Rows for the chosen manufacturers. Known rows stay as they are, with their names and unknown keys; only the position
 * follows the order. $items: records with the names of the new ones.
 */
export function manufacturerRows(value: ElementValue | undefined, ids: readonly number[], items: readonly EntityItem[]): JsonRow[] {
  if (ids.length === 0) {
    return [];
  }
  const rows = rowsOf(value);
  const next = ids.flatMap((id) => {
    const stored = rows.filter((row) => idOf(row) === id);
    return stored.length > 0 ? stored : [{ position: 0, name: items.find((item) => item.value === id)?.label ?? '', supplierId: id }];
  });

  return [...next, ...rows.filter((row) => idOf(row) === null)]
    .map((row, index) => ('position' in row && Number(row.position) !== index ? { ...row, position: index } : row));
}

/** The first names, for the grid. */
export function manufacturerNames(value: ElementValue | undefined): string {
  const names = rowsOf(value).map(({ name }) => name).filter((name): name is string => typeof name === 'string' && name.trim() !== '');
  return names.length > 3 ? `${names.slice(0, 3).join(', ')} …` : names.join(', ');
}

// Content types

/** Whether changing the content type loses chosen entries; also if they cannot be read. */
export function losesEntries(fields: readonly ElementField[], values: Values): boolean {
  const ids = values.ids;
  return fields.some(({ name }) => name === 'ids') && (ids === undefined || (Array.isArray(ids) && ids.length > 0));
}

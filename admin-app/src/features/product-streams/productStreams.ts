// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Product streams: edit state of the detail page and what is sent when saving.
import type { Problem } from '../../api/client';
import type { AttributeField, FieldValue } from '../../api/types/common';
import type { ProductCondition, ProductStream, ProductStreamFormOptions, ProductStreamType } from '../../api/types/product-streams';

export interface StreamEdit {
  name: string;
  description: string;
  sortingId: number | null;
  conditions: ProductCondition[];
  unsupportedConditions: string[];
  attributes: Record<string, FieldValue>;
}

export function streamState(stream: ProductStream | null, sortingId: number | null = null): StreamEdit {
  return structuredClone({
    name: stream?.name ?? '',
    description: stream?.description ?? '',
    sortingId: stream ? stream.sortingId : sortingId,
    conditions: stream?.conditions ?? [],
    unsupportedConditions: stream?.unsupportedConditions ?? [],
    attributes: stream?.attributes ?? {},
  });
}

function differs(a: unknown, b: unknown): boolean {
  return JSON.stringify(a) !== JSON.stringify(b);
}

/** Fields that differ from the saved state; for a new stream ($type) everything it needs. */
export function streamBody(original: StreamEdit, edited: StreamEdit, type: ProductStreamType | null = null): Record<string, unknown> {
  const body: Record<string, unknown> = {};
  for (const key of ['name', 'description', 'sortingId', 'conditions', 'unsupportedConditions'] as const) {
    if (type !== null ? key !== 'unsupportedConditions' && (key !== 'conditions' || type === 'condition') : differs(original[key], edited[key])) {
      body[key] = edited[key];
    }
  }
  const attributes = Object.fromEntries(Object.entries(edited.attributes).filter(([name, value]) => differs(original.attributes[name] ?? null, value ?? null)));
  if (Object.keys(attributes).length > 0) {
    body.attributes = attributes;
  }

  return type !== null ? { type, ...body } : body;
}

export type PreviewState = 'idle' | 'incomplete' | 'shop' | 'failed';

/** Why there is no preview: conditions not filled in yet, a shop that is not active, or an error. */
export function previewStateOf(problem: Pick<Problem, 'status' | 'errors'>): PreviewState {
  if (problem.status !== 422) {
    return 'failed';
  }

  return (problem.errors ?? []).some((error) => error.field === 'shopId') ? 'shop' : 'incomplete';
}

/** Start values of the free text fields of a new stream. */
export function attributeDefaults(fields: readonly AttributeField[]): Record<string, FieldValue> {
  return Object.fromEntries(fields.filter((field) => field.default !== null && !field.readOnly).map((field) => [field.name, field.default]));
}

/** First active sorting, preselected for a new stream. */
export function defaultSorting(options: ProductStreamFormOptions): number | null {
  return (options.sortings.find((sorting) => sorting.active) ?? options.sortings[0])?.id ?? null;
}

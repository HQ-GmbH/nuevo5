// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Body of a request with the changed fields only, for banners and partners.
import type { FieldValue } from '../../api/types/common';

export type RecordBody = Partial<Record<string, FieldValue | Record<string, FieldValue>>>;

/** A stored value that would not be accepted today does not block the other fields. */
export function changedFields(
  before: Record<string, FieldValue> | null,
  now: Record<string, FieldValue>,
  attributesBefore: Record<string, FieldValue> | null,
  attributes: Record<string, FieldValue>,
): RecordBody {
  const differs = (value: unknown, stored: unknown): boolean => JSON.stringify(value) !== JSON.stringify(stored);
  const body: RecordBody = Object.fromEntries(Object.entries(now).filter(([name, value]) => differs(value, before?.[name])));
  const changed = Object.entries(attributes).filter(([name, value]) => differs(value, attributesBefore?.[name]));
  if (changed.length > 0) {
    body.attributes = Object.fromEntries(changed);
  }

  return body;
}

/** Text to send; a cleared input can be null. */
export function textOf(value: string | null): string | null {
  return (value ?? '').trim() || null;
}

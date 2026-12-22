// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { FieldValue } from './common';

// Property sets, properties and values (docs/admin-api/properties.md)

/** 0: alphanumeric, 1: numeric, 3: own order of the values; plugins may have others */
export type PropertySortMode = number;

/** Row of GET /v1/property-sets (schema PropertySetRow). */
export interface PropertySetRow {
  id: number;
  name: string;
  position: number;
  comparable: boolean;
  sortMode: PropertySortMode;
  groupCount: number;
  articleCount: number;
}

/** Property of a set, with some values for the preview (schema PropertySetGroup). */
export interface PropertySetGroup {
  id: number;
  name: string;
  filterable: boolean;
  /** The filter of the shop shows a slider instead of the values */
  slider: boolean;
  sliderUnit: string;
  valueCount: number;
  /** Articles of the set with a value of this property */
  articleCount: number;
  examples: PropertyExample[];
}

export interface PropertyExample {
  value: string;
  position: number;
}

/** GET /v1/property-sets/{id} (schema PropertySet). */
export interface PropertySetDetail extends Omit<PropertySetRow, 'groupCount'> {
  groups: PropertySetGroup[];
  attributes: Record<string, FieldValue>;
  changed: string;
}

/** Row of GET /v1/property-groups (schema PropertyGroupRow). */
export interface PropertyGroupRow {
  id: number;
  name: string;
  filterable: boolean;
  /** The filter of the shop shows a slider instead of the values */
  slider: boolean;
  sliderUnit: string;
  sliderDigits: number;
  /** null: chosen from the range */
  sliderStep: number | null;
  valueCount: number;
  setCount: number;
}

/** GET /v1/property-groups/{id} (schema PropertyGroup). */
export interface PropertyGroupDetail extends Omit<PropertyGroupRow, 'setCount'> {
  sets: Array<{ id: number; name: string; sortMode: PropertySortMode }>;
  attributes: Record<string, FieldValue>;
  changed: string;
}

/** Row of GET /v1/property-values (schema PropertyValueRow). */
export interface PropertyValueRow {
  id: number;
  groupId: number;
  /** Name of the property */
  group: string;
  value: string;
  position: number;
  /** Place in the order of the property, counted from 1 */
  place: number;
  articleCount: number;
  mediaId: number | null;
  mediaName: string | null;
  mediaPath: string | null;
  previewPath: string | null;
  /** Number for the slider, entered by hand; null: the text is read */
  manualNumber: number | null;
  /** Number the slider uses; null: the value stays in a list */
  number: number | null;
  numberReason: PropertyNumberReason | null;
  /** Number to confirm */
  numberSuggestion: number | null;
}

/** Why a value has no number: none in the text, two readings, another unit */
export type PropertyNumberReason = 'none' | 'ambiguous' | 'unit';

/** GET /v1/property-groups/{id}/values/numbers (schema PropertyValueNumbers); data: values without a number, at most 1000. */
export interface PropertyValueNumbers {
  changed: string;
  withNumber: number;
  withoutNumber: number;
  /** Range of the slider over all values; null without two different numbers */
  range: { min: number; max: number; step: number } | null;
  data: Array<{ id: number; value: string; articleCount: number; reason: PropertyNumberReason | null; suggestion: number | null }>;
}

/** GET /v1/property-values/{id} (schema PropertyValue). */
export interface PropertyValueDetail extends PropertyValueRow {
  attributes: Record<string, FieldValue>;
  changed: string;
}

/** GET /v1/property-groups/{id}/values/order (schema PropertyValueOrder); data has at most 1000 values. */
export interface PropertyValueOrder {
  changed: string;
  total: number;
  data: Array<{ id: number; value: string }>;
}

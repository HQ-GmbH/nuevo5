// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { AttributeField, EntityFieldOptions, FieldValue } from './common';

/** One condition: type and the parameters the options name for it (schema ProductCondition). */
export interface ProductCondition {
  type: string;
  [parameter: string]: unknown;
}

export interface ProductConditionType {
  type: string;
  /** Name => kind, e.g. "amount" or "ids" */
  parameters: Record<string, string>;
  /** The type is possible several times, once per value of this parameter */
  repeatedBy: string | null;
}

/** Free text field of articles for the condition "productAttribute". */
export interface ProductAttributeOption {
  name: string;
  label: string;
  help: string | null;
  input: 'text' | 'number' | 'date' | 'datetime' | 'boolean' | 'select' | 'entity';
  options?: Array<{ value: string; label: string }>;
  entity?: EntityFieldOptions;
  /** The field holds a list such as "|17|21|" */
  multiple?: boolean;
}

/** What the condition editor needs (schema ProductConditionOptions); other modules can deliver it as well. */
export interface ProductConditionOptions {
  types: ProductConditionType[];
  attributeFields: ProductAttributeOption[];
}

export type ProductStreamType = 'condition' | 'selection';

export interface ProductStreamSummary {
  id: number;
  name: string;
  description: string;
  type: ProductStreamType;
  sorting: string | null;
  productCount: number | null;
  categoryCount: number;
}

export interface ProductStream {
  id: number;
  changed: string;
  name: string;
  description: string;
  type: ProductStreamType;
  /** null: old sorting of its own */
  sortingId: number | null;
  conditions: ProductCondition[];
  /** Stored conditions the API does not know, e.g. of plugins */
  unsupportedConditions: string[];
  attributes: Record<string, FieldValue>;
}

export interface ProductStreamFormOptions {
  conditions: ProductConditionOptions;
  sortings: Array<{ id: number; name: string; active: boolean }>;
  currencies: Array<{ id: number; name: string; code: string; standard: boolean }>;
  customerGroups: Array<{ key: string; name: string }>;
  attributes: { fields: AttributeField[]; unsupported: Array<{ name: string; label: string; reason: string }> };
}

export interface ProductStreamPreview {
  items: Array<{ id: number; number: string; name: string; stock: number; price: number | null }>;
  total: number;
  currency: string;
  page: number;
  limit: number;
}

// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Parts of a form that need no control of their own are shown by ConfigForm.
import type { ConfigField, FieldValue } from '../../api/types/common';
import { visibleFields } from '../../forms';
import type { ElementField, ElementValue } from '../emotion-designer/types';

/** The named fields for ConfigForm, in this order; those with a value that cannot be read are shown by ElementForm. */
export function configFields(fields: readonly ElementField[], names: readonly string[], values: Readonly<Record<string, ElementValue>>): ConfigField[] {
  return names.flatMap((name) => fields.filter((field) => field.name === name && name in values && field.type !== 'json').map((field) => ({ ...field, value: null, inherited: false } as ConfigField)));
}

/** Fields the form does not know, e.g. those a plugin added to the element: they follow its own, so none gets lost. */
export function furtherFields(fields: readonly ElementField[], known: readonly string[], values: Readonly<Record<string, ElementValue>>): ConfigField[] {
  // conditions compare simple values only, so lists of rows do no harm here
  const visible = new Set(visibleFields(fields as unknown as readonly ConfigField[], values as Readonly<Record<string, FieldValue>>).map(({ name }) => name));
  const names = [...new Set(fields.map(({ name }) => name))].filter((name) => !known.includes(name) && visible.has(name));

  return configFields(fields, names, values).map((field) => ({ ...field, visibleWhen: undefined }));
}

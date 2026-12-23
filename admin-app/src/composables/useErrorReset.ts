// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// A corrected field no longer shows its error; the message above the form goes with the last one.
import { type Ref, watch } from 'vue';
import type { FieldError } from '../api/client';
import type { SaveMessage } from './useSave';

/** $fields: values of the form by the name the server gives the field; $prefix: "settings" for "settings.name". To be called in setup(). */
export function useErrorReset(fields: Readonly<Record<string, () => unknown>>, { errors, message }: { errors: Ref<FieldError[]>; message: Ref<SaveMessage | null> }, prefix = ''): void {
  for (const [key, value] of Object.entries(fields)) {
    const name = prefix === '' ? key : `${prefix}.${key}`;
    watch(value, () => {
      const left = errors.value.filter(({ field }) => field !== name && !field.startsWith(`${name}.`));
      if (left.length === errors.value.length) {
        return;
      }
      errors.value = left;
      if (left.length === 0) {
        message.value = null;
      }
    });
  }
}

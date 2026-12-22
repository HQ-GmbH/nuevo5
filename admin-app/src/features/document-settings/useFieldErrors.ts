// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { Ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { FieldError } from '../../api/client';

/** Errors of a field in the words of this module; $general gives those of all modules (useSave). */
export function useFieldErrors(errors: Ref<FieldError[]>, general: (field: string) => string[]): (field: string) => string[] {
  const { t } = useI18n();

  return (field) => {
    const code = errors.value.find((error) => error.field === field)?.code;
    if (code === 'taken' || code === 'option' || code === 'characters') {
      return [t(`documentTypes.field.${code}`)];
    }
    if (code === 'invalid' && field === 'key') {
      return [t('documentTypes.field.keyInvalid')];
    }
    if (code === 'invalid' && field.endsWith('.style')) {
      return [t('documentTypes.field.styleInvalid')];
    }

    return general(field);
  };
}

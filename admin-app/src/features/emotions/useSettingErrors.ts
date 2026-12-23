// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Texts for refused settings ("settings.categoryIds"), some in the words of the page.
import type { Ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { FieldError } from '../../api/client';

/** To be called in setup(). */
export function useSettingErrors(errors: Readonly<Ref<readonly FieldError[]>>): (name: string) => string[] {
  const { t, te } = useI18n();

  return (name) => errors.value.filter(({ field }) => field === ['settings', name].join('.')).map(({ code }) => {
    const own = `emotions.error.${name}_${code}`;

    return t(te(own) || te(own, 'de') ? own : te(`form.error.${code}`) ? `form.error.${code}` : 'form.error.invalid');
  });
}

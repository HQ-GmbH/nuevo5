// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { computed, type ComputedRef } from 'vue';
import { useI18n } from 'vue-i18n';
import type { EntryTexts } from './contentEntries';

/** Texts of the pages for contentEntries.ts, in the current language. To be called in setup(). */
export function useEntryTexts(): ComputedRef<EntryTexts> {
  const { t } = useI18n();

  return computed(() => ({
    id: t('contentEntries.id'),
    createdAt: t('contentEntries.createdAt'),
    updatedAt: t('contentEntries.updatedAt'),
    moreFields: t('contentEntries.moreFields'),
    noChoice: t('contentEntries.noChoice'),
    goneOption: (value: string) => t('contentEntries.goneOption', { value }),
  }));
}

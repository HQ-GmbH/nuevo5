// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Names of the areas: texts of this module, for tables of plugins the text of the API or the name of the table.
import { useI18n } from 'vue-i18n';

export function useFreeTextLabels(): { tableLabel: (name: string, fallback?: string) => string; tableLabels: (names: readonly string[]) => string } {
  const { t, te, locale } = useI18n();
  const tableLabel = (name: string, fallback?: string): string => {
    const key = `freeTextFields.table.${name}`;
    return te(key) ? t(key) : fallback ?? name;
  };

  return {
    tableLabel,
    tableLabels: (names) => new Intl.ListFormat(locale.value, { type: 'conjunction' }).format(names.map((name) => tableLabel(name))),
  };
}

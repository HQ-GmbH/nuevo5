// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Names of the kinds of input and texts of the error codes of the content types.
import { computed, type ComputedRef } from 'vue';
import { useI18n } from 'vue-i18n';
import type { ContentTypeOptions } from '../../api/types/content-types';
import { kindOf } from './contentTypes';

export function useContentTypeTexts(options: () => ContentTypeOptions | null): {
  kindItems: ComputedRef<Array<{ value: string; title: string; props: { subtitle: string } }>>;
  kindLabel: (type: string) => string;
  kindText: (type: string) => string;
  errorText: (field: string, code: string) => string;
} {
  const { t, te } = useI18n();

  function kindLabel(type: string): string {
    const kind = kindOf(type, options());
    if (kind?.contentType != null) {
      return t(kind.multiple ? 'contentTypes.kind.entries' : 'contentTypes.kind.entry', { name: kind.contentTypeLabel ?? kind.contentType });
    }
    const key = `contentTypes.kind.${type}`;
    return te(key) ? t(key) : type;
  }

  function kindText(type: string): string {
    const kind = kindOf(type, options());
    if (kind === null) {
      return t('contentTypes.kindText.unknown');
    }
    if (kind.contentType !== null) {
      return t(kind.multiple ? 'contentTypes.kindText.entries' : 'contentTypes.kindText.entry');
    }
    const key = `contentTypes.kindText.${type}`;
    return t(te(key) ? key : 'contentTypes.kindText.plugin');
  }

  /** Own texts for codes that need an explanation, e.g. "fields.2.required" with "entries_empty". */
  function errorText(field: string, code: string): string {
    const setting = field.split('.').at(-1) ?? field;
    for (const key of [`contentTypes.error.${setting}_${code}`, `contentTypes.error.${code}`, `form.error.${code}`]) {
      if (te(key)) {
        return t(key);
      }
    }
    return t('form.error.invalid');
  }

  const kindItems = computed(() => (options()?.fieldTypes ?? []).map(({ name }) => ({ value: name, title: kindLabel(name), props: { subtitle: kindText(name) } })));

  return { kindItems, kindLabel, kindText, errorText };
}

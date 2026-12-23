// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Names of the sources for the list and the messages.
import { shallowRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useEntityLabels } from '../../composables/useEntityLabels';
import { type AutofillSource, sourceKey } from './autofill';

export interface SourceNames {
  name: (source: AutofillSource) => string;
  /** The record does not exist any more */
  isMissing: (source: AutofillSource) => boolean;
}

/** To be called in setup(). */
export function useSourceNames(sources: () => readonly AutofillSource[]): SourceNames {
  const { t } = useI18n();
  const labels = useEntityLabels();
  /** null: does not exist, undefined: not known (yet), not allowed to see or not loaded */
  const known = shallowRef<ReadonlyMap<string, string | null | undefined>>(new Map());
  const idOf = (source: AutofillSource): number | null => (source.type === 'stream' ? source.streamId : source.categoryId);

  async function load(type: 'product-stream' | 'category', wanted: readonly AutofillSource[]): Promise<void> {
    const ids = wanted.map(idOf).filter((id) => id !== null);
    if (ids.length === 0) {
      return;
    }
    try {
      const { items, forbidden } = await labels.resolve(type, 'id', ids);
      known.value = new Map([...known.value, ...wanted.map((source): [string, string | null | undefined] => [sourceKey(source), forbidden ? undefined : items.get(idOf(source) ?? 0)?.label ?? null])]);
    } catch {
      // without the name the number stands there; the next change asks again
      const failed = new Set(wanted.map(sourceKey));
      known.value = new Map([...known.value].filter(([key]) => !failed.has(key)));
    }
  }

  watch(() => sources().map(sourceKey).join(), () => {
    const unknown = sources().filter((source) => idOf(source) !== null && !known.value.has(sourceKey(source)));
    known.value = new Map([...known.value, ...unknown.map((source): [string, undefined] => [sourceKey(source), undefined])]);
    void load('product-stream', unknown.filter(({ type }) => type === 'stream'));
    void load('category', unknown.filter(({ type }) => type === 'category'));
  }, { immediate: true });

  return {
    name: (source) => {
      const id = idOf(source);
      return id === null ? t('autofill.sources.own') : known.value.get(sourceKey(source)) ?? t(`autofill.sources.${known.value.get(sourceKey(source)) === null ? 'gone' : 'unnamed'}.${source.type}`, { id });
    },
    isMissing: (source) => known.value.get(sourceKey(source)) === null,
  };
}

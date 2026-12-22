// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Loading, changing and saving one list of the sitemap (own addresses, exclusions) as a whole.
import { computed, onMounted, ref, watch, type ComputedRef, type Ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { SitemapList } from '../../api/types/caches';
import { useSave } from '../../composables/useSave';
import { focusAfterRemoval } from '../../focus';
import { useSessionStore } from '../../stores/session';
import { type Keyed, keyed, rowErrors } from './caches';

export function useSitemapList<T extends { locked: boolean }>(options: { path: string; create: () => T; body: (items: readonly T[]) => object[]; dirty: Ref<boolean>; root: Ref<HTMLElement | null> }): {
  rows: Ref<Array<Keyed<T>>>;
  locked: Ref<Array<Keyed<T>>>;
  loaded: Ref<boolean>;
  loadError: Ref<string | null>;
  readonly: ComputedRef<boolean>;
  saver: ReturnType<typeof useSave<{ items: object[] }, SitemapList<T>>>;
  errorText: (index: number, field: string) => string[];
  listError: ComputedRef<string | null>;
  load: () => Promise<void>;
  save: (force?: boolean) => Promise<boolean>;
  add: () => void;
  remove: (index: number) => void;
} {
  const { t, te } = useI18n();
  const session = useSessionStore();
  const rows = ref([]) as Ref<Array<Keyed<T>>>;
  const locked = ref([]) as Ref<Array<Keyed<T>>>;
  const loaded = ref(false);
  const loadError = ref<string | null>(null);
  const original = ref('[]');
  const changed = ref<string | null>(null);

  function apply(answer: SitemapList<T>): void {
    changed.value = answer.changed;
    rows.value = answer.items.filter((item) => !item.locked).map(keyed);
    locked.value = answer.items.filter((item) => item.locked).map(keyed);
    original.value = JSON.stringify(options.body(rows.value));
    loaded.value = true;
  }

  const saver = useSave<{ items: object[] }, SitemapList<T>>({ path: () => options.path, changed: () => changed.value, done: apply });
  const errors = computed(() => rowErrors(saver.errors.value, 'items'));
  const text = (code: string): string => t(te(`form.error.${code}`) ? `form.error.${code}` : 'form.error.invalid');

  watch(() => loaded.value && JSON.stringify(options.body(rows.value)) !== original.value, (value) => {
    options.dirty.value = value;
  });

  async function load(): Promise<void> {
    saver.clear();
    loadError.value = null;
    try {
      apply(await session.api().get<SitemapList<T>>(options.path));
    } catch (error) {
      loadError.value = t(error instanceof ApiError && error.status === 403 ? 'caches.forbidden' : 'caches.loadFailed');
    }
  }
  onMounted(load);

  return {
    rows,
    locked,
    loaded,
    loadError,
    readonly: computed(() => !session.can('performance', 'update')),
    saver,
    errorText: (index, field) => {
      const code = errors.value[`${index}.${field}`];
      return code === undefined ? [] : [text(code)];
    },
    listError: computed(() => (errors.value[''] === undefined ? null : text(errors.value['']))),
    load,
    save: (force = false) => saver.save({ items: options.body(rows.value) }, force),
    add: () => {
      // errors belong to the place of a row
      saver.clear();
      rows.value = [...rows.value, keyed(options.create())];
    },
    remove: (index) => {
      saver.clear();
      rows.value = rows.value.filter((_, at) => at !== index);
      void focusAfterRemoval(() => options.root.value, index);
    },
  };
}

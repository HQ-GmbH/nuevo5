// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Hits of the search of the header and the chosen one (components/shell/SearchDialog.vue): pages at once, records as
// soon as the providers answer.
import { computed, type ComputedRef, onScopeDispose, type Ref, ref, shallowRef, watch } from 'vue';
import { recordsFirst, type SearchHit, searchItems, type SearchItem, searchProviders } from '../shellSearch';

const WAIT_MS = 250;

export interface SearchHits {
  text: Ref<string>;
  hits: ComputedRef<SearchHit[]>;
  /** Index of the chosen hit */
  chosen: Ref<number>;
  loading: Readonly<Ref<boolean>>;
  /** Names of what could not be searched; an empty name: a provider did not answer at all */
  failed: Readonly<Ref<string[]>>;
  /** Chooses the next (1) or previous (-1) hit */
  move: (step: number) => void;
  /** Opens the chosen hit, after the answer to the present text if it may change the first hits */
  enter: () => void;
  /** Starts with an empty field */
  reset: () => void;
  /** Nothing is asked or opened any more */
  stop: () => void;
}

export function useSearchHits(items: () => readonly SearchItem[], open: (hit: SearchHit) => void): SearchHits {
  const text = ref('');
  const chosen = ref(0);
  const records = shallowRef<SearchHit[]>([]);
  const failed = ref<string[]>([]);
  const loading = ref(false);
  const pages = computed(() => searchItems(items(), text.value));
  // Records of the previous text stay until the new ones arrive, so the list does not flicker while typing
  const hits = computed<SearchHit[]>(() => (recordsFirst(text.value) ? [...records.value, ...pages.value] : [...pages.value, ...records.value]));
  /** Enter came before the answer: key of the hit chosen with the arrow keys, null for the first one */
  let waiting: { key: string | null } | null = null;
  let timer: ReturnType<typeof setTimeout> | undefined;
  let request: AbortController | null = null;

  function stop(): void {
    clearTimeout(timer);
    request?.abort();
    request = null;
    waiting = null;
    loading.value = false;
  }

  function reset(): void {
    stop();
    text.value = '';
    chosen.value = 0;
    records.value = [];
    failed.value = [];
  }

  async function ask(query: string): Promise<void> {
    const current = new AbortController();
    request = current;
    const providers = searchProviders().filter((provider) => query.length >= (provider.minLength ?? 2));
    const results = await Promise.allSettled(providers.map((provider) => provider.search(query, current.signal)));
    if (request !== current) {
      return;
    }
    records.value = results.flatMap((result) => (result.status === 'fulfilled' ? result.value.hits : []));
    failed.value = results.flatMap((result) => (result.status === 'fulfilled' ? result.value.failed ?? [] : ['']));
    loading.value = false;
    if (waiting !== null) {
      const { key } = waiting;
      waiting = null;
      const hit = key === null ? hits.value[0] : hits.value.find((item) => item.key === key);
      // with a part missing the first hit may be the wrong one
      if (hit !== undefined && failed.value.length === 0) {
        open(hit);
      }
    }
  }

  watch(text, (value) => {
    stop();
    chosen.value = 0;
    const query = value.trim();
    if (!searchProviders().some((provider) => query.length >= (provider.minLength ?? 2))) {
      records.value = [];
      failed.value = [];
      return;
    }
    loading.value = true;
    timer = setTimeout(() => void ask(query), WAIT_MS);
  }, { flush: 'sync' });
  // The choice stays on the same hit when records arrive
  watch(hits, (value, before) => {
    const key = before[chosen.value]?.key;
    chosen.value = chosen.value === 0 ? 0 : Math.max(0, value.findIndex((hit) => hit.key === key));
  }, { flush: 'sync' });
  onScopeDispose(stop);

  function move(step: number): void {
    waiting = null;
    if (hits.value.length > 0) {
      chosen.value = (chosen.value + step + hits.value.length) % hits.value.length;
    }
  }

  function enter(): void {
    const hit = hits.value[chosen.value];
    // records on the list still belong to the previous text, and for a number they come first
    if (loading.value && (hit === undefined || recordsFirst(text.value) || records.value.includes(hit))) {
      waiting = { key: chosen.value === 0 ? null : hit?.key ?? null };
    } else if (hit !== undefined) {
      open(hit);
    }
  }

  return { text, hits, chosen, loading, failed, move, enter, reset, stop };
}

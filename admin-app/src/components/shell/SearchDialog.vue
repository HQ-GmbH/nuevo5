<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Search of the header (Ctrl+K): pages and functions at once, records of the search providers as soon as they answer.
import { mdiClose, mdiMagnify } from '@mdi/js';
import { computed, nextTick, onBeforeUnmount, ref, shallowRef, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { returnFocus } from '../../focus';
import { type SearchHit, searchItems, type SearchItem, searchProviders } from '../../shellSearch';

const props = defineProps<{ items: SearchItem[] }>();
const open = defineModel<boolean>('open', { required: true });
returnFocus(open);
const { t } = useI18n();
const router = useRouter();
const id = useId();
const WAIT_MS = 250;

const text = ref('');
const chosen = ref(0);
const input = ref<HTMLInputElement | null>(null);
const records = shallowRef<SearchHit[]>([]);
const failed = ref(false);
const loading = ref(false);
const hits = computed<SearchHit[]>(() => [...records.value, ...searchItems(props.items, text.value)]);
let timer: ReturnType<typeof setTimeout> | undefined;
let request: AbortController | null = null;

function stop(): void {
  clearTimeout(timer);
  request?.abort();
  request = null;
}

watch(text, (value) => {
  stop();
  chosen.value = 0;
  const query = value.trim();
  const providers = searchProviders().filter((provider) => query.length >= (provider.minLength ?? 2));
  if (providers.length === 0) {
    records.value = [];
    failed.value = false;
    loading.value = false;
    return;
  }
  loading.value = true;
  timer = setTimeout(async () => {
    const current = new AbortController();
    request = current;
    const results = await Promise.allSettled(providers.map((provider) => provider.search(query, current.signal)));
    if (request === current) {
      records.value = results.flatMap((result) => (result.status === 'fulfilled' ? result.value : []));
      failed.value = results.some((result) => result.status === 'rejected');
      loading.value = false;
    }
  }, WAIT_MS);
});
watch(open, (value) => {
  if (value) {
    text.value = '';
    records.value = [];
    void nextTick(() => input.value?.focus());
  } else {
    stop();
  }
}, { immediate: true });
onBeforeUnmount(stop);

function move(step: number): void {
  if (hits.value.length > 0) {
    chosen.value = (chosen.value + step + hits.value.length) % hits.value.length;
    void nextTick(() => document.getElementById(`${id}-${chosen.value}`)?.scrollIntoView({ block: 'nearest' }));
  }
}

function go(hit: SearchHit | undefined): void {
  if (hit === undefined) {
    return;
  }
  open.value = false;
  if (hit.run !== undefined) {
    hit.run();
  } else if (hit.to !== undefined) {
    void router.push(hit.to);
  }
}
</script>

<template>
  <v-dialog v-model="open" max-width="720" location="top" class="search-dialog" :aria-labelledby="`${id}-title`" @after-enter="input?.focus()">
    <v-card class="search">
      <h2 :id="`${id}-title`" class="d-sr-only">{{ t('search.title') }}</h2>
      <div class="search__field">
        <v-icon :icon="mdiMagnify" size="22" />
        <input
          ref="input"
          v-model="text"
          type="text"
          role="combobox"
          autocomplete="off"
          maxlength="100"
          aria-autocomplete="list"
          :aria-label="t(searchProviders().length > 0 ? 'shell.searchLong' : 'shell.searchPages')"
          :placeholder="t(searchProviders().length > 0 ? 'shell.searchLong' : 'shell.searchPages')"
          :aria-expanded="hits.length > 0"
          :aria-controls="`${id}-list`"
          :aria-activedescendant="hits.length > 0 ? `${id}-${chosen}` : undefined"
          @keydown.down.prevent="move(1)"
          @keydown.up.prevent="move(-1)"
          @keydown.enter.prevent="go(hits[chosen])"
        >
        <v-btn :icon="mdiClose" variant="text" density="comfortable" :aria-label="t('search.close')" @click="open = false" />
      </div>
      <v-progress-linear :active="loading" indeterminate color="primary" :aria-label="t('list.loading')" />
      <p class="d-sr-only" role="status">{{ text.trim() !== '' && !loading ? t('search.count', hits.length) : '' }}</p>
      <ul :id="`${id}-list`" role="listbox" :aria-label="t('search.results')" class="search__hits">
        <!-- the keyboard stays in the field, the entries are chosen with the arrow keys -->
        <li
          v-for="(hit, index) in hits"
          :id="`${id}-${index}`"
          :key="hit.key"
          role="option"
          :aria-selected="index === chosen"
          class="search__hit"
          @click="go(hit)"
          @pointermove="chosen = index"
        >
          <span class="search__kind">{{ hit.kind }}</span>
          <span class="search__name"><strong>{{ hit.label }}</strong><span>{{ hit.place }}</span></span>
          <span v-if="hit.was" class="search__was">{{ t('nav.was', { place: hit.was }) }}</span>
          <kbd v-if="hit.shortcut" class="search__key">{{ hit.shortcut }}</kbd>
        </li>
      </ul>
      <p v-if="text.trim() !== '' && hits.length === 0 && !loading" class="search__note">{{ t('search.empty') }}</p>
      <p v-if="failed" class="search__note" role="status">{{ t('search.failed') }}</p>
      <p class="search__foot">{{ t('search.keys') }}</p>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.search {
  overflow: hidden;
}
.search__field {
  display: flex;
  flex: none;
  align-items: center;
  gap: 12px;
  padding: 8px 8px 8px 16px;
  border-bottom: 1px solid rgb(var(--v-border-color));
}
.search__field:focus-within {
  box-shadow: inset 0 -2px 0 rgb(var(--v-theme-primary));
}
.search__field input {
  flex: 1;
  min-width: 0;
  min-height: 44px;
  border: 0;
  background: transparent;
  color: inherit;
  font: 400 1rem/1.5rem var(--v-font-body);
}
.search__field input:focus {
  outline: none;
}
.search__field input::placeholder {
  color: rgb(var(--v-theme-muted));
  opacity: 1;
}
.search__hits {
  flex: 1 1 auto;
  margin: 0;
  padding: 8px;
  overflow-y: auto;
  list-style: none;
}
.search__hits:empty {
  display: none;
}
.search__hit {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 2px 16px;
  min-height: 52px;
  padding: 6px 12px;
  border-radius: 8px;
  cursor: pointer;
}
.search__hit[aria-selected='true'] {
  background: rgb(var(--v-theme-selection));
  box-shadow: inset 3px 0 0 rgb(var(--v-theme-primary));
}
.search__kind {
  flex: none;
  width: 72px;
  color: rgb(var(--v-theme-muted));
  font-size: 0.75rem;
}
.search__name {
  flex: 1 1 200px;
  min-width: 0;
}
.search__name > * {
  display: block;
}
.search__name span {
  color: rgb(var(--v-theme-muted));
}
.search__was {
  color: rgb(var(--v-theme-primary));
  font-size: 0.75rem;
}
.search__key {
  padding: 1px 6px;
  border: 1px solid rgb(var(--v-theme-muted));
  border-radius: 4px;
  font: 400 0.75rem/1rem var(--v-font-body);
}
.search__note {
  margin: 0;
  padding: 16px 24px;
}
.search__foot {
  flex: none;
  margin: 0;
  padding: 10px 24px;
  border-top: 1px solid rgb(var(--v-border-color));
  color: rgb(var(--v-theme-muted));
  font-size: 0.75rem;
  line-height: 1rem;
}
</style>

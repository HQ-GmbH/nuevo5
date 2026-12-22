<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Sortings or filters of a listing: those of the shop, or an own choice in an own order. Texts: i18n.ts.
import { mdiClose } from '@mdi/js';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { ListingEntry } from '../../api/types/category-articles';
import SortableList from '../../components/SortableList.vue';
import { focusAfterRemoval } from '../../focus';
import { chosenEntries, type ChosenEntry, shownNames } from './categoryArticles';

const props = defineProps<{
  part: 'sortings' | 'filters';
  entries: ListingEntry[];
  /** Choice of the shop */
  defaults: number[];
  /** Number of categories below */
  subcategories: number;
  readonly: boolean;
  busy: boolean;
  errors: string[];
}>();
/** Empty: the choice of the shop */
const ids = defineModel<number[]>('ids', { required: true });
const hidden = defineModel<boolean>('hidden', { required: true });
defineEmits<{ copy: [] }>();
const { t } = useI18n();

const text = (key: string, values: Record<string, unknown> = {}): string => t(`categoryArticles.${props.part}.${key}`, values);

const own = ref(ids.value.length > 0);
/** Own choice left, so that a click to the shop and back loses nothing */
let last: number[] = [];
let setting = false;
watch(ids, (value) => {
  // loaded or saved, not chosen here
  if (!setting) {
    own.value = value.length > 0;
  }
  setting = false;
}, { flush: 'sync' });

function set(value: number[]): void {
  setting = true;
  ids.value = value;
}
function choose(value: boolean | null): void {
  own.value = value === true;
  if (own.value) {
    set(last.length > 0 ? last : [...props.defaults]);
  } else {
    last = ids.value;
    set([]);
  }
}

const chosen = computed<ChosenEntry[]>({
  get: () => chosenEntries(ids.value, props.entries),
  set: (entries) => set(entries.map((entry) => entry.id)),
});
const available = computed(() => props.entries.filter((entry) => !ids.value.includes(entry.id)).map((entry) => ({ value: entry.id, title: entry.active ? entry.name : t('categoryArticles.listing.inactiveName', { name: entry.name }) })));
const names = computed(() => shownNames(ids.value, props.defaults, props.entries));
const root = ref<HTMLElement | null>(null);
function remove(id: number): void {
  const index = ids.value.indexOf(id);
  set(ids.value.filter((item) => item !== id));
  void focusAfterRemoval(() => root.value, index);
}
const labelOf = (entry: ChosenEntry): string => entry.name ?? t('categoryArticles.listing.missing', { id: entry.id });
</script>

<template>
  <v-card variant="outlined" class="mb-4">
    <v-card-title tag="h2" class="text-wrap">{{ text('title') }}</v-card-title>
    <v-card-text>
      <p class="text-body-2 mb-2">{{ text('text') }}</p>
      <v-switch :model-value="!hidden" color="primary" :label="text('show')" :hint="text(hidden ? 'hiddenHint' : 'showHint')" persistent-hint :disabled="readonly" @update:model-value="hidden = $event !== true" />
      <v-radio-group :model-value="own" :label="text('choice')" :disabled="readonly" hide-details class="mt-4" @update:model-value="choose">
        <v-radio :value="false" :label="t('categoryArticles.listing.shop')" />
        <v-radio :value="true" :label="t('categoryArticles.listing.own')" />
      </v-radio-group>

      <div v-if="own" ref="root" class="mt-3">
        <SortableList v-if="chosen.length > 0" v-model:items="chosen" item-key="id" :item-label="labelOf" :label="text('title')" :disabled="readonly">
          <template #item="{ item }">
            {{ labelOf(item) }}
            <v-chip v-if="item.name !== null && !item.active" size="x-small" label class="ms-2">{{ t('categoryArticles.listing.inactive') }}</v-chip>
          </template>
          <template #actions="{ item }">
            <v-btn v-if="!readonly" data-action="remove" :icon="mdiClose" size="x-small" variant="text" :aria-label="t('categoryArticles.listing.remove', { name: labelOf(item) })" :title="t('categoryArticles.listing.remove', { name: labelOf(item) })" @click="remove(item.id)" />
          </template>
        </SortableList>
        <v-alert v-else type="info" color="primary" variant="tonal" density="compact">{{ t('categoryArticles.listing.none') }}</v-alert>
        <v-select v-if="!readonly && available.length > 0" :model-value="null" :items="available" :label="text('add')" hide-details density="compact" class="mt-3" @update:model-value="(id: number | null) => { if (id !== null) set([...ids, id]); }" />
      </div>
      <v-alert v-for="error in errors" :key="error" type="error" variant="tonal" density="compact" class="mt-3" role="alert">{{ error }}</v-alert>

      <div class="listing-shown mt-4" role="group" :aria-label="t('categoryArticles.listing.preview')">
        <p class="text-body-2 text-medium-emphasis mb-1">{{ t('categoryArticles.listing.preview') }}</p>
        <p v-if="names.length === 0">{{ text('nothing') }}</p>
        <p v-else-if="part === 'sortings'">{{ t('categoryArticles.sortings.default', { name: names[0] }) }}<template v-if="!hidden && names.length > 1">{{ ' ' }}{{ t('categoryArticles.sortings.others', { names: names.slice(1).join(', ') }) }}</template></p>
        <p v-else>{{ hidden ? t('categoryArticles.filters.nothing') : names.join(', ') }}</p>
      </div>
      <v-btn v-if="!readonly && subcategories > 0" variant="tonal" class="mt-4 text-wrap" :disabled="busy" @click="$emit('copy')">{{ t('categoryArticles.listing.copy') }}</v-btn>
    </v-card-text>
  </v-card>
</template>

<style scoped>
.listing-shown {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.12);
  border-radius: 8px;
  padding: 12px;
}
.listing-shown p {
  margin: 0;
}
</style>

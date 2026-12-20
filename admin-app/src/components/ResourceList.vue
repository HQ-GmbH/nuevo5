<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts" generic="T extends Record<string, unknown>">
// Generic list (C2b): paging, sorting, search and yes/no filters on the server, following the list schema
// of the Admin API (GET <resource>/schema). Cells are text unless the parent fills a slot "item.<column>".
import { computed, onMounted, ref, shallowRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../api/client';
import type { ListPage, ListSchema } from '../api/types';
import { listQuery } from '../lists';
import { useSessionStore } from '../stores/session';

const props = defineProps<{
  /** Path of the list endpoint, e.g. "/plugins" */
  resource: string;
  /** Columns to show with their titles; sortable only if the list schema says so */
  columns: Array<{ key: string; title: string; align?: 'start' | 'end' }>;
  /** Boolean columns offered as filters (yes / no / all) */
  booleanFilters?: Array<{ key: string; title: string }>;
  /** Filters with an operator set by the parent, e.g. from a filter panel */
  operatorFilters?: Record<string, Record<string, string | number | null>>;
  /** Rows can be selected (checkboxes), e.g. for deleting several at once */
  selectable?: boolean;
  /** Further query parameters, e.g. "conditions" of the filter builder of the article overview (C3c12) */
  extraQuery?: Record<string, string>;
  itemKey: string;
  /** Key (itemKey) of the row being edited: its cells use the slots "edit.<column>" where the parent has them (C3c13) */
  editingKey?: unknown;
}>();
const emit = defineEmits<{ select: [item: T] }>();
/** Keys (itemKey) of the selected rows */
const selected = defineModel<unknown[]>('selected', { default: () => [] });
const { t } = useI18n();
const session = useSessionStore();

const schema = ref<ListSchema | null>(null);
const items = shallowRef<T[]>([]);
const total = ref(0);
const loading = ref(false);
const error = ref<string | null>(null);
const search = ref('');
const filters = ref<Record<string, boolean | null>>({});
const options = ref({ page: 1, itemsPerPage: 25, sortBy: [] as Array<{ key: string; order?: 'asc' | 'desc' | boolean }> });

const headers = computed(() => props.columns.map((column) => ({
  ...column,
  sortable: schema.value?.columns.find((item) => item.name === column.key)?.sortable === true,
})));
const searchable = computed(() => schema.value?.columns.some((column) => column.searchable) === true);
const filterChoices = computed(() => [
  { title: t('list.all'), value: null },
  { title: t('list.yes'), value: true },
  { title: t('list.no'), value: false },
]);

let request = 0;
async function load(): Promise<void> {
  const current = ++request;
  loading.value = true;
  error.value = null;
  try {
    const query = listQuery({ ...options.value, search: search.value, filters: filters.value, operatorFilters: props.operatorFilters }, schema.value?.maxLimit);
    const extra = new URLSearchParams(props.extraQuery ?? {}).toString();
    const page = await session.api().get<ListPage<T>>(`${props.resource}?${query}${extra !== '' ? `&${extra}` : ''}`);
    if (current === request) {
      items.value = page.data;
      total.value = page.meta.total;
    }
  } catch (e) {
    if (current === request) {
      error.value = e instanceof ApiError && e.problem.status === 403 ? t('list.forbidden') : t('list.loadFailed');
    }
  } finally {
    if (current === request) {
      loading.value = false;
    }
  }
}

function update(next: typeof options.value): void {
  options.value = next;
  void load();
}

let searchTimer: ReturnType<typeof setTimeout> | undefined;
watch(search, () => {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => {
    options.value = { ...options.value, page: 1 };
    void load();
  }, 300);
});
watch([filters, () => props.operatorFilters, () => props.extraQuery], () => {
  options.value = { ...options.value, page: 1 };
  void load();
}, { deep: true });

/** Loads the current page again, e.g. after deleting rows; the selection is cleared. */
async function reload(): Promise<void> {
  selected.value = [];
  await load();
}
/** Changes rows of the current page without loading it again, e.g. after saving one row (C3c13). */
function patchItems(update: (item: T) => T): void {
  items.value = items.value.map(update);
}
function isEditing(item: unknown): boolean {
  return props.editingKey !== undefined && props.editingKey !== null && (item as Record<string, unknown>)[props.itemKey] === props.editingKey;
}
// search and total: e.g. for editing all hits of the list (C3c12)
defineExpose({ reload, patchItems, search, total });

onMounted(async () => {
  try {
    schema.value = await session.api().get<ListSchema>(`${props.resource}/schema`);
    const sort = schema.value.defaultSort.split(',').map((part) => (part.startsWith('-') ? { key: part.slice(1), order: 'desc' as const } : { key: part, order: 'asc' as const }));
    options.value = { ...options.value, sortBy: sort };
  } catch {
    // Without schema the list still loads, sorted as the server decides
  }
  await load();
});
</script>

<template>
  <div class="d-flex flex-wrap ga-4 mb-2">
    <v-text-field
      v-if="searchable"
      v-model="search"
      :label="t('list.search')"
      type="search"
      maxlength="100"
      clearable
      hide-details
      class="filter"
    />
    <v-select
      v-for="filter in booleanFilters ?? []"
      :key="filter.key"
      :model-value="filters[filter.key] ?? null"
      :items="filterChoices"
      :label="filter.title"
      hide-details
      class="filter"
      @update:model-value="filters = { ...filters, [filter.key]: $event }"
    />
  </div>
  <v-alert v-if="error" type="warning" variant="tonal" class="mb-2" role="alert">{{ error }}</v-alert>
  <v-data-table-server
    :headers="headers"
    :items="items"
    :items-length="total"
    :loading="loading"
    :page="options.page"
    :items-per-page="options.itemsPerPage"
    :sort-by="options.sortBy"
    :items-per-page-options="[10, 25, 50, 100]"
    :item-value="itemKey"
    :show-select="selectable"
    :model-value="selected"
    multi-sort
    hover
    @update:options="update"
    @update:model-value="selected = $event"
    @click:row="(_event: Event, row: { item: T }) => emit('select', row.item)"
  >
    <template v-for="column in columns" :key="column.key" #[`item.${column.key}`]="slotProps">
      <slot v-if="isEditing(slotProps.item) && $slots[`edit.${column.key}`]" :name="`edit.${column.key}`" v-bind="slotProps" />
      <slot v-else :name="`item.${column.key}`" v-bind="slotProps">{{ slotProps.value ?? '' }}</slot>
    </template>
  </v-data-table-server>
</template>

<style scoped>
.filter {
  min-width: 200px;
  max-width: 320px;
}
</style>

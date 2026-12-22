<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts" generic="T extends Record<string, unknown>">
// Generic list (C2b): paging, sorting, search and yes/no filters on the server, following the list schema
// of the Admin API (GET <resource>/schema). Cells are text unless the parent fills a slot "item.<column>" or the column
// has a format. Optional: filter bar, state in the address, choice of columns (docs/backend/admin-app-components.md).
import { mdiClose, mdiFilterOffOutline, mdiMagnify, mdiViewColumnOutline } from '@mdi/js';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { type RouteLocationRaw, useRoute, useRouter } from 'vue-router';
import { ApiError } from '../api/client';
import type { ListPage, ListSchema } from '../api/types/common';
import {
  canFilter, type CellFormat, cellText, type DateRangeValue, delayByKey, filterConditions, filterType, isEmptyFilter, type ListFilter, type ListFilterValue,
  listQuery, type ListUrlState, readListUrl, tableLength, writeListUrl,
} from '../lists';
import { exportComponent, sharedComponent } from '../sharedComponent';
import { useSessionStore } from '../stores/session';

// with their texts, only for lists with such filters
const DateRange = sharedComponent(() => import('./DateRange.vue'));
const EntityField = sharedComponent(() => import('./EntityField.vue'));
const ListExportButton = exportComponent(() => import('./ListExportButton.vue'));

const props = defineProps<{
  /** Path of the list endpoint, e.g. "/plugins" */
  resource: string;
  /** Columns to show with their titles; sortable only if the list schema says so */
  columns: Array<{
    key: string;
    title: string;
    align?: 'start' | 'end';
    /** Shows the value formatted; amounts and numbers are aligned to the end */
    format?: CellFormat;
    /** Key of the row with the currency code, for format "money" */
    currencyKey?: string;
    /** The value is a link, e.g. to the page of the record */
    link?: (item: T) => RouteLocationRaw;
    /** Fields of the rows to export instead of the column (docs/backend/list-exports.md); an empty list leaves it out */
    exportColumns?: ReadonlyArray<{ key: string; title: string }>;
  }>;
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
  /** Label of the search field, e.g. "Artikelnummer, Name, Hersteller" */
  searchLabel?: string;
  /** A click on a row opens it (pointer cursor); the row still needs a link or button for the keyboard */
  clickable?: boolean;
  /** Filter bar; a filter without type gets the input that fits the column of the list schema */
  filters?: ListFilter[];
  /**
   * Keeps page, sorting, search and filters in the address, with this prefix ("" for the only list of a page). Not for
   * lists that are searched for names or mail addresses: addresses end up in the history and in logs.
   */
  urlState?: string;
  /** The user can hide columns; remembered in the browser */
  columnChooser?: boolean;
  /** With columnChooser: columns hidden until the user has made a choice */
  hiddenColumns?: readonly string[];
  /** Button to export all hits as CSV or XLSX; the endpoint of the list needs the attribute ListExport */
  exportable?: boolean;
  /** Text of the empty list, instead of "no entries" */
  emptyText?: string;
}>();
const emit = defineEmits<{ select: [item: T]; loaded: [result: { total: number }] }>();
/** Keys (itemKey) of the selected rows */
const selected = defineModel<unknown[]>('selected', { default: () => [] });
const { t, locale } = useI18n();
const session = useSessionStore();

const schema = ref<ListSchema | null>(null);
const items = shallowRef<T[]>([]);
const total = ref(0);
/** total belongs to the current state of the address */
const counted = ref(false);
const loading = ref(false);
const error = ref<string | null>(null);
const search = ref('');
const booleans = ref<Record<string, boolean | null>>({});
const filterValues = ref<Record<string, ListFilterValue>>({});
const options = ref({ page: 1, itemsPerPage: 25, sortBy: [] as Array<{ key: string; order?: 'asc' | 'desc' | boolean }> });

const END_FORMATS: readonly CellFormat[] = ['money', 'number', 'percent'];
/** The export has the columns the user sees. */
const shownColumns = computed(() => props.columns.filter((column) => !hidden.value.includes(column.key)));
const headers = computed(() => shownColumns.value.map((column) => ({
  key: column.key,
  title: column.title,
  align: column.align ?? (column.format && END_FORMATS.includes(column.format) ? 'end' as const : undefined),
  sortable: schema.value?.columns.find((item) => item.name === column.key)?.sortable === true,
})));
const searchable = computed(() => schema.value?.columns.some((column) => column.searchable) === true);
const filterChoices = computed(() => [
  { title: t('list.all'), value: null },
  { title: t('list.yes'), value: true },
  { title: t('list.no'), value: false },
]);

// Filter bar

function columnOf(filter: ListFilter): ListSchema['columns'][number] | undefined {
  return schema.value?.columns.find((column) => column.name === filter.key);
}
/** Filters the list schema allows; before the schema is loaded there are none. */
const filterBar = computed(() => (props.filters ?? []).filter((filter) => canFilter(filter, columnOf(filter))).map((filter) => ({
  ...filter,
  kind: filterType(filter, columnOf(filter)),
  choices: [{ value: null, title: t('list.all') }, ...(filter.options ?? columnOf(filter)?.options ?? []).map((option) => ({ value: option.value, title: option.label }))],
})));
const isFiltered = computed(() => Object.values(filterValues.value).some((value) => !isEmptyFilter(value)));
const NO_RANGE: DateRangeValue = { from: null, to: null };

function setFilter(key: string, value: ListFilterValue | undefined): void {
  filterValues.value = { ...filterValues.value, [key]: value ?? null };
}

/** Text and numbers as typed: the filter follows without spaces at its ends when the user stops typing. */
const typed = ref<Record<string, string>>({});
const typing = delayByKey(300);
function typeFilter(key: string, text: string | null, number: boolean): void {
  typed.value = { ...typed.value, [key]: text ?? '' };
  typing.run(key, () => {
    const value = (text ?? '').trim();
    setFilter(key, value === '' ? null : number ? Number(value) : value);
  });
}

function setFilters(values: Record<string, ListFilterValue>): void {
  typing.clear();
  typed.value = {};
  filterValues.value = values;
}

const filterQuery = computed(() => {
  const result: Record<string, Record<string, string | number | null>> = {};
  for (const [name, conditions] of Object.entries(props.operatorFilters ?? {})) {
    result[name] = { ...conditions };
  }
  for (const filter of props.filters ?? []) {
    const conditions = filterConditions(filter, columnOf(filter), filterValues.value[filter.key] ?? null);
    if (conditions !== null && Object.keys(conditions).length > 0) {
      result[filter.key] = { ...result[filter.key], ...conditions };
    }
  }
  return result;
});

// State in the address

const route = props.urlState === undefined ? null : useRoute();
const router = props.urlState === undefined ? null : useRouter();
const path = route?.path;
const defaults = ref<Pick<ListUrlState, 'itemsPerPage' | 'sortBy'>>({ itemsPerPage: 25, sortBy: [] });
/** The boolean filters are part of the address like the others. */
const urlFilters = computed<ListFilter[]>(() => [...(props.booleanFilters ?? []).map((filter) => ({ ...filter, type: 'boolean' as const })), ...(props.filters ?? [])]);

function urlQuery(): ReturnType<typeof writeListUrl> {
  return writeListUrl(route?.query ?? {}, props.urlState ?? '', { ...options.value, search: search.value ?? '', filters: { ...booleans.value, ...filterValues.value } }, defaults.value);
}

function writeUrl(): void {
  // while leaving the page the route is already the next one
  if (route && router && ready && route.path === path) {
    const query = urlQuery();
    if (JSON.stringify(query) !== JSON.stringify(route.query)) {
      void router.replace({ query, hash: route.hash });
    }
  }
}

function readUrl(): void {
  if (!route) {
    return;
  }
  const state = readListUrl(route.query, props.urlState ?? '', defaults.value, urlFilters.value, schema.value?.columns);
  const isBoolean = (key: string): boolean => (props.booleanFilters ?? []).some((filter) => filter.key === key);
  const pick = (wanted: boolean): Array<[string, ListFilterValue]> => Object.entries(state.filters).filter(([key]) => isBoolean(key) === wanted).map(([key, value]) => [key, value ?? null]);
  options.value = { page: state.page, itemsPerPage: state.itemsPerPage, sortBy: [...state.sortBy] };
  search.value = state.search;
  booleans.value = Object.fromEntries(pick(true)) as Record<string, boolean | null>;
  setFilters(Object.fromEntries(pick(false)));
}

// Choice of columns

const columnsKey = `nuevo5.list.${props.resource}.hidden`;
const hidden = ref<string[]>(props.columnChooser ? storedColumns() : []);

/** Without columns that are gone; one column always stays. */
function knownColumns(keys: readonly unknown[]): string[] {
  return keys.filter((key): key is string => props.columns.some((column) => column.key === key)).slice(0, props.columns.length - 1);
}

function storedColumns(): string[] {
  const defaults = knownColumns(props.hiddenColumns ?? []);
  try {
    const value: unknown = JSON.parse(localStorage.getItem(columnsKey) ?? 'null');
    return Array.isArray(value) ? knownColumns(value) : defaults;
  } catch {
    return defaults;
  }
}

function toggleColumn(key: string): void {
  const next = hidden.value.includes(key) ? hidden.value.filter((item) => item !== key) : [...hidden.value, key];
  if (next.length >= props.columns.length) {
    return;
  }
  hidden.value = next;
  try {
    localStorage.setItem(columnsKey, JSON.stringify(next));
  } catch {
    // storage is full or forbidden: the choice holds until the page is left
  }
}

let request = 0;
async function load(): Promise<void> {
  const current = ++request;
  loading.value = true;
  error.value = null;
  try {
    const query = listQuery({ ...options.value, search: search.value, filters: booleans.value, operatorFilters: filterQuery.value }, schema.value?.maxLimit);
    const extra = new URLSearchParams(props.extraQuery ?? {}).toString();
    const page = await session.api().get<ListPage<T>>(`${props.resource}?${query}${extra !== '' ? `&${extra}` : ''}`);
    if (current === request) {
      items.value = page.data;
      total.value = page.meta.total;
      counted.value = true;
      emit('loaded', { total: page.meta.total });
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
  // the table reports its options when it is mounted, before the state of the address is known
  if (route && (!ready || reading)) {
    return;
  }
  options.value = next;
  writeUrl();
  void load();
}

function loadFirst(): void {
  options.value = { ...options.value, page: 1 };
  writeUrl();
  void load();
}

/** The state is taken over from the address: the watchers below must not go back to the first page. */
let reading = false;
let searchTimer: ReturnType<typeof setTimeout> | undefined;
watch(search, () => {
  clearTimeout(searchTimer);
  if (!reading) {
    searchTimer = setTimeout(loadFirst, 300);
  }
}, { flush: 'sync' });
watch([booleans, filterValues, () => props.operatorFilters, () => props.extraQuery], () => {
  if (!reading) {
    loadFirst();
  }
}, { deep: true });
onBeforeUnmount(() => {
  clearTimeout(searchTimer);
  typing.clear();
});

/** Runs readUrl() without the watchers. */
async function takeUrl(): Promise<void> {
  reading = true;
  if (route) {
    counted.value = false;
  }
  readUrl();
  await nextTick();
  reading = false;
}

// "back" of the browser, or a link to the same page with other filters
if (route) {
  watch(() => route.query, async () => {
    if (route.path === path && ready && JSON.stringify(urlQuery()) !== JSON.stringify(route.query)) {
      await takeUrl();
      await load();
    }
  });
}
let ready = false;

/** Loads the current page again, e.g. after deleting rows; the selection is cleared. */
async function reload(): Promise<void> {
  selected.value = [];
  await load();
}
/** Changes rows of the current page without loading it again, e.g. after saving one row (C3c13). */
function patchItems(update: (item: T) => T): void {
  items.value = items.value.map(update);
}
function text(column: (typeof props.columns)[number], item: unknown, value: unknown): string {
  const currency = column.currencyKey === undefined ? null : (item as Record<string, unknown>)[column.currencyKey];

  return cellText(value, column.format, { locale: locale.value, currency: typeof currency === 'string' ? currency : null, yes: t('list.yes'), no: t('list.no') });
}
function isEditing(item: unknown): boolean {
  return props.editingKey !== undefined && props.editingKey !== null && (item as Record<string, unknown>)[props.itemKey] === props.editingKey;
}
/** Filters, search and sorting without the page, e.g. for exporting all hits. */
function currentQuery(): URLSearchParams {
  const query = new URLSearchParams(listQuery({ ...options.value, search: search.value, filters: booleans.value, operatorFilters: filterQuery.value }));
  query.delete('page');
  query.delete('limit');
  for (const [name, value] of Object.entries(props.extraQuery ?? {})) {
    query.append(name, value);
  }

  return query;
}
// search and total: e.g. for editing all hits of the list (C3c12)
defineExpose({ reload, patchItems, search, total, currentQuery });

onMounted(async () => {
  try {
    schema.value = await session.api().get<ListSchema>(`${props.resource}/schema`);
    const sort = schema.value.defaultSort.split(',').map((part) => (part.startsWith('-') ? { key: part.slice(1), order: 'desc' as const } : { key: part, order: 'asc' as const }));
    options.value = { ...options.value, sortBy: sort };
    defaults.value = { ...defaults.value, sortBy: sort };
  } catch {
    // Without schema the list still loads, sorted as the server decides
  }
  await takeUrl();
  ready = true;
  await load();
});
</script>

<template>
  <!-- Search, filters of the parent (slot "toolbar") and its view settings on the right (slot "toolbar-end") in one bar -->
  <div class="list-toolbar" :role="searchable ? 'search' : undefined" :aria-label="searchable ? (searchLabel ?? t('list.search')) : undefined">
    <v-text-field
      v-if="searchable"
      v-model="search"
      :label="searchLabel ?? t('list.search')"
      :prepend-inner-icon="mdiMagnify"
      type="search"
      maxlength="100"
      density="compact"
      variant="outlined"
      clearable
      hide-details
      single-line
      class="list-toolbar__search"
    />
    <v-select
      v-for="filter in booleanFilters ?? []"
      :key="filter.key"
      :model-value="booleans[filter.key] ?? null"
      :items="filterChoices"
      :label="filter.title"
      density="compact"
      variant="outlined"
      hide-details
      class="list-toolbar__filter"
      @update:model-value="booleans = { ...booleans, [filter.key]: $event }"
    />
    <template v-for="filter in filterBar" :key="filter.key">
      <v-select
        v-if="filter.kind === 'boolean' || filter.kind === 'select'"
        :model-value="filterValues[filter.key] ?? null"
        :items="filter.kind === 'boolean' ? filterChoices : filter.choices"
        :label="filter.title"
        density="compact"
        variant="outlined"
        hide-details
        class="list-toolbar__filter"
        @update:model-value="setFilter(filter.key, $event)"
      />
      <DateRange
        v-else-if="filter.kind === 'date-range'"
        :model-value="(filterValues[filter.key] ?? NO_RANGE) as DateRangeValue"
        :label="filter.title"
        compact
        class="list-toolbar__range"
        @update:model-value="setFilter(filter.key, $event)"
      />
      <EntityField
        v-else-if="filter.kind === 'entity' && filter.entity"
        :model-value="(filterValues[filter.key] ?? null) as number | null"
        :type="filter.entity"
        :label="filter.title"
        density="compact"
        hide-details
        class="list-toolbar__entity"
        @update:model-value="setFilter(filter.key, $event as number | null)"
      />
      <v-text-field
        v-else
        :model-value="typed[filter.key] ?? filterValues[filter.key] ?? ''"
        :type="filter.kind === 'number' ? 'number' : 'text'"
        :label="filter.title"
        maxlength="100"
        density="compact"
        variant="outlined"
        clearable
        hide-details
        class="list-toolbar__filter"
        @update:model-value="typeFilter(filter.key, $event === null ? null : String($event), filter.kind === 'number')"
      />
    </template>
    <v-btn v-if="isFiltered" variant="text" size="small" :prepend-icon="mdiFilterOffOutline" @click="setFilters({})">{{ t('list.resetFilters') }}</v-btn>
    <slot name="toolbar" />
    <v-spacer class="list-toolbar__spacer" />
    <slot name="export">
      <ListExportButton v-if="exportable" :resource="resource" :columns="shownColumns" :query="currentQuery" />
    </slot>
    <v-menu v-if="columnChooser" :close-on-content-click="false">
      <template #activator="{ props: activator }">
        <v-btn v-bind="activator" variant="text" size="small" :prepend-icon="mdiViewColumnOutline">{{ t('list.columns') }}</v-btn>
      </template>
      <v-card>
        <v-card-text class="py-2" role="group" :aria-label="t('list.columns')">
          <v-checkbox
            v-for="column in columns"
            :key="column.key"
            :model-value="!hidden.includes(column.key)"
            :label="column.title"
            :disabled="!hidden.includes(column.key) && hidden.length === columns.length - 1"
            density="compact"
            hide-details
            @update:model-value="toggleColumn(column.key)"
          />
        </v-card-text>
      </v-card>
    </v-menu>
    <slot name="toolbar-end" />
  </div>
  <slot name="below-toolbar" />
  <!-- Actions for the chosen rows (slot "bulk"), shown only while rows are chosen -->
  <div v-if="selectable && selected.length > 0 && $slots.bulk" class="list-bulk" role="region" :aria-label="t('list.bulkActions')">
    <span class="list-bulk__count" aria-live="polite">{{ t('list.selected', selected.length) }}</span>
    <div class="list-bulk__actions">
      <slot name="bulk" :selected="selected" />
    </div>
    <v-spacer />
    <v-btn variant="text" size="small" :prepend-icon="mdiClose" @click="selected = []">{{ t('list.clearSelection') }}</v-btn>
  </div>
  <v-alert v-if="error" type="warning" variant="tonal" density="compact" class="mb-2" role="alert">{{ error }}</v-alert>
  <v-data-table-server
    class="resource-list"
    :class="{ 'resource-list--clickable': clickable }"
    :headers="headers"
    :items="items"
    :items-length="tableLength(total, counted, options.page, options.itemsPerPage)"
    :loading="loading"
    :page="options.page"
    :items-per-page="options.itemsPerPage"
    :sort-by="options.sortBy"
    :items-per-page-options="[10, 25, 50, 100]"
    :item-value="itemKey"
    :show-select="selectable"
    :model-value="selected"
    :no-data-text="emptyText ?? t('list.empty')"
    :loading-text="t('list.loading')"
    density="compact"
    multi-sort
    hover
    @update:options="update"
    @update:model-value="selected = $event"
    @click:row="(_event: Event, row: { item: T }) => emit('select', row.item)"
  >
    <template v-for="column in columns" :key="column.key" #[`item.${column.key}`]="slotProps">
      <slot v-if="isEditing(slotProps.item) && $slots[`edit.${column.key}`]" :name="`edit.${column.key}`" v-bind="slotProps" />
      <slot v-else :name="`item.${column.key}`" v-bind="slotProps">
        <router-link v-if="column.link" :to="column.link(slotProps.item as T)" @click.stop>{{ text(column, slotProps.item, slotProps.value) }}</router-link>
        <template v-else>{{ text(column, slotProps.item, slotProps.value) }}</template>
      </slot>
    </template>
  </v-data-table-server>
</template>

<style scoped>
.list-toolbar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin-bottom: 8px;
}
.list-toolbar__search {
  flex: 1 1 240px;
  min-width: 200px;
  max-width: 420px;
}
.list-toolbar__filter {
  flex: 0 1 160px;
  min-width: 140px;
}
.list-toolbar__entity {
  flex: 1 1 220px;
  max-width: 320px;
}
.list-toolbar__range {
  flex: 1 1 520px;
  max-width: 640px;
}
@media (max-width: 599.98px) {
  .list-toolbar__search {
    max-width: none;
    flex-basis: 100%;
  }
  .list-toolbar__spacer {
    display: none;
  }
}
.list-bulk {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin-bottom: 8px;
  padding: 4px 8px 4px 16px;
  border-radius: 4px;
  background: rgba(var(--v-theme-primary), 0.1);
}
.list-bulk__count {
  font-weight: 500;
}
.list-bulk__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
}
/* Column titles on one line, numbers aligned */
.resource-list :deep(th) {
  white-space: nowrap;
}
.resource-list :deep(td) {
  font-variant-numeric: tabular-nums;
}
.resource-list--clickable :deep(tbody tr) {
  cursor: pointer;
}
</style>

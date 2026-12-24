<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts" generic="T extends Record<string, unknown>, P extends object = object">
// Generic list (C2b): paging, sorting, search and yes/no filters on the server, following the list schema
// of the Admin API (GET <resource>/schema). Cells are text unless the parent fills a slot "item.<column>" or the column
// has a format. Filters are behind one button, the active ones follow as chips; views keep filters, sorting and columns
// for the user. Docs: docs/backend/admin-app-components.md
import { mdiChevronLeft, mdiChevronRight, mdiClose, mdiDeleteOutline, mdiFilterVariant, mdiMagnify, mdiPlus, mdiViewColumnOutline } from '@mdi/js';
import { computed, defineAsyncComponent, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, useId, useSlots, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { type RouteLocationRaw, useRoute, useRouter } from 'vue-router';
import { ApiError } from '../api/client';
import type { ListKind } from '../../../plugin-sdk/admin/index';
import type { ListPage, ListSchema } from '../api/types/common';
import { useEntityLabels } from '../composables/useEntityLabels';
import { useExtensionActions } from '../extensions/actions';
import { FORMATS, isExtensionColumn, MAX_EXTENSION_COLUMNS, presentColumns, shownExtensions, toggleExtension, useExtensionCells } from '../extensions/listColumns';
import { actionsFor } from '../extensions/registry';
import { extensions as plugins } from '../extensions/state';
import { focusIfLost } from '../focus';
import { formatDate, formatNumber } from '../format';
import {
  canFilter, type CellFormat, cellText, type DateRangeValue, delayByKey, filterConditions, filtersToQuery, filterType, isEmptyFilter, type ListFilter, type ListFilterValue,
  listQuery, type ListUrlState, readListUrl, renameSort, tableLength, writeListUrl,
} from '../lists';
import { copyPanel, fillPanel, newViewId, type OperatorFilters, panelFields, panelFromQuery, panelToQuery, type PresetView, showsView, viewQuery } from '../listViews';
import { pageRights } from '../pageAccess';
import { exportComponent, sharedComponent } from '../sharedComponent';
import { MAX_FAVORITES, MAX_VIEWS, type SavedView, useListSettings, useShellSettings, useViewSettings, viewKey } from '../shellSettings';
import { useSessionStore } from '../stores/session';
import { listKey } from '../stores/userSettings';
import type { NewView } from './SaveViewDialog.vue';

// with their texts, only for lists with such filters
const DateRange = sharedComponent(() => import('./DateRange.vue'));
const EntityField = sharedComponent(() => import('./EntityField.vue'));
const SaveViewDialog = sharedComponent(() => import('./SaveViewDialog.vue'));
const ConfirmDialog = sharedComponent(() => import('./ConfirmDialog.vue'));
const ListExportButton = exportComponent(() => import('./ListExportButton.vue'));
// Parts of plugins, their texts belong to the modules of the lists (extensions/i18nLists.ts)
const ListExtensionCell = defineAsyncComponent(() => import('../extensions/ListExtensionCell.vue'));
const ListActionMenu = defineAsyncComponent(() => import('../extensions/ListActionMenu.vue'));
const ExtensionActionMessage = defineAsyncComponent(() => import('../extensions/ExtensionActionMessage.vue'));

const props = withDefaults(defineProps<{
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
  /** Sort columns with another name than before (old to new), so that old links and saved views keep working */
  renamedColumns?: Readonly<Record<string, string>>;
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
  /** The user can hide columns, stored for the user. Without the prop: lists with at least five columns */
  columnChooser?: boolean;
  /** Columns hidden until the user has made a choice */
  hiddenColumns?: readonly string[];
  /** Button to export all hits as CSV or XLSX; the endpoint of the list needs the attribute ListExport */
  exportable?: boolean;
  /** Text of the empty list, instead of "no entries" */
  emptyText?: string;
  /**
   * Filter panel of the page (slot "filters") with its state as v-model:panel: the empty state, the conditions that
   * follow from a state and the text of a filled field for its chip.
   */
  panelEmpty?: P;
  panelConditions?: (state: P) => OperatorFilters;
  panelLabel?: (path: string, value: unknown) => string;
  /** Conditions beside the panel apply that a view would not contain: nothing can be saved */
  viewBlocked?: boolean;
  /** Views every user has */
  presets?: readonly PresetView[];
  /**
   * Offers saved views. Without the prop: on pages without parameter (a view leads back to the page), if the list has
   * filters and the page sets none the view would not contain
   */
  views?: boolean;
  /** Plugins may add columns and actions to this list; the module loads extensions/i18nLists.ts */
  extensions?: ListKind;
  /** Field of the rows with the ID plugins get, if it is not "itemKey": a row of the articles is a variant */
  recordKey?: string;
}>(), { extensions: undefined, recordKey: undefined, columnChooser: undefined, views: undefined, searchLabel: undefined, urlState: undefined, editingKey: undefined, emptyText: undefined, booleanFilters: undefined, operatorFilters: undefined, extraQuery: undefined, filters: undefined, panelEmpty: undefined, panelConditions: undefined, panelLabel: undefined, presets: undefined, hiddenColumns: undefined });
const emit = defineEmits<{ select: [item: T]; loaded: [result: { total: number }] }>();
/** Keys (itemKey) of the selected rows */
const selected = defineModel<unknown[]>('selected', { default: () => [] });
const panel = defineModel<P>('panel');
const { t, locale } = useI18n();
const session = useSessionStore();
const slots = useSlots();
const id = useId();

const schema = ref<ListSchema | null>(null);
const items = shallowRef<T[]>([]);
const total = ref(0);
/** total belongs to the current state of the address */
const counted = ref(false);
const loading = ref(false);
const failure = ref<'forbidden' | 'failed' | null>(null);
const search = ref('');
const booleans = ref<Record<string, boolean | null>>({});
const filterValues = ref<Record<string, ListFilterValue>>({});
const options = ref({ page: 1, itemsPerPage: 25, sortBy: [] as Array<{ key: string; order?: 'asc' | 'desc' | boolean }> });

type Column = (typeof props.columns)[number];
const END_FORMATS: readonly CellFormat[] = ['money', 'number', 'percent'];
/** The export has the columns the user sees. */
const shownColumns = computed<Column[]>(() => withExtensions(props.columns.filter((column) => !hidden.value.includes(column.key)), shownOfPlugins.value));
const headers = computed(() => [
  ...shownColumns.value.map((column) => ({
    key: column.key,
    title: column.title,
    align: column.align ?? (column.format && END_FORMATS.includes(column.format) ? 'end' as const : undefined),
    sortable: schema.value?.columns.find((item) => item.name === column.key)?.sortable === true,
  })),
  ...(rowActions.value.length > 0 && !hasActions.value ? [{ key: PLUGIN_ACTIONS, title: t('extensions.list.row'), align: 'end' as const, sortable: false }] : []),
]);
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

/** State of the panel the list is filtered with: follows when the user stops typing. */
const panelApplied = shallowRef<P | null>(panel.value === undefined ? null : copyPanel(panel.value));
let panelTimer: ReturnType<typeof setTimeout> | undefined;
watch(panel, (value) => {
  clearTimeout(panelTimer);
  panelTimer = setTimeout(() => {
    if (value !== undefined && JSON.stringify(value) !== JSON.stringify(panelApplied.value)) {
      panelApplied.value = copyPanel(value);
    }
  }, 300);
}, { deep: true });
const filledFields = computed(() => (panelApplied.value === null || props.panelEmpty === undefined ? [] : panelFields(panelApplied.value, props.panelEmpty)));

function setPanel(state: P): void {
  clearTimeout(panelTimer);
  panel.value = copyPanel(state);
  panelApplied.value = copyPanel(state);
}

function setFilters(values: Record<string, ListFilterValue>): void {
  typing.clear();
  typed.value = {};
  filterValues.value = values;
}

const filterQuery = computed(() => {
  const result: Record<string, Record<string, string | number | null>> = {};
  const ofPanel = panelApplied.value === null ? {} : props.panelConditions?.(panelApplied.value) ?? {};
  for (const [name, conditions] of Object.entries({ ...props.operatorFilters, ...ofPanel })) {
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

// Active filters, each with its own button to remove it

const labels = useEntityLabels();
/** Names of chosen records by "type:id" */
const entityNames = ref<Record<string, string>>({});
watch(filterValues, async (values) => {
  for (const filter of props.filters ?? []) {
    const value = values[filter.key];
    if (filter.entity !== undefined && typeof value === 'number' && entityNames.value[`${filter.entity}:${value}`] === undefined) {
      try {
        const label = (await labels.resolve(filter.entity, 'id', [value])).items.get(value)?.label;
        if (label !== undefined) {
          entityNames.value = { ...entityNames.value, [`${filter.entity}:${value}`]: label };
        }
      } catch {
        // the chip shows the id
      }
    }
  }
}, { deep: true });

function filterText(filter: (typeof filterBar.value)[number], value: ListFilterValue): string {
  if (typeof value === 'object' && value !== null) {
    const day = (date: string | null): string => (date === null ? '…' : formatDate(date, locale.value));
    return `${day(value.from)} – ${day(value.to)}`;
  }
  if (typeof value === 'boolean') {
    return value ? t('list.yes') : t('list.no');
  }
  if (filter.kind === 'entity') {
    return entityNames.value[`${filter.entity}:${String(value)}`] ?? `#${String(value)}`;
  }

  return filter.choices.find((choice) => choice.value !== null && choice.value === value)?.title ?? String(value);
}

const activeFilters = computed(() => [
  ...(props.booleanFilters ?? []).filter((filter) => typeof booleans.value[filter.key] === 'boolean').map((filter) => ({
    key: filter.key, text: `${filter.title}: ${booleans.value[filter.key] === true ? t('list.yes') : t('list.no')}`,
    remove: () => { booleans.value = { ...booleans.value, [filter.key]: null }; },
  })),
  ...filterBar.value.filter((filter) => !isEmptyFilter(filterValues.value[filter.key])).map((filter) => ({
    key: filter.key, text: `${filter.title}: ${filterText(filter, filterValues.value[filter.key] ?? null)}`,
    remove: () => {
      typing.clear();
      typed.value = { ...typed.value, [filter.key]: '' };
      setFilter(filter.key, null);
    },
  })),
  ...filledFields.value.map((field) => ({
    key: `panel.${field.path}`, text: props.panelLabel?.(field.path, field.value) ?? String(field.value),
    remove: () => {
      if (props.panelEmpty !== undefined) {
        setPanel(fillPanel(props.panelEmpty, filledFields.value.filter((item) => item.path !== field.path)));
      }
    },
  })),
]);
const hasFilters = computed(() => (props.booleanFilters ?? []).length > 0 || filterBar.value.length > 0 || slots.filters !== undefined);
const showFilters = ref(false);

function resetFilters(): void {
  booleans.value = {};
  setFilters({});
  if (props.panelEmpty !== undefined) {
    setPanel(props.panelEmpty);
  }
}

// State in the address


const page = useRoute() as ReturnType<typeof useRoute> | undefined;
const router = useRouter() as ReturnType<typeof useRouter> | undefined;
/** Only for lists that keep their state in the address */
const route = props.urlState === undefined ? undefined : page;
const path = page?.path;
const defaults = ref<Pick<ListUrlState, 'itemsPerPage' | 'sortBy'>>({ itemsPerPage: 25, sortBy: [] });
/** The boolean filters are part of the address like the others. */
const urlFilters = computed<ListFilter[]>(() => [...(props.booleanFilters ?? []).map((filter) => ({ ...filter, type: 'boolean' as const })), ...(props.filters ?? [])]);

function urlQuery(): ReturnType<typeof writeListUrl> {
  const base = page?.query ?? {};
  const query = route === undefined ? { ...base } : writeListUrl(base, props.urlState ?? '', { ...options.value, search: search.value ?? '', filters: { ...booleans.value, ...filterValues.value } }, defaults.value);
  if (offersViews.value) {
    delete query.view;
    if (activeView.value !== null || awaited.value !== null) {
      query.view = activeView.value ?? awaited.value;
    }
  }

  return query;
}

function writeUrl(): void {
  // while leaving the page the route is already the next one
  if (page && router && ready && page.path === path) {
    const query = urlQuery();
    if (JSON.stringify(query) !== JSON.stringify(page.query)) {
      void router.replace({ query, hash: page.hash });
    }
  }
}

function readUrl(): void {
  if (!route) {
    return;
  }
  takeState(readListUrl(renameSort(route.query, props.urlState ?? '', props.renamedColumns ?? {}, defaults.value), props.urlState ?? '', defaults.value, urlFilters.value, schema.value?.columns));
}

function takeState(next: ListUrlState): void {
  const isBoolean = (key: string): boolean => (props.booleanFilters ?? []).some((filter) => filter.key === key);
  const pick = (wanted: boolean): Array<[string, ListFilterValue]> => Object.entries(next.filters).filter(([key]) => isBoolean(key) === wanted).map(([key, value]) => [key, value ?? null]);
  options.value = { page: next.page, itemsPerPage: next.itemsPerPage, sortBy: [...next.sortBy] };
  search.value = next.search;
  booleans.value = Object.fromEntries(pick(true)) as Record<string, boolean | null>;
  setFilters(Object.fromEntries(pick(false)));
}

// Choice of columns, stored for the user

const list = listKey(props.resource);
const listSettings = useListSettings();
const choosesColumns = computed(() => props.columnChooser ?? props.columns.length >= 5);
/** Columns hidden by the view shown; they replace the own choice while it is shown */
const hiddenByView = ref<string[] | null>(null);
const extraByView = ref<string[]>([]);
const storedHidden = computed(() => hiddenByView.value ?? listSettings.value.value.hidden[list] ?? props.hiddenColumns ?? []);
const hidden = computed<string[]>(() => {
  if (!choosesColumns.value) {
    return [];
  }
  // at least one column stays
  return storedHidden.value.filter((key) => props.columns.some((column) => column.key === key)).slice(0, props.columns.length - 1);
});

function toggleColumn(key: string): void {
  const next = hidden.value.includes(key) ? hidden.value.filter((item) => item !== key) : [...hidden.value, key];
  if (next.length >= props.columns.length) {
    return;
  }
  storeHidden([...next, ...pluginChoice.value.hidden]);
}

function storeHidden(next: string[]): void {
  if (hiddenByView.value !== null) {
    hiddenByView.value = next;
    writeUrl();
  } else {
    listSettings.update(({ hidden: lists }) => {
      const { [list]: _previous, ...others } = lists;
      // nothing hidden is a choice too if the page hides columns by default
      return { hidden: next.length > 0 || (props.hiddenColumns ?? []).length > 0 ? { ...others, [list]: next } : others };
    });
  }
}

// Columns of plugins: they have their values only while they are shown

const pluginColumns = computed(() => (props.extensions === undefined ? [] : schema.value?.extensionColumns ?? []));
/** Stored choice, also of plugins that are off now */
const pluginChoice = computed(() => ({
  hidden: storedHidden.value.filter(isExtensionColumn),
  extra: hiddenByView.value !== null ? extraByView.value : listSettings.value.value.extra[list] ?? [],
}));
const shownOfPlugins = computed(() => shownExtensions(pluginColumns.value, pluginChoice.value));
const pluginCells = props.extensions === undefined ? {} : useExtensionCells(props.extensions, () => shownOfPlugins.value.map((column) => column.key));
/** For the choice of columns, also of a page with its own (slot "toolbar-end") */
const extensionColumns = computed(() => pluginColumns.value.map(({ key, label }) => {
  const shown = shownOfPlugins.value.some((column) => column.key === key);
  return { key, title: label, shown, disabled: !shown && shownOfPlugins.value.length >= MAX_EXTENSION_COLUMNS };
}));

function toggleExtensionColumn(key: string): void {
  const before = pluginChoice.value;
  const next = toggleExtension(pluginColumns.value, before, key);
  if (next.hidden !== before.hidden) {
    storeHidden([...hidden.value, ...next.hidden]);
  } else if (hiddenByView.value !== null) {
    extraByView.value = [...next.extra];
    writeUrl();
  } else {
    listSettings.update(({ extra: lists }) => {
      const { [list]: _previous, ...others } = lists;
      return { extra: next.extra.length > 0 ? { ...others, [list]: [...next.extra] } : others };
    });
  }
  // after a failure also when switching off: the hint goes once the faulty column is hidden
  if (shownOfPlugins.value.some((column) => column.key === key) || broken.value.plugins.length > 0 || broken.value.columns.length > 0) {
    void load();
  }
}

/** Behind the columns of the list, but in front of its buttons */
function withExtensions(columns: readonly Column[], ofPlugins: typeof pluginColumns.value): Column[] {
  const added = ofPlugins.map(({ key, label, type }): Column => ({ key, title: label, format: FORMATS[type], ...(type === 'money' && props.extensions === 'orders' ? { currencyKey: 'currency' } : {}) }));
  const end = columns.at(-1)?.key === 'actions' ? columns.length - 1 : columns.length;

  return [...columns.slice(0, end), ...added, ...columns.slice(end)];
}
const allColumns = computed(() => withExtensions(props.columns, pluginColumns.value));

/** What the last answer could not give */
const broken = ref<{ plugins: string[]; columns: string[] }>({ plugins: [], columns: [] });
const brokenText = computed(() => {
  const names = broken.value.plugins.map((plugin) => plugins.entries.find((entry) => entry.plugin === plugin)?.label ?? plugin);
  return names.length > 0 ? t('extensions.list.columnsFailed', { plugins: names.join(', ') }) : t('extensions.list.columnsMissing');
});
function isBroken(key: string, value: unknown): boolean {
  const plugin = pluginColumns.value.find((column) => column.key === key)?.plugin;
  return (value === null || value === undefined) && (broken.value.columns.includes(key) || (plugin !== undefined && broken.value.plugins.includes(plugin)));
}

// Actions of plugins

const PLUGIN_ACTIONS = 'plugin-actions';
const pluginActions = (place: 'row' | 'selection' | 'toolbar') => computed(() => (props.extensions === undefined ? [] : actionsFor(place, props.extensions, session.canAny)));
const rowActions = pluginActions('row');
const selectionActions = pluginActions('selection');
const toolbarActions = pluginActions('toolbar');
const hasActions = computed(() => props.columns.some((column) => column.key === 'actions'));
const canSelect = computed(() => props.selectable || selectionActions.value.length > 0);
const runner = props.extensions === undefined ? null : useExtensionActions({
  reload: async () => {
    await reload();
    // the bar of the selection is gone, and the button that was pressed with it
    await focusIfLost(() => document.getElementById('main'));
  },
});

function recordId(item: unknown): number {
  return Number((item as Record<string, unknown>)[props.recordKey ?? props.itemKey]);
}
function rowName(item: unknown): string {
  const { number, name } = item as { number?: unknown; name?: unknown };
  return [number, name].find((text): text is string => typeof text === 'string' && text !== '') ?? `#${recordId(item)}`;
}
/** Rows seen so far, by itemKey: rows of other pages may be chosen */
const seen = new Map<unknown, { id: number; name: string }>();
const selectedIds = computed(() => [...new Set(selected.value.flatMap((key) => seen.get(key)?.id ?? []))]);
function nameOf(record: number): string | undefined {
  return [...seen.values()].find((row) => row.id === record)?.name;
}

// Views

const viewSettings = useViewSettings();
const shellSettings = useShellSettings();
const offersViews = computed(() => props.views ?? (
  page !== undefined && Object.keys(page.params).length === 0 && hasFilters.value
  // conditions the page sets itself would be missing in the view
  && props.operatorFilters === undefined && (props.panelEmpty !== undefined || props.extraQuery === undefined)
));
interface ListView {
  id: string;
  name: string;
  query: Record<string, string>;
  hidden?: string[];
  extra?: string[];
  own: boolean;
}
const views = computed<ListView[]>(() => (!offersViews.value ? [] : [
  ...(props.presets ?? []).map((preset) => ({ id: preset.id, name: preset.name, own: false, query: {
    ...filtersToQuery(preset.filters ?? {}), ...panelToQuery(Object.entries(preset.panel ?? {}).map(([field, value]) => ({ path: field, value }))),
  } })),
  ...(viewSettings.value.value.lists[list] ?? []).map((view) => ({ ...view, query: renameSort(view.query, '', props.renamedColumns ?? {}, defaults.value), own: true })),
]));

/** Filters, search and sorting as texts, in the form a view keeps them. */
const state = computed<Record<string, string>>(() => ({
  ...writeListUrl({}, '', { page: 1, itemsPerPage: defaults.value.itemsPerPage, sortBy: options.value.sortBy, search: search.value ?? '', filters: { ...booleans.value, ...filterValues.value } }, defaults.value) as Record<string, string>,
  ...panelToQuery(filledFields.value),
}));
/** Of several views with the same content the chosen one is the current one. */
const chosenView = ref<string | null>(null);
const activeView = computed<string | null>(() => {
  if (props.viewBlocked === true) {
    return null;
  }
  const present = (keys: readonly string[]): string[] => presentColumns(keys, pluginColumns.value);
  const matching = views.value.filter((view) => showsView(
    { query: view.query, ...(view.hidden !== undefined ? { hidden: present(view.hidden), extra: present(view.extra ?? []) } : {}) },
    state.value, [...hidden.value, ...present(pluginChoice.value.hidden)], present(pluginChoice.value.extra),
  ));
  return (matching.find((view) => view.id === chosenView.value) ?? matching[0])?.id ?? null;
});
const showsAll = computed(() => props.viewBlocked !== true && activeView.value === null && Object.keys(viewQuery(state.value, { columns: false, term: true })).length === 0);
const ownView = computed(() => views.value.find((view) => view.own && view.id === activeView.value) ?? null);

/** View of the address that the page does not know yet: its presets may need an answer of the server. */
const awaited = ref<string | null>(null);

/** Shows a view, or all rows with null. */
async function showView(view: ListView | null): Promise<void> {
  reading = true;
  awaited.value = null;
  chosenView.value = view?.id ?? null;
  const next = readListUrl(view?.query ?? {}, '', defaults.value, urlFilters.value, schema.value?.columns);
  takeState({ ...next, sortBy: view === null || view.hidden !== undefined || view.query.sort !== undefined ? next.sortBy : options.value.sortBy, itemsPerPage: options.value.itemsPerPage });
  hiddenByView.value = view?.hidden ?? null;
  extraByView.value = view?.extra ?? [];
  if (props.panelEmpty !== undefined) {
    setPanel(fillPanel(props.panelEmpty, panelFromQuery(view?.query ?? {})));
  }
  await nextTick();
  reading = false;
  writeUrl();
  await load();
}

function columnsOfView(): Pick<SavedView, 'hidden' | 'extra'> {
  const { hidden: ofPlugins, extra } = pluginChoice.value;
  return { hidden: [...hidden.value, ...ofPlugins], ...(extra.length > 0 ? { extra: [...extra] } : {}) };
}

const saving = ref(false);
const ownViews = computed(() => views.value.filter((view) => view.own).length);

function saveView(input: NewView): void {
  if (path === undefined) {
    return;
  }
  const taken = views.value.map((view) => view.id);
  const view: SavedView = { id: newViewId(taken), name: input.name, path, query: viewQuery(state.value, input), ...(input.columns ? columnsOfView() : {}) };
  chosenView.value = view.id;
  viewSettings.update(({ lists }) => ({ lists: { ...lists, [list]: [...lists[list] ?? [], view].slice(0, MAX_VIEWS) } }));
  if (input.favorite) {
    shellSettings.update(({ favorites }) => ({ favorites: [...favorites, viewKey(list, view.id)].slice(0, MAX_FAVORITES) }));
  }
  writeUrl();
}

/** View the user is asked about */
const toDelete = shallowRef<ListView | null>(null);
const deleteOpen = ref(false);
function askToDelete(view: ListView): void {
  toDelete.value = view;
  deleteOpen.value = true;
}

function deleteView(): void {
  const id = toDelete.value?.id;
  deleteOpen.value = false;
  if (id === undefined) {
    return;
  }
  viewSettings.update(({ lists }) => {
    const { [list]: current = [], ...others } = lists;
    const rest = current.filter((item) => item.id !== id);
    return { lists: rest.length > 0 ? { ...others, [list]: rest } : others };
  });
  shellSettings.update(({ favorites }) => ({ favorites: favorites.filter((key) => key !== viewKey(list, id)) }));
  writeUrl();
}

/** Number of hits by view, "" for all; only for the first ones, every number is a request. */
const COUNTED_VIEWS = 6;
const counts = ref<Record<string, number>>({});
/** Counting comes after the rows of the list; $missing: only views without number */
let counting = false;
async function countViews(missing = false): Promise<void> {
  counting = true;
  if (views.value.length === 0) {
    return;
  }
  const count = async (view: ListView | null): Promise<void> => {
    const next = readListUrl(view?.query ?? {}, '', defaults.value, urlFilters.value, schema.value?.columns);
    const conditions: OperatorFilters = {};
    if (props.panelEmpty !== undefined) {
      Object.assign(conditions, props.panelConditions?.(fillPanel(props.panelEmpty, panelFromQuery(view?.query ?? {}))));
    }
    for (const filter of urlFilters.value) {
      Object.assign(conditions, { [filter.key]: { ...conditions[filter.key], ...filterConditions(filter, columnOf(filter), next.filters[filter.key] ?? null) } });
    }
    const answer = await session.api().get<ListPage<T>>(`${props.resource}?${listQuery({ page: 1, itemsPerPage: 1, sortBy: [], search: next.search, operatorFilters: conditions })}`);
    counts.value = { ...counts.value, [view?.id ?? '']: answer.meta.total };
  };
  // a view without number is no error
  await Promise.allSettled([null, ...views.value.slice(0, COUNTED_VIEWS)].filter((view) => !missing || counts.value[view?.id ?? ''] === undefined).map(count));
}
/** Number behind the name of a view; null: not known. The total of the list still belongs to the view before while it loads. */
function viewTotal(id: string, shown: boolean): number | null {
  return shown && counted.value && !loading.value && failure.value === null ? total.value : counts.value[id] ?? null;
}

/** Columns of plugins the rows need values for */
function columnsQuery(): Record<string, string> {
  return shownOfPlugins.value.length > 0 ? { with: shownOfPlugins.value.map((column) => column.key).join(',') } : {};
}

let request = 0;
async function load(): Promise<void> {
  const current = ++request;
  loading.value = true;
  try {
    const query = listQuery({ ...options.value, search: search.value, filters: booleans.value, operatorFilters: filterQuery.value }, schema.value?.maxLimit);
    const extra = new URLSearchParams({ ...props.extraQuery, ...columnsQuery() }).toString();
    const page = await session.api().get<ListPage<T>>(`${props.resource}?${query}${extra !== '' ? `&${extra}` : ''}`);
    if (current === request) {
      items.value = page.data;
      broken.value = { plugins: page.meta.extensionErrors ?? [], columns: page.meta.missingColumns ?? [] };
      if (selectionActions.value.length > 0 || rowActions.value.length > 0) {
        page.data.forEach((item) => seen.set(item[props.itemKey], { id: recordId(item), name: rowName(item) }));
      }
      total.value = page.meta.total;
      counted.value = true;
      failure.value = null;
      emit('loaded', { total: page.meta.total });
    }
  } catch (e) {
    if (current === request) {
      failure.value = e instanceof ApiError && e.problem.status === 403 ? 'forbidden' : 'failed';
    }
  } finally {
    if (current === request) {
      loading.value = false;
    }
  }
}

function update(next: typeof options.value): void {
  // the table reports its options when it is mounted, before the state of the address is known
  if (!ready || reading) {
    return;
  }
  // it also reports what it was just given, e.g. by the buttons of the pages: the rows are already on their way
  const { page: number, itemsPerPage, sortBy } = next;
  if (JSON.stringify([number, itemsPerPage, sortBy]) === JSON.stringify([options.value.page, options.value.itemsPerPage, options.value.sortBy])) {
    return;
  }
  options.value = { page: number, itemsPerPage, sortBy };
  writeUrl();
  void load();
}

function loadFirst(): void {
  awaited.value = null;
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
watch([booleans, filterValues, panelApplied, () => props.operatorFilters, () => props.extraQuery], () => {
  // before that, the first loading takes the state as it is then
  if (!reading && ready) {
    loadFirst();
  }
}, { deep: true });
watch(views, (list) => {
  const view = list.find((item) => item.id === awaited.value);
  if (view !== undefined) {
    void showView(view);
  } else if (counting) {
    void countViews(true);
  }
});
onBeforeUnmount(() => {
  clearTimeout(searchTimer);
  clearTimeout(panelTimer);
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

// "back" of the browser, or a link to the same page with other filters or another view
watch(() => page?.query, async () => {
  if (page === undefined || page.path !== path || !ready || JSON.stringify(urlQuery()) === JSON.stringify(page.query)) {
    return;
  }
  const view = views.value.find((item) => item.id === page.query.view);
  if (view !== undefined && view.id !== activeView.value) {
    await showView(view);
  } else if (route) {
    await takeUrl();
    await load();
  }
});
let ready = false;

/** Loads the current page again, e.g. after deleting rows; the selection is cleared. */
async function reload(): Promise<void> {
  selected.value = [];
  await load();
  void countViews();
}
/** Changes rows of the current page without loading it again, e.g. after saving one row (C3c13). */
function patchItems(update: (item: T) => T): void {
  items.value = items.value.map(update);
}
function text(column: Column, item: unknown, value: unknown): string {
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
  for (const [name, value] of Object.entries({ ...props.extraQuery, ...columnsQuery() })) {
    query.append(name, value);
  }

  return query;
}
// search and total: e.g. for editing all hits of the list (C3c12)
defineExpose({ reload, patchItems, search, total, currentQuery });

onMounted(async () => {
  try {
    // without the choice of columns the table would jump
    [schema.value] = await Promise.all([session.api().get<ListSchema>(`${props.resource}/schema`), listSettings.load(), viewSettings.load()]);
    const sort = schema.value.defaultSort.split(',').map((part) => (part.startsWith('-') ? { key: part.slice(1), order: 'desc' as const } : { key: part, order: 'asc' as const }));
    options.value = { ...options.value, sortBy: sort };
    defaults.value = { ...defaults.value, sortBy: sort };
  } catch {
    // Without schema the list still loads, sorted as the server decides
  }
  await takeUrl();
  ready = true;
  const view = views.value.find((item) => item.id === page?.query.view);
  if (view !== undefined && view.id !== activeView.value) {
    await showView(view);
  } else {
    awaited.value = view === undefined && typeof page?.query.view === 'string' ? page.query.view : null;
    writeUrl();
    await load();
  }
  void countViews();
});

// Pages

const PAGE_SIZES = [10, 25, 50, 100];
const lastPage = computed(() => Math.max(1, Math.ceil(total.value / options.value.itemsPerPage)));
const range = computed(() => ({
  from: formatNumber((options.value.page - 1) * options.value.itemsPerPage + 1, 0, locale.value),
  to: formatNumber(Math.min(total.value, options.value.page * options.value.itemsPerPage), 0, locale.value),
  total: formatNumber(total.value, 0, locale.value),
}));
const nothing = computed(() => (showsAll.value ? props.emptyText ?? t('list.empty') : t('list.noMatches')));
function goTo(next: number): void {
  update({ ...options.value, page: next });
}
const missingRight = computed(() => (failure.value === 'forbidden' ? pageRights(String(page?.name ?? '')) : null));
</script>

<template>
  <div v-if="offersViews" class="list-views" role="group" :aria-label="t('views.title')">
    <button type="button" class="list-views__view" :aria-pressed="showsAll" @click="showView(null)">
      {{ t('views.all') }}<span v-if="viewTotal('', showsAll) !== null"> {{ formatNumber(viewTotal('', showsAll)!, 0, locale) }}</span>
    </button>
    <button v-for="view in views" :key="view.id" type="button" class="list-views__view" :aria-pressed="view.id === activeView" @click="showView(view)">
      {{ view.name }}<span v-if="viewTotal(view.id, view.id === activeView) !== null"> {{ formatNumber(viewTotal(view.id, view.id === activeView)!, 0, locale) }}</span>
    </button>
    <v-btn v-if="ownView" variant="text" size="small" :prepend-icon="mdiDeleteOutline" @click="askToDelete(ownView)">{{ t('views.delete') }}</v-btn>
    <button
      v-else-if="!viewBlocked && !showsAll && activeView === null"
      type="button"
      class="list-views__view list-views__view--add"
      :disabled="ownViews >= MAX_VIEWS"
      :title="ownViews >= MAX_VIEWS ? t('views.limit', { n: MAX_VIEWS }) : undefined"
      aria-haspopup="dialog"
      @click="saving = true"
    >
      <v-icon :icon="mdiPlus" size="16" />{{ t('views.save') }}
    </button>
  </div>

  <!-- Search, filters and other choices of the page (slot "toolbar"), on the right export, columns and the view settings of the page (slot "toolbar-end") -->
  <div class="list-toolbar" :role="searchable ? 'search' : undefined" :aria-label="searchable ? (searchLabel ?? t('list.search')) : undefined">
    <v-text-field
      v-if="searchable"
      v-model="search"
      :label="searchLabel ?? t('list.search')"
      :prepend-inner-icon="mdiMagnify"
      type="search"
      maxlength="100"
      density="compact"
      clearable
      hide-details
      class="list-toolbar__search"
    />
    <v-btn
      v-if="hasFilters"
      variant="outlined"
      :prepend-icon="mdiFilterVariant"
      :aria-expanded="showFilters"
      :aria-controls="`${id}-filters`"
      @click="showFilters = !showFilters"
    >
      {{ activeFilters.length > 0 ? t('list.filterActive', { n: activeFilters.length }) : t('list.filter') }}
    </v-btn>
    <slot name="toolbar" />
    <ListActionMenu v-if="runner && toolbarActions.length > 0" place="toolbar" :label="t('extensions.list.toolbar')" :actions="toolbarActions" :runner="runner" />
    <v-menu v-if="choosesColumns" :close-on-content-click="false">
      <template #activator="{ props: activator }">
        <v-btn v-bind="activator" variant="outlined" :prepend-icon="mdiViewColumnOutline">{{ t('list.columns') }}</v-btn>
      </template>
      <v-card max-height="60vh">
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
          <div v-if="extensionColumns.length > 0" role="group" :aria-label="t('extensions.list.columns')" class="list-extension-columns">
            <p class="text-body-2 font-weight-medium mb-0">{{ t('extensions.list.columns') }}</p>
            <v-checkbox
              v-for="column in extensionColumns"
              :key="column.key"
              :model-value="column.shown"
              :label="column.title"
              :disabled="column.disabled"
              density="compact"
              hide-details
              @update:model-value="toggleExtensionColumn(column.key)"
            />
            <p v-if="extensionColumns.some((column) => column.disabled)" class="text-body-2 mb-0">{{ t('extensions.list.columnsLimit', { max: MAX_EXTENSION_COLUMNS }) }}</p>
          </div>
        </v-card-text>
      </v-card>
    </v-menu>
    <slot name="toolbar-end" :extension-columns="extensionColumns" :toggle-extension-column="toggleExtensionColumn" />
    <v-spacer class="list-toolbar__spacer" />
    <slot name="export">
      <ListExportButton v-if="exportable" :resource="resource" :columns="shownColumns" :query="currentQuery" />
    </slot>
  </div>
  <div v-if="hasFilters" v-show="showFilters" :id="`${id}-filters`" class="list-filters" role="group" :aria-label="t('list.filter')">
    <div v-if="(booleanFilters ?? []).length > 0 || filterBar.length > 0" class="list-filters__grid">
      <v-select
        v-for="filter in booleanFilters ?? []"
        :key="filter.key"
        :model-value="booleans[filter.key] ?? null"
        :items="filterChoices"
        :label="filter.title"
        density="compact"
        hide-details
        @update:model-value="booleans = { ...booleans, [filter.key]: $event }"
      />
      <template v-for="filter in filterBar" :key="filter.key">
        <v-select
          v-if="filter.kind === 'boolean' || filter.kind === 'select'"
          :model-value="filterValues[filter.key] ?? null"
          :items="filter.kind === 'boolean' ? filterChoices : filter.choices"
          :label="filter.title"
          density="compact"
          hide-details
          @update:model-value="setFilter(filter.key, $event)"
        />
        <DateRange
          v-else-if="filter.kind === 'date-range'"
          :model-value="(filterValues[filter.key] ?? NO_RANGE) as DateRangeValue"
          :label="filter.title"
          compact
          class="list-filters__range"
          @update:model-value="setFilter(filter.key, $event)"
        />
        <EntityField
          v-else-if="filter.kind === 'entity' && filter.entity"
          :model-value="(filterValues[filter.key] ?? null) as number | null"
          :type="filter.entity"
          :label="filter.title"
          density="compact"
          hide-details
          @update:model-value="setFilter(filter.key, $event as number | null)"
        />
        <v-text-field
          v-else
          :model-value="typed[filter.key] ?? filterValues[filter.key] ?? ''"
          :type="filter.kind === 'number' ? 'number' : 'text'"
          :label="filter.title"
          maxlength="100"
          density="compact"
          clearable
          hide-details
          @update:model-value="typeFilter(filter.key, $event === null ? null : String($event), filter.kind === 'number')"
        />
      </template>
    </div>
    <slot name="filters" />
  </div>
  <div v-if="activeFilters.length > 0" class="list-active" role="group" :aria-label="t('list.activeFilters')">
    <button v-for="filter in activeFilters" :key="filter.key" type="button" class="list-active__filter" :aria-label="t('list.removeFilter', { filter: filter.text })" @click="filter.remove()">
      {{ filter.text }}<v-icon :icon="mdiClose" size="16" />
    </button>
    <v-btn variant="text" size="small" color="primary" @click="resetFilters">{{ t('list.resetFilters') }}</v-btn>
  </div>
  <slot name="below-toolbar" />
  <ExtensionActionMessage v-if="runner && (runner.running || runner.outcome)" :runner="runner" :name-of="nameOf" />
  <v-alert v-if="broken.plugins.length > 0 || broken.columns.length > 0" type="warning" variant="tonal" density="compact" class="mb-2" role="status">{{ brokenText }}</v-alert>
  <!-- Actions for the chosen rows (slot "bulk"), shown only while rows are chosen; always on dark ground -->
  <v-theme-provider v-if="canSelect && selected.length > 0 && ($slots.bulk || selectionActions.length > 0)" theme="dark">
    <div class="list-bulk" role="region" :aria-label="t('list.bulkActions')">
      <span class="list-bulk__count" aria-live="polite">{{ t('list.selected', selected.length) }}</span>
      <div class="list-bulk__actions">
        <slot name="bulk" :selected="selected" />
        <ListActionMenu v-if="runner && selectionActions.length > 0" place="selection" :label="t('extensions.list.selection')" :actions="selectionActions" :runner="runner" :target="{ ids: selectedIds }" />
      </div>
      <v-spacer />
      <v-btn variant="text" size="small" :prepend-icon="mdiClose" @click="selected = []">{{ t('list.clearSelection') }}</v-btn>
    </div>
  </v-theme-provider>
  <v-alert v-if="failure" type="warning" variant="tonal" class="mb-2" role="alert" :title="failure === 'forbidden' ? t('list.forbidden') : t('list.loadFailed')">
    <template v-if="missingRight">{{ t('list.forbiddenRight', { right: missingRight }) }}</template>
    <v-btn v-if="failure === 'failed'" variant="outlined" size="small" class="mt-2" :loading="loading" @click="load">{{ t('list.retry') }}</v-btn>
  </v-alert>
  <!-- after an error without rows the message says enough -->
  <v-data-table-server
    v-if="failure === null || items.length > 0"
    class="resource-list"
    :class="{ 'resource-list--clickable': clickable, 'resource-list--empty': items.length === 0 }"
    :headers="headers"
    :items="items"
    :items-length="tableLength(total, counted, options.page, options.itemsPerPage)"
    :loading="loading"
    :page="options.page"
    :items-per-page="options.itemsPerPage"
    :sort-by="options.sortBy"
    :select-row-label="t('list.select')"
    :select-all-label="t('list.selectAll')"
    :mobile-breakpoint="760"
    :item-value="itemKey"
    :show-select="canSelect && items.length > 0"
    :model-value="selected"
    :loading-text="t('list.loading')"
    density="compact"
    multi-sort
    hover
    @update:options="update"
    @update:model-value="selected = $event"
    @click:row="(_event: Event, row: { item: T }) => emit('select', row.item)"
  >
    <template #no-data>
      <div class="list-empty">
        <template v-if="showsAll">
          <span>{{ nothing }}</span>
          <slot name="empty" />
        </template>
        <template v-else>
          <span>{{ nothing }}</span>
          <v-btn v-if="activeFilters.length > 0" variant="outlined" size="small" @click="resetFilters">{{ t('list.resetFilters') }}</v-btn>
        </template>
      </div>
    </template>
    <template v-for="column in allColumns" :key="column.key" #[`item.${column.key}`]="slotProps">
      <slot v-if="isEditing(slotProps.item) && $slots[`edit.${column.key}`]" :name="`edit.${column.key}`" v-bind="slotProps" />
      <slot v-else :name="`item.${column.key}`" v-bind="slotProps">
        <router-link v-if="column.link" :to="column.link(slotProps.item as T)" @click.stop>{{ text(column, slotProps.item, slotProps.value) }}</router-link>
        <ListExtensionCell
          v-else-if="extensions && isExtensionColumn(column.key)"
          :cell="pluginCells[column.key]"
          :value="slotProps.value"
          :record-id="recordId(slotProps.item)"
          :text="text(column, slotProps.item, slotProps.value)"
          :failed="isBroken(column.key, slotProps.value)"
        />
        <template v-else>{{ text(column, slotProps.item, slotProps.value) }}</template>
      </slot>
      <!-- next to the buttons of the page -->
      <ListActionMenu v-if="column.key === 'actions' && runner && rowActions.length > 0" place="row" :label="t('extensions.list.rowOf', { name: rowName(slotProps.item) })" :actions="rowActions" :runner="runner" :target="{ id: recordId(slotProps.item) }" />
    </template>
    <template #[`item.${PLUGIN_ACTIONS}`]="{ item }">
      <ListActionMenu v-if="runner" place="row" :label="t('extensions.list.rowOf', { name: rowName(item) })" :actions="rowActions" :runner="runner" :target="{ id: recordId(item) }" />
    </template>
    <template #bottom>
      <!-- without rows only for screen readers: the table says it already -->
      <div class="list-foot" :class="{ 'd-sr-only': total === 0 }">
        <span role="status">{{ total > 0 ? t('list.range', range) : loading ? '' : nothing }}</span>
        <v-spacer />
        <v-select
          v-if="total > PAGE_SIZES[0]!"
          :model-value="options.itemsPerPage"
          :items="PAGE_SIZES"
          :label="t('list.perPage')"
          density="compact"
          hide-details
          class="list-foot__size"
          @update:model-value="update({ ...options, page: 1, itemsPerPage: $event })"
        />
        <template v-if="lastPage > 1">
          <v-btn variant="outlined" size="small" :prepend-icon="mdiChevronLeft" :disabled="options.page <= 1" @click="goTo(options.page - 1)">{{ t('list.previous') }}</v-btn>
          <v-btn variant="outlined" size="small" :append-icon="mdiChevronRight" :disabled="options.page >= lastPage" @click="goTo(options.page + 1)">{{ t('list.next') }}</v-btn>
        </template>
      </div>
    </template>
  </v-data-table-server>
  <ConfirmDialog
    v-if="toDelete"
    v-model:open="deleteOpen"
    :title="t('views.deleteTitle', { name: toDelete.name })"
    :text="t('views.deleteText')"
    :confirm-label="t('views.delete')"
    danger
    @confirm="deleteView"
    @cancel="deleteOpen = false"
  />
  <SaveViewDialog
    v-if="saving"
    v-model:open="saving"
    :filters="activeFilters.map((filter) => filter.text)"
    :search="(search ?? '').trim()"
    :can-favorite="shellSettings.value.value.favorites.length < MAX_FAVORITES"
    @save="saveView"
  />
</template>

<style scoped>
.list-views,
.list-toolbar,
.list-active,
.list-bulk {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin-bottom: 12px;
}
.list-views__view,
.list-active__filter {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 40px;
  padding: 0 16px;
  border: 1px solid rgb(var(--v-theme-muted));
  border-radius: 20px;
  background: transparent;
  color: rgb(var(--v-theme-on-surface));
  font: 400 0.875rem/1.25rem var(--v-font-body);
  cursor: pointer;
}
.list-views__view:hover,
.list-active__filter:hover {
  background: rgb(var(--v-theme-selection));
}
.list-views__view[aria-pressed='true'] {
  border-color: #0b6e69;
  background: #0b6e69;
  color: #fff;
  font-weight: 600;
}
.list-views__view--add {
  border-style: dashed;
}
.list-views__view:disabled {
  opacity: 0.6;
  cursor: default;
}
.list-active__filter {
  min-height: 36px;
  padding: 0 8px 0 12px;
  border-color: transparent;
  border-radius: 8px;
  background: rgb(var(--v-theme-selection));
}
.list-toolbar__search {
  flex: 1 1 280px;
  min-width: 200px;
  max-width: 420px;
}
.list-filters {
  margin-bottom: 12px;
  padding: 16px;
  border: 1px solid rgb(var(--v-border-color));
  border-radius: 12px;
}
.list-filters__grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
  gap: 12px;
}
.list-filters__range {
  grid-column: span 2;
}
@media (max-width: 759.98px) {
  .list-toolbar__search {
    flex-basis: 100%;
    max-width: none;
  }
  .list-toolbar__spacer {
    display: none;
  }
  .list-filters__range {
    grid-column: auto;
  }
  .list-views {
    flex-wrap: nowrap;
    padding: 4px;
    margin-inline: -4px;
    overflow-x: auto;
  }
  .list-views > * {
    flex: none;
  }
}
.list-bulk {
  padding: 6px 8px 6px 16px;
  border-radius: 8px;
  background: #0f2524;
  color: #fff;
}
.v-theme--dark .list-bulk {
  border: 1px solid #2a4644;
}
.list-bulk__count {
  font-weight: 600;
}
.list-bulk__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
}
.list-extension-columns {
  margin-top: 8px;
  padding-top: 8px;
  border-top: 1px solid rgb(var(--v-border-color));
}
.list-empty {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 12px;
  padding: 24px 8px;
}
.list-foot {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  padding: 10px 16px;
  border-top: 1px solid rgb(var(--v-border-color));
}
.list-foot__size {
  flex: 0 0 140px;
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
.resource-list :deep(tr[data-selected]) {
  background: rgb(var(--v-theme-selection));
}
/* Phones: without rows there is nothing to sort */
.resource-list--empty :deep(thead:has(.v-data-table__td-sort-select)) {
  display: none;
}
/* Phones: every row is a card */
.resource-list :deep(tbody > .v-data-table__tr--mobile) {
  display: block;
  padding: 8px 0;
  border-bottom: 1px solid rgb(var(--v-border-color));
}
.resource-list :deep(tbody > .v-data-table__tr--mobile > td) {
  grid-template-columns: minmax(96px, 2fr) 3fr;
  min-height: 32px;
}
.resource-list :deep(tbody > .v-data-table__tr--mobile > .v-data-table__td--select-row) {
  grid-template-columns: auto;
}
.resource-list :deep(.v-data-table__td-title) {
  color: rgb(var(--v-theme-muted));
  font-weight: 400;
}
</style>

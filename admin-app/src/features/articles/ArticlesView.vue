<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Articles (C3c1, preview): article overview of the Ext JS backend (module "ArticleList") with filters instead of the
// query language, search, sorting, page size, chosen columns and deleting. Editing opens the classic article module.
// C3c12: filter builder with templates and mass editing of the chosen rows or all hits.
// C3c13: row editing ("editSingleArticle" of the Ext JS list) and free text fields as columns.
// Import and export of articles (CSV, XLSX): link to the import page, export of the chosen rows or all hits.
import {
  mdiCheck, mdiChevronDown, mdiClose, mdiDeleteOutline, mdiFileExportOutline, mdiFileImportOutline, mdiFilterCogOutline,
  mdiFolderRemoveOutline, mdiHistory, mdiImageOffOutline, mdiLayersOutline, mdiPencil,
  mdiPencilBoxOutline, mdiPlus, mdiTableColumn, mdiTableEdit,
} from '@mdi/js';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { ApiError, type FieldError } from '../../api/client';
import type { ArticleFilterOptions, ArticleListItem, ArticleRowSaved, CategoryOption } from '../../api/types/articles';
import {
  categoryLabel,
  displayName,
  emptyFilters,
  FLAG_FILTERS,
  formatPrice,
  infoHints,
  manufacturerFilter,
  OPTIONAL_COLUMNS,
  operatorFilters,
  type OptionalColumn,
} from './articles';
import { listConditions, massEditMenu, type MassEditRun, type MassEditSource } from './articleMassEdit';
import {
  attributeField,
  attributeText,
  cellError,
  draftFrom,
  rowChanges,
  rowField,
  rowValue,
  withArticleFields,
  type RowDraft,
  type RowField,
} from './articleRowEdit';
import ArticleAdvancedFilter from './components/ArticleAdvancedFilter.vue';
import RowEditCell from './components/RowEditCell.vue';
import MassEditDialog from './components/MassEditDialog.vue';
import MassEditRunsDialog from './components/MassEditRunsDialog.vue';
import ArticleExportDialog from './components/ArticleExportDialog.vue';
import FlagIcon from '../../components/FlagIcon.vue';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { MAX_EXTENSION_COLUMNS } from '../../extensions/listColumns';
import { allOf, countConditions, type ApiGroup } from '../../filterBuilder';
import { formatDate } from '../customers/customers';
import { findMenuItemByController } from '../../legacy';
import { useEntityLabels } from '../../composables/useEntityLabels';
import { useSessionStore } from '../../stores/session';
import { useListSettings } from '../../shellSettings';
import { useUserSettings } from '../../stores/userSettings';

const { t, locale } = useI18n();
const router = useRouter();
const session = useSessionStore();

// "Übersicht" (ArticleList) for the link above the list; the entry "Anlegen" (Article/Detail) opens one article for
// editing, its id comes from the API for every role that may read articles (editModuleId, decided 19.12.2026). A
// click on a row opens the new article page (C3c2); the pencil stays as fallback for variants, images, categories.
const classicModule = computed(() => findMenuItemByController(session.menu, 'ArticleList'));
/** Symbols of the hints next to the article name (infoHints) */
const HINT_ICONS: Record<string, string> = { noImage: mdiImageOffOutline, hasConfigurator: mdiLayersOutline, noCategory: mdiFolderRemoveOutline };

// chosen columns and free text fields, stored for the user (C3c13)
const settings = useUserSettings<{ columns: string[]; attributeColumns: string[] }>('nuevo5.articles', { columns: [], attributeColumns: [] });
const chosenColumns = computed<OptionalColumn[]>({
  get: () => OPTIONAL_COLUMNS.filter((key) => settings.value.value.columns.includes(key)),
  set: (columns) => settings.update({ columns }),
});
// free text fields that are no longer shown in the backend are left out (shownAttributes)
const chosenAttributes = computed<string[]>({
  get: () => settings.value.value.attributeColumns,
  set: (attributeColumns) => settings.update({ attributeColumns }),
});

// "?manufacturer=5": link from the page of a manufacturer; "?lowStock=1": link from the start page, counted by variant
const { manufacturer, lowStock } = useRoute().query;
const filterState = ref({ ...emptyFilters(), supplierId: manufacturerFilter(manufacturer), ...(lowStock === '1' ? { showVariants: true, flags: { belowStockMin: true } } : {}) });
/** Text of a filled filter field for its chip */
function filterLabel(path: string, value: unknown): string {
  if (path === 'showVariants') {
    return t('articles.showVariants');
  }
  const key = path.replace('flags.', '');
  const label = { supplierId: 'supplier', taxId: 'tax', categoryId: 'category' }[key] ?? key;
  const name = (list: ReadonlyArray<{ id?: number; key?: string; name: string }>, item: unknown): string => list.find((entry) => entry.id === item || entry.key === item)?.name ?? String(item);
  let text = String(value);
  if (typeof value === 'boolean') {
    text = value ? t('articles.yes') : t('articles.no');
  } else if (key === 'supplierId') {
    text = name(options.value.suppliers, value);
  } else if (key === 'taxId') {
    text = name(options.value.taxes, value);
  } else if (key === 'categoryId' && chosenCategory.value !== null && chosenCategory.value.id === value) {
    text = categoryLabel(chosenCategory.value);
  } else if (Array.isArray(value)) {
    text = value.map((item) => name(options.value.customerGroups, item)).join(', ');
  } else if (key === 'addedFrom' || key === 'addedTo') {
    text = formatDate(text, locale.value);
  }

  return `${t(`articles.${label}`)}: ${text}`;
}

// Default columns of the Ext JS list (DqlHelper::getDefaultColumns), then the chosen ones, info and edit
const columns = computed(() => [
  { key: 'number', title: t('articles.number') },
  { key: 'name', title: t('articles.name') },
  { key: 'supplier', title: t('articles.supplier') },
  { key: 'active', title: t('articles.active') },
  ...(filterState.value.showVariants ? [{ key: 'variantActive', title: t('articles.variantActive') }] : []),
  { key: 'price', title: t('articles.price'), align: 'end' as const },
  { key: 'tax', title: t('articles.tax') },
  { key: 'inStock', title: t('articles.inStock'), align: 'end' as const },
  ...OPTIONAL_COLUMNS.filter((key) => chosenColumns.value.includes(key)).map((key) => ({
    key,
    title: t(`articles.${key}`),
    ...(['id', 'pseudoPrice', 'stockMin'].includes(key) ? { align: 'end' as const } : {}),
  })),
  ...shownAttributes.value.map((column) => ({
    key: column.name,
    title: column.label,
    ...(['integer', 'float'].includes(column.type) ? { align: 'end' as const } : {}),
  })),
  // buttons only: nothing to export (ListExportButton)
  { key: 'actions', title: t('articles.actions'), align: 'end' as const, exportColumns: [] },
]);

const flagChoices = computed(() => [
  { title: t('articles.all'), value: null },
  { title: t('articles.yes'), value: true },
  { title: t('articles.no'), value: false },
]);

const options = ref<ArticleFilterOptions>({ suppliers: [], taxes: [], customerGroups: [], editModuleId: null, attributeColumns: [], canEditRows: false, canMassEdit: false, canManageRuns: false });
const attributesLoaded = ref(false);
const listSettings = useListSettings();
onMounted(async () => {
  // The list asks for both as soon as it is drawn
  session.api().readAhead('/articles/schema');
  void listSettings.load();
  try {
    [options.value] = await Promise.all([session.api().get<ArticleFilterOptions>('/articles/filter-options'), settings.load()]);
  } catch {
    // the list shows its own error if the user may not read the article overview
  } finally {
    attributesLoaded.value = true;
  }
});
const shownAttributes = computed(() => (options.value.attributeColumns ?? []).filter((column) => chosenAttributes.value.includes(column.name)));

// Category filter: search by name, as the category tree of the Ext JS module could not be searched
// Vuetify may set the search to null when it is cleared
const categorySearch = ref('');
const categories = ref<CategoryOption[]>([]);
const chosenCategory = ref<CategoryOption | null>(null);
const searchingCategories = ref(false);
let categoryTimer: ReturnType<typeof setTimeout> | undefined;
let categoryRequest = 0;
watch(categorySearch, (value) => {
  clearTimeout(categoryTimer);
  const text = (value ?? '').trim();
  if (text.length < 2 || (chosenCategory.value !== null && text === categoryLabel(chosenCategory.value))) {
    return;
  }
  categoryTimer = setTimeout(async () => {
    const current = ++categoryRequest;
    searchingCategories.value = true;
    try {
      const result = await session.api().get<{ items: CategoryOption[] }>(`/articles/category-options?q=${encodeURIComponent(text.slice(0, 100))}`);
      if (current === categoryRequest) {
        categories.value = chosenCategory.value !== null && !result.items.some((item) => item.id === chosenCategory.value?.id)
          ? [chosenCategory.value, ...result.items]
          : result.items;
      }
    } catch {
      if (current === categoryRequest) {
        categories.value = chosenCategory.value !== null ? [chosenCategory.value] : [];
      }
    } finally {
      if (current === categoryRequest) {
        searchingCategories.value = false;
      }
    }
  }, 300);
});
function chooseCategory(category: CategoryOption | null): void {
  chosenCategory.value = category;
  filterState.value = { ...filterState.value, categoryId: category?.id ?? null };
}
// a removed filter or a saved view changes only the id
const entityLabels = useEntityLabels();
watch(() => filterState.value.categoryId, async (id) => {
  if (id === (chosenCategory.value?.id ?? null)) {
    return;
  }
  chosenCategory.value = null;
  categories.value = [];
  if (id !== null) {
    const found = await entityLabels.resolve('category', 'id', [id]).then(({ items }) => items.get(id), () => undefined);
    if (filterState.value.categoryId === id) {
      chosenCategory.value = { id, name: found?.label ?? `#${id}`, path: [], active: found?.active !== false };
      categories.value = [chosenCategory.value];
    }
  }
});

const list = ref<{ reload: () => Promise<void>; patchItems: (update: (item: Record<string, unknown>) => Record<string, unknown>) => void; search: string; total: number } | null>(null);
const selected = ref<unknown[]>([]);
const confirmDelete = ref(false);
// Kept while the dialog closes, so its text does not jump to 0 after the list reloads.
const confirmCount = ref(0);
const deleting = ref(false);
const message = ref<{ type: 'success' | 'warning'; text: string } | null>(null);

async function deleteSelected(): Promise<void> {
  deleting.value = true;
  message.value = null;
  try {
    const result = await session.api().post<{ deletedArticles: number[]; deletedVariants: number[]; notFound: number[] }>('/articles/delete', { variantIds: selected.value });
    const counts = { articles: result.deletedArticles.length, variants: result.deletedVariants.length };
    message.value = result.notFound.length === 0
      ? { type: 'success', text: t('articles.deleted', counts) }
      : { type: 'warning', text: t('articles.deletedPartly', { ...counts, missing: result.notFound.length }) };
    await list.value?.reload();
  } catch (e) {
    message.value = { type: 'warning', text: e instanceof ApiError && e.problem.status === 403 ? t('articles.deleteForbidden') : t('articles.deleteFailed') };
  } finally {
    deleting.value = false;
    confirmDelete.value = false;
  }
}

// Filter builder (C3c12): conditions in addition to the filter panel and the search, as query parameter "conditions"
const showAdvanced = ref(false);
const advancedConditions = ref<ApiGroup | null>(null);
const advancedCount = computed(() => (advancedConditions.value === null ? 0 : countConditions(advancedConditions.value)));
// The list waits for the free text fields, so that the chosen ones are not loaded twice
const extraQuery = computed(() => {
  const query: Record<string, string> = {};
  if (advancedConditions.value !== null) {
    query.conditions = JSON.stringify(advancedConditions.value);
  }
  if (shownAttributes.value.length > 0) {
    query.attributes = shownAttributes.value.map((column) => column.name).join(',');
  }
  return Object.keys(query).length > 0 ? query : undefined;
});

// Mass editing (C3c12): the chosen rows, or all hits of filter panel, search and filter builder
const massOpen = ref(false);
const runsOpen = ref(false);
const massSource = ref<MassEditSource | null>(null);
const massLabel = ref('');
const resumeRun = ref<MassEditRun | null>(null);
function editSelected(): void {
  massSource.value = { variantIds: selected.value.filter((id): id is number => typeof id === 'number') };
  massLabel.value = t('massEdit.selection', selected.value.length);
  resumeRun.value = null;
  massOpen.value = true;
}
function editAll(): void {
  const listed = listConditions(filterState.value, list.value?.search ?? '');
  massSource.value = {
    conditions: allOf(listed.conditions, advancedConditions.value) ?? { match: 'all', conditions: [] },
    mainVariantsOnly: listed.mainVariantsOnly,
  };
  massLabel.value = t('massEdit.allHits', { count: list.value?.total ?? 0 });
  resumeRun.value = null;
  massOpen.value = true;
}
function resume(run: MassEditRun): void {
  massSource.value = null;
  massLabel.value = '';
  resumeRun.value = run;
  massOpen.value = true;
}

// Export (CSV, XLSX): the chosen rows or all hits, like the mass editing
const exportOpen = ref(false);
const exportSource = ref<MassEditSource | null>(null);
const exportLabel = ref('');
function exportSelected(): void {
  exportSource.value = { variantIds: selected.value.filter((id): id is number => typeof id === 'number') };
  exportLabel.value = t('massEdit.selection', selected.value.length);
  exportOpen.value = true;
}
function exportAll(): void {
  const listed = listConditions(filterState.value, list.value?.search ?? '');
  exportSource.value = {
    conditions: allOf(listed.conditions, advancedConditions.value) ?? { match: 'all', conditions: [] },
    mainVariantsOnly: listed.mainVariantsOnly,
  };
  exportLabel.value = t('massEdit.allHits', { count: list.value?.total ?? 0 });
  exportOpen.value = true;
}

// Row editing (C3c13): the visible columns that can be edited, as the row editor of the Ext JS list
const editableFields = computed<RowField[]>(() => [
  ...columns.value.map((column) => rowField(column.key)).filter((field): field is RowField => field !== undefined),
  ...shownAttributes.value.map(attributeField).filter((field): field is RowField => field !== null),
]);
const editableKeys = computed(() => new Set(editableFields.value.map((field) => field.key)));
const editing = ref<{ row: ArticleListItem; draft: RowDraft } | null>(null);
const rowErrors = ref<FieldError[]>([]);
const rowSaving = ref(false);
const rowConflict = ref(false);
const rowMessage = ref<{ type: 'error' | 'warning'; text: string } | null>(null);
// Read by screen readers after saving, discarding or failing (aria-live)
const announcement = ref('');

function columnTitle(key: string): string {
  return columns.value.find((column) => column.key === key)?.title ?? key;
}
function inputId(key: string): string {
  return `article-row-edit-${key.replace(/[^A-Za-z0-9_-]/g, '-')}`;
}
function editButtonId(id: number): string {
  return `article-row-edit-button-${id}`;
}
function focusLater(id: string): void {
  void nextTick(() => document.getElementById(id)?.focus());
}

function startEditing(row: ArticleListItem): void {
  // As the Ext JS row editor (autoCancel): opening another row discards the open one
  editing.value = { row, draft: draftFrom(row, editableFields.value, locale.value) };
  rowErrors.value = [];
  rowConflict.value = false;
  rowMessage.value = null;
  announcement.value = t('rowEdit.hint', { number: row.number });
  const first = editableFields.value[0];
  if (first !== undefined) {
    focusLater(inputId(first.key));
  }
}
function cancelEditing(): void {
  const row = editing.value?.row;
  editing.value = null;
  rowErrors.value = [];
  rowConflict.value = false;
  rowMessage.value = null;
  if (row !== undefined) {
    announcement.value = t('rowEdit.cancelled', { number: row.number });
    focusLater(editButtonId(row.id));
  }
}
async function saveRow(force = false): Promise<void> {
  const current = editing.value;
  if (current === null || rowSaving.value) {
    return;
  }
  const { values, errors } = rowChanges(current.row, current.draft, editableFields.value);
  rowErrors.value = errors;
  rowMessage.value = null;
  if (errors.length > 0) {
    announcement.value = t('rowEdit.invalid');
    focusLater(inputId(errors[0]?.field ?? ''));
    return;
  }
  if (Object.keys(values).length === 0) {
    editing.value = null;
    announcement.value = t('rowEdit.unchanged', { number: current.row.number });
    focusLater(editButtonId(current.row.id));
    return;
  }
  rowSaving.value = true;
  try {
    const result = await session.api().put<ArticleRowSaved>(`/articles/rows/${current.row.id}`, { changed: current.row.changed, values, ...(force ? { force: true } : {}) });
    editing.value = null;
    rowConflict.value = false;
    const saved = result.row;
    if (saved !== null) {
      // As the Ext JS list: if "active" of the article changed while variants are shown, all rows are loaded again
      if ('active' in values && filterState.value.showVariants) {
        await list.value?.reload();
      } else {
        list.value?.patchItems((item) => withArticleFields(item as unknown as ArticleListItem, saved) as unknown as Record<string, unknown>);
      }
    }
    const text = t(result.saved ? 'rowEdit.saved' : 'rowEdit.unchanged', { number: saved?.number ?? current.row.number });
    announcement.value = result.warnings.length > 0 ? `${text} ${t('rowEdit.warnings')}` : text;
    if (result.warnings.length > 0) {
      rowMessage.value = { type: 'warning', text: t('rowEdit.warnings') };
    }
    focusLater(editButtonId(current.row.id));
  } catch (e) {
    if (e instanceof ApiError && e.problem.status === 409 && e.problem.code === 'changed') {
      rowConflict.value = true;
      announcement.value = t('rowEdit.conflict');
    } else if (e instanceof ApiError && e.problem.status === 422 && e.problem.errors) {
      rowErrors.value = e.problem.errors;
      const shown = e.problem.errors.find((error) => editableKeys.value.has(error.field));
      rowMessage.value = shown ? null : { type: 'error', text: t('rowEdit.failed') };
      announcement.value = t('rowEdit.invalid');
      if (shown) {
        focusLater(inputId(shown.field));
      }
    } else {
      const text = e instanceof ApiError && e.problem.status === 403 ? t('rowEdit.forbidden') : e instanceof ApiError && e.problem.status === 404 ? t('rowEdit.notFound') : t('rowEdit.failed');
      rowMessage.value = { type: 'error', text };
      announcement.value = text;
    }
  } finally {
    rowSaving.value = false;
  }
}
async function reloadAfterConflict(): Promise<void> {
  editing.value = null;
  rowConflict.value = false;
  rowErrors.value = [];
  await list.value?.reload();
}
function setDraft(key: string, value: string | boolean): void {
  if (editing.value !== null) {
    editing.value.draft[key] = value;
  }
}
function errorOf(key: string): string | null {
  return cellError(rowErrors.value, key);
}

/** Opens the article page of the row's article (variants open their article, as in the Ext JS list). */
function openArticle(row: Record<string, unknown>): void {
  if (editing.value !== null && editing.value.row.id === article(row).id) {
    return;
  }
  void router.push({ name: 'article', params: { id: String(article(row).articleId) } });
}

function article(row: Record<string, unknown>): ArticleListItem {
  return row as unknown as ArticleListItem;
}
</script>

<template>
  <div class="pa-4">
    <PageHeader
      :title="t('articles.heading')"
      :subtitle="t('articles.intro')"
      preview
      :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
      :classic-label="t('articles.classic')"
    >
      <template #actions>
        <v-btn color="primary" variant="flat" :prepend-icon="mdiPlus" :to="{ name: 'article-new' }">{{ t('articles.create') }}</v-btn>
        <v-menu location="bottom end">
          <template #activator="{ props }">
            <v-btn v-bind="props" variant="outlined" :append-icon="mdiChevronDown">{{ t('articles.more') }}</v-btn>
          </template>
          <v-list density="compact" :aria-label="t('articles.more')">
            <!-- An entry with an address has the role "link", which a list may only contain inside a list item -->
            <div role="listitem">
              <v-list-item :prepend-icon="mdiFileImportOutline" :title="t('importExport.export.import')" :to="{ name: 'article-import' }" />
            </div>
            <v-list-item :prepend-icon="mdiFileExportOutline" :title="t('importExport.export.all')" @click="exportAll" />
            <template v-if="massEditMenu(options).menu">
              <v-divider class="my-1" aria-hidden="true" />
              <v-list-item v-if="massEditMenu(options).edit" :prepend-icon="mdiTableEdit" :title="t('massEdit.editAll')" @click="editAll" />
              <v-list-item :prepend-icon="mdiHistory" :title="t('articles.runs')" @click="runsOpen = true" />
            </template>
          </v-list>
        </v-menu>
      </template>
    </PageHeader>

    <v-alert v-if="message" :type="message.type" variant="tonal" class="mb-2" role="status" closable @click:close="message = null">{{ message.text }}</v-alert>
    <v-alert v-if="rowMessage" :type="rowMessage.type" variant="tonal" class="mb-2" closable @click:close="rowMessage = null">{{ rowMessage.text }}</v-alert>
    <v-alert v-if="rowConflict" type="warning" variant="tonal" class="mb-2">
      {{ t('rowEdit.conflict') }}
      <template #append>
        <div class="d-flex flex-wrap ga-2">
          <v-btn variant="text" @click="reloadAfterConflict">{{ t('rowEdit.reload') }}</v-btn>
          <v-btn color="warning" variant="tonal" :loading="rowSaving" @click="saveRow(true)">{{ t('rowEdit.overwrite') }}</v-btn>
        </div>
      </template>
    </v-alert>
    <div class="d-sr-only" role="status" aria-live="polite" aria-atomic="true">{{ announcement }}</div>

    <ResourceList
      v-if="attributesLoaded"
      ref="list"
      v-model:selected="selected"
      resource="/articles"
      item-key="id"
      extensions="articles"
      record-key="articleId"
      :columns="columns"
      exportable
      :column-chooser="false"
      v-model:panel="filterState"
      :panel-empty="emptyFilters()"
      :panel-conditions="operatorFilters"
      :panel-label="filterLabel"
      :view-blocked="advancedCount > 0"
      :extra-query="extraQuery"
      :editing-key="editing?.row.id"
      :search-label="t('articles.search')"
      selectable
      clickable
      @select="openArticle"
    >
      <template #toolbar>
        <v-btn
          :prepend-icon="mdiFilterCogOutline"
          :variant="advancedCount > 0 ? 'tonal' : 'outlined'"
          :color="advancedCount > 0 ? 'primary' : undefined"
          :aria-expanded="showAdvanced"
          aria-controls="article-advanced-filter"
          @click="showAdvanced = !showAdvanced"
        >
          {{ advancedCount > 0 ? t('massEdit.advancedActive', { count: advancedCount }) : t('massEdit.advanced') }}
        </v-btn>
      </template>
      <template #toolbar-end="{ extensionColumns, toggleExtensionColumn }">
        <v-switch v-model="filterState.showVariants" :label="t('articles.showVariants')" color="primary" density="compact" hide-details class="flex-grow-0 mr-2" />
        <v-menu :close-on-content-click="false" location="bottom end">
          <template #activator="{ props }">
            <v-btn v-bind="props" :prepend-icon="mdiTableColumn" variant="outlined">{{ t('articles.columns') }}</v-btn>
          </template>
          <v-list density="compact" :aria-label="t('articles.columns')" max-height="60vh">
            <v-list-item v-for="key in OPTIONAL_COLUMNS" :key="key">
              <v-checkbox v-model="chosenColumns" :value="key" :label="t(`articles.${key}`)" density="compact" hide-details />
            </v-list-item>
            <v-list-subheader>{{ t('rowEdit.attributeColumns') }}</v-list-subheader>
            <v-list-item v-if="(options.attributeColumns ?? []).length === 0" :subtitle="t('rowEdit.noAttributeColumns')" />
            <v-list-item v-for="column in options.attributeColumns ?? []" :key="column.name">
              <v-checkbox
                v-model="chosenAttributes"
                :value="column.name"
                :label="column.label"
                :disabled="chosenAttributes.length >= 30 && !chosenAttributes.includes(column.name)"
                density="compact"
                hide-details
              />
            </v-list-item>
            <template v-if="extensionColumns.length > 0">
              <v-list-subheader>{{ t('extensions.list.columns') }}</v-list-subheader>
              <v-list-item v-for="column in extensionColumns" :key="column.key">
                <v-checkbox :model-value="column.shown" :label="column.title" :disabled="column.disabled" density="compact" hide-details @update:model-value="toggleExtensionColumn(column.key)" />
              </v-list-item>
              <v-list-item v-if="extensionColumns.some((column) => column.disabled)" :subtitle="t('extensions.list.columnsLimit', { max: MAX_EXTENSION_COLUMNS })" />
            </template>
          </v-list>
        </v-menu>
      </template>
      <template #filters>
          <div class="filter-grid">
            <v-autocomplete v-model="filterState.supplierId" :items="options.suppliers" item-title="name" item-value="id" :label="t('articles.supplier')" hide-details clearable />
            <v-autocomplete
              v-model:search="categorySearch"
              :model-value="chosenCategory"
              :items="categories"
              :item-title="categoryLabel"
              item-value="id"
              return-object
              no-filter
              clearable
              :loading="searchingCategories"
              :label="t('articles.category')"
              :no-data-text="(categorySearch ?? '').trim().length < 2 ? t('articles.categorySearch') : t('articles.noCategories')"
              hide-details
              @update:model-value="chooseCategory($event as CategoryOption | null)"
            >
              <template #item="{ props: itemProps, item }">
                <v-list-item v-bind="itemProps" :title="categoryLabel(item)" :subtitle="item.active ? undefined : t('articles.inactive')" />
              </template>
            </v-autocomplete>
            <v-select v-model="filterState.taxId" :items="options.taxes" item-title="name" item-value="id" :label="t('articles.tax')" hide-details clearable />
            <v-select v-model="filterState.priceGroups" :items="options.customerGroups" item-title="name" item-value="key" :label="t('articles.priceGroups')" multiple chips closable-chips hide-details clearable />
            <v-text-field v-model="filterState.inStockMax" :label="t('articles.inStockMax')" inputmode="numeric" maxlength="10" hide-details clearable />
            <v-text-field v-model="filterState.ean" :label="t('articles.ean')" maxlength="255" hide-details clearable />
            <v-text-field v-model="filterState.supplierNumber" :label="t('articles.supplierNumber')" maxlength="255" hide-details clearable />
            <v-text-field v-model="filterState.addedFrom" type="date" :label="t('articles.addedFrom')" hide-details />
            <v-text-field v-model="filterState.addedTo" type="date" :label="t('articles.addedTo')" hide-details />
            <v-select
              v-for="key in FLAG_FILTERS"
              :key="key"
              :model-value="filterState.flags[key] ?? null"
              :items="flagChoices"
              :label="t(`articles.${key}`)"
              hide-details
              @update:model-value="filterState.flags = { ...filterState.flags, [key]: $event }"
            />
          </div>
      </template>
      <template #below-toolbar>
        <div v-show="showAdvanced" id="article-advanced-filter">
          <ArticleAdvancedFilter :options="options" @apply="advancedConditions = $event" />
        </div>
      </template>
      <template #bulk>
        <v-btn v-if="massEditMenu(options).edit" variant="tonal" color="primary" size="small" :prepend-icon="mdiTableEdit" @click="editSelected">{{ t('articles.bulkEdit') }}</v-btn>
        <v-btn variant="tonal" color="primary" size="small" :prepend-icon="mdiFileExportOutline" @click="exportSelected">{{ t('articles.bulkExport') }}</v-btn>
        <v-btn variant="tonal" color="error" size="small" :prepend-icon="mdiDeleteOutline" @click="confirmCount = selected.length; confirmDelete = true">{{ t('articles.delete') }}</v-btn>
      </template>
      <template v-for="field in editableFields" :key="field.key" #[`edit.${field.key}`]>
        <RowEditCell
          v-if="editing"
          :model-value="editing.draft[field.key] ?? ''"
          @update:model-value="setDraft(field.key, $event)"
          :field="field"
          :label="field.key === 'name' ? t('articles.name') : columnTitle(field.key)"
          :input-id="inputId(field.key)"
          :error="errorOf(field.key)"
          :disabled="rowSaving"
          @save="saveRow()"
          @cancel="cancelEditing"
        />
      </template>
      <template v-for="column in shownAttributes" :key="column.name" #[`item.${column.name}`]="{ item }">
        {{ attributeText(rowValue(article(item), column.name), column, t('articles.yes'), t('articles.no'), locale) }}
      </template>
      <template #item.name="{ item }">
        <span class="article-name">
          <router-link :to="{ name: 'article', params: { id: String(article(item).articleId) } }" class="row-link" @click.stop>{{ displayName(article(item)) }}</router-link>
          <!-- Hints of the former column "Info" as small symbols with text for screen readers -->
          <span v-for="hint in infoHints(article(item))" :key="hint" class="article-hint" :class="{ 'article-hint--warn': hint !== 'hasConfigurator' }" :title="t(`articles.${hint}`)">
            <v-icon :icon="HINT_ICONS[hint]" size="16" />
            <span class="d-sr-only">{{ t(`articles.${hint}`) }}</span>
          </span>
        </span>
      </template>
      <template #item.supplier="{ item }">{{ article(item).supplier?.name ?? '' }}</template>
      <template #item.active="{ item }"><FlagIcon :value="article(item).active" /></template>
      <template #item.variantActive="{ item }"><FlagIcon :value="article(item).variantActive" /></template>
      <template #item.price="{ item }">{{ formatPrice(article(item).price, locale) }}</template>
      <template #item.pseudoPrice="{ item }">{{ article(item).pseudoPrice === null ? '' : formatPrice(article(item).pseudoPrice, locale) }}</template>
      <template #item.tax="{ item }">{{ article(item).tax?.name ?? '' }}</template>
      <!-- Colours as in the Ext JS list; the number itself carries the information, not only the colour -->
      <template #item.inStock="{ item }">
        <span :class="article(item).inStock > 0 ? 'text-success' : 'text-error font-weight-bold'">{{ article(item).inStock }}</span>
      </template>
      <template #item.lastStock="{ item }">{{ article(item).lastStock ? t('articles.yes') : t('articles.no') }}</template>
      <template #item.highlight="{ item }">{{ article(item).highlight ? t('articles.yes') : t('articles.no') }}</template>
      <template #item.added="{ item }">{{ formatDate(article(item).added, locale) }}</template>
      <template #item.releaseDate="{ item }">{{ article(item).releaseDate ? formatDate(article(item).releaseDate, locale) : '' }}</template>
      <template #item.actions="{ item }">
        <div class="row-actions">
        <template v-if="editing?.row.id === article(item).id">
          <v-btn :icon="mdiCheck" size="small" variant="text" color="primary" :loading="rowSaving" :aria-label="t('rowEdit.save')" :title="t('rowEdit.save')" @click.stop="saveRow()" />
          <v-btn :icon="mdiClose" size="small" variant="text" :disabled="rowSaving" :aria-label="t('rowEdit.cancel')" :title="t('rowEdit.cancel')" @click.stop="cancelEditing" />
        </template>
        <v-btn
          v-else-if="options.canEditRows && editableFields.length > 0"
          :id="editButtonId(article(item).id)"
          :icon="mdiPencilBoxOutline"
          size="small"
          variant="text"
          :aria-label="t('rowEdit.editRow', { number: article(item).number })"
          :title="t('rowEdit.edit')"
          @click.stop="startEditing(article(item))"
        />
        <v-btn
          v-if="options.editModuleId"
          :icon="mdiPencil"
          size="small"
          variant="text"
          :aria-label="`${t('articles.edit')}: ${article(item).number}`"
          :title="t('articles.edit')"
          :to="{ name: 'legacy', params: { id: String(options.editModuleId) }, query: { record: String(article(item).articleId) } }"
          @click.stop
        />
        </div>
      </template>
    </ResourceList>
  </div>

  <MassEditDialog v-model="massOpen" :source="massSource" :source-label="massLabel" :options="options" :resume="resumeRun" @changed="list?.reload()" />
  <MassEditRunsDialog v-model="runsOpen" @resume="resume" />
  <ArticleExportDialog v-model="exportOpen" :source="exportSource" :source-label="exportLabel" />

  <v-dialog v-model="confirmDelete" max-width="520">
    <v-card>
      <v-card-title tag="h2">{{ t('articles.confirmTitle') }}</v-card-title>
      <v-card-text>
        <p class="mb-2">{{ t('articles.confirmText', confirmCount) }}</p>
        <p>{{ t('articles.confirmMain') }}</p>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn :disabled="deleting" @click="confirmDelete = false">{{ t('articles.cancel') }}</v-btn>
        <v-btn color="error" :loading="deleting" @click="deleteSelected">{{ t('articles.delete') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.article-name {
  display: inline-flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 2px 6px;
}
.article-hint {
  display: inline-flex;
  color: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
}
.article-hint--warn {
  color: rgb(var(--v-theme-warning));
}
.row-actions {
  display: inline-flex;
  justify-content: flex-end;
  flex-wrap: nowrap;
}
.filter-grid {
  display: grid;
  gap: 16px;
  grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
}
</style>

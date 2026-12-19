<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Articles (C3c1, preview): article overview of the Ext JS backend (module "ArticleList") with filters instead of the
// query language, search, sorting, page size, chosen columns and deleting. Editing opens the classic article module.
// C3c12: filter builder with templates and mass editing of the chosen rows or all hits.
import { mdiFilterCogOutline, mdiFilterVariant, mdiHistory, mdiPencil, mdiPlus, mdiTableColumn, mdiTableEdit } from '@mdi/js';
import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../api/client';
import type { ArticleFilterOptions, ArticleListItem, CategoryOption } from '../api/types';
import {
  categoryLabel,
  COLUMNS_STORAGE_KEY,
  countFilters,
  displayName,
  emptyFilters,
  FLAG_FILTERS,
  formatPrice,
  infoHints,
  OPTIONAL_COLUMNS,
  operatorFilters,
  parseColumns,
  type OptionalColumn,
} from '../articles';
import { listConditions, type MassEditRun, type MassEditSource } from '../articleMassEdit';
import ArticleAdvancedFilter from '../components/article/ArticleAdvancedFilter.vue';
import MassEditDialog from '../components/article/MassEditDialog.vue';
import MassEditRunsDialog from '../components/article/MassEditRunsDialog.vue';
import ResourceList from '../components/ResourceList.vue';
import { allOf, countConditions, type ApiGroup } from '../filterBuilder';
import { formatDate } from '../customers';
import ShellLayout from '../layouts/ShellLayout.vue';
import { findMenuItemByController } from '../legacy';
import { useSessionStore } from '../stores/session';

const { t, locale } = useI18n();
const router = useRouter();
const session = useSessionStore();

// "Übersicht" (ArticleList) for the link above the list; the entry "Anlegen" (Article/Detail) opens one article for
// editing, its id comes from the API for every role that may read articles (editModuleId, decided 19.12.2026). A
// click on a row opens the new article page (C3c2); the pencil stays as fallback for variants, images, categories.
const classicModule = computed(() => findMenuItemByController(session.menu, 'ArticleList'));

const chosenColumns = ref<OptionalColumn[]>(parseColumns(readStorage()));
watch(chosenColumns, (value) => {
  try {
    window.localStorage.setItem(COLUMNS_STORAGE_KEY, JSON.stringify(value));
  } catch {
    // storage not available: the choice lasts until the page is left
  }
});
function readStorage(): string | null {
  try {
    return window.localStorage.getItem(COLUMNS_STORAGE_KEY);
  } catch {
    return null;
  }
}

const filterState = ref(emptyFilters());
const applied = ref(operatorFilters(filterState.value));
const filterCount = computed(() => countFilters(filterState.value));
let filterTimer: ReturnType<typeof setTimeout> | undefined;
watch(filterState, () => {
  clearTimeout(filterTimer);
  filterTimer = setTimeout(() => (applied.value = operatorFilters(filterState.value)), 300);
}, { deep: true });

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
  { key: 'info', title: t('articles.info') },
  { key: 'actions', title: '' },
]);

const flagChoices = computed(() => [
  { title: t('articles.all'), value: null },
  { title: t('articles.yes'), value: true },
  { title: t('articles.no'), value: false },
]);

const options = ref<ArticleFilterOptions>({ suppliers: [], taxes: [], customerGroups: [], editModuleId: null });
onMounted(async () => {
  try {
    options.value = await session.api().get<ArticleFilterOptions>('/articles/filter-options');
  } catch {
    // the list shows its own error if the user may not read the article overview
  }
});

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
function resetFilters(): void {
  chosenCategory.value = null;
  categories.value = [];
  filterState.value = { ...emptyFilters(), showVariants: filterState.value.showVariants };
}

const showFilters = ref(false);
const list = ref<{ reload: () => Promise<void>; search: string; total: number } | null>(null);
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
const extraQuery = computed(() => (advancedConditions.value === null ? undefined : { conditions: JSON.stringify(advancedConditions.value) }));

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

/** Opens the article page of the row's article (variants open their article, as in the Ext JS list). */
function openArticle(row: Record<string, unknown>): void {
  void router.push({ name: 'article', params: { id: String(article(row).articleId) } });
}

function article(row: Record<string, unknown>): ArticleListItem {
  return row as unknown as ArticleListItem;
}
</script>

<template>
  <ShellLayout fluid>
    <div class="pa-4">
      <h1 class="text-h4 mb-2">{{ t('articles.heading') }} <v-chip size="small" color="primary" variant="tonal">{{ t('articles.preview') }}</v-chip></h1>
      <p class="mb-4">
        {{ t('articles.intro') }}
        <router-link v-if="classicModule" :to="{ name: 'legacy', params: { id: String(classicModule.id) } }">{{ t('articles.classic') }}</router-link>
      </p>

      <div class="d-flex flex-wrap align-center ga-2 mb-2">
        <v-btn :prepend-icon="mdiFilterVariant" variant="tonal" :aria-expanded="showFilters" aria-controls="article-filters" @click="showFilters = !showFilters">
          {{ filterCount > 0 ? t('articles.filtersActive', { count: filterCount }) : t('articles.filters') }}
        </v-btn>
        <v-btn :prepend-icon="mdiFilterCogOutline" variant="tonal" :aria-expanded="showAdvanced" aria-controls="article-advanced-filter" @click="showAdvanced = !showAdvanced">
          {{ advancedCount > 0 ? t('massEdit.advancedActive', { count: advancedCount }) : t('massEdit.advanced') }}
        </v-btn>
        <v-btn v-if="showFilters || filterCount > 0" variant="text" @click="resetFilters">{{ t('articles.resetFilters') }}</v-btn>
        <v-switch v-model="filterState.showVariants" :label="t('articles.showVariants')" color="primary" density="compact" hide-details class="flex-grow-0 ml-2" />
        <v-spacer />
        <v-menu :close-on-content-click="false">
          <template #activator="{ props }">
            <v-btn v-bind="props" :prepend-icon="mdiTableColumn" variant="text">{{ t('articles.columns') }}</v-btn>
          </template>
          <v-list density="compact" :aria-label="t('articles.columns')">
            <v-list-item v-for="key in OPTIONAL_COLUMNS" :key="key">
              <v-checkbox v-model="chosenColumns" :value="key" :label="t(`articles.${key}`)" density="compact" hide-details />
            </v-list-item>
          </v-list>
        </v-menu>
        <v-btn color="primary" variant="tonal" :prepend-icon="mdiPlus" :to="{ name: 'article-new' }">{{ t('articles.create') }}</v-btn>
        <v-menu>
          <template #activator="{ props }">
            <v-btn v-bind="props" :prepend-icon="mdiTableEdit" variant="tonal">{{ t('massEdit.title') }}</v-btn>
          </template>
          <v-list density="compact">
            <v-list-item :disabled="selected.length === 0" :title="t('massEdit.editSelected', { count: selected.length })" @click="editSelected" />
            <v-list-item :title="t('massEdit.editAll')" @click="editAll" />
            <v-list-item :prepend-icon="mdiHistory" :title="t('massEdit.runsButton')" @click="runsOpen = true" />
          </v-list>
        </v-menu>
        <v-btn color="error" variant="tonal" :disabled="selected.length === 0" @click="confirmCount = selected.length; confirmDelete = true">
          {{ t('articles.deleteSelected', { count: selected.length }) }}
        </v-btn>
      </div>

      <v-card v-show="showFilters" id="article-filters" variant="outlined" class="pa-4 mb-4">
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
      </v-card>

      <div v-show="showAdvanced" id="article-advanced-filter">
        <ArticleAdvancedFilter :options="options" @apply="advancedConditions = $event" />
      </div>

      <v-alert v-if="message" :type="message.type" variant="tonal" class="mb-2" role="status" closable @click:close="message = null">{{ message.text }}</v-alert>

      <ResourceList
        ref="list"
        v-model:selected="selected"
        resource="/articles"
        item-key="id"
        :columns="columns"
        :operator-filters="applied"
        :extra-query="extraQuery"
        selectable
        @select="openArticle"
      >
        <template #item.name="{ item }">
          <router-link :to="{ name: 'article', params: { id: String(article(item).articleId) } }" class="font-weight-bold" @click.stop>{{ displayName(article(item)) }}</router-link>
        </template>
        <template #item.supplier="{ item }">{{ article(item).supplier?.name ?? '' }}</template>
        <template #item.active="{ item }">
          <v-chip size="small" :color="article(item).active ? 'success' : undefined" variant="tonal">{{ article(item).active ? t('articles.yes') : t('articles.no') }}</v-chip>
        </template>
        <template #item.variantActive="{ item }">
          <v-chip size="small" :color="article(item).variantActive ? 'success' : undefined" variant="tonal">{{ article(item).variantActive ? t('articles.yes') : t('articles.no') }}</v-chip>
        </template>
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
        <template #item.info="{ item }">
          <v-chip v-for="hint in infoHints(article(item))" :key="hint" size="x-small" :color="hint === 'hasConfigurator' ? undefined : 'warning'" variant="tonal" class="mr-1 mb-1">
            {{ t(`articles.${hint}`) }}
          </v-chip>
        </template>
        <template #item.actions="{ item }">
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
        </template>
      </ResourceList>
    </div>

    <MassEditDialog v-model="massOpen" :source="massSource" :source-label="massLabel" :options="options" :resume="resumeRun" @changed="list?.reload()" />
    <MassEditRunsDialog v-model="runsOpen" @resume="resume" />

    <v-dialog v-model="confirmDelete" max-width="520">
      <v-card :title="t('articles.confirmTitle')">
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
  </ShellLayout>
</template>

<style scoped>
.filter-grid {
  display: grid;
  gap: 16px;
  grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
}
</style>

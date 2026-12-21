<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Categories of the article page (C3c4), as the tab "Kategorien" of the Ext JS article module: assigned categories,
// a category tree loaded level by level (large trees) with a search by name, and the SEO category per shop. Saved on
// its own with PUT /v1/articles/{id}/categories; the core keeps s_articles_categories_ro up to date.
import { mdiClose, mdiPlus } from '@mdi/js';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../../api/client';
import {
  addCategory, categoriesBody, categoryLabel, childCategory, removeCategory, seoChoices, setSeoCategory, treeEntry,
  type ArticleCategories, type ArticleCategory, type CategoryNode, type CategoryTreeLevel, type SeoCategory, type TreeEntry,
} from '../articleCategories';
import ArticleCategoryTree from './ArticleCategoryTree.vue';
import { useSessionStore } from '../../../stores/session';

const props = defineProps<{ articleId: number; changed: string | null }>();
const emit = defineEmits<{ saved: [changed: string | null]; reload: []; dirty: [dirty: boolean] }>();
const { t, te } = useI18n();
const session = useSessionStore();

const data = ref<ArticleCategories | null>(null);
const categories = ref<ArticleCategory[]>([]);
const seo = ref<SeoCategory[]>([]);
const original = ref('');
const roots = ref<TreeEntry[]>([]);
const rootTotal = ref(0);
const search = ref('');
const results = ref<Array<ArticleCategory & { childCount: number }> | null>(null);
const searching = ref(false);
const loading = ref(false);
const saving = ref(false);
const conflict = ref(false);
const errors = ref<Record<string, string>>({});
const message = ref<{ type: 'success' | 'error' | 'warning'; text: string } | null>(null);

const canSave = computed(() => data.value?.canSave ?? false);
const assignedIds = computed(() => new Set(categories.value.map((category) => category.id)));
const body = computed(() => categoriesBody(categories.value, seo.value));
const dirty = computed(() => data.value !== null && JSON.stringify(body.value) !== original.value);
watch(dirty, (value) => emit('dirty', value));

function apply(result: ArticleCategories): void {
  data.value = result;
  categories.value = result.categories;
  seo.value = result.seoCategories;
  original.value = JSON.stringify(categoriesBody(result.categories, result.seoCategories));
  errors.value = {};
}

function problemText(error: unknown): string {
  return error instanceof ApiError && error.problem.detail ? error.problem.detail : t('error.generic');
}

async function loadLevel(parent: TreeEntry | null, offset = 0): Promise<void> {
  const parentId = parent?.category.id ?? 1;
  if (parent) {
    parent.loading = true;
  }
  try {
    const level = await session.api().get<CategoryTreeLevel>(`/articles/category-tree?parent=${parentId}&offset=${offset}`);
    const entries = level.items.map((node: CategoryNode) => treeEntry(childCategory(node, parent?.category ?? null), node.childCount));
    if (parent) {
      parent.children = offset === 0 ? entries : [...parent.children, ...entries];
      parent.total = level.total;
    } else {
      roots.value = offset === 0 ? entries : [...roots.value, ...entries];
      rootTotal.value = level.total;
    }
  } catch (error) {
    message.value = { type: 'error', text: problemText(error) };
  } finally {
    if (parent) {
      parent.loading = false;
    }
  }
}

async function toggle(node: TreeEntry): Promise<void> {
  node.open = !node.open;
  if (node.open && node.children.length === 0 && node.childCount > 0) {
    await loadLevel(node);
  }
}

async function load(): Promise<void> {
  loading.value = true;
  message.value = null;
  conflict.value = false;
  try {
    apply(await session.api().get<ArticleCategories>(`/articles/${props.articleId}/categories`));
    if (roots.value.length === 0) {
      await loadLevel(null);
    }
  } catch {
    message.value = { type: 'error', text: t('articleCategories.loadError') };
  } finally {
    loading.value = false;
  }
}

// Search by name, for trees too large to open level by level
let searchTimer: ReturnType<typeof setTimeout> | undefined;
watch(search, (value) => {
  clearTimeout(searchTimer);
  const query = (value ?? '').trim();
  if (query.length < 2) {
    results.value = null;
    return;
  }
  searchTimer = setTimeout(async () => {
    searching.value = true;
    try {
      const found = await session.api().get<{ items: Array<ArticleCategory & { childCount: number }> }>(`/articles/category-search?q=${encodeURIComponent(query)}`);
      if (search.value.trim() === query) {
        results.value = found.items;
      }
    } catch (error) {
      message.value = { type: 'error', text: problemText(error) };
    } finally {
      searching.value = false;
    }
  }, 300);
});
onBeforeUnmount(() => clearTimeout(searchTimer));

function assign(category: ArticleCategory): void {
  categories.value = addCategory(categories.value, category);
}

function unassign(id: number): void {
  const next = removeCategory(categories.value, seo.value, id);
  categories.value = next.categories;
  seo.value = next.seo;
}

function seoValue(shopId: number): number | null {
  return seo.value.find((entry) => entry.shopId === shopId)?.categoryId ?? null;
}

function seoItems(shopId: number): Array<{ title: string; value: number | null }> {
  const shop = data.value?.shops.find((item) => item.id === shopId);
  if (!shop) {
    return [];
  }
  const items: Array<{ title: string; value: number | null }> = [{ title: t('articleCategories.seoNone'), value: null }];
  for (const category of seoChoices(categories.value, shop)) {
    items.push({ title: categoryLabel(category), value: category.id });
  }
  // A stored choice outside the shop tree stays visible, so the error can be seen and corrected
  const current = seoValue(shopId);
  const stored = categories.value.find((category) => category.id === current);
  if (stored && !items.some((item) => item.value === stored.id)) {
    items.push({ title: categoryLabel(stored), value: stored.id });
  }
  return items;
}

function shopName(id: number | null): string {
  return data.value?.shops.find((shop) => shop.id === id)?.name ?? '';
}

function errorFor(field: string): string[] {
  const code = errors.value[field];
  if (!code) {
    return [];
  }
  return [te(`articleCategories.error.${code}`) ? t(`articleCategories.error.${code}`) : te(`form.error.${code}`) ? t(`form.error.${code}`) : t('form.error.invalid')];
}

function seoError(shopId: number): string[] {
  const index = body.value.seoCategories.findIndex((entry) => entry.shopId === shopId);
  return index < 0 ? [] : [...errorFor(`seoCategories.${index}.categoryId`), ...errorFor(`seoCategories.${index}.shopId`)];
}

async function save(force = false): Promise<void> {
  saving.value = true;
  message.value = null;
  conflict.value = false;
  errors.value = {};
  try {
    const result = await session.api().put<ArticleCategories>(`/articles/${props.articleId}/categories`, {
      ...body.value,
      changed: props.changed,
      ...(force ? { force: true } : {}),
    });
    apply(result);
    emit('saved', result.changed);
    message.value = { type: 'success', text: t('articleCategories.saved') };
  } catch (error) {
    if (error instanceof ApiError && error.problem.status === 409 && error.problem.code === 'changed') {
      conflict.value = true;
    } else if (error instanceof ApiError && error.problem.status === 422 && error.problem.errors) {
      errors.value = Object.fromEntries(error.problem.errors.map((item) => [item.field, item.code]));
      message.value = { type: 'error', text: t('articleCategories.invalid') };
    } else {
      message.value = { type: 'error', text: problemText(error) };
    }
  } finally {
    saving.value = false;
  }
}

function discard(): void {
  if (data.value) {
    apply(data.value);
  }
  message.value = null;
}

watch(() => props.articleId, () => void load());
onMounted(load);
</script>

<template>
  <v-card class="mb-4">
    <v-card-item>
      <v-card-title>
        <h2 class="text-h6">{{ t('articleCategories.title') }}</h2>
      </v-card-title>
      <v-card-subtitle class="text-wrap">{{ t('articleCategories.intro') }}</v-card-subtitle>
    </v-card-item>
    <v-card-text>
      <v-progress-linear v-if="loading" indeterminate class="mb-2" />
      <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="mb-3" closable @click:close="message = null">{{ message.text }}</v-alert>
      <v-alert v-if="conflict" type="warning" variant="tonal" density="compact" class="mb-3">
        {{ t('articleCategories.conflict') }}
        <template #append>
          <v-btn variant="text" @click="emit('reload')">{{ t('articleCategories.reload') }}</v-btn>
          <v-btn variant="text" color="warning" @click="save(true)">{{ t('articleCategories.overwrite') }}</v-btn>
        </template>
      </v-alert>
      <v-alert v-if="data && !canSave" type="info" variant="tonal" density="compact" class="mb-3">{{ t('articleCategories.readOnly') }}</v-alert>

      <template v-if="data">
        <h3 class="text-subtitle-1 mb-1">{{ t('articleCategories.assigned') }}</h3>
        <p v-if="categories.length === 0" class="text-body-2 mb-3">{{ t('articleCategories.none') }}</p>
        <ul v-else class="category-list mb-3">
          <li v-for="(category, index) in categories" :key="category.id" class="d-flex align-center ga-2 py-1">
            <span class="flex-grow-1">
              <span v-if="category.path.length > 0" class="text-medium-emphasis">{{ category.path.join(' › ') }} › </span>
              <strong>{{ category.name }}</strong>
              <span v-if="!category.active" class="text-caption ms-1">({{ t('articleCategories.inactive') }})</span>
              <span v-if="category.blog" class="text-caption ms-1">({{ t('articleCategories.blog') }})</span>
              <span v-if="errorFor(`categories.${index}`).length > 0" class="text-error text-caption d-block" role="alert">{{ errorFor(`categories.${index}`)[0] }}</span>
            </span>
            <v-btn v-if="canSave" :icon="mdiClose" variant="text" size="small" :aria-label="t('articleCategories.remove', { name: categoryLabel(category) })" @click="unassign(category.id)" />
          </li>
        </ul>

        <template v-if="canSave">
          <h3 class="text-subtitle-1 mb-1">{{ t('articleCategories.add') }}</h3>
          <v-text-field
            v-model="search"
            :label="t('articleCategories.search')"
            :hint="t('articleCategories.searchHint')"
            :loading="searching"
            clearable
            density="compact"
            autocomplete="off"
          />
          <section v-if="results !== null" class="mb-3" aria-live="polite">
            <h4 class="text-subtitle-2">{{ t('articleCategories.searchResults') }}</h4>
            <p v-if="results.length === 0" class="text-body-2">{{ t('articleCategories.noResults') }}</p>
            <ul v-else class="category-list">
              <li v-for="result in results" :key="result.id" class="d-flex align-center ga-2 py-1">
                <span class="flex-grow-1">{{ categoryLabel(result) }}</span>
                <span v-if="assignedIds.has(result.id)" class="text-caption">{{ t('articleCategories.isAssigned') }}</span>
                <v-btn v-else variant="tonal" size="small" :prepend-icon="mdiPlus" :aria-label="t('articleCategories.assignNamed', { name: categoryLabel(result) })" @click="assign(result)">
                  {{ t('articleCategories.assign') }}
                </v-btn>
              </li>
            </ul>
          </section>

          <details class="mb-3" open>
            <summary class="text-subtitle-2 mb-1">{{ t('articleCategories.tree') }}</summary>
            <ArticleCategoryTree
              :entries="roots"
              :total="rootTotal"
              :parent="null"
              :assigned="assignedIds"
              :can-assign="canSave"
              @toggle="toggle"
              @assign="assign"
              @more="(parent) => loadLevel(parent, parent ? parent.children.length : roots.length)"
            />
          </details>
        </template>

        <h3 class="text-subtitle-1 mb-1">{{ t('articleCategories.seo') }}</h3>
        <p class="text-body-2 mb-2">{{ t('articleCategories.seoIntro') }}</p>
        <v-row density="compact">
          <v-col v-for="shop in data.shops" :key="shop.id" cols="12" md="6">
            <v-select
              :model-value="seoValue(shop.id)"
              :items="seoItems(shop.id)"
              :label="t('articleCategories.seoShop', { shop: shop.name })"
              :hint="shop.mainId !== null ? t('articleCategories.languageShop', { shop: shopName(shop.mainId) }) : seoItems(shop.id).length <= 1 ? t('articleCategories.seoNoChoice') : undefined"
              persistent-hint
              density="compact"
              :readonly="!canSave"
              :error-messages="seoError(shop.id)"
              @update:model-value="seo = setSeoCategory(seo, shop.id, $event)"
            />
          </v-col>
        </v-row>

        <div v-if="canSave" class="d-flex align-center flex-wrap ga-2 mt-3">
          <span v-if="dirty" class="text-body-2 text-warning">{{ t('articleCategories.unsaved') }}</span>
          <v-spacer />
          <v-btn variant="text" :disabled="!dirty || saving" @click="discard">{{ t('articleCategories.discard') }}</v-btn>
          <v-btn color="primary" :loading="saving" :disabled="!dirty" @click="save()">{{ t('articleCategories.save') }}</v-btn>
        </div>
      </template>
    </v-card-text>
  </v-card>
</template>

<style scoped>
.category-list {
  list-style: none;
  padding-left: 0;
}
</style>

<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Blog articles with the tree of the blog categories: find, copy and delete several (docs/backend/blog.md).
import { mdiContentCopy, mdiDeleteOutline } from '@mdi/js';
import { computed, ref, shallowRef } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { BlogArticle, BlogArticleListItem, BlogFormOptions } from '../../api/types/blog';
import ResourceList from '../../components/ResourceList.vue';
import TreeView from '../../components/TreeView.vue';
import { useConfirm } from '../../composables/confirm';
import { useDelete } from '../../composables/useDelete';
import { problemKey } from '../../composables/useSave';
import { shopTitle, useShops } from '../../composables/useShops';
import type { ListFilter } from '../../lists';
import { useSessionStore } from '../../stores/session';
import { chunks, sendParts } from '../manufacturers/manufacturers';
import { blogStatus, categoryLoader, copyTitle } from './blog';
import BlogHeader from './BlogHeader.vue';

const { t } = useI18n();
const router = useRouter();
const session = useSessionStore();
const ask = useConfirm();
const { shops } = useShops();

const list = ref<{ reload: () => Promise<void> } | null>(null);
const selected = ref<unknown[]>([]);
const names = new Map<number, string>();
const busy = ref(false);
const message = ref<{ type: 'success' | 'warning' | 'error'; text: string } | null>(null);

// Categories: one request for all levels of the tree

const options = shallowRef<BlogFormOptions | null>(null);
let loading: Promise<BlogFormOptions> | null = null;
function loadOptions(): Promise<BlogFormOptions> {
  loading ??= session.api().get<BlogFormOptions>('/blog/form-options').then((answer) => {
    options.value = answer;

    return answer;
  }).finally(() => {
    loading = null;
  });

  return loading;
}
const loadTree = categoryLoader(async () => (options.value ?? await loadOptions()).categories);
const chosen = ref<number[]>([]);
const category = computed(() => options.value?.categories.find((item) => item.id === chosen.value[0]) ?? null);
const branch = computed(() => (category.value === null ? {} : { branchId: { eq: category.value.id } }) as Record<string, Record<string, string | number | null>>);
const withoutCategories = computed(() => options.value !== null && options.value.categories.length === 0);

const columns = computed(() => [
  { key: 'title', title: t('blog.field.title'), link: (item: Record<string, unknown>) => ({ name: 'blog-article', params: { id: String(item.id) } }) },
  { key: 'active', title: t('blog.status.title'), exportColumns: [{ key: 'active', title: t('blog.field.active') }, { key: 'planned', title: t('blog.status.planned') }] },
  { key: 'displayDate', title: t('blog.field.displayDate'), format: 'datetime' as const },
  { key: 'category', title: t('blog.field.category') },
  { key: 'author', title: t('blog.field.author') },
  { key: 'pendingComments', title: t('blog.pendingComments'), format: 'number' as const },
  { key: 'views', title: t('blog.views'), format: 'number' as const },
  { key: 'shops', title: t('blog.field.shops') },
  ...(session.can('blog', 'create') || session.can('blog', 'delete') ? [{ key: 'actions', title: t('blog.actions'), align: 'end' as const, exportColumns: [] }] : []),
]);
const filters = computed<ListFilter[]>(() => [
  { key: 'active', title: t('blog.field.active') },
  { key: 'planned', title: t('blog.status.planned') },
  { key: 'displayDate', title: t('blog.field.displayDate') },
  { key: 'authorId', title: t('blog.field.author'), type: 'select', options: (options.value?.authors ?? []).map((author) => ({ value: author.id, label: author.name })) },
  { key: 'shopId', title: t('blog.field.shop'), type: 'select', options: shops.value.map((shop) => ({ value: shop.id, label: shopTitle(shop) })) },
]);
const COLORS = { active: 'success', planned: 'info', inactive: undefined };

function row(item: unknown): BlogArticleListItem {
  const article = item as BlogArticleListItem;
  names.set(article.id, article.title);

  return article;
}

/** Runs one change at a time and shows what the API answers. */
async function run(action: () => Promise<void>): Promise<void> {
  if (busy.value) {
    return;
  }
  busy.value = true;
  message.value = null;
  try {
    await action();
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    message.value = { type: 'error', text: t(problemKey(error.problem)) };
  } finally {
    busy.value = false;
  }
}

async function duplicate(article: BlogArticleListItem): Promise<void> {
  await run(async () => {
    const copy = await session.api().post<BlogArticle>(`/blog/articles/${article.id}/duplicate`, { title: copyTitle(t('blog.copyOf', { title: article.title })) });
    await router.push({ name: 'blog-article', params: { id: String(copy.id) } });
  });
}

const deleting = ref(0);
const { remove, busy: removing, error: deleteError } = useDelete({
  type: 'blog-article',
  path: (id) => `/blog/articles/${id}`,
  text: () => [t('blog.delete.text'), deleting.value > 0 ? t('blog.delete.comments', deleting.value) : ''].join(' ').trim(),
  done: () => void list.value?.reload(),
});
async function removeOne(article: BlogArticleListItem): Promise<void> {
  deleting.value = article.comments;
  await remove(article.id, article.title);
}

interface DeleteAnswer { deleted: number[]; notFound: number[]; inUse: Array<{ id: number; name: string }> }
async function removeSelected(): Promise<void> {
  const ids = selected.value.map(Number);
  if (ids.length === 0 || !(await ask({
    title: t('blog.delete.titleMany', ids.length),
    text: [t('blog.delete.textMany'), ids.slice(0, 5).map((id) => `„${names.get(id) ?? id}“`).join(', ') + (ids.length > 5 ? ' …' : '')].join(' '),
    confirmLabel: t('blog.delete.action'),
    danger: true,
  }))) {
    return;
  }
  await run(async () => {
    // The selection can cover several pages of the list
    const answers: DeleteAnswer[] = [];
    let problem = '';
    try {
      await sendParts(chunks(ids), (part) => session.api().post<DeleteAnswer>('/blog/articles/delete', { ids: part }), answers);
    } catch (error) {
      // Those before the error are deleted already, and the page says so
      if (!(error instanceof ApiError) || answers.length === 0) {
        throw error;
      }
      problem = t(problemKey(error.problem));
    }
    const deleted = answers.flatMap((answer) => answer.deleted);
    const inUse = answers.flatMap((answer) => answer.inUse);
    message.value = {
      type: problem !== '' ? 'error' : inUse.length > 0 ? 'warning' : 'success',
      text: [t('blog.delete.doneMany', deleted.length), inUse.length > 0 ? t('blog.delete.linked', { names: inUse.map((item) => item.name).join(', ') }) : '', problem].filter(Boolean).join(' '),
    };
    selected.value = [];
    await list.value?.reload();
  });
}
</script>

<template>
  <BlogHeader :category-id="category?.blog ? category.id : null" />
  <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="mb-3" :role="message.type === 'success' ? 'status' : 'alert'" closable @click:close="message = null">{{ message.text }}</v-alert>
  <v-alert v-if="deleteError" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ deleteError }}</v-alert>
  <v-alert v-if="withoutCategories" type="info" variant="tonal" class="mb-4">
    {{ t('blog.noCategories') }}
    <router-link v-if="session.can('category', 'read')" :to="{ name: 'categories' }">{{ t('blog.toCategories') }}</router-link>
  </v-alert>
  <v-row>
    <v-col cols="12" md="3">
      <v-card tag="section">
        <v-card-title tag="h2" class="text-subtitle-1">{{ t('blog.categories') }}</v-card-title>
        <v-card-text>
          <v-btn block variant="text" class="justify-start mb-1" :aria-pressed="category === null" :active="category === null" @click="chosen = []">{{ t('blog.allCategories') }}</v-btn>
          <TreeView v-model:selected="chosen" :load="loadTree" :label="t('blog.categories')" selection="single">
            <template #label="{ node }">{{ node.name }}<span v-if="!node.active" class="text-medium-emphasis"> ({{ t('blog.status.inactive') }})</span></template>
          </TreeView>
          <p class="text-caption text-medium-emphasis mt-2 mb-0">{{ t('blog.categoriesHint') }}</p>
        </v-card-text>
      </v-card>
    </v-col>
    <v-col cols="12" md="9">
      <p v-if="category" class="mb-2" role="status">{{ t('blog.inCategory', { path: category.path }) }}</p>
      <ResourceList
        ref="list"
        v-model:selected="selected"
        resource="/blog/articles"
        item-key="id"
        :columns="columns"
        :filters="filters"
        :operator-filters="branch"
        :search-label="t('blog.search')"
        :empty-text="t('blog.empty')"
        :selectable="session.can('blog', 'delete')"
        url-state=""
        column-chooser
        exportable
      >
        <template #bulk>
          <v-btn variant="tonal" color="error" size="small" :prepend-icon="mdiDeleteOutline" :loading="busy" @click="removeSelected">{{ t('blog.delete.action') }}</v-btn>
        </template>
        <template #[`item.active`]="{ item }">
          <v-chip size="small" :color="COLORS[blogStatus(row(item))]" variant="tonal" label>{{ t(`blog.status.${blogStatus(row(item))}`) }}</v-chip>
        </template>
        <template #[`item.pendingComments`]="{ item }">
          <v-chip v-if="row(item).pendingComments > 0" size="small" color="warning" variant="tonal" label>{{ row(item).pendingComments }}</v-chip>
          <template v-else>0</template>
        </template>
        <template #[`item.shops`]="{ item }">{{ row(item).shops.join(', ') || t('blog.allShops') }}</template>
        <template #[`item.actions`]="{ item }">
          <span class="text-no-wrap">
            <v-btn v-if="session.can('blog', 'create')" :icon="mdiContentCopy" size="small" variant="text" :disabled="busy" :aria-label="t('blog.duplicateOne', { title: row(item).title })" :title="t('blog.duplicate')" @click="duplicate(row(item))" />
            <v-btn v-if="session.can('blog', 'delete')" :icon="mdiDeleteOutline" size="small" variant="text" :disabled="busy || removing" :aria-label="t('blog.delete.one', { title: row(item).title })" :title="t('blog.delete.action')" @click="removeOne(row(item))" />
          </span>
        </template>
      </ResourceList>
    </v-col>
  </v-row>
</template>

<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Tab "Artikel" of the category page: articles assigned to the category. Texts: i18n.ts.
import { mdiLinkOff, mdiPlus } from '@mdi/js';
import { computed, onActivated, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { Category } from '../../api/types/categories';
import type { CategoryArticle } from '../../api/types/category-articles';
import FlagIcon from '../../components/FlagIcon.vue';
import ResourceList from '../../components/ResourceList.vue';
import { useConfirm } from '../../composables/confirm';
import { useSessionStore } from '../../stores/session';
import ArticlePicker from './ArticlePicker.vue';
import ArticlePreview from './ArticlePreview.vue';
import { assignProblem, parts } from './categoryArticles';
import { articleProblemKey } from './problems';

const props = defineProps<{ category: Category }>();
const emit = defineEmits<{ changed: [] }>();
const { t } = useI18n();
const session = useSessionStore();
const ask = useConfirm();

const list = ref<{ reload: () => Promise<void> } | null>(null);
const selected = ref<unknown[]>([]);
const picking = ref(false);
const removing = ref(false);
const message = ref<{ type: 'success' | 'error'; text: string } | null>(null);

const canUpdate = computed(() => session.can('category', 'update'));
const canOpen = computed(() => session.can('article', 'read'));
const problem = computed(() => assignProblem(props.category));
const columns = computed(() => [
  { key: 'image', title: t('categoryArticles.column.image'), exportColumns: [] },
  { key: 'name', title: t('categoryArticles.column.name') },
  { key: 'number', title: t('categoryArticles.column.number') },
  { key: 'supplier', title: t('categoryArticles.column.supplier') },
  { key: 'active', title: t('categoryArticles.column.active') },
  ...(canUpdate.value ? [{ key: 'actions', title: t('list.actions'), align: 'end' as const, exportColumns: [] }] : []),
]);
const article = (item: unknown): CategoryArticle => item as CategoryArticle;

// the tab stays in the page while another one is open: that one may have added articles
let shown = false;
onActivated(() => {
  if (shown) {
    void list.value?.reload();
  }
  shown = true;
});

function changed(text: string): void {
  message.value = { type: 'success', text };
  void list.value?.reload();
  emit('changed');
}

async function remove(ids: number[], name?: string): Promise<void> {
  if (!(await ask({
    title: name === undefined ? t('categoryArticles.remove.titleMany', { count: ids.length }) : t('categoryArticles.remove.title', { name }),
    text: t('categoryArticles.remove.text', { category: props.category.name }),
    confirmLabel: t('categoryArticles.remove.confirm'),
  }))) {
    return;
  }
  removing.value = true;
  message.value = null;
  let count = 0;
  try {
    for (const articleIds of parts(ids)) {
      count += (await session.api().post<{ count: number }>(`/categories/${props.category.id}/articles/remove`, { articleIds })).count;
    }
    changed(t('categoryArticles.remove.done', { count }));
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    if (count > 0) {
      changed('');
    }
    message.value = { type: 'error', text: t(articleProblemKey(error.problem)) };
  } finally {
    removing.value = false;
  }
}
</script>

<template>
  <!-- One root: KeepAlive would show the leave transition of a message on its own -->
  <div>
    <v-alert v-if="problem === 'subcategories'" type="info" color="primary" variant="tonal" class="mb-4">{{ t('categoryArticles.hint.subcategories') }}</v-alert>
    <v-alert v-else-if="problem === 'stream'" type="info" color="primary" variant="tonal" class="mb-4">{{ t('categoryArticles.hint.stream') }}</v-alert>
    <p v-else class="text-body-2 mb-4">{{ t('categoryArticles.intro') }}</p>
    <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="mb-3" :role="message.type === 'error' ? 'alert' : 'status'">{{ message.text }}</v-alert>

    <ResourceList
      ref="list"
      v-model:selected="selected"
      :resource="`/categories/${category.id}/articles`"
      :columns="columns"
      :boolean-filters="[{ key: 'active', title: t('categoryArticles.column.active') }]"
      :selectable="canUpdate"
      item-key="id"
      :search-label="t('categoryArticles.search')"
      exportable
      :empty-text="t('categoryArticles.empty')"
    >
      <template #toolbar-end>
        <v-btn v-if="canUpdate && problem === null" color="primary" :prepend-icon="mdiPlus" @click="picking = true">{{ t('categoryArticles.add') }}</v-btn>
      </template>
      <template #bulk>
        <v-btn variant="tonal" color="error" size="small" :prepend-icon="mdiLinkOff" :loading="removing" @click="remove(selected as number[])">{{ t('categoryArticles.remove.confirm') }}</v-btn>
      </template>
      <template #item.image="{ item }"><ArticlePreview :path="article(item).image" /></template>
      <template #item.name="{ item }">
        <router-link v-if="canOpen" :to="{ name: 'article', params: { id: String(article(item).id) } }">{{ article(item).name }}</router-link>
        <template v-else>{{ article(item).name }}</template>
      </template>
      <template #item.active="{ item }"><FlagIcon :value="article(item).active" /></template>
      <template #item.actions="{ item }">
        <v-btn :icon="mdiLinkOff" size="x-small" variant="text" :disabled="removing" :aria-label="t('categoryArticles.remove.one', { name: article(item).name })" :title="t('categoryArticles.remove.one', { name: article(item).name })" @click="remove([article(item).id], article(item).name)" />
      </template>
    </ResourceList>

    <ArticlePicker v-model="picking" :category-id="category.id" :category-name="category.name" @added="(ids) => changed(t('categoryArticles.added', { count: ids.length }))" />
  </div>
</template>

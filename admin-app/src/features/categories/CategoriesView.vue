<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Category tree: find, sort, move, create and delete categories. Texts: i18n.ts.
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { mdiContentCopy, mdiDeleteOutline, mdiDotsVertical, mdiPencilOutline, mdiPlus } from '@mdi/js';
import { ApiError } from '../../api/client';
import type { Category, CategoryPosition } from '../../api/types/categories';
import PageHeader from '../../components/PageHeader.vue';
import RunProgress from '../../components/RunProgress.vue';
import TreeView from '../../components/TreeView.vue';
import { useConfirm } from '../../composables/confirm';
import { useDelete } from '../../composables/useDelete';
import { problemKey } from '../../composables/useSave';
import { useSessionStore } from '../../stores/session';
import { type CategoryNode, loadCategories, searchCategories, type TreeHit, type TreeMove } from '../../trees';
import DuplicateCategory from '../category-articles/DuplicateCategory.vue';
import { ROOT } from './categories';
import { useClassicCategories } from './classicCategories';

const { t } = useI18n();
const route = useRoute();
const router = useRouter();
const session = useSessionStore();
const ask = useConfirm();
const { classicTo } = useClassicCategories();

const load = loadCategories(() => session.api());
const search = searchCategories(() => session.api());
const tree = ref<{ reload: (parentId?: number | null) => Promise<void>; reveal: (ids: number[]) => Promise<void> } | null>(null);
const message = ref<{ type: 'success' | 'error'; text: string } | null>(null);
const runId = ref<number | null>(null);
const duplicate = ref<{ open: (id: number) => Promise<void> } | null>(null);

const canCreate = computed(() => session.can('category', 'create'));
const canUpdate = computed(() => session.can('category', 'update'));
const canDelete = computed(() => session.can('category', 'delete'));

function errorText(error: unknown): string {
  if (!(error instanceof ApiError)) {
    throw error;
  }
  const { problem } = error;
  if (problem.code === 'main_category') {
    return t('categories.error.mainCategory');
  }
  if (problem.code === 'busy') {
    return t('categories.error.busy');
  }
  const code = problem.errors?.[0]?.code;

  return code === 'own_branch' || code === 'too_deep' ? t(`categories.error.${code}`) : t(problemKey(problem));
}

// Search: opens the tree at the place of the category

const text = ref('');
const hits = ref<TreeHit[] | null>(null);
let timer: ReturnType<typeof setTimeout> | undefined;
watch(text, (value) => {
  clearTimeout(timer);
  const wanted = (value ?? '').trim();
  if (wanted === '') {
    hits.value = null;
    return;
  }
  timer = setTimeout(async () => {
    try {
      const found = await search(wanted);
      if (wanted === text.value?.trim()) {
        hits.value = found;
      }
    } catch (error) {
      message.value = { type: 'error', text: errorText(error) };
    }
  }, 300);
});

/** The category a page came from ("?open=42") is visible in the tree. */
async function openPlace(): Promise<void> {
  const id = Number(route.query.open);
  if (!Number.isInteger(id) || id <= ROOT) {
    return;
  }
  try {
    const { items } = await session.api().get<{ items: TreeHit[] }>(`/categories/search?${new URLSearchParams({ 'ids[]': String(id) })}`);
    await tree.value?.reveal(items[0]?.pathIds ?? []);
  } catch {
    // only a convenience: the tree is there, just closed
  }
}
const opened = ref(false);
/** The first level is loaded: only then the tree can be opened further. */
const loadTree: typeof load = async (parent, offset) => {
  const level = await load(parent, offset);
  if (parent === null && !opened.value) {
    opened.value = true;
    setTimeout(() => void openPlace());
  }
  return level;
};

// Moving: within a category at once, to another one after a question that names what moves along

async function move(change: TreeMove<CategoryNode>): Promise<void> {
  const parentId = change.parentId ?? ROOT;
  message.value = null;
  try {
    const category = await session.api().get<Category>(`/categories/${change.node.id}`);
    if (category.parentId !== parentId && !(await ask({
      title: t('categories.move.title', { name: category.name }),
      text: t(category.descendantCount > 0 ? 'categories.move.withChildren' : 'categories.move.text', { categories: category.descendantCount }),
      confirmLabel: t('categories.move.confirm'),
    }))) {
      await tree.value?.reload();
      return;
    }
    const result = await session.api().put<CategoryPosition>(`/categories/${change.node.id}/position`, { parentId, previousId: change.previousId });
    message.value = { type: 'success', text: t(result.runId === null ? 'categories.move.done' : 'categories.move.background', { name: category.name }) };
    runId.value = result.runId ?? runId.value;
  } catch (error) {
    message.value = { type: 'error', text: errorText(error) };
    await tree.value?.reload();
  }
}

const { remove, error: deleteError } = useDelete({
  type: 'category',
  path: (id) => `/categories/${id}`,
  text: () => t('categories.deleteText'),
  done: () => {
    message.value = { type: 'success', text: t('categories.deleted') };
    void tree.value?.reload();
  },
});

async function rebuild(): Promise<void> {
  if (!(await ask({ title: t('categories.rebuild.title'), text: t('categories.rebuild.text'), confirmLabel: t('categories.rebuild.confirm') }))) {
    return;
  }
  try {
    runId.value = (await session.api().post<{ runId: number }>(`/categories/${ROOT}/rebuild`, {})).runId;
    message.value = { type: 'success', text: t('categories.rebuild.started') };
  } catch (error) {
    message.value = { type: 'error', text: errorText(error) };
  }
}
</script>

<template>
  <PageHeader :title="t('categories.title')" :subtitle="t('categories.subtitle')" :classic-to="classicTo">
    <template #actions>
      <v-btn v-if="canCreate" color="primary" :prepend-icon="mdiPlus" :to="{ name: 'category-new' }">{{ t('categories.create') }}</v-btn>
      <v-menu v-if="canUpdate">
        <template #activator="{ props: activator }">
          <v-btn v-bind="activator" :icon="mdiDotsVertical" variant="text" :aria-label="t('categories.more')" />
        </template>
        <v-list>
          <v-list-item :title="t('categories.rebuild.menu')" @click="rebuild" />
        </v-list>
      </v-menu>
    </template>
  </PageHeader>

  <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="mb-3" :role="message.type === 'error' ? 'alert' : 'status'">{{ message.text }}</v-alert>
  <v-alert v-if="deleteError" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ deleteError }}</v-alert>
  <RunProgress run-type="category_tree" :run-id="runId" :title="t('categories.run')" :stopped-hint="canUpdate ? t('categories.rebuild.resume') : undefined" class="mb-4" />

  <DuplicateCategory ref="duplicate" @done="tree?.reload()" />

  <v-card variant="outlined">
    <v-card-text>
      <v-text-field v-model="text" type="search" :label="t('categories.search')" clearable hide-details density="compact" class="mb-3 category-search" />
      <template v-if="hits">
        <p class="mb-2" role="status">{{ hits.length === 0 ? t('categories.noHits') : t('categories.hits', { count: hits.length }) }}</p>
        <ul v-if="hits.length > 0" class="category-hits">
          <li v-for="hit in hits" :key="hit.id">
            <router-link :to="{ name: 'category', params: { id: hit.id } }">{{ hit.name }}</router-link>
            <span v-if="hit.path.length > 0" class="text-medium-emphasis"> – {{ hit.path.join(' › ') }}</span>
          </li>
        </ul>
      </template>
      <div v-show="!hits">
        <p class="text-body-2 text-medium-emphasis mb-2">{{ t(canUpdate ? 'categories.treeHintMove' : 'categories.treeHint') }}</p>
        <TreeView ref="tree" :load="loadTree" :search="search" :label="t('categories.tree')" :movable="canUpdate" @open="(node) => router.push({ name: 'category', params: { id: node.id } })" @move="move">
          <template #label="{ node }">
            <span :class="{ 'text-medium-emphasis': !node.active }">{{ node.name }}</span>
            <v-chip v-if="!node.active" size="x-small" label class="ms-2">{{ t('categories.inactive') }}</v-chip>
            <v-chip v-if="node.blog" size="x-small" label color="primary" variant="tonal" class="ms-2">{{ t('categories.blog') }}</v-chip>
          </template>
          <template #actions="{ node }">
            <v-btn v-if="canCreate" :icon="mdiPlus" size="x-small" variant="text" :to="{ name: 'category-new', query: { parent: node.id } }" :aria-label="t('categories.createBelow', { name: node.name })" :title="t('categories.createBelow', { name: node.name })" />
            <v-btn :icon="mdiPencilOutline" size="x-small" variant="text" :to="{ name: 'category', params: { id: node.id } }" :aria-label="t('categories.edit', { name: node.name })" :title="t('categories.edit', { name: node.name })" />
            <v-btn v-if="canCreate" :icon="mdiContentCopy" size="x-small" variant="text" :aria-label="t('categoryArticles.duplicate.one', { name: node.name })" :title="t('categoryArticles.duplicate.one', { name: node.name })" @click="duplicate?.open(node.id)" />
            <v-btn v-if="canDelete" :icon="mdiDeleteOutline" size="x-small" variant="text" :aria-label="t('categories.remove', { name: node.name })" :title="t('categories.remove', { name: node.name })" @click="remove(node.id, node.name)" />
          </template>
        </TreeView>
      </div>
    </v-card-text>
  </v-card>
</template>

<style scoped>
.category-search {
  max-width: 420px;
}
.category-hits {
  list-style: none;
  padding: 0;
}
.category-hits li {
  padding: 4px 0;
}
</style>

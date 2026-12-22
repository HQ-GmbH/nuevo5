<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Dialog to choose articles that are not in the category yet and to assign them. Texts: i18n.ts.
import { computed, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { CategoryArticle } from '../../api/types/category-articles';
import FlagIcon from '../../components/FlagIcon.vue';
import ResourceList from '../../components/ResourceList.vue';
import { returnFocus } from '../../focus';
import { useSessionStore } from '../../stores/session';
import ArticlePreview from './ArticlePreview.vue';
import { parts } from './categoryArticles';
import { articleProblemKey } from './problems';

const props = defineProps<{ categoryId: number; categoryName: string }>();
const open = defineModel<boolean>({ required: true });
/** Articles assigned; also after an error in the middle, for those before it */
const emit = defineEmits<{ added: [articleIds: number[]] }>();
const { t } = useI18n();
returnFocus(open);
const session = useSessionStore();
const id = useId();

const selected = ref<unknown[]>([]);
const saving = ref(false);
const error = ref<string | null>(null);
watch(open, (value) => {
  if (value) {
    selected.value = [];
    error.value = null;
  }
});

const columns = computed(() => [
  { key: 'image', title: t('categoryArticles.column.image') },
  { key: 'name', title: t('categoryArticles.column.name') },
  { key: 'number', title: t('categoryArticles.column.number') },
  { key: 'supplier', title: t('categoryArticles.column.supplier') },
  { key: 'active', title: t('categoryArticles.column.active') },
]);
const article = (item: unknown): CategoryArticle => item as CategoryArticle;

function close(): void {
  if (!saving.value) {
    open.value = false;
  }
}

async function add(): Promise<void> {
  saving.value = true;
  error.value = null;
  const added: number[] = [];
  try {
    for (const articleIds of parts(selected.value as number[])) {
      await session.api().post(`/categories/${props.categoryId}/articles`, { articleIds });
      added.push(...articleIds);
    }
    open.value = false;
  } catch (failure) {
    if (!(failure instanceof ApiError)) {
      throw failure;
    }
    error.value = t(articleProblemKey(failure.problem));
    selected.value = selected.value.filter((item) => !added.includes(item as number));
  } finally {
    saving.value = false;
    if (added.length > 0) {
      emit('added', added);
    }
  }
}
</script>

<template>
  <v-dialog :model-value="open" max-width="960" scrollable :persistent="saving" :aria-labelledby="`${id}-title`" @update:model-value="(value: boolean) => { if (!value) close(); }">
    <v-card>
      <v-card-title :id="`${id}-title`" tag="h2" class="text-wrap">{{ t('categoryArticles.picker.title', { name: categoryName }) }}</v-card-title>
      <v-card-text>
        <p class="text-body-2 mb-3">{{ t('categoryArticles.picker.text') }}</p>
        <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ error }}</v-alert>
        <ResourceList
          v-if="open"
          v-model:selected="selected"
          :resource="`/categories/${categoryId}/available-articles`"
          :columns="columns"
          :filters="[{ key: 'supplierId', title: t('categoryArticles.column.supplier'), type: 'entity', entity: 'manufacturer' }]"
          :boolean-filters="[{ key: 'active', title: t('categoryArticles.column.active') }]"
          selectable
          item-key="id"
          :search-label="t('categoryArticles.search')"
          :empty-text="t('categoryArticles.picker.empty')"
        >
          <template #item.image="{ item }"><ArticlePreview :path="article(item).image" /></template>
          <template #item.active="{ item }"><FlagIcon :value="article(item).active" /></template>
        </ResourceList>
      </v-card-text>
      <v-card-actions>
        <span class="text-body-2 ms-4" aria-live="polite">{{ t('list.selected', selected.length) }}</span>
        <v-spacer />
        <v-btn variant="text" :disabled="saving" @click="close">{{ t('categoryArticles.cancel') }}</v-btn>
        <v-btn color="primary" :loading="saving" :disabled="selected.length === 0" @click="add">{{ t('categoryArticles.picker.add') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts" generic="T extends { id: number; type?: string; active: boolean; displayInCategories: boolean; categoryCount: number; inSearch: boolean }">
// List of all filters or all sortings: order, state, deleting. Changes apply immediately.
import { mdiDelete } from '@mdi/js';
import { computed, onMounted, type Ref, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { RouteLocationRaw } from 'vue-router';
import { ApiError } from '../../../api/client';
import SortableList from '../../../components/SortableList.vue';
import { useDelete } from '../../../composables/useDelete';
import { problemKey } from '../../../composables/useSave';
import { useSessionStore } from '../../../stores/session';
import { shownInCategories } from '../searchSettings';

const props = defineProps<{
  /** Type of the usage check */
  type: 'facet' | 'sorting';
  resource: '/search-facets' | '/search-sortings';
  title: (item: T) => string;
  details: (item: T) => string;
  link: (item: T) => RouteLocationRaw;
  deletable: (item: T) => boolean;
}>();
const { t } = useI18n();
const session = useSessionStore();

const items = ref<T[]>([]) as Ref<T[]>;
const loading = ref(false);
const failed = ref(false);
const message = ref<{ type: 'success' | 'error'; text: string } | null>(null);
const canUpdate = computed(() => session.can('config', 'update'));
const canDelete = computed(() => session.can('config', 'delete'));

async function load(): Promise<void> {
  loading.value = true;
  failed.value = false;
  try {
    items.value = (await session.api().get<{ data: T[] }>(props.resource)).data;
  } catch {
    failed.value = true;
  } finally {
    loading.value = false;
  }
}

/** One request after the other, so that the last order wins */
let saving: Promise<void> = Promise.resolve();
function reorder(ids: Array<number | string>): void {
  message.value = null;
  saving = saving.then(async () => {
    try {
      await session.api().put(`${props.resource}/order`, { ids });
      message.value = { type: 'success', text: t('searchSettings.orderSaved') };
    } catch (error) {
      if (!(error instanceof ApiError)) {
        throw error;
      }
      message.value = { type: 'error', text: t(error.problem.code === 'changed' ? 'searchSettings.orderChanged' : problemKey(error.problem)) };
      await load();
    }
  });
}

const { remove, busy, error: deleteError } = useDelete({
  type: props.type,
  path: (id) => `${props.resource}/${id}`,
  done: (id) => {
    items.value = items.value.filter((item) => item.id !== id);
  },
});

async function removeItem(item: T): Promise<void> {
  message.value = null;
  if (await remove(item.id, props.title(item))) {
    message.value = { type: 'success', text: t('searchSettings.deleted', { name: props.title(item) }) };
  }
}
onMounted(load);
</script>

<template>
  <v-progress-linear v-if="loading" indeterminate class="mb-2" />
  <v-alert v-if="failed" type="warning" variant="tonal" role="alert">
    {{ t('searchSettings.loadFailed') }}
    <v-btn size="small" variant="text" @click="load">{{ t('searchSettings.retry') }}</v-btn>
  </v-alert>
  <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="mb-2" :role="message.type === 'error' ? 'alert' : 'status'" closable @click:close="message = null">{{ message.text }}</v-alert>
  <v-alert v-if="deleteError" type="error" variant="tonal" density="compact" class="mb-2" role="alert">{{ deleteError }}</v-alert>
  <SortableList v-model:items="items" item-key="id" :item-label="title" :label="t(`searchSettings.${type}List`)" :disabled="!canUpdate" @reorder="reorder">
    <template #item="{ item }">
      <router-link :to="link(item)" class="font-weight-medium">{{ title(item) }}</router-link>
      <div class="text-body-medium text-medium-emphasis">{{ details(item) }}</div>
      <div class="states mt-1">
        <v-chip size="small" :color="item.active ? 'success' : undefined" variant="tonal">{{ t(item.active ? 'searchSettings.active' : 'searchSettings.inactive') }}</v-chip>
        <v-chip v-if="shownInCategories(item)" size="small" variant="outlined">{{ t('searchSettings.inCategories') }}</v-chip>
        <v-chip v-if="item.categoryCount > 0" size="small" variant="outlined">{{ t('searchSettings.chosenBy', { count: item.categoryCount }, item.categoryCount) }}</v-chip>
        <v-chip v-if="item.inSearch" size="small" variant="outlined">{{ t('searchSettings.inSearch') }}</v-chip>
        <span v-if="item.active && !shownInCategories(item) && item.categoryCount === 0 && !item.inSearch" class="text-body-small">{{ t('searchSettings.nowhere') }}</span>
      </div>
    </template>
    <template #actions="{ item }">
      <v-btn v-if="canDelete && deletable(item)" :icon="mdiDelete" size="x-small" variant="text" :disabled="busy" :aria-label="t('searchSettings.deleteNamed', { name: title(item) })" :title="t('searchSettings.delete')" @click="removeItem(item)" />
    </template>
  </SortableList>
</template>

<style scoped>
.states {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px;
}
</style>

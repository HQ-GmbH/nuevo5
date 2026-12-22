<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Product streams: list with search and filter, duplicating and deleting.
import { mdiContentCopy, mdiDelete } from '@mdi/js';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import type { ProductStream, ProductStreamSummary } from '../../api/types/product-streams';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { useDelete } from '../../composables/useDelete';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import DuplicateDialog from './DuplicateDialog.vue';

const { t } = useI18n();
const router = useRouter();
const session = useSessionStore();

const list = ref<{ reload: () => Promise<void> } | null>(null);
const message = ref<string | null>(null);
const copying = ref<ProductStreamSummary | null>(null);

const classicModule = computed(() => findMenuItemByController(session.menu, 'ProductStream'));
const canCreate = computed(() => session.can('productstream', 'create'));
const canDelete = computed(() => session.can('productstream', 'delete'));
const columns = computed(() => [
  { key: 'name', title: t('productStreams.name') },
  { key: 'type', title: t('productStreams.type') },
  { key: 'productCount', title: t('productStreams.products'), format: 'number' as const },
  { key: 'categoryCount', title: t('productStreams.categories'), format: 'number' as const },
  { key: 'sorting', title: t('productStreams.sorting') },
  ...(canCreate.value || canDelete.value ? [{ key: 'id', title: t('productStreams.actions'), align: 'end' as const, exportColumns: [] }] : []),
]);
const filters = computed(() => [{
  key: 'type',
  title: t('productStreams.type'),
  options: [{ value: 'condition', label: t('productStreams.byCondition') }, { value: 'selection', label: t('productStreams.bySelection') }],
}]);

function row(item: unknown): ProductStreamSummary {
  return item as ProductStreamSummary;
}

const { remove, busy, error } = useDelete({
  type: 'product-stream',
  path: (id) => `/product-streams/${id}`,
  done: () => void list.value?.reload(),
});

async function removeStream(stream: ProductStreamSummary): Promise<void> {
  message.value = null;
  if (await remove(stream.id, stream.name)) {
    message.value = t('productStreams.deleted', { name: stream.name });
  }
}

function copied(copy: ProductStream): void {
  copying.value = null;
  void router.push({ name: 'product-stream', params: { id: String(copy.id) } });
}
</script>

<template>
  <PageHeader
    :title="t('productStreams.title')"
    :subtitle="t('productStreams.intro')"
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
    :classic-label="t('productStreams.classic')"
  >
    <template v-if="canCreate" #actions>
      <v-btn color="primary" variant="flat" :to="{ name: 'product-stream-new' }">{{ t('productStreams.create') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-if="message" type="success" variant="tonal" density="compact" class="mb-2" role="status" closable @click:close="message = null">{{ message }}</v-alert>
  <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-2" role="alert">{{ error }}</v-alert>

  <ResourceList
    ref="list"
    resource="/product-streams"
    item-key="id"
    url-state=""
    :columns="columns"
    :filters="filters"
    :search-label="t('productStreams.search')"
    :empty-text="t('productStreams.empty')"
    column-chooser
    exportable
  >
    <template #item.name="{ item }">
      <router-link :to="{ name: 'product-stream', params: { id: String(row(item).id) } }">{{ row(item).name }}</router-link>
      <div v-if="row(item).description" class="text-body-small text-medium-emphasis description">{{ row(item).description }}</div>
    </template>
    <template #item.type="{ item }">{{ t(row(item).type === 'selection' ? 'productStreams.bySelection' : 'productStreams.byCondition') }}</template>
    <template #item.sorting="{ item }">{{ row(item).sorting ?? t('productStreams.ownSorting') }}</template>
    <template #item.id="{ item }">
      <span class="text-no-wrap">
        <v-btn v-if="canCreate" :icon="mdiContentCopy" variant="text" size="small" :aria-label="t('productStreams.duplicateNamed', { name: row(item).name })" :title="t('productStreams.duplicate')" @click="copying = row(item)" />
        <v-btn v-if="canDelete" :icon="mdiDelete" variant="text" size="small" :disabled="busy" :aria-label="t('productStreams.deleteNamed', { name: row(item).name })" :title="t('productStreams.delete')" @click="removeStream(row(item))" />
      </span>
    </template>
  </ResourceList>

  <DuplicateDialog :stream="copying" @close="copying = null" @done="copied" />
</template>

<style scoped>
.description {
  max-width: 48ch;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
</style>

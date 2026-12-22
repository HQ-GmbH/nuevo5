<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Properties: list with search, filters, export and deleting.
import { mdiDeleteOutline } from '@mdi/js';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { PropertyGroupRow } from '../../api/types/properties';
import ResourceList from '../../components/ResourceList.vue';
import { useDelete } from '../../composables/useDelete';
import { useSessionStore } from '../../stores/session';
import PropertiesHeader from './PropertiesHeader.vue';

const { t } = useI18n();
const session = useSessionStore();
const list = ref<{ reload: () => Promise<void> } | null>(null);
const { remove, busy, error } = useDelete({ type: 'property-group', path: (id) => `/property-groups/${id}`, done: () => void list.value?.reload() });

const canDelete = computed(() => session.can('property', 'delete'));
const columns = computed(() => [
  { key: 'name', title: t('properties.name'), link: (item: Record<string, unknown>) => ({ name: 'property-group', params: { id: String(item.id) } }) },
  { key: 'valueCount', title: t('properties.values.title'), format: 'number' as const },
  { key: 'setCount', title: t('properties.groups.setCount'), format: 'number' as const },
  { key: 'filterable', title: t('properties.filterable.short'), format: 'boolean' as const },
  {
    key: 'slider', title: t('properties.slider.short'), format: 'boolean' as const,
    exportColumns: [
      { key: 'slider', title: t('properties.slider.short') },
      { key: 'sliderUnit', title: t('properties.slider.unit') },
      { key: 'sliderDigits', title: t('properties.slider.digits') },
      { key: 'sliderStep', title: t('properties.slider.step') },
    ],
  },
  ...(canDelete.value ? [{ key: 'actions', title: t('properties.actions'), align: 'end' as const, exportColumns: [] }] : []),
]);
const filters = computed(() => [
  { key: 'filterable', title: t('properties.filterable.short') },
  { key: 'slider', title: t('properties.slider.short') },
]);
const row = (item: unknown): PropertyGroupRow => item as PropertyGroupRow;
</script>

<template>
  <PropertiesHeader create-to="property-group-new" :create-label="t('properties.groups.create')" />
  <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ error }}</v-alert>
  <ResourceList
    ref="list"
    resource="/property-groups"
    item-key="id"
    :columns="columns"
    :filters="filters"
    :search-label="t('properties.name')"
    :empty-text="t('properties.groups.empty')"
    url-state=""
    column-chooser
    exportable
  >
    <template #[`item.setCount`]="{ item }">
      <span v-if="row(item).setCount === 0" class="text-medium-emphasis">{{ t('properties.groups.unused') }}</span>
      <template v-else>{{ row(item).setCount }}</template>
    </template>
    <template #[`item.actions`]="{ item }">
      <v-btn :icon="mdiDeleteOutline" size="small" variant="text" :disabled="busy" :aria-label="t('properties.delete', { name: row(item).name })" @click="remove(row(item).id, row(item).name)" />
    </template>
  </ResourceList>
</template>

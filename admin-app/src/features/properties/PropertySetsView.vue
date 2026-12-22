<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Property sets: list with search, filters, export and deleting.
import { mdiDeleteOutline } from '@mdi/js';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { PropertySetRow } from '../../api/types/properties';
import ResourceList from '../../components/ResourceList.vue';
import { useDelete } from '../../composables/useDelete';
import { useSessionStore } from '../../stores/session';
import PropertiesHeader from './PropertiesHeader.vue';
import { SORT_MODES, sortModeKey } from './properties';

const { t } = useI18n();
const session = useSessionStore();
const list = ref<{ reload: () => Promise<void> } | null>(null);
const { remove, busy, error } = useDelete({ type: 'property-set', path: (id) => `/property-sets/${id}`, done: () => void list.value?.reload() });

const canDelete = computed(() => session.can('property', 'delete'));
const columns = computed(() => [
  { key: 'name', title: t('properties.name'), link: (item: Record<string, unknown>) => ({ name: 'property-set', params: { id: String(item.id) } }) },
  { key: 'groupCount', title: t('properties.groups.title'), format: 'number' as const },
  { key: 'articleCount', title: t('properties.articles'), format: 'number' as const },
  { key: 'sortMode', title: t('properties.sortMode.label') },
  { key: 'comparable', title: t('properties.comparable.short'), format: 'boolean' as const },
  { key: 'position', title: t('properties.position.label'), format: 'number' as const },
  ...(canDelete.value ? [{ key: 'actions', title: t('properties.actions'), align: 'end' as const, exportColumns: [] }] : []),
]);
const filters = computed(() => [
  { key: 'sortMode', title: t('properties.sortMode.label'), options: SORT_MODES.map((mode) => ({ value: mode, label: t(`properties.sortMode.${sortModeKey(mode)}`) })) },
  { key: 'comparable', title: t('properties.comparable.short') },
]);
const row = (item: unknown): PropertySetRow => item as PropertySetRow;
</script>

<template>
  <PropertiesHeader create-to="property-set-new" :create-label="t('properties.sets.create')" />
  <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ error }}</v-alert>
  <ResourceList
    ref="list"
    resource="/property-sets"
    item-key="id"
    :columns="columns"
    :filters="filters"
    :search-label="t('properties.name')"
    :empty-text="t('properties.sets.empty')"
    url-state=""
    column-chooser
    exportable
  >
    <template #[`item.sortMode`]="{ item }">{{ t(`properties.sortMode.${sortModeKey(row(item).sortMode)}`) }}</template>
    <template #[`item.actions`]="{ item }">
      <v-btn :icon="mdiDeleteOutline" size="small" variant="text" :disabled="busy" :aria-label="t('properties.delete', { name: row(item).name })" @click="remove(row(item).id, row(item).name)" />
    </template>
  </ResourceList>
</template>

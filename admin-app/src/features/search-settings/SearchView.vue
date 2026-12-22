<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Search: where it looks and how much a hit counts there, its index, and the settings of the search.
import { mdiDelete, mdiPencil } from '@mdi/js';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { SearchField, SearchFieldDetail } from '../../api/types/search-settings';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { useDelete } from '../../composables/useDelete';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import SettingsFormView from '../settings/SettingsFormView.vue';
import SearchFieldDialog from './components/SearchFieldDialog.vue';
import SearchIndexCard from './components/SearchIndexCard.vue';
import SearchTabs from './components/SearchTabs.vue';
import { USUAL_RELEVANCE } from './searchSettings';

const { t } = useI18n();
const session = useSessionStore();

const list = ref<{ reload: () => Promise<void> } | null>(null);
const message = ref<string | null>(null);
const rebuildNeeded = ref(false);
/** Id of the field in the dialog, 0: a new one, null: closed */
const editing = ref<number | null>(null);

const classicModule = computed(() => findMenuItemByController(session.menu, 'Config'));
const canCreate = computed(() => session.can('config', 'create'));
const canUpdate = computed(() => session.can('config', 'update'));
const canDelete = computed(() => session.can('config', 'delete'));
const columns = computed(() => [
  { key: 'name', title: t('searchSettings.fieldName') },
  { key: 'relevance', title: t('searchSettings.relevance') },
  { key: 'field', title: t('searchSettings.source'), exportColumns: [{ key: 'table', title: t('searchSettings.table') }, { key: 'field', title: t('searchSettings.column') }] },
  { key: 'doNotSplit', title: t('searchSettings.whole') },
  ...(canUpdate.value || canDelete.value ? [{ key: 'id', title: t('searchSettings.actions'), align: 'end' as const, exportColumns: [] }] : []),
]);

function row(item: unknown): SearchField {
  return item as SearchField;
}

function saved(field: SearchFieldDetail): void {
  editing.value = null;
  message.value = t('searchSettings.fieldSaved', { name: field.name });
  rebuildNeeded.value ||= field.rebuildNeeded === true;
  void list.value?.reload();
}

const { remove, busy, error } = useDelete({
  type: 'search-field',
  path: (id) => `/search-fields/${id}`,
  done: () => void list.value?.reload(),
  text: () => t('searchSettings.deleteFieldText'),
});

async function removeField(field: SearchField): Promise<void> {
  message.value = null;
  if (await remove(field.id, field.name)) {
    message.value = t('searchSettings.deleted', { name: field.name });
  }
}
</script>

<template>
  <PageHeader :title="t('searchSettings.searchTitle')" :subtitle="t('searchSettings.searchIntro')" :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null" />
  <SearchTabs />

  <SearchIndexCard :rebuild-needed="rebuildNeeded" @started="rebuildNeeded = false" />

  <v-card class="mb-6">
    <v-card-title tag="h2" class="ma-0">{{ t('searchSettings.fieldsTitle') }}</v-card-title>
    <v-card-text>
      <p class="mt-0 intro">{{ t('searchSettings.fieldsIntro') }}</p>
      <v-alert v-if="message" type="success" variant="tonal" density="compact" class="mb-2" role="status" closable @click:close="message = null">{{ message }}</v-alert>
      <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-2" role="alert">{{ error }}</v-alert>
      <v-btn v-if="canCreate" variant="tonal" color="primary" class="mb-3" @click="editing = 0">{{ t('searchSettings.addField') }}</v-btn>
      <ResourceList
        ref="list"
        resource="/search-fields"
        item-key="id"
        :columns="columns"
        :search-label="t('searchSettings.searchFields')"
        :empty-text="t('searchSettings.noFields')"
        exportable
      >
        <template #item.relevance="{ item }">
          <span v-if="row(item).relevance === 0" class="text-medium-emphasis">{{ t('searchSettings.notSearched') }}</span>
          <span v-else class="relevance">
            <span class="relevance__number">{{ row(item).relevance }}</span>
            <v-progress-linear :model-value="Math.min(100, row(item).relevance / USUAL_RELEVANCE * 100)" color="primary" height="6" rounded aria-hidden="true" />
          </span>
        </template>
        <template #item.field="{ item }"><code>{{ row(item).table }}.{{ row(item).field }}</code></template>
        <template #item.doNotSplit="{ item }">{{ t(row(item).doNotSplit ? 'searchSettings.yes' : 'searchSettings.no') }}</template>
        <template #item.id="{ item }">
          <span class="text-no-wrap">
            <v-btn v-if="canUpdate" :icon="mdiPencil" variant="text" size="small" :aria-label="t('searchSettings.editNamed', { name: row(item).name })" :title="t('searchSettings.edit')" @click="editing = row(item).id" />
            <v-btn v-if="canDelete" :icon="mdiDelete" variant="text" size="small" :disabled="busy" :aria-label="t('searchSettings.deleteNamed', { name: row(item).name })" :title="t('searchSettings.delete')" @click="removeField(row(item))" />
          </span>
        </template>
      </ResourceList>
    </v-card-text>
  </v-card>

  <h2 class="text-title-large mb-2">{{ t('searchSettings.settingsTitle') }}</h2>
  <SettingsFormView name="Search" embedded />

  <SearchFieldDialog :field-id="editing" @close="editing = null" @saved="saved" />
</template>

<style scoped>
.intro {
  max-width: 80ch;
}
.relevance {
  display: flex;
  align-items: center;
  gap: 8px;
  min-width: 140px;
}
.relevance__number {
  min-width: 4ch;
  text-align: end;
  white-space: nowrap;
}
</style>

<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Document types (s_core_documents): what each is for, its number range and how many documents exist.
import { mdiPlus } from '@mdi/js';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { DocumentTypeListItem, DocumentTypeOptions } from '../../api/types/document-settings';
import PageHeader from '../../components/PageHeader.vue';
import { problemKey } from '../../composables/useSave';
import { formatNumber } from '../../format';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import LogoTextSettings from './LogoTextSettings.vue';
import NewDocumentTypeDialog from './NewDocumentTypeDialog.vue';

const { t, te } = useI18n();
const router = useRouter();
const session = useSessionStore();
const classicModule = computed(() => findMenuItemByController(session.menu, 'Config'));

const types = ref<DocumentTypeListItem[] | null>(null);
const options = ref<DocumentTypeOptions | null>(null);
const loadError = ref<string | null>(null);
const creating = ref(false);

Promise.all([
  session.api().get<{ data: DocumentTypeListItem[] }>('/document-types'),
  session.api().get<DocumentTypeOptions>('/document-types/options'),
]).then(([list, choices]) => {
  types.value = list.data;
  options.value = choices;
}, (error: unknown) => {
  if (!(error instanceof ApiError)) {
    throw error;
  }
  loadError.value = t(problemKey(error.problem));
});

function purpose(type: DocumentTypeListItem): string {
  const key = `documentTypes.purpose.${type.key ?? ''}`;

  return type.key !== null && te(key) ? t(key) : t('documentTypes.own');
}

const range = (name: string) => options.value?.numberRanges.find((item) => item.name === name);
</script>

<template>
  <PageHeader :title="t('documentTypes.title')" :subtitle="t('documentTypes.intro')" preview :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null">
    <template v-if="session.can('config', 'create') && options" #actions>
      <v-btn variant="tonal" :prepend-icon="mdiPlus" @click="creating = true">{{ t('documentTypes.create') }}</v-btn>
    </template>
  </PageHeader>
  <p class="intro mb-4">{{ t('documentTypes.unchanged') }}</p>

  <v-alert v-if="loadError" type="error" variant="tonal" role="alert">{{ loadError }}</v-alert>
  <v-progress-linear v-else-if="types === null" indeterminate :aria-label="t('documentTypes.loading')" />
  <v-table v-else>
    <thead>
      <tr>
        <th scope="col">{{ t('documentTypes.column.name') }}</th>
        <th scope="col">{{ t('documentTypes.column.numbers') }}</th>
        <th scope="col" class="text-end">{{ t('documentTypes.column.next') }}</th>
        <th scope="col" class="text-end">{{ t('documentTypes.column.documents') }}</th>
      </tr>
    </thead>
    <tbody>
      <tr v-for="type in types" :key="type.id">
        <td class="py-2">
          <router-link :to="{ name: 'document-type', params: { id: type.id } }" class="font-weight-medium">{{ type.label }}</router-link>
          <div class="text-body-2 text-medium-emphasis">{{ purpose(type) }}</div>
        </td>
        <td>{{ range(type.numbers)?.description || type.numbers }}</td>
        <!-- without thousands separators, as printed on documents -->
        <td class="text-end">{{ range(type.numbers)?.next ?? '–' }}</td>
        <td class="text-end">{{ formatNumber(type.documentCount) }}</td>
      </tr>
    </tbody>
  </v-table>

  <LogoTextSettings v-if="types" />
  <NewDocumentTypeDialog v-if="types && options" v-model:open="creating" :types="types" :options="options" @created="router.push({ name: 'document-type', params: { id: $event } })" />
</template>

<style scoped>
.intro {
  max-width: 80ch;
}
</style>

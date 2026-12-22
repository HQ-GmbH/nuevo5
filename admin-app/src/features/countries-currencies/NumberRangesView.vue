<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Number ranges: what each is for, the last and the next number, and ranges that documents need but that are missing.
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { MissingRange, NumberRangeListItem } from '../../api/types/countries-currencies';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { rangePurpose } from './helpers';

const { t } = useI18n();
const session = useSessionStore();
const classicModule = computed(() => findMenuItemByController(session.menu, 'Config'));

const columns = computed(() => [
  { key: 'description', title: t('numberRanges.description'), link: (item: NumberRangeListItem) => ({ name: 'number-range', params: { id: item.id } }) },
  { key: 'kind', title: t('numberRanges.purpose'), exportColumns: [] },
  { key: 'number', title: t('numberRanges.last'), align: 'end' as const },
  { key: 'next', title: t('numberRanges.next'), align: 'end' as const },
  { key: 'name', title: t('numberRanges.name') },
]);

const missing = ref<MissingRange[]>([]);
session.api().get<{ data: MissingRange[] }>('/number-ranges/missing').then((answer) => {
  missing.value = answer.data;
}, (error: unknown) => {
  // Only a hint; the list below shows its own errors
  if (!(error instanceof ApiError)) {
    throw error;
  }
});
const typeNames = (range: MissingRange): string => range.documentTypes.map((type) => type.name).join(', ');
</script>

<template>
  <PageHeader
    :title="t('numberRanges.title')"
    :subtitle="t('numberRanges.intro')"
    preview
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
  >
    <template v-if="session.can('config', 'create')" #actions>
      <v-btn variant="tonal" :to="{ name: 'number-range-new' }">{{ t('numberRanges.create') }}</v-btn>
    </template>
  </PageHeader>
  <p class="range-text">{{ t('numberRanges.explanation') }}</p>

  <v-alert v-if="missing.length > 0" type="warning" variant="tonal" class="mb-4" :title="t('numberRanges.missingTitle', missing.length)">
    <p>{{ t('numberRanges.missingText') }}</p>
    <ul class="ms-6">
      <li v-for="range in missing" :key="range.name">
        {{ t('numberRanges.missingItem', { types: typeNames(range), name: range.name }) }}
        <router-link v-if="session.can('config', 'create')" :to="{ name: 'number-range-new', query: { name: range.name, description: typeNames(range) } }" :aria-label="`${t('numberRanges.missingCreate')}: ${range.name}`">{{ t('numberRanges.missingCreate') }}</router-link>
      </li>
    </ul>
  </v-alert>

  <ResourceList resource="/number-ranges" item-key="id" :columns="columns" :search-label="t('numberRanges.search')" url-state="" exportable :empty-text="t('numberRanges.empty')">
    <template #item.description="{ item }">
      <router-link :to="{ name: 'number-range', params: { id: item.id } }" class="row-link">{{ item.description || item.name }}</router-link>
    </template>
    <template #item.kind="{ item }">{{ rangePurpose(item, t) }}</template>
    <!-- Without thousands separators, as printed on invoices -->
    <template #item.number="{ item }">{{ item.number }}</template>
    <template #item.next="{ item }"><strong>{{ item.next }}</strong></template>
  </ResourceList>
</template>

<style scoped>
.range-text {
  max-width: 80ch;
}
</style>

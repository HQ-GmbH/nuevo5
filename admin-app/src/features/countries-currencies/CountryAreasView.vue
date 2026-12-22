<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Zones of countries, with the countries and tax rules that depend on them.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { CountryAreaListItem } from '../../api/types/countries-currencies';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { zoneName } from './helpers';

const { t } = useI18n();
const session = useSessionStore();
const classicModule = computed(() => findMenuItemByController(session.menu, 'Config'));

const columns = computed(() => [
  { key: 'name', title: t('countryAreas.name'), align: 'start' as const, link: (item: CountryAreaListItem) => ({ name: 'country-area', params: { id: item.id } }) },
  { key: 'active', title: t('baseData.active') },
  { key: 'countryCount', title: t('countryAreas.countries'), align: 'end' as const },
  { key: 'taxRuleCount', title: t('countryAreas.taxRules'), format: 'number' as const },
]);
</script>

<template>
  <PageHeader
    :title="t('countryAreas.title')"
    :subtitle="t('countryAreas.intro')"
    preview
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
  >
    <template v-if="session.can('config', 'create')" #actions>
      <v-btn color="primary" variant="flat" :to="{ name: 'country-area-new' }">{{ t('countryAreas.create') }}</v-btn>
    </template>
  </PageHeader>
  <ResourceList
    resource="/country-areas"
    item-key="id"
    :columns="columns"
    :search-label="t('countryAreas.name')"
    url-state=""
    exportable
    :empty-text="t('countryAreas.empty')"
  >
    <template #item.name="{ item }">
      <router-link :to="{ name: 'country-area', params: { id: item.id } }" class="row-link">{{ zoneName(item.name) }}</router-link>
    </template>
    <template #item.active="{ item }">{{ t(item.active ? 'baseData.yes' : 'baseData.no') }}</template>
    <template #item.countryCount="{ item }">{{ t('countryAreas.countryCount', { active: item.activeCountryCount, total: item.countryCount }) }}</template>
  </ResourceList>
</template>

<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Sortings of categories and search in their order.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { SortingCriterion, SortingSummary } from '../../api/types/search-settings';
import PageHeader from '../../components/PageHeader.vue';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import ElementList from './components/ElementList.vue';
import SearchTabs from './components/SearchTabs.vue';

const { t } = useI18n();
const session = useSessionStore();
const classicModule = computed(() => findMenuItemByController(session.menu, 'Config'));

function criterion(item: SortingCriterion): string {
  if (item.type === 'unknown') {
    return t('searchSettings.unknownCriterion', { class: item.key ?? '' });
  }
  const name = item.type === 'attribute' ? t('searchSettings.attributeNamed', { field: item.field ?? '' }) : t(`searchSettings.criterion.${item.type}`);

  return `${name} (${t(item.direction === 'DESC' ? 'searchSettings.descending' : 'searchSettings.ascending')})`;
}
</script>

<template>
  <PageHeader :title="t('searchSettings.sortingsTitle')" :subtitle="t('searchSettings.sortingsIntro')" :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null">
    <template v-if="session.can('config', 'create')" #actions>
      <v-btn color="primary" variant="flat" :to="{ name: 'search-sorting-new' }">{{ t('searchSettings.newSorting') }}</v-btn>
    </template>
  </PageHeader>
  <SearchTabs />
  <v-alert type="info" variant="tonal" density="compact" class="mb-4">
    {{ t('searchSettings.sortingsWhere') }}
    <router-link :to="{ name: 'search-settings', query: { field: 'searchSortings' } }">{{ t('searchSettings.chooseForSearch') }}</router-link>
  </v-alert>
  <ElementList
    type="sorting"
    resource="/search-sortings"
    :title="(sorting: SortingSummary) => sorting.label"
    :details="(sorting: SortingSummary) => sorting.criteria.map(criterion).join(', ')"
    :link="(sorting: SortingSummary) => ({ name: 'search-sorting', params: { id: String(sorting.id) } })"
    :deletable="() => true"
  />
</template>

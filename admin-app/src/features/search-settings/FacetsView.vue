<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Filters of categories and search in their order.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { FacetSummary } from '../../api/types/search-settings';
import PageHeader from '../../components/PageHeader.vue';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import ElementList from './components/ElementList.vue';
import SearchTabs from './components/SearchTabs.vue';

const { t } = useI18n();
const session = useSessionStore();
const classicModule = computed(() => findMenuItemByController(session.menu, 'Config'));

function details(facet: FacetSummary): string {
  const kind = facet.type === 'unknown' ? t('searchSettings.unknownFacet', { class: facet.className ?? '' }) : t(`searchSettings.facetType.${facet.type}`);

  return [kind, ...(facet.label && facet.label !== facet.name ? [t('searchSettings.inShop', { label: facet.label })] : [])].join(' · ');
}
</script>

<template>
  <PageHeader :title="t('searchSettings.facetsTitle')" :subtitle="t('searchSettings.facetsIntro')" :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null">
    <template v-if="session.can('config', 'create')" #actions>
      <v-btn color="primary" variant="flat" :to="{ name: 'search-facet-new' }">{{ t('searchSettings.newFacet') }}</v-btn>
    </template>
  </PageHeader>
  <SearchTabs />
  <v-alert type="info" variant="tonal" density="compact" class="mb-4">
    {{ t('searchSettings.facetsWhere') }}
    <router-link :to="{ name: 'search-settings', query: { field: 'searchFacets' } }">{{ t('searchSettings.chooseForSearch') }}</router-link>
  </v-alert>
  <ElementList
    type="facet"
    resource="/search-facets"
    :title="(facet: FacetSummary) => facet.name"
    :details="details"
    :link="(facet: FacetSummary) => ({ name: 'search-facet', params: { id: String(facet.id) } })"
    :deletable="(facet: FacetSummary) => facet.deletable"
  />
</template>

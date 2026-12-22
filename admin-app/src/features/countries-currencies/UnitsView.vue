<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Units for the content and base price of products.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { UnitListItem } from '../../api/types/countries-currencies';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';

const { t } = useI18n();
const session = useSessionStore();
const classicModule = computed(() => findMenuItemByController(session.menu, 'Config'));

const columns = computed(() => [
  { key: 'name', title: t('units.name'), link: (item: UnitListItem) => ({ name: 'unit', params: { id: item.id } }) },
  { key: 'unit', title: t('units.unit') },
  { key: 'articleCount', title: t('units.articles'), format: 'number' as const },
]);
</script>

<template>
  <PageHeader
    :title="t('units.title')"
    :subtitle="t('units.intro')"
    preview
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
  >
    <template v-if="session.can('config', 'create')" #actions>
      <v-btn color="primary" variant="flat" :to="{ name: 'unit-new' }">{{ t('units.create') }}</v-btn>
    </template>
  </PageHeader>
  <ResourceList
    resource="/units"
    item-key="id"
    :columns="columns"
    :search-label="t('units.search')"
    url-state=""
    exportable
    :empty-text="t('units.empty')"
  > </ResourceList>
</template>

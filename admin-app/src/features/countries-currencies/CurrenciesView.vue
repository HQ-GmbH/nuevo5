<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Currencies with their rate and the way prices look in them.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { CurrencyListItem } from '../../api/types/countries-currencies';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { formatRate, priceExample } from './helpers';

const { t } = useI18n();
const session = useSessionStore();
const classicModule = computed(() => findMenuItemByController(session.menu, 'Config'));

const columns = computed(() => [
  { key: 'name', title: t('currencies.name'), link: (item: CurrencyListItem) => ({ name: 'currency', params: { id: item.id } }) },
  { key: 'code', title: t('currencies.code') },
  { key: 'factor', title: t('currencies.factor'), align: 'end' as const },
  { key: 'symbol', title: t('currencies.exampleColumn'), align: 'end' as const, exportColumns: [{ key: 'symbol', title: t('currencies.symbol') }] },
  { key: 'standard', title: t('currencies.standard') },
  { key: 'shopCount', title: t('currencies.shops'), format: 'number' as const },
  { key: 'position', title: t('baseData.position'), format: 'number' as const },
]);
</script>

<template>
  <PageHeader
    :title="t('currencies.title')"
    :subtitle="t('currencies.intro')"
    preview
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
  >
    <template v-if="session.can('config', 'create')" #actions>
      <v-btn color="primary" variant="flat" :to="{ name: 'currency-new' }">{{ t('currencies.create') }}</v-btn>
    </template>
  </PageHeader>
  <ResourceList
    resource="/currencies"
    item-key="id"
    :columns="columns"
    :search-label="t('currencies.search')"
    url-state=""
    exportable
    :empty-text="t('currencies.empty')"
  >
    <template #item.factor="{ item }">{{ formatRate(item.factor) }}</template>
    <template #item.symbol="{ item }">{{ priceExample(10 * item.factor, item.symbol, item.symbolPosition) }}</template>
    <template #item.standard="{ item }">{{ t(item.standard ? 'baseData.yes' : 'baseData.no') }}</template>
  </ResourceList>
</template>

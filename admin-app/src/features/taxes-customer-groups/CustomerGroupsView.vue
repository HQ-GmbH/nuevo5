<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Customer groups: list with the settings that differ most between groups.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { CustomerGroupListItem } from '../../api/types/taxes-customer-groups';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { formatMoney, formatPercent } from '../../format';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { useCurrency } from './groups';

const { t } = useI18n();
const session = useSessionStore();
const currency = useCurrency();
const classicModule = computed(() => findMenuItemByController(session.menu, 'Config'));

const columns = computed(() => [
  { key: 'name', title: t('customerGroups.name'), link: (item: CustomerGroupListItem) => ({ name: 'customer-group', params: { id: item.id } }) },
  { key: 'key', title: t('customerGroups.key') },
  { key: 'showGross', title: t('customerGroups.prices') },
  { key: 'discount', title: t('customerGroups.discount'), align: 'end' as const },
  { key: 'minimumOrder', title: t('customerGroups.minimumOrder'), align: 'end' as const },
  { key: 'customerCount', title: t('customerGroups.customers'), format: 'number' as const },
]);
</script>

<template>
  <PageHeader
    :title="t('customerGroups.title')"
    :subtitle="t('customerGroups.intro')"
    preview
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
  >
    <template v-if="session.can('config', 'create')" #actions>
      <v-btn color="primary" variant="flat" :to="{ name: 'customer-group-new' }">{{ t('customerGroups.create') }}</v-btn>
    </template>
  </PageHeader>
  <ResourceList resource="/customer-groups" item-key="id" :columns="columns" :search-label="t('customerGroups.searchLabel')" url-state="" exportable>
    <template #item.showGross="{ item }">{{ t(item.showGross ? 'customerGroups.gross' : 'customerGroups.net') }}</template>
    <template #item.discount="{ item }">{{ item.discount > 0 ? formatPercent(item.discount as number) : '–' }}</template>
    <template #item.minimumOrder="{ item }">{{ item.minimumOrder > 0 ? formatMoney(item.minimumOrder as number, currency) : '–' }}</template>
  </ResourceList>
</template>

<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Price groups: list of the discounts by quantity that several articles share.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { PriceGroupListItem } from '../../api/types/taxes-customer-groups';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { formatPercent } from '../../format';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';

const { t } = useI18n();
const session = useSessionStore();
const classicModule = computed(() => findMenuItemByController(session.menu, 'Config'));

const columns = computed(() => [
  { key: 'name', title: t('priceGroups.name'), link: (item: PriceGroupListItem) => ({ name: 'price-group', params: { id: item.id } }) },
  { key: 'discountCount', title: t('priceGroups.discounts'), format: 'number' as const },
  { key: 'highestDiscount', title: t('priceGroups.highest'), align: 'end' as const },
  { key: 'articleCount', title: t('priceGroups.articles'), format: 'number' as const },
]);
</script>

<template>
  <PageHeader
    :title="t('priceGroups.title')"
    :subtitle="t('priceGroups.intro')"
    preview
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
  >
    <template v-if="session.can('config', 'create')" #actions>
      <v-btn color="primary" variant="flat" :to="{ name: 'price-group-new' }">{{ t('priceGroups.create') }}</v-btn>
    </template>
  </PageHeader>
  <ResourceList resource="/price-groups" item-key="id" :columns="columns" :search-label="t('priceGroups.name')" url-state="" exportable :empty-text="t('priceGroups.empty')">
    <template #item.highestDiscount="{ item }">{{ formatPercent(item.highestDiscount as number | null) }}</template>
  </ResourceList>
</template>

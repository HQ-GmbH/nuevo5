<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Partners: list with tracking code, commission and turnover (docs/backend/banners-partners.md). The search is not kept
// in the address, because it finds names of persons.
import { mdiPlus } from '@mdi/js';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import type { PartnerListItem } from '../../api/types/banners-partners';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';

const { t } = useI18n();
const session = useSessionStore();
const router = useRouter();

const classicModule = computed(() => findMenuItemByController(session.menu, 'Partner'));
const columns = computed(() => [
  { key: 'company', title: t('partners.field.company') },
  { key: 'trackingCode', title: t('partners.field.trackingCode') },
  { key: 'active', title: t('partners.column.status') },
  { key: 'date', title: t('partners.column.date'), format: 'date' as const },
  { key: 'percent', title: t('partners.field.percent'), format: 'percent' as const },
  { key: 'monthTurnover', title: t('partners.column.monthTurnover'), format: 'money' as const, currencyKey: 'currency', exportColumns: [{ key: 'monthTurnover', title: t('partners.column.monthTurnover') }] },
  { key: 'yearTurnover', title: t('partners.column.yearTurnover'), format: 'money' as const, currencyKey: 'currency', exportColumns: [{ key: 'yearTurnover', title: t('partners.column.yearTurnover') }, { key: 'currency', title: t('partners.column.currency') }] },
  { key: 'contact', title: t('partners.field.contact') },
  { key: 'email', title: t('partners.field.email') },
]);
const filters = computed(() => [{ key: 'active', title: t('partners.active') }]);

function row(item: Record<string, unknown>): PartnerListItem {
  return item as unknown as PartnerListItem;
}
</script>

<template>
  <PageHeader
    :title="t('partners.title')"
    :subtitle="t('partners.intro')"
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
  >
    <template #actions>
      <v-btn v-if="session.can('partner', 'create')" color="primary" variant="flat" :prepend-icon="mdiPlus" :to="{ name: 'partner-new' }">{{ t('partners.create') }}</v-btn>
    </template>
  </PageHeader>

  <ResourceList
    resource="/partners"
    item-key="id"
    :columns="columns"
    :filters="filters"
    :search-label="t('partners.search')"
    :empty-text="t('partners.empty')"
    column-chooser
    exportable
    clickable
    @select="(item) => router.push({ name: 'partner', params: { id: String(row(item).id) } })"
  >
    <template #item.company="{ item }">
      <router-link :to="{ name: 'partner', params: { id: String(row(item).id) } }" class="row-link" @click.stop>{{ row(item).company || row(item).trackingCode || row(item).id }}</router-link>
    </template>
    <template #item.trackingCode="{ item }"><code>{{ row(item).trackingCode }}</code></template>
    <template #item.active="{ item }">
      <v-chip size="small" variant="tonal" :color="row(item).active ? 'success' : 'secondary'">{{ t(row(item).active ? 'partners.active' : 'partners.inactive') }}</v-chip>
    </template>
  </ResourceList>
  <p class="text-body-2 text-medium-emphasis mt-3">{{ t('partners.statistic.basis') }}</p>
</template>

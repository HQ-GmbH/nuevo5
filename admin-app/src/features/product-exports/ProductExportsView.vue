<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Product exports: list with search and filters (docs/backend/product-exports.md).
import { mdiPlus } from '@mdi/js';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import type { ProductExportListItem } from '../../api/types/product-exports';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { formatDateTime } from '../../format';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { durationText, FORMATS, LIVE, ONLY_CRON } from './productExports';

const { t, locale } = useI18n();
const session = useSessionStore();
const router = useRouter();

const classicModule = computed(() => findMenuItemByController(session.menu, 'ProductFeed'));
const columns = computed(() => [
  { key: 'name', title: t('productExports.field.name') },
  { key: 'active', title: t('productExports.field.active') },
  { key: 'fileName', title: t('productExports.field.fileName') },
  { key: 'formatId', title: t('productExports.field.formatId') },
  { key: 'interval', title: t('productExports.field.interval') },
  { key: 'shopName', title: t('productExports.field.shopId') },
  { key: 'articleCount', title: t('productExports.articles'), format: 'number' as const },
  { key: 'lastExport', title: t('productExports.lastExport') },
]);
const filters = computed(() => [
  { key: 'active', title: t('productExports.field.active'), type: 'select' as const, options: [{ value: 'true', label: t('productExports.active') }, { value: 'false', label: t('productExports.inactive') }] },
  { key: 'formatId', title: t('productExports.field.formatId'), type: 'select' as const, options: Object.entries(FORMATS).map(([value, name]) => ({ value, label: t(`productExports.format.${name}`) })) },
  { key: 'shopId', title: t('productExports.field.shopId'), entity: 'shop' },
]);

function row(item: Record<string, unknown>): ProductExportListItem {
  return item as unknown as ProductExportListItem;
}

function formatName(id: number): string {
  const name = (FORMATS as Record<number, string | undefined>)[id];

  return name === undefined ? String(id) : t(`productExports.format.${name}`);
}

function intervalName(seconds: number): string {
  return seconds === LIVE ? t('productExports.interval.live') : seconds === ONLY_CRON ? t('productExports.interval.cron') : durationText(seconds, locale.value);
}
</script>

<template>
  <PageHeader
    :title="t('productExports.title')"
    :subtitle="t('productExports.intro')"
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
  >
    <template #actions>
      <v-btn v-if="session.can('productfeed', 'create')" color="primary" variant="flat" :prepend-icon="mdiPlus" :to="{ name: 'product-export-new' }">{{ t('productExports.create') }}</v-btn>
    </template>
  </PageHeader>

  <ResourceList
    resource="/product-exports"
    item-key="id"
    :columns="columns"
    :filters="filters"
    :search-label="t('productExports.search')"
    :empty-text="t('productExports.empty')"
    url-state=""
    column-chooser
    exportable
    clickable
    @select="(item) => router.push({ name: 'product-export', params: { id: String(row(item).id) } })"
  >
    <template #item.name="{ item }">
      <router-link :to="{ name: 'product-export', params: { id: String(row(item).id) } }" class="row-link" @click.stop>{{ row(item).name || row(item).fileName }}</router-link>
    </template>
    <template #item.active="{ item }">
      <v-chip size="small" variant="tonal" :color="row(item).active ? 'success' : 'secondary'">{{ t(row(item).active ? 'productExports.active' : 'productExports.inactive') }}</v-chip>
    </template>
    <template #item.formatId="{ item }"><span class="text-no-wrap">{{ formatName(row(item).formatId) }}</span></template>
    <template #item.interval="{ item }">{{ intervalName(row(item).interval) }}</template>
    <template #item.shopName="{ item }">{{ row(item).shopId === null ? t('productExports.defaultShop') : row(item).shopName ?? t('productExports.shopGone') }}</template>
    <template #item.lastExport="{ item }">{{ row(item).lastExport === null ? t('productExports.never') : formatDateTime(row(item).lastExport, locale) }}</template>
  </ResourceList>
</template>

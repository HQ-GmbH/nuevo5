<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// All shops and language shops with their public address.
import { mdiOpenInNew } from '@mdi/js';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { ShopListItem } from '../../api/types/shops';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';

const { t } = useI18n();
const session = useSessionStore();
const classicModule = computed(() => findMenuItemByController(session.menu, 'Config'));

const columns = computed(() => [
  { key: 'name', title: t('shopForm.column.name'), link: (item: ShopListItem) => ({ name: 'shop', params: { id: item.id } }) },
  { key: 'mainName', title: t('shopForm.column.type'), exportColumns: [{ key: 'mainName', title: t('shopForm.main') }] },
  { key: 'host', title: t('shopForm.column.url'), exportColumns: [{ key: 'url', title: t('shopForm.column.url') }] },
  { key: 'locale', title: t('shopForm.column.locale') },
  { key: 'currency', title: t('shopForm.column.currency') },
  { key: 'active', title: t('shopForm.column.active'), format: 'boolean' as const },
  { key: 'position', title: t('shopForm.column.position'), format: 'number' as const },
]);
const booleanFilters = computed(() => [{ key: 'active', title: t('shopForm.column.active') }]);

function kind(shop: ShopListItem): string {
  if (shop.default) {
    return t('shopForm.kind.default');
  }

  return shop.mainId === null ? t('shopForm.kind.main') : t('shopForm.kind.language', { name: shop.mainName ?? `#${shop.mainId}` });
}
</script>

<template>
  <PageHeader
    :title="t('shopForm.title')"
    :subtitle="t('shopForm.intro')"
    preview
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
  >
    <template v-if="session.can('config', 'create')" #actions>
      <v-btn color="primary" variant="flat" :to="{ name: 'shop-new' }">{{ t('shopForm.create') }}</v-btn>
    </template>
  </PageHeader>
  <ResourceList
    resource="/shops/overview"
    item-key="id"
    :columns="columns"
    :boolean-filters="booleanFilters"
    :search-label="t('shopForm.search')"
    url-state=""
    exportable
    :empty-text="t('shopForm.empty')"
  >
    <template #item.mainName="{ item }">{{ kind(item) }}</template>
    <template #item.host="{ item }">
      <a v-if="item.url && item.active" :href="item.url" target="_blank" rel="noopener noreferrer">{{ item.url }}<v-icon :icon="mdiOpenInNew" size="16" class="ms-1" aria-hidden="true" /><span class="d-sr-only">{{ t('shopForm.newWindow') }}</span></a>
      <template v-else>{{ item.url }}</template>
    </template>
  </ResourceList>
</template>

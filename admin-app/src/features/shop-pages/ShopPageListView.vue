<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// All shop pages as a list with search in the content, filters and export.
import { mdiDeleteOutline } from '@mdi/js';
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { PageGroup, ShopPage, ShopPageListItem } from '../../api/types/shop-pages';
import ResourceList from '../../components/ResourceList.vue';
import { useDelete } from '../../composables/useDelete';
import { shopTitle, useShops } from '../../composables/useShops';
import type { ListFilter } from '../../lists';
import { useSessionStore } from '../../stores/session';
import ShopPagesHeader from './ShopPagesHeader.vue';

const { t } = useI18n();
const session = useSessionStore();
const { shops } = useShops();
const list = ref<{ reload: () => Promise<void> } | null>(null);
const groups = ref<PageGroup[]>([]);
/** Subpages of the page to delete: they become main pages */
const children = ref<string[]>([]);
const asking = ref(false);
const { remove, busy, error } = useDelete({
  type: 'shop-page',
  path: (id) => `/shop-pages/${id}`,
  text: () => (children.value.length > 0 ? t('shopPages.delete.children', { names: children.value.join(', ') }) : t('shopPages.delete.text')),
  done: () => void list.value?.reload(),
});
async function removePage(page: ShopPageListItem): Promise<void> {
  if (asking.value || busy.value) {
    return;
  }
  asking.value = true;
  children.value = [];
  try {
    children.value = (await session.api().get<ShopPage>(`/shop-pages/${page.id}`)).children.map((child) => child.name);
  } catch {
    // deleting reports the same problem
  }
  asking.value = false;
  await remove(page.id, page.name);
}

onMounted(async () => {
  try {
    groups.value = (await session.api().get<{ data: PageGroup[] }>('/page-groups')).data;
  } catch {
    // only the choices of a filter: the list says itself if the server cannot be reached
  }
});

const columns = computed(() => [
  { key: 'name', title: t('shopPages.field.name'), link: (item: Record<string, unknown>) => ({ name: 'shop-page', params: { id: String(item.id) } }) },
  { key: 'groups', title: t('shopPages.field.groups') },
  { key: 'parent', title: t('shopPages.field.parent') },
  { key: 'shops', title: t('shopPages.field.shops') },
  { key: 'link', title: t('shopPages.field.link') },
  { key: 'active', title: t('shopPages.field.active'), format: 'boolean' as const },
  { key: 'changed', title: t('shopPages.changed'), format: 'datetime' as const },
  { key: 'id', title: t('shopPages.id') },
  ...(session.can('site', 'deleteSite') ? [{ key: 'actions', title: t('shopPages.actions'), align: 'end' as const, exportColumns: [] }] : []),
]);
const filters = computed<ListFilter[]>(() => [
  { key: 'groupId', title: t('shopPages.field.group'), type: 'select', options: groups.value.map((group) => ({ value: group.id, label: group.name })) },
  { key: 'shopId', title: t('shopPages.field.shop'), type: 'select', options: shops.value.map((shop) => ({ value: shop.id, label: shopTitle(shop) })) },
  { key: 'active', title: t('shopPages.field.active') },
  { key: 'hasLink', title: t('shopPages.hasLink') },
]);
const row = (item: unknown): ShopPageListItem => item as ShopPageListItem;
</script>

<template>
  <ShopPagesHeader create="page" />
  <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ error }}</v-alert>
  <ResourceList ref="list" resource="/shop-pages" item-key="id" :columns="columns" :filters="filters" :search-label="t('shopPages.searchContent')" :empty-text="t('shopPages.empty')" url-state="" column-chooser exportable>
    <template #[`item.groups`]="{ item }">{{ row(item).groups.join(', ') || t('shopPages.noGroup') }}</template>
    <template #[`item.shops`]="{ item }">{{ row(item).shops.join(', ') || t('shopPages.allShops') }}</template>
    <template #[`item.link`]="{ item }"><span class="page-link">{{ row(item).link }}</span></template>
    <template #[`item.actions`]="{ item }">
      <v-btn :icon="mdiDeleteOutline" size="small" variant="text" :disabled="busy || asking" :aria-label="t('shopPages.remove', { name: row(item).name })" @click="removePage(row(item))" />
    </template>
  </ResourceList>
</template>

<style scoped>
.page-link {
  overflow-wrap: anywhere;
}
</style>

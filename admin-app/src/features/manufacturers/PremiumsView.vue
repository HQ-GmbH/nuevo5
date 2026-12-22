<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Premium articles: list with the state of every entry (article missing, duplicate); deleting several at once
// (docs/backend/manufacturers.md).
import { mdiDeleteOutline, mdiPlus } from '@mdi/js';
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { PremiumFormOptions, PremiumListItem } from '../../api/types/manufacturers';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { useConfirm } from '../../composables/confirm';
import { problemKey } from '../../composables/useSave';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { chunks, sendParts } from './manufacturers';

const { t } = useI18n();
const session = useSessionStore();
const router = useRouter();
const ask = useConfirm();

const classicModule = computed(() => findMenuItemByController(session.menu, 'Premium'));
const columns = computed(() => [
  { key: 'name', title: t('premiums.column.name') },
  { key: 'number', title: t('premiums.column.number') },
  { key: 'exportNumber', title: t('premiums.column.exportNumber') },
  { key: 'shop', title: t('premiums.column.shop') },
  { key: 'startPrice', title: t('premiums.column.startPrice'), format: 'money' as const, currencyKey: 'currency' },
  { key: 'state', title: t('premiums.column.state'), exportColumns: [{ key: 'orphaned', title: t('premiums.filter.orphaned') }, { key: 'duplicate', title: t('premiums.filter.duplicate') }] },
]);
const shops = ref<PremiumFormOptions['shops']>([]);
const filters = computed(() => [
  { key: 'shopId', title: t('premiums.column.shop'), type: 'select' as const, options: shops.value.map((shop) => ({ value: shop.id, label: shop.name ?? t('premiums.all') })) },
  { key: 'orphaned', title: t('premiums.filter.orphaned'), type: 'boolean' as const },
  { key: 'duplicate', title: t('premiums.filter.duplicate'), type: 'boolean' as const },
]);
onMounted(async () => {
  try {
    shops.value = (await session.api().get<PremiumFormOptions>('/premiums/form-options')).shops;
  } catch {
    // the list shows its own error; without the shops only this filter has no choices
  }
});

const list = ref<{ reload: () => Promise<void> } | null>(null);
const selected = ref<unknown[]>([]);
const deleting = ref(false);
const messages = ref<Array<{ type: 'success' | 'error'; text: string }>>([]);

function row(item: Record<string, unknown>): PremiumListItem {
  return item as unknown as PremiumListItem;
}

function shopName(item: PremiumListItem): string {
  return item.shopId === 0 ? t('premiums.all') : item.shop ?? t('premiums.unknownShop');
}

async function deleteSelected(): Promise<void> {
  const ids = selected.value.map(Number);
  messages.value = [];
  if (!(await ask({ title: t('premiums.confirmTitle', ids.length), text: t('premiums.confirmText'), confirmLabel: t('premiums.delete'), danger: true }))) {
    return;
  }
  deleting.value = true;
  try {
    const answers: Array<{ deleted: number[] }> = [];
    try {
      await sendParts(chunks(ids), (part) => session.api().post<{ deleted: number[] }>('/premiums/delete', { ids: part }), answers);
    } finally {
      const deleted = answers.flatMap((answer) => answer.deleted).length;
      if (deleted > 0) {
        messages.value.push({ type: 'success', text: t('premiums.deleted', deleted) });
      }
      selected.value = [];
      await list.value?.reload();
    }
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    messages.value.push({ type: 'error', text: t(problemKey(error.problem)) });
  } finally {
    deleting.value = false;
  }
}
</script>

<template>
  <PageHeader
    :title="t('premiums.title')"
    :subtitle="t('premiums.intro')"
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
  >
    <template #actions>
      <v-btn v-if="session.can('premium', 'create')" color="primary" variant="flat" :prepend-icon="mdiPlus" :to="{ name: 'premium-new' }">{{ t('premiums.create') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-for="message in messages" :key="message.text" :type="message.type" variant="tonal" density="compact" class="mb-2" :role="message.type === 'success' ? 'status' : 'alert'">{{ message.text }}</v-alert>

  <ResourceList
    ref="list"
    v-model:selected="selected"
    resource="/premiums"
    item-key="id"
    :columns="columns"
    :filters="filters"
    :search-label="t('premiums.search')"
    :empty-text="t('premiums.empty')"
    url-state=""
    exportable
    :selectable="session.can('premium', 'delete')"
    clickable
    @select="(item) => router.push({ name: 'premium', params: { id: String(row(item).id) } })"
  >
    <template #bulk>
      <v-btn variant="tonal" color="error" size="small" :prepend-icon="mdiDeleteOutline" :loading="deleting" @click="deleteSelected">{{ t('premiums.deleteSelected') }}</v-btn>
    </template>
    <template #item.name="{ item }">
      <router-link :to="{ name: 'premium', params: { id: String(row(item).id) } }" class="row-link" @click.stop>{{ row(item).name ?? t('premiums.missingArticle') }}</router-link>
    </template>
    <template #item.shop="{ item }">{{ shopName(row(item)) }}</template>
    <template #item.state="{ item }">
      <v-chip v-if="row(item).orphaned" size="small" color="error" variant="tonal" class="me-1">{{ t('premiums.state.orphaned') }}</v-chip>
      <v-chip v-if="row(item).duplicate" size="small" color="warning" variant="tonal" class="me-1">{{ t('premiums.state.duplicate') }}</v-chip>
      <span v-if="!row(item).orphaned && !row(item).duplicate">{{ row(item).active ? t('premiums.state.ok') : t('premiums.state.inactive') }}</span>
    </template>
  </ResourceList>
</template>

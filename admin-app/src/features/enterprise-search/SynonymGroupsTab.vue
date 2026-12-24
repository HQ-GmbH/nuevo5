<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Synonym groups as a generic list (C2b) with shop filter; the group opens on its own page.
import { mdiContentCopy, mdiDelete } from '@mdi/js';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import ResourceList from '../../components/ResourceList.vue';
import { problemKey, SEARCH_API, type SearchOptions, type SynonymGroup, type SynonymGroupSummary } from './enterpriseSearch';
import { formatDateTime } from '../integration-tokens/integrationTokens';
import { useSessionStore } from '../../stores/session';

const props = defineProps<{ options: SearchOptions }>();
const { t, locale } = useI18n();
const session = useSessionStore();
const router = useRouter();

const list = ref<{ reload: () => Promise<void> } | null>(null);
const shopId = ref<number | null>(null);
const toDelete = ref<SynonymGroupSummary | null>(null);
const busy = ref(false);
const message = ref<{ type: 'success' | 'error'; text: string } | null>(null);

const columns = computed(() => [
  { key: 'groupName', title: t('hqSearch.synonyms.groupName') },
  { key: 'shopId', title: t('hqSearch.shop') },
  { key: 'active', title: t('hqSearch.synonyms.active') },
  { key: 'validFrom', title: t('hqSearch.synonyms.validFrom') },
  { key: 'validTo', title: t('hqSearch.synonyms.validTo') },
  { key: 'synonymCount', title: t('hqSearch.synonyms.synonymCount'), align: 'end' as const },
  { key: 'id', title: t('list.actions'), align: 'end' as const, exportColumns: [] },
]);
const booleanFilters = computed(() => [
  { key: 'active', title: t('hqSearch.synonyms.filterActive') },
  { key: 'redirect', title: t('hqSearch.synonyms.redirect') },
]);
const shopItems = computed(() => [{ title: t('hqSearch.allShops'), value: null as number | null }, ...props.options.shops.map((shop) => ({ title: shop.name, value: shop.id as number | null }))]);
type OperatorFilters = Record<string, Record<string, string | number | null>>;
const operatorFilters = computed((): OperatorFilters => {
  const result: OperatorFilters = {};
  if (shopId.value !== null) {
    result.shopId = { eq: shopId.value };
  }
  return result;
});

function group(row: Record<string, unknown>): SynonymGroupSummary {
  return row as unknown as SynonymGroupSummary;
}

function open(row: Record<string, unknown>): void {
  void router.push({ name: 'hq-synonym-group', params: { id: String(group(row).id) } });
}

async function duplicate(item: SynonymGroupSummary): Promise<void> {
  busy.value = true;
  message.value = null;
  try {
    const copy = await session.api().post<SynonymGroup>(`${SEARCH_API}/synonym-groups/${item.id}/duplicate`);
    message.value = { type: 'success', text: t('hqSearch.synonyms.duplicated', { name: copy.groupName }) };
    await list.value?.reload();
  } catch (e) {
    message.value = { type: 'error', text: t(`hqSearch.error.${problemKey(e)}`) };
  } finally {
    busy.value = false;
  }
}

async function remove(): Promise<void> {
  const item = toDelete.value;
  if (!item) {
    return;
  }
  busy.value = true;
  message.value = null;
  try {
    await session.api().delete(`${SEARCH_API}/synonym-groups/${item.id}`);
    message.value = { type: 'success', text: t('hqSearch.deleted', { name: item.groupName }) };
    await list.value?.reload();
  } catch (e) {
    message.value = { type: 'error', text: t(`hqSearch.error.${problemKey(e)}`) };
  } finally {
    busy.value = false;
    toDelete.value = null;
  }
}
</script>

<template>
  <div>
    <p class="mb-2">{{ t('hqSearch.synonyms.intro') }} {{ t('hqSearch.reindexNote') }}</p>
    <div class="d-flex flex-wrap align-center ga-4 mb-2">
      <v-select v-model="shopId" :items="shopItems" :label="t('hqSearch.shop')" hide-details class="shop" />
      <v-spacer />
      <v-btn v-if="options.privileges.create" color="primary" variant="tonal" :to="{ name: 'hq-synonym-group-new' }">{{ t('hqSearch.synonyms.create') }}</v-btn>
    </div>
    <v-alert v-if="message" :type="message.type" variant="tonal" class="mb-2" role="status" closable @click:close="message = null">{{ message.text }}</v-alert>

    <ResourceList
      ref="list"
      :resource="`${SEARCH_API}/synonym-groups`"
      item-key="id"
      :columns="columns"
      :boolean-filters="booleanFilters"
      :operator-filters="operatorFilters"
      @select="open"
    >
      <template #item.groupName="{ item }">
        <router-link :to="{ name: 'hq-synonym-group', params: { id: String(group(item).id) } }" @click.stop>{{ group(item).groupName }}</router-link>
        <div v-if="group(item).synonyms.length > 0" class="text-caption text-medium-emphasis synonyms">{{ group(item).synonyms.join(', ') }}</div>
      </template>
      <template #item.shopId="{ item }">{{ group(item).shopName ?? group(item).shopId }}</template>
      <template #item.active="{ item }">{{ group(item).active ? t('hqSearch.yes') : t('hqSearch.no') }}</template>
      <template #item.validFrom="{ item }">{{ group(item).validFrom ? formatDateTime(group(item).validFrom, locale) : '' }}</template>
      <template #item.validTo="{ item }">{{ group(item).validTo ? formatDateTime(group(item).validTo, locale) : '' }}</template>
      <template #item.id="{ item }">
        <v-btn
          v-if="options.privileges.create"
          :icon="mdiContentCopy"
          variant="text"
          size="small"
          :disabled="busy"
          :aria-label="`${t('hqSearch.duplicate')}: ${group(item).groupName}`"
          @click.stop="duplicate(group(item))"
        />
        <v-btn
          v-if="options.privileges.delete"
          :icon="mdiDelete"
          variant="text"
          size="small"
          :disabled="busy"
          :aria-label="`${t('hqSearch.delete')}: ${group(item).groupName}`"
          @click.stop="toDelete = group(item)"
        />
      </template>
    </ResourceList>

    <v-dialog :model-value="toDelete !== null" max-width="480" @update:model-value="toDelete = null">
      <v-card>
        <v-card-title tag="h2">{{ t('hqSearch.synonyms.deleteTitle') }}</v-card-title>
        <v-card-text>{{ t('hqSearch.synonyms.deleteText', { name: toDelete?.groupName ?? '' }) }}</v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn :disabled="busy" @click="toDelete = null">{{ t('hqSearch.cancel') }}</v-btn>
          <v-btn color="error" :loading="busy" @click="remove">{{ t('hqSearch.delete') }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<style scoped>
.shop {
  min-width: 220px;
  max-width: 360px;
}
.synonyms {
  max-width: 50ch;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
</style>

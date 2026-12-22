<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Articles that match the conditions of the form, saved or not, for a shop, a currency and a customer group. Follows the
// input after a short pause.
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { ProductCondition, ProductStreamFormOptions, ProductStreamPreview } from '../../api/types/product-streams';
import ShopSelect from '../../components/ShopSelect.vue';
import { useShops } from '../../composables/useShops';
import { formatMoney, formatNumber } from '../../format';
import { useSessionStore } from '../../stores/session';
import { type PreviewState, previewStateOf } from './productStreams';

const props = defineProps<{
  conditions: ProductCondition[];
  unsupported: string[];
  streamId: number | null;
  sortingId: number | null;
  options: ProductStreamFormOptions;
}>();
const { t, locale } = useI18n();
const session = useSessionStore();
const { shops } = useShops();

const LIMIT = 10;
const DELAY_MS = 700;
const shopId = ref<number | null>(null);
const currencyId = ref<number | null>(props.options.currencies[0]?.id ?? null);
const customerGroupKey = ref<string | null>(props.options.customerGroups[0]?.key ?? null);
const page = ref(1);
const result = ref<ProductStreamPreview | null>(null);
const state = ref<PreviewState>('idle');
const loading = ref(false);
const pages = computed(() => Math.max(1, Math.ceil((result.value?.total ?? 0) / LIMIT)));

watch(shops, (list) => {
  shopId.value ??= (list.find((shop) => shop.default) ?? list[0])?.id ?? null;
}, { immediate: true });

let request = 0;
let timer: ReturnType<typeof setTimeout> | undefined;

async function load(): Promise<void> {
  const current = ++request;
  if (shopId.value === null || (props.conditions.length === 0 && props.unsupported.length === 0)) {
    result.value = null;
    state.value = 'incomplete';
    loading.value = false;
    return;
  }
  loading.value = true;
  try {
    const answer = await session.api().post<ProductStreamPreview>('/product-streams/preview', {
      conditions: props.conditions,
      ...(props.streamId !== null ? { streamId: props.streamId, unsupportedConditions: props.unsupported } : {}),
      sortingId: props.sortingId,
      shopId: shopId.value,
      currencyId: currencyId.value,
      customerGroupKey: customerGroupKey.value,
      page: page.value,
      limit: LIMIT,
    });
    if (current === request) {
      result.value = answer;
      state.value = 'idle';
    }
  } catch (error) {
    if (current === request) {
      result.value = null;
      state.value = error instanceof ApiError ? previewStateOf(error.problem) : 'failed';
    }
  } finally {
    if (current === request) {
      loading.value = false;
    }
  }
}

function later(): void {
  page.value = 1;
  clearTimeout(timer);
  timer = setTimeout(() => void load(), DELAY_MS);
}
watch([() => JSON.stringify([props.conditions, props.unsupported, props.sortingId]), shopId, currencyId, customerGroupKey], later, { immediate: true });
onBeforeUnmount(() => {
  clearTimeout(timer);
  request++;
});

function show(next: number): void {
  page.value = next;
  void load();
}
</script>

<template>
  <p class="text-body-medium mt-0 mb-3">{{ t('productStreams.previewIntro') }}</p>
  <div class="preview-context mb-3">
    <ShopSelect v-model="shopId" />
    <v-select v-model="currencyId" :items="options.currencies" item-title="name" item-value="id" :label="t('productStreams.currency')" />
    <v-select v-model="customerGroupKey" :items="options.customerGroups" item-title="name" item-value="key" :label="t('productStreams.customerGroup')" />
  </div>
  <div class="preview-progress"><v-progress-linear v-if="loading" indeterminate height="3" :aria-label="t('list.loading')" /></div>
  <div role="status">
    <p v-if="state === 'incomplete'" class="text-body-medium mt-0 text-medium-emphasis">{{ t('productStreams.previewIncomplete') }}</p>
    <v-alert v-else-if="state === 'shop'" type="info" variant="tonal" density="compact">{{ t('productStreams.previewShop') }}</v-alert>
    <v-alert v-else-if="state === 'failed'" type="warning" variant="tonal" density="compact">
      {{ t('productStreams.previewFailed') }}
      <v-btn size="small" variant="text" @click="load">{{ t('productStreams.retry') }}</v-btn>
    </v-alert>
    <template v-else-if="result">
      <p class="font-weight-medium mt-0 mb-1">{{ t('productStreams.previewCount', { count: formatNumber(result.total, 0, locale) }, result.total) }}</p>
      <p v-if="result.total === 0" class="text-body-medium mt-0">{{ t('productStreams.previewEmpty') }}</p>
    </template>
  </div>
  <template v-if="result && result.items.length > 0">
    <v-table density="compact">
      <thead>
        <tr>
          <th scope="col">{{ t('productStreams.articleName') }}</th>
          <th scope="col" class="text-end">{{ t('productStreams.price') }}</th>
          <th scope="col" class="text-end">{{ t('productStreams.stock') }}</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="item in result.items" :key="item.id">
          <td>
            <router-link :to="{ name: 'article', params: { id: String(item.id) } }">{{ item.name }}</router-link>
            <div class="text-body-small text-medium-emphasis">{{ item.number }}</div>
          </td>
          <td class="text-end text-no-wrap">{{ formatMoney(item.price, result.currency, locale) }}</td>
          <td class="text-end">{{ formatNumber(item.stock, 0, locale) }}</td>
        </tr>
      </tbody>
    </v-table>
    <v-pagination v-if="pages > 1" :model-value="page" :length="pages" :total-visible="3" density="compact" class="mt-2" @update:model-value="show" />
  </template>
</template>

<style scoped>
.preview-context {
  display: grid;
  gap: 0 12px;
  grid-template-columns: repeat(auto-fit, minmax(min(180px, 100%), 1fr));
}
/* Keeps its height, so the list does not jump while loading */
.preview-progress {
  height: 3px;
  margin-bottom: 8px;
}
</style>

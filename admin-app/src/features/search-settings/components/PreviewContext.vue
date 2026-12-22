<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Shop, currency and customer group of a preview, starting with the main shop.
import { watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { PreviewContextOptions } from '../../../api/types/search-settings';
import ShopSelect from '../../../components/ShopSelect.vue';
import { useShops } from '../../../composables/useShops';

const props = defineProps<{ options: PreviewContextOptions }>();
const shopId = defineModel<number | null>('shopId', { required: true });
const currencyId = defineModel<number | null>('currencyId', { required: true });
const customerGroupKey = defineModel<string | null>('customerGroupKey', { required: true });
const { t } = useI18n();
const { shops } = useShops();

currencyId.value ??= props.options.currencies[0]?.id ?? null;
customerGroupKey.value ??= props.options.customerGroups[0]?.key ?? null;
watch(shops, (list) => {
  shopId.value ??= (list.find((shop) => shop.default) ?? list[0])?.id ?? null;
}, { immediate: true });
</script>

<template>
  <div class="context mb-3">
    <ShopSelect v-model="shopId" />
    <v-select v-if="options.currencies.length > 1" v-model="currencyId" :items="options.currencies" item-title="name" item-value="id" :label="t('searchSettings.currency')" />
    <v-select v-if="options.customerGroups.length > 1" v-model="customerGroupKey" :items="options.customerGroups" item-title="name" item-value="key" :label="t('searchSettings.customerGroup')" />
  </div>
</template>

<style scoped>
.context {
  display: grid;
  gap: 0 12px;
  grid-template-columns: repeat(auto-fit, minmax(min(180px, 100%), 1fr));
}
</style>

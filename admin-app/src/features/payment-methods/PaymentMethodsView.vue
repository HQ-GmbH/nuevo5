<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Payment methods: list with where they apply and what they cost, and their order in the checkout
// (docs/backend/payment-methods.md).
import { mdiPlus, mdiSort } from '@mdi/js';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import type { PaymentMethodListItem } from '../../api/types/payment-methods';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { formatMoney, formatPercent } from '../../format';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import PaymentOrderDialog from './PaymentOrderDialog.vue';

const { t, locale } = useI18n();
const router = useRouter();
const session = useSessionStore();
const classicModule = computed(() => findMenuItemByController(session.menu, 'Payment'));

const columns = computed(() => [
  { key: 'description', title: t('payment.column.description') },
  { key: 'name', title: t('payment.column.name') },
  { key: 'active', title: t('payment.column.active') },
  { key: 'scope', title: t('payment.column.scope'), exportColumns: [{ key: 'countryCount', title: t('payment.column.countryCount') }, { key: 'shopCount', title: t('payment.column.shopCount') }] },
  { key: 'surcharge', title: t('payment.column.surcharge'), align: 'end' as const, exportColumns: [{ key: 'surcharge', title: t('payment.column.surchargeFixed') }, { key: 'debitPercent', title: t('payment.column.debitPercent') }] },
  { key: 'shippingMethodCount', title: t('payment.column.shippingMethodCount'), align: 'end' as const },
  { key: 'riskRuleCount', title: t('payment.column.riskRuleCount'), align: 'end' as const },
  { key: 'owner', title: t('payment.column.owner'), exportColumns: [{ key: 'owner', title: t('payment.column.owner') }, { key: 'plugin', title: t('payment.column.plugin') }] },
  { key: 'position', title: t('payment.column.position'), align: 'end' as const },
]);
const filters = computed(() => [
  { key: 'active', title: t('payment.status.active') },
  { key: 'countryId', title: t('payment.column.country'), entity: 'country' },
  { key: 'shopId', title: t('payment.column.shop'), entity: 'shop' },
  { key: 'owner', title: t('payment.column.owner'), type: 'select' as const, options: (['core', 'plugin', 'own'] as const).map((value) => ({ value, label: t(`payment.owner.${value}`) })) },
]);

const list = ref<{ reload: () => Promise<void> } | null>(null);
const ordering = ref(false);
const orderSaved = ref(false);

function row(item: Record<string, unknown>): PaymentMethodListItem {
  return item as unknown as PaymentMethodListItem;
}

function scope(item: PaymentMethodListItem): string {
  return [
    item.countryCount === 0 ? t('payment.scope.allCountries') : t('payment.scope.countries', item.countryCount),
    item.shopCount === 0 ? t('payment.scope.allShops') : t('payment.scope.shops', item.shopCount),
  ].join(', ');
}

function surcharge(item: PaymentMethodListItem): string {
  const parts = [
    ...(item.surcharge !== 0 ? [formatMoney(item.surcharge, item.currency, locale.value)] : []),
    ...(item.debitPercent !== 0 ? [formatPercent(item.debitPercent, locale.value)] : []),
    ...(item.countrySurcharges ? [t('payment.surcharge.perCountry')] : []),
  ];

  return parts.length > 0 ? parts.join(' + ') : t('payment.surcharge.none');
}

async function reordered(): Promise<void> {
  orderSaved.value = true;
  await list.value?.reload();
}
</script>

<template>
  <PageHeader
    :title="t('payment.title')"
    :subtitle="t('payment.intro')"
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
  >
    <template #actions>
      <v-btn v-if="session.can('riskmanagement', 'read')" variant="text" :to="{ name: 'risk-rules' }">{{ t('payment.riskRules') }}</v-btn>
      <v-btn v-if="session.can('payment', 'update')" variant="text" :prepend-icon="mdiSort" @click="ordering = true">{{ t('payment.order.open') }}</v-btn>
      <v-btn v-if="session.can('payment', 'create')" color="primary" variant="flat" :prepend-icon="mdiPlus" :to="{ name: 'payment-method-new' }">{{ t('payment.create') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-if="orderSaved" type="success" variant="tonal" density="compact" class="mb-2" role="status">{{ t('payment.order.saved') }}</v-alert>
  <PaymentOrderDialog v-model="ordering" @saved="reordered" />

  <ResourceList
    ref="list"
    resource="/payment-methods"
    item-key="id"
    :columns="columns"
    :filters="filters"
    :search-label="t('payment.search')"
    :empty-text="t('payment.empty')"
    url-state=""
    column-chooser
    exportable
    clickable
    @select="(item) => router.push({ name: 'payment-method', params: { id: String(row(item).id) } })"
  >
    <template #item.description="{ item }">
      <router-link :to="{ name: 'payment-method', params: { id: String(row(item).id) } }" class="row-link" @click.stop>{{ row(item).description || row(item).name }}</router-link>
      <v-chip v-if="row(item).fallback" size="x-small" variant="tonal" class="ml-2">{{ t('payment.fallback') }}</v-chip>
    </template>
    <template #item.active="{ item }">
      <v-chip size="small" variant="tonal" :color="row(item).active ? 'success' : undefined">{{ t(row(item).active ? 'payment.status.active' : 'payment.status.inactive') }}</v-chip>
    </template>
    <template #item.scope="{ item }">{{ scope(row(item)) }}</template>
    <template #item.surcharge="{ item }">{{ surcharge(row(item)) }}</template>
    <template #item.shippingMethodCount="{ item }">
      <v-chip v-if="row(item).shippingMethodCount === 0" size="small" variant="tonal" :color="row(item).active ? 'warning' : undefined">{{ t('payment.noShipping') }}</v-chip>
      <template v-else>{{ row(item).shippingMethodCount }}</template>
    </template>
    <template #item.owner="{ item }">{{ row(item).plugin ?? t(`payment.owner.${row(item).owner}`) }}</template>
  </ResourceList>
</template>

<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Shipping methods: list with where they apply and what they cost, their order, and a warning if a delivery country or a
// payment method is left without one (docs/backend/shipping-methods.md).
import { mdiDeleteOutline, mdiPlus, mdiSort } from '@mdi/js';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import type { ShippingMethodListItem } from '../../api/types/shipping-methods';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { formatMoney } from '../../format';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { useShippingDelete } from './confirmation';
import CoverageNotice from './CoverageNotice.vue';
import { CALCULATIONS, TYPES } from './shipping';
import ShippingOrderDialog from './ShippingOrderDialog.vue';

const { t, locale } = useI18n();
const router = useRouter();
const session = useSessionStore();
const classicModule = computed(() => findMenuItemByController(session.menu, 'Shipping'));

const columns = computed(() => [
  { key: 'name', title: t('shippingMethod.column.name') },
  { key: 'type', title: t('shippingMethod.column.type') },
  { key: 'active', title: t('shippingMethod.column.active') },
  { key: 'scope', title: t('shippingMethod.column.scope'), exportColumns: [
    { key: 'countryCount', title: t('shippingMethod.column.countryCount') },
    { key: 'paymentCount', title: t('shippingMethod.column.paymentCount') },
    { key: 'shopName', title: t('shippingMethod.column.shop') },
    { key: 'customerGroupName', title: t('shippingMethod.column.customerGroup') },
  ] },
  { key: 'costs', title: t('shippingMethod.column.costs'), align: 'end' as const, exportColumns: [{ key: 'minCost', title: t('shippingMethod.column.minCost') }, { key: 'maxCost', title: t('shippingMethod.column.maxCost') }] },
  { key: 'calculation', title: t('shippingMethod.column.calculation') },
  { key: 'shippingFreeFrom', title: t('shippingMethod.column.shippingFreeFrom'), align: 'end' as const },
  { key: 'comment', title: t('shippingMethod.column.comment') },
  { key: 'position', title: t('shippingMethod.column.position'), align: 'end' as const },
]);
const filters = computed(() => [
  { key: 'active', title: t('shippingMethod.status.active') },
  { key: 'type', title: t('shippingMethod.column.type'), type: 'select' as const, options: TYPES.map((value) => ({ value: String(value), label: t(`shippingMethod.type.${value}`) })) },
  { key: 'countryId', title: t('shippingMethod.column.country'), entity: 'country' },
  { key: 'paymentId', title: t('shippingMethod.column.payment'), entity: 'payment-method' },
  { key: 'shopId', title: t('shippingMethod.column.shop'), entity: 'shop' },
  { key: 'customerGroupId', title: t('shippingMethod.column.customerGroup'), entity: 'customer-group' },
  { key: 'calculation', title: t('shippingMethod.column.calculation'), type: 'select' as const, options: CALCULATIONS.map((value) => ({ value: String(value), label: t(`shippingMethod.calculation.${value}`) })) },
]);

const list = ref<{ reload: () => Promise<void> } | null>(null);
const coverage = ref<{ load: () => Promise<void> } | null>(null);
const selected = ref<unknown[]>([]);
const names = new Map<number, string>();
const ordering = ref(false);
const done = ref<string | null>(null);

function row(item: Record<string, unknown>): ShippingMethodListItem {
  const method = item as unknown as ShippingMethodListItem;
  // For the question before deleting several, also of rows on another page
  names.set(method.id, method.name);

  return method;
}

function scope(item: ShippingMethodListItem): string {
  if (item.type === 1) {
    return t('shippingMethod.scope.fallback');
  }

  return [
    t('shippingMethod.scope.countries', item.countryCount),
    t('shippingMethod.scope.payments', item.paymentCount),
    ...(item.shopId === null ? [] : [item.shopName ?? t('shippingMethod.scope.shopGone')]),
    ...(item.customerGroupId === null ? [] : [item.customerGroupName ?? t('shippingMethod.scope.customerGroupGone')]),
  ].join(', ');
}

/** Without a country or a payment method, or bound to something that was deleted */
function nowhere(item: ShippingMethodListItem): boolean {
  return item.type !== 1 && (item.countryCount === 0 || item.paymentCount === 0 || (item.shopId !== null && item.shopName === null) || (item.customerGroupId !== null && item.customerGroupName === null));
}

function costs(item: ShippingMethodListItem): string {
  if (item.costCount === 0 || item.minCost === null || item.maxCost === null) {
    return t('shippingMethod.cost.none');
  }
  const money = (value: number): string => formatMoney(value, item.currency, locale.value);
  const text = item.minCost !== item.maxCost
    ? t('shippingMethod.cost.from', { min: money(item.minCost), max: money(item.maxCost) })
    : item.minCost === 0 && !item.hasFactor ? t('shippingMethod.cost.free') : money(item.minCost);

  return item.hasFactor ? t('shippingMethod.cost.percent', { costs: text }) : text;
}

async function changed(message: string): Promise<void> {
  done.value = message;
  await Promise.all([list.value?.reload(), coverage.value?.load()]);
}

const { remove, busy, error } = useShippingDelete((count) => {
  selected.value = [];
  void changed(t('shippingMethod.remove.doneMany', count));
});
function removeSelected(): void {
  done.value = null;
  void remove(selected.value.map(Number).map((id) => ({ id, name: names.get(id) ?? String(id) })));
}
</script>

<template>
  <PageHeader
    :title="t('shippingMethod.title')"
    :subtitle="t('shippingMethod.intro')"
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
  >
    <template #actions>
      <v-btn variant="text" :to="{ name: 'holidays' }">{{ t('shippingMethod.holidays') }}</v-btn>
      <v-btn v-if="session.can('shipping', 'update')" variant="text" :prepend-icon="mdiSort" @click="ordering = true">{{ t('shippingMethod.order.open') }}</v-btn>
      <v-btn v-if="session.can('shipping', 'create')" color="primary" variant="flat" :prepend-icon="mdiPlus" :to="{ name: 'shipping-method-new' }">{{ t('shippingMethod.create') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-if="done" type="success" variant="tonal" density="compact" class="mb-2" role="status">{{ done }}</v-alert>
  <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-2" role="alert">{{ error }}</v-alert>
  <CoverageNotice ref="coverage" />
  <ShippingOrderDialog v-model="ordering" @saved="changed(t('shippingMethod.order.saved'))" />

  <ResourceList
    ref="list"
    v-model:selected="selected"
    resource="/shipping-methods"
    item-key="id"
    :columns="columns"
    :filters="filters"
    :search-label="t('shippingMethod.search')"
    :empty-text="t('shippingMethod.empty')"
    :selectable="session.can('shipping', 'delete')"
    url-state=""
    column-chooser
    exportable
    clickable
    @select="(item) => router.push({ name: 'shipping-method', params: { id: String(row(item).id) } })"
  >
    <template #bulk>
      <v-btn variant="tonal" color="error" size="small" :prepend-icon="mdiDeleteOutline" :loading="busy" @click="removeSelected">{{ t('shippingMethod.delete') }}</v-btn>
    </template>
    <template #item.name="{ item }">
      <router-link :to="{ name: 'shipping-method', params: { id: String(row(item).id) } }" class="row-link" @click.stop>{{ row(item).name }}</router-link>
    </template>
    <template #item.type="{ item }">{{ t(`shippingMethod.type.${row(item).type}`) }}</template>
    <template #item.active="{ item }">
      <v-chip size="small" variant="tonal" :color="row(item).active ? 'success' : undefined">{{ t(row(item).active ? 'shippingMethod.status.active' : 'shippingMethod.status.inactive') }}</v-chip>
    </template>
    <template #item.scope="{ item }">
      <v-chip v-if="nowhere(row(item))" size="small" variant="tonal" :color="row(item).active ? 'warning' : undefined" class="mr-1">{{ t('shippingMethod.scope.nowhereShort') }}</v-chip>
      {{ scope(row(item)) }}
    </template>
    <template #item.costs="{ item }">{{ costs(row(item)) }}</template>
    <template #item.calculation="{ item }">{{ t(`shippingMethod.calculation.${row(item).calculation}`) }}</template>
    <template #item.shippingFreeFrom="{ item }">{{ formatMoney(row(item).shippingFreeFrom, row(item).currency, locale) }}</template>
  </ResourceList>
</template>

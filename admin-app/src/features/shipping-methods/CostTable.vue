<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Table of the shipping costs: a row starts at its value and ends where the next one starts, so it has no gaps. With an
// example that shows what the shop would charge.
import { mdiClose, mdiPlus } from '@mdi/js';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { ShippingCalculation, ShippingType } from '../../api/types/shipping-methods';
import { formatMoney, formatNumber } from '../../format';
import { type CostEdit, emptyCosts, endOf, exampleCosts, parseFrom, sortCosts } from './shipping';

const props = defineProps<{
  calculation: ShippingCalculation;
  type: ShippingType;
  currency: string;
  readonly: boolean;
  /** Error texts of a field such as "costs.0.from" */
  errors: (field: string) => string[];
}>();
const rows = defineModel<CostEdit[]>({ required: true });
const { t, locale } = useI18n();

const EXAMPLES: Record<ShippingCalculation, string> = { 0: '5', 1: '100', 2: '3', 3: '10' };
const example = ref(EXAMPLES[props.calculation]);
watch(() => props.calculation, (calculation) => {
  example.value = EXAMPLES[calculation];
});

const unit = computed(() => (props.calculation === 0 ? 'kg' : props.calculation === 1 ? props.currency : undefined));
/** Smallest value of a cart: one article, otherwise nothing */
const start = computed(() => (props.calculation === 2 ? 1 : 0));
const startsLate = computed(() => (parseFrom(sortCosts(rows.value, props.calculation)[0]?.from ?? null, props.calculation) ?? 0) > start.value);

function unitText(value: number): string {
  return props.calculation === 1 ? formatMoney(value, props.currency, locale.value) : `${formatNumber(value, undefined, locale.value)}${props.calculation === 0 ? ' kg' : ''}`;
}

function endText(index: number): string {
  const end = endOf(rows.value, index, props.calculation);
  if (end === null) {
    return t('shippingMethod.field.costOpen');
  }

  return props.calculation === 2 ? unitText(end - 1) : t('shippingMethod.field.costBelow', { value: unitText(end) });
}

const exampleText = computed(() => {
  const value = parseFrom(example.value, props.calculation);
  if (value === null || value < 0) {
    return null;
  }
  const costs = exampleCosts(rows.value, props.calculation, value, props.type);

  return costs === null
    ? t('shippingMethod.field.exampleNone')
    : t(props.type === 3 ? 'shippingMethod.field.exampleDiscount' : 'shippingMethod.field.exampleResult', { costs: formatMoney(costs, props.currency, locale.value) });
});

function label(column: 'costFrom' | 'costValue' | 'costFactor', index: number): string {
  return `${t(`shippingMethod.field.${column}`)}, ${t('shippingMethod.field.costRow', { n: index + 1 })}`;
}

function add(): void {
  const [empty] = emptyCosts(props.calculation, locale.value);
  rows.value = [...rows.value, { value: empty!.value, factor: empty!.factor, from: rows.value.length === 0 ? empty!.from : '' }];
}
function remove(index: number): void {
  rows.value = rows.value.filter((_, position) => position !== index);
}
/** Rows in the order the shop reads them, after leaving the field and not while typing */
function sort(): void {
  if (!props.readonly && rows.value.every(({ from }) => parseFrom(from, props.calculation) !== null)) {
    rows.value = sortCosts(rows.value, props.calculation);
  }
}
</script>

<template>
  <p class="mb-2">{{ t('shippingMethod.field.costsIntro', { currency }) }}</p>
  <v-table class="costs mb-2">
    <thead>
      <tr>
        <th scope="col">{{ t('shippingMethod.field.costFrom') }}</th>
        <th scope="col">{{ t('shippingMethod.field.costTo') }}</th>
        <th scope="col">{{ t('shippingMethod.field.costValue') }}</th>
        <th scope="col">{{ t('shippingMethod.field.costFactor') }} <span class="text-body-2">({{ t(`shippingMethod.field.costFactorHint.${calculation}`) }})</span></th>
        <th v-if="!readonly" scope="col"><span class="d-sr-only">{{ t('shippingMethod.delete') }}</span></th>
      </tr>
    </thead>
    <tbody>
      <tr v-for="(entry, index) in rows" :key="index">
        <td><v-text-field v-model="entry.from" inputmode="decimal" maxlength="15" density="compact" hide-details="auto" :suffix="unit" :aria-label="label('costFrom', index)" :error-messages="errors(`costs.${index}.from`)" @change="sort" /></td>
        <td class="costs__end">{{ endText(index) }}</td>
        <td><v-text-field v-model="entry.value" inputmode="decimal" maxlength="15" density="compact" hide-details="auto" :suffix="currency" :aria-label="label('costValue', index)" :error-messages="errors(`costs.${index}.value`)" /></td>
        <td><v-text-field v-model="entry.factor" inputmode="decimal" maxlength="15" density="compact" hide-details="auto" suffix="%" :aria-label="label('costFactor', index)" :error-messages="errors(`costs.${index}.factor`)" /></td>
        <td v-if="!readonly"><v-btn :icon="mdiClose" variant="text" density="comfortable" :disabled="rows.length === 1" :aria-label="t('shippingMethod.field.costRemove', { n: index + 1 })" @click="remove(index)" /></td>
      </tr>
    </tbody>
  </v-table>
  <v-alert v-for="text in errors('costs')" :key="text" type="error" variant="tonal" density="compact" class="mb-2" role="alert">{{ text }}</v-alert>
  <v-alert v-if="startsLate" type="warning" variant="tonal" density="compact" class="mb-2" role="status">{{ t('shippingMethod.field.costsStart', { value: unitText(start) }) }}</v-alert>
  <v-btn v-if="!readonly" variant="tonal" size="small" :prepend-icon="mdiPlus" class="mb-4" @click="add">{{ t('shippingMethod.field.costAdd') }}</v-btn>
  <div class="d-flex flex-wrap align-center ga-4 mb-4">
    <v-text-field v-model="example" inputmode="decimal" maxlength="15" density="compact" hide-details class="costs__example" :readonly="false" :label="`${t('shippingMethod.field.example')}: ${t(`shippingMethod.calculation.${calculation}`)}`" :suffix="unit" />
    <p aria-live="polite" class="mb-0"><strong>{{ exampleText }}</strong></p>
  </div>
</template>

<style scoped>
.costs :deep(.v-text-field) {
  min-width: 136px;
}
.costs :deep(td) {
  padding-block: 8px;
  vertical-align: top;
}
.costs__end {
  min-width: 120px;
  padding-top: 18px !important;
  white-space: nowrap;
}
.costs__example {
  flex: 0 1 280px;
}
</style>

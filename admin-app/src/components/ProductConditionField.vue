<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One condition of ProductConditionEditor.vue: an explanation and the inputs of its parameters.
// Texts: i18n/productConditions.ts.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { ProductAttributeOption, ProductCondition, ProductConditionType } from '../api/types/product-streams';
import { numberOrNull, OPERATOR_KEYS, valueForOperator } from '../conditionValues';
import { formatNumber } from '../format';
import { apiDateTime, changeAttribute, entityOf, entityValue, numbersOf, operatorsFor, rangeOf } from '../productConditions';
import EntityField from './EntityField.vue';

const props = defineProps<{
  description: ProductConditionType;
  attributeFields: ProductAttributeOption[];
  /** Error codes by parameter */
  errors: Record<string, string>;
  readonly?: boolean;
}>();
const condition = defineModel<ProductCondition>({ required: true });
const { t, te } = useI18n();

const kinds = computed(() => props.description.parameters);
const bounds = computed(() => rangeOf(props.description));

function set(values: Record<string, unknown>): void {
  condition.value = { ...condition.value, ...values };
}
function error(name: string): string[] {
  const code = props.errors[name];
  return code === undefined ? [] : [te(`productConditions.error.${code}`) ? t(`productConditions.error.${code}`) : t('form.error.invalid')];
}
function ids(name: string): number[] {
  const value = condition.value[name];
  return Array.isArray(value) ? value as number[] : [];
}
function number(name: string): number | null {
  return numberOrNull(condition.value[name]);
}

/** Half stars, and a stored value in between */
const averages = computed(() => {
  const values = [1, 1.5, 2, 2.5, 3, 3.5, 4, 4.5, 5];
  const stored = number('average');
  return (stored === null || values.includes(stored) ? values : [...values, stored].sort((a, b) => a - b)).map((value) => ({ value, title: t('productConditions.stars', { n: formatNumber(value) }) }));
});
const directions = computed(() => (['past', 'future'] as const).map((value) => ({ value, title: t(`productConditions.${value}`) })));

// Free text field

const field = computed(() => props.attributeFields.find((item) => item.name === condition.value.field));
const fieldItems = computed(() => {
  const items = props.attributeFields.map((item) => ({ value: item.name, title: item.label }));
  const name = String(condition.value.field ?? '');
  // a stored field that is not shown in the backend (any more)
  return name === '' || field.value ? items : [...items, { value: name, title: name }];
});
const operator = computed(() => String(condition.value.operator ?? ''));
const isDate = computed(() => field.value?.input === 'date' || field.value?.input === 'datetime');
const operatorItems = computed(() => operatorsFor(field.value, operator.value).map((value) => {
  const key = OPERATOR_KEYS[value] ?? '';
  return { value, title: isDate.value && te(`productConditions.dateOperator.${key}`) ? t(`productConditions.dateOperator.${key}`) : t(`productConditions.operator.${key}`) };
}));
const isList = computed(() => operator.value === 'IN' || operator.value === 'NOT IN');
const inputType = computed(() => ({ number: 'number', date: 'date', datetime: 'datetime-local' } as Record<string, string>)[field.value?.input ?? ''] ?? 'text');

function chooseField(name: string | null): void {
  const next = props.attributeFields.find((item) => item.name === name);
  if (next) {
    condition.value = changeAttribute(condition.value, next);
  }
}
function chooseOperator(value: string): void {
  set({ operator: value, value: valueForOperator(value, condition.value.value) });
}
/** The browser input wants "2026-01-05T08:30", the API "2026-01-05 08:30:00" */
function shown(value: unknown): string {
  const text = value === null || value === undefined ? '' : String(value);
  return field.value?.input === 'datetime' ? text.slice(0, 16).replace(' ', 'T') : text;
}
function typed(value: unknown): unknown {
  const text = String(value ?? '');
  if (field.value?.input === 'number') {
    return numberOrNull(text);
  }
  return field.value?.input === 'datetime' ? apiDateTime(text) : text;
}
function range(bound: 'min' | 'max'): unknown {
  const value = condition.value.value;
  return typeof value === 'object' && value !== null && !Array.isArray(value) ? (value as Record<string, unknown>)[bound] : null;
}
function setRange(bound: 'min' | 'max', value: unknown): void {
  const next = typed(value);
  set({ value: { min: range('min') ?? null, max: range('max') ?? null, [bound]: next === '' ? null : next } });
}
function setList(values: unknown[]): void {
  const list = values.map((value) => String(value).trim()).filter((value) => value !== '');
  set({ value: [...new Set<string | number>(field.value?.input === 'number' ? numbersOf(list) : list)] });
}
</script>

<template>
  <p class="text-body-medium mt-0 text-medium-emphasis mb-3">{{ t(`productConditions.help.${description.type}`) }}</p>

  <!-- price, dimensions, weight -->
  <div v-if="bounds" class="condition-inputs">
    <v-text-field
      v-for="(name, position) in bounds"
      :key="name"
      :model-value="number(name)"
      type="number"
      min="0"
      :step="kinds[name] === 'amount' ? '0.01' : '0.001'"
      :label="t(position === 0 ? 'productConditions.from' : 'productConditions.to')"
      :hint="t('productConditions.emptyBound')"
      persistent-hint
      :readonly="readonly"
      :error-messages="error(name)"
      @update:model-value="set({ [name]: numberOrNull($event) })"
    />
  </div>

  <EntityField
    v-else-if="kinds.manufacturerIds"
    :model-value="ids('manufacturerIds')"
    type="manufacturer"
    multiple
    :max-items="500"
    :label="t('productConditions.manufacturers')"
    :readonly="readonly"
    :error-messages="error('manufacturerIds')"
    @update:model-value="set({ manufacturerIds: $event })"
  />
  <EntityField
    v-else-if="kinds.categoryIds"
    :model-value="ids('categoryIds')"
    type="category"
    multiple
    :max-items="500"
    :label="t('productConditions.categories')"
    :readonly="readonly"
    :error-messages="error('categoryIds')"
    @update:model-value="set({ categoryIds: $event })"
  />
  <div v-else-if="kinds.groupId" class="condition-inputs">
    <EntityField
      :model-value="number('groupId')"
      type="property-group"
      :label="t('productConditions.propertyGroup')"
      :readonly="readonly"
      :error-messages="error('groupId')"
      @update:model-value="set({ groupId: $event, valueIds: [] })"
    />
    <EntityField
      v-if="number('groupId') !== null"
      :key="number('groupId') ?? 0"
      :model-value="ids('valueIds')"
      type="property-value"
      :filter="{ groupId: number('groupId') ?? 0 }"
      multiple
      :max-items="500"
      :label="t('productConditions.propertyValues')"
      :readonly="readonly"
      :error-messages="error('valueIds')"
      @update:model-value="set({ valueIds: $event })"
    />
    <p v-else class="text-body-medium mt-0 text-medium-emphasis align-self-center">{{ t('productConditions.chooseGroup') }}</p>
  </div>

  <div v-else-if="kinds.days" class="condition-inputs">
    <v-select v-if="kinds.direction" :model-value="condition.direction" :items="directions" :label="t('productConditions.direction')" :readonly="readonly" :error-messages="error('direction')" @update:model-value="set({ direction: $event })" />
    <v-text-field
      :model-value="number('days')"
      type="number"
      min="1"
      step="1"
      :label="t('productConditions.daysField')"
      :suffix="t('productConditions.days')"
      :readonly="readonly"
      :error-messages="error('days')"
      @update:model-value="set({ days: numberOrNull($event) })"
    />
  </div>
  <div v-else-if="kinds.minSales" class="condition-inputs">
    <v-text-field :model-value="number('minSales')" type="number" min="1" step="1" :label="t('productConditions.minSales')" :readonly="readonly" :error-messages="error('minSales')" @update:model-value="set({ minSales: numberOrNull($event) })" />
  </div>
  <div v-else-if="kinds.average" class="condition-inputs">
    <v-select :model-value="number('average')" :items="averages" :label="t('productConditions.average')" :readonly="readonly" :error-messages="error('average')" @update:model-value="set({ average: $event })" />
  </div>
  <v-text-field v-else-if="kinds.term" :model-value="String(condition.term ?? '')" maxlength="255" :label="t('productConditions.term')" :readonly="readonly" :error-messages="error('term')" @update:model-value="set({ term: $event })" />

  <template v-else-if="kinds.field">
    <v-alert v-if="fieldItems.length === 0" type="info" variant="tonal" density="compact">{{ t('productConditions.noAttributes') }}</v-alert>
    <div v-else class="condition-inputs">
      <v-autocomplete
        :model-value="condition.field === '' ? null : condition.field"
        :items="fieldItems"
        :label="t('productConditions.attributeField')"
        :hint="field?.help ?? undefined"
        :persistent-hint="Boolean(field?.help)"
        :readonly="readonly"
        :error-messages="error('field')"
        @update:model-value="chooseField($event as string | null)"
      />
      <template v-if="condition.field !== ''">
        <v-select :model-value="operator" :items="operatorItems" :label="t('productConditions.operatorField')" :readonly="readonly" :error-messages="error('operator')" @update:model-value="chooseOperator($event)" />
        <template v-if="operator === 'BETWEEN'">
          <v-text-field :model-value="shown(range('min'))" :type="inputType" step="any" :label="t('productConditions.from')" :readonly="readonly" :error-messages="error('value')" @update:model-value="setRange('min', $event)" />
          <v-text-field :model-value="shown(range('max'))" :type="inputType" step="any" :label="t('productConditions.to')" :readonly="readonly" @update:model-value="setRange('max', $event)" />
        </template>
        <v-select
          v-else-if="field?.input === 'boolean' && (operator === '=' || operator === '!=')"
          :model-value="condition.value"
          :items="[{ value: 1, title: t('productConditions.yes') }, { value: 0, title: t('productConditions.no') }]"
          :label="t('productConditions.value')"
          :hint="t('productConditions.booleanHint')"
          persistent-hint
          :readonly="readonly"
          :error-messages="error('value')"
          @update:model-value="set({ value: $event })"
        />
        <v-select
          v-else-if="field?.input === 'select' && (isList || operator === '=' || operator === '!=')"
          :key="isList ? 'list' : 'single'"
          :model-value="condition.value"
          :items="field.options ?? []"
          item-title="label"
          item-value="value"
          :multiple="isList"
          :label="t(isList ? 'productConditions.values' : 'productConditions.value')"
          :hint="condition.value === '' ? t('productConditions.emptyValue') : undefined"
          persistent-hint
          :readonly="readonly"
          :error-messages="error('value')"
          @update:model-value="set({ value: $event })"
        />
        <EntityField
          v-else-if="field?.input === 'entity' && field.entity && (field.multiple ? operator === 'CONTAINS' : operator === '=' || operator === '!=')"
          :model-value="entityOf(field, condition.value)"
          :type="field.entity.type"
          :value-key="field.entity.key"
          :label="t('productConditions.value')"
          :hint="condition.value === '' && !field.multiple ? t('productConditions.emptyValue') : undefined"
          :readonly="readonly"
          :error-messages="error('value')"
          @update:model-value="set({ value: entityValue(field, $event as number | string | null) })"
        />
        <v-combobox
          v-else-if="isList"
          :model-value="Array.isArray(condition.value) ? condition.value : []"
          multiple
          chips
          closable-chips
          :label="t('productConditions.values')"
          :hint="t('productConditions.valuesHint')"
          persistent-hint
          :readonly="readonly"
          :error-messages="error('value')"
          @update:model-value="setList($event)"
        />
        <v-text-field
          v-else
          :model-value="shown(condition.value)"
          :type="inputType"
          step="any"
          maxlength="255"
          :label="t('productConditions.value')"
          :hint="inputType === 'text' && (operator === '=' || operator === '!=') ? t('productConditions.emptyValue') : undefined"
          :readonly="readonly"
          :error-messages="error('value')"
          @update:model-value="set({ value: typed($event) })"
        />
      </template>
    </div>
  </template>
</template>

<style scoped>
.condition-inputs {
  display: grid;
  gap: 8px 16px;
  grid-template-columns: repeat(auto-fit, minmax(min(220px, 100%), 1fr));
}
</style>

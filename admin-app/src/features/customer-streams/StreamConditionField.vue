<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One condition of a customer stream (C3a6): a field per parameter, chosen by the kind the form options name.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { mdiDelete } from '@mdi/js';
import type { CustomerStreamFormOptions, StreamCondition } from '../../api/types/customer-streams';
import { ATTRIBUTE_OPERATORS, COMPARE_OPERATORS, numberOrNull, PARAMETER_CHOICES, valueForOperator } from './customerStreams';

const props = defineProps<{ modelValue: StreamCondition; parameters: Record<string, string>; options: CustomerStreamFormOptions; errors: Record<string, string> }>();
const emit = defineEmits<{ 'update:modelValue': [value: StreamCondition]; remove: [] }>();
const { t, te } = useI18n();

const OPERATOR_KEYS: Record<string, string> = { '=': 'eq', '!=': 'ne', '<': 'lt', '<=': 'lte', '>': 'gt', '>=': 'gte', IN: 'in', 'NOT IN': 'notIn', BETWEEN: 'between', STARTS_WITH: 'startsWith', ENDS_WITH: 'endsWith', CONTAINS: 'contains' };

const title = computed(() => (te(`streams.type.${props.modelValue.type}`) ? t(`streams.type.${props.modelValue.type}`) : props.modelValue.type));
const operator = computed(() => String(props.modelValue.operator ?? ''));

function set(name: string, value: unknown): void {
  const next: StreamCondition = { ...props.modelValue, [name]: value };
  if (name === 'operator' && 'value' in props.modelValue) {
    next.value = valueForOperator(String(value), props.modelValue.value);
  }
  emit('update:modelValue', next);
}

function label(name: string): string {
  return te(`streams.param.${name}`) ? t(`streams.param.${name}`) : name;
}

function error(name: string): string[] {
  const code = props.errors[name];
  if (!code) {
    return [];
  }
  return [te(`streams.error.${code}`) ? t(`streams.error.${code}`) : t('form.error.invalid')];
}

function operators(kind: string): Array<{ title: string; value: string }> {
  const list: readonly string[] = kind === 'attributeOperator' ? ATTRIBUTE_OPERATORS : kind === 'ageOperator' ? [...COMPARE_OPERATORS, 'BETWEEN'] : COMPARE_OPERATORS;
  return list.map((value) => ({ title: t(`streams.operator.${OPERATOR_KEYS[value]}`), value }));
}

function choices(name: string): Array<{ title: string; value: number | string }> {
  const key = PARAMETER_CHOICES[name];
  if (!key) {
    return [];
  }
  const list = props.options[key] as unknown as Array<{ id?: number; name?: string; value?: string; label?: string }>;
  return list.map((item) => ({ title: item.name ?? item.label ?? '', value: item.id ?? item.value ?? '' }));
}

function list(name: string): unknown[] {
  const value = props.modelValue[name];
  return Array.isArray(value) ? value : [];
}

/** Free ids (categories): whole positive numbers only. */
function setIds(name: string, values: unknown[]): void {
  set(name, [...new Set(values.map((value) => Number(String(value).trim())).filter((value) => Number.isInteger(value) && value > 0))]);
}

function setTexts(name: string, values: unknown[]): void {
  set(name, [...new Set(values.map((value) => String(value).trim()).filter((value) => value !== ''))]);
}

function range(name: string): { min: unknown; max: unknown } {
  const value = props.modelValue[name];
  return typeof value === 'object' && value !== null && !Array.isArray(value) ? (value as { min: unknown; max: unknown }) : { min: null, max: null };
}

function setRange(name: string, bound: 'min' | 'max', value: unknown, numeric: boolean): void {
  const next = { ...range(name), [bound]: numeric ? numberOrNull(value) : value === '' ? null : value };
  set(name, next);
}
</script>

<template>
  <v-card variant="outlined" class="mb-3">
    <div class="d-flex align-center px-4 pt-3">
      <h3 class="text-subtitle-1 font-weight-medium">{{ title }}</h3>
      <v-spacer />
      <v-btn :icon="mdiDelete" variant="text" size="small" :aria-label="t('streams.removeCondition', { name: title })" @click="emit('remove')" />
    </div>
    <v-card-text class="pt-2">
      <p v-if="Object.keys(parameters).length === 0" class="text-body-2 text-medium-emphasis">{{ t('streams.noParameters') }}</p>
      <div class="condition-grid">
        <template v-for="(kind, name) in parameters" :key="name">
          <!-- lists from the form options -->
          <v-autocomplete
            v-if="(kind === 'ids' || kind === 'strings') && choices(name).length > 0"
            :model-value="list(name)"
            :items="choices(name)"
            :label="label(name)"
            multiple
            chips
            closable-chips
            :error-messages="error(name)"
            @update:model-value="set(name, $event)"
          />
          <v-combobox
            v-else-if="kind === 'ids' || kind === 'strings'"
            :model-value="list(name)"
            :label="label(name)"
            :hint="kind === 'ids' ? t('streams.idsHint') : t('streams.textsHint')"
            persistent-hint
            multiple
            chips
            closable-chips
            :error-messages="error(name)"
            @update:model-value="kind === 'ids' ? setIds(name, $event) : setTexts(name, $event)"
          />
          <v-select
            v-else-if="kind === 'weekdays' || kind === 'devices'"
            :model-value="list(name)"
            :items="(kind === 'weekdays' ? options.weekdays : options.devices).map((value) => ({ title: t(`streams.${kind === 'weekdays' ? 'weekday' : 'device'}.${value}`), value }))"
            :label="label(name)"
            multiple
            chips
            :error-messages="error(name)"
            @update:model-value="set(name, $event)"
          />
          <v-select
            v-else-if="kind === 'compare' || kind === 'ageOperator' || kind === 'attributeOperator'"
            :model-value="modelValue[name]"
            :items="operators(kind)"
            :label="label(name)"
            :error-messages="error(name)"
            @update:model-value="set(name, $event)"
          />
          <v-text-field
            v-else-if="kind === 'count' || kind === 'amount' || (kind === 'ageValue' && operator !== 'BETWEEN')"
            :model-value="modelValue[name]"
            type="number"
            min="0"
            :step="kind === 'amount' ? '0.01' : '1'"
            :label="label(name)"
            :error-messages="error(name)"
            @update:model-value="set(name, numberOrNull($event))"
          />
          <div v-else-if="(kind === 'ageValue' || kind === 'attributeValue') && operator === 'BETWEEN'" class="d-flex ga-2">
            <v-text-field
              :model-value="range(name).min"
              :type="kind === 'ageValue' ? 'number' : 'text'"
              :label="t('streams.min')"
              :error-messages="error(name)"
              @update:model-value="setRange(name, 'min', $event, kind === 'ageValue')"
            />
            <v-text-field
              :model-value="range(name).max"
              :type="kind === 'ageValue' ? 'number' : 'text'"
              :label="t('streams.max')"
              @update:model-value="setRange(name, 'max', $event, kind === 'ageValue')"
            />
          </div>
          <v-combobox
            v-else-if="kind === 'attributeValue' && (operator === 'IN' || operator === 'NOT IN')"
            :model-value="list(name)"
            :label="label(name)"
            multiple
            chips
            closable-chips
            :error-messages="error(name)"
            @update:model-value="setTexts(name, $event)"
          />
          <v-text-field v-else-if="kind === 'date'" :model-value="modelValue[name]" type="date" :label="label(name)" :error-messages="error(name)" @update:model-value="set(name, $event)" />
          <v-select
            v-else-if="kind === 'accountMode'"
            :model-value="modelValue[name]"
            :items="[{ title: t('customers.normal'), value: 0 }, { title: t('customers.guest'), value: 1 }]"
            :label="label(name)"
            :error-messages="error(name)"
            @update:model-value="set(name, $event)"
          />
          <v-select
            v-else-if="kind === 'field'"
            :model-value="String(modelValue[name] ?? '')"
            :items="options.attributeFields"
            :label="label(name)"
            :error-messages="error(name)"
            @update:model-value="set(name, $event)"
          />
          <v-text-field v-else :model-value="modelValue[name] ?? ''" :label="label(name)" maxlength="255" :error-messages="error(name)" @update:model-value="set(name, $event)" />
        </template>
      </div>
    </v-card-text>
  </v-card>
</template>

<style scoped>
.condition-grid {
  display: grid;
  gap: 8px 16px;
  grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
}
</style>

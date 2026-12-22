<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Choices of a choice list: label, stored value, order. New rows get the value from the label until it is typed.
import { mdiDeleteOutline, mdiPlus } from '@mdi/js';
import { nextTick, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import SortableList from '../../components/SortableList.vue';
import { formatNumber } from '../../format';
import type { OptionRow } from './fields';

const props = defineProps<{
  /** Error text of a field, e.g. "options.2.value" */
  errors: (field: string) => string[];
  /** How many records use a stored value, null: not known yet */
  counts: Array<{ value: string; count: number }> | null;
  readonly?: boolean;
}>();
const rows = defineModel<OptionRow[]>('rows', { required: true });
const { t, locale } = useI18n();
const box = ref<HTMLElement | null>(null);
/** New rows whose value was typed */
const typed = new Set<number>();

function change(row: OptionRow, part: Partial<OptionRow>): void {
  rows.value = rows.value.map((entry) => (entry.key === row.key ? { ...entry, ...part } : entry));
}

function setLabel(row: OptionRow, label: string): void {
  change(row, row.stored === null && !typed.has(row.key) ? { label, value: label.trim() } : { label });
}

function setValue(row: OptionRow, value: string): void {
  typed.add(row.key);
  change(row, { value });
}

async function add(): Promise<void> {
  const key = Math.max(0, ...rows.value.map((row) => row.key)) + 1;
  rows.value = [...rows.value, { key, value: '', label: '', stored: null }];
  await nextTick();
  box.value?.querySelector<HTMLInputElement>(`[data-row="${key}"] input`)?.focus();
}

function used(row: OptionRow): string | undefined {
  if (props.counts === null) {
    return undefined;
  }
  const count = props.counts.find((entry) => entry.value === row.stored)?.count ?? 0;
  return t('freeTextFields.options.used', { n: formatNumber(count, undefined, locale.value) }, count);
}
</script>

<template>
  <fieldset ref="box" class="options">
    <legend class="text-subtitle-1">{{ t('freeTextFields.options.title') }}</legend>
    <p class="text-body-2 text-medium-emphasis">{{ t('freeTextFields.options.text') }}</p>
    <v-alert v-if="errors('options').length > 0" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ errors('options').join(' ') }}</v-alert>
    <SortableList v-if="rows.length > 0" v-model:items="rows" item-key="key" :item-label="(row) => row.label || t('freeTextFields.options.row', { n: rows.indexOf(row) + 1 })" :label="t('freeTextFields.options.title')" :disabled="readonly">
      <template #item="{ item, index }">
        <div class="options__row" :data-row="item.key">
          <v-text-field :model-value="item.label" :label="t('freeTextFields.options.label')" maxlength="1000" density="compact" :readonly="readonly" :error-messages="errors(`options.${index}.label`)" hide-details="auto" @update:model-value="setLabel(item, $event)" />
          <v-text-field
            :model-value="item.value"
            :label="t('freeTextFields.options.value')"
            maxlength="255"
            density="compact"
            :readonly="readonly"
            :hint="item.stored === null ? undefined : item.value !== item.stored ? t('freeTextFields.options.changedValue', { value: item.stored }) : used(item)"
            persistent-hint
            :error-messages="errors(`options.${index}.value`)"
            hide-details="auto"
            @update:model-value="setValue(item, $event)"
          />
        </div>
      </template>
      <template v-if="!readonly" #actions="{ item, index }">
        <v-btn :icon="mdiDeleteOutline" size="small" variant="text" :aria-label="t('freeTextFields.options.remove', { name: item.label || t('freeTextFields.options.row', { n: index + 1 }) })" @click="rows = rows.filter((row) => row.key !== item.key)" />
      </template>
    </SortableList>
    <v-btn v-if="!readonly" variant="tonal" size="small" :prepend-icon="mdiPlus" class="mt-2" @click="add">{{ t('freeTextFields.options.add') }}</v-btn>
  </fieldset>
</template>

<style scoped>
.options {
  border: 0;
  margin: 0;
  padding: 0;
}
.options__row {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(220px, 100%), 1fr));
  gap: 8px 12px;
  padding: 6px 0;
}
</style>

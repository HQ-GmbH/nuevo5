<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Prices per customer group with graduated prices (C3c3), used for the main variant on the article page and for
// every other variant in the variant dialog (C3c6). The logic lives in articleDetail.ts; the parent keeps the state
// (v-model) and sends it with pricesBody().
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { mdiDelete, mdiPlus } from '@mdi/js';
import type { ArticleFormOptions } from '../../../api/types/articles';
import {
  addRow, amountInput, copyRows, otherAmount, percentOf, priceFromPercent, priceWarnings, removeRow, rowTo, type PriceEdit, type PriceRowEdit,
} from '../articleDetail';

const props = defineProps<{
  modelValue: PriceEdit;
  groups: ArticleFormOptions['customerGroups'];
  taxRate: number;
  /** Errors of the server and of priceErrors() by "<group>.<index>.<field>" or "<group>". */
  errors: Record<string, string>;
  canSave: boolean;
}>();
const emit = defineEmits<{ 'update:modelValue': [value: PriceEdit] }>();
const { t, te, locale } = useI18n();

const tab = ref<string | null>(props.groups[0]?.key ?? null);
watch(() => props.groups, (groups) => {
  if (!groups.some((group) => group.key === tab.value)) {
    tab.value = groups[0]?.key ?? null;
  }
});

const fallbackGroup = computed(() => props.groups.find((group) => group.requiresPrices) ?? props.groups[0] ?? null);
const warnings = computed(() => priceWarnings(props.modelValue));

function errorText(code: string | undefined): string[] {
  if (!code) {
    return [];
  }
  if (te(`article.priceError.${code}`)) {
    return [t(`article.priceError.${code}`)];
  }
  return [te(`form.error.${code}`) ? t(`form.error.${code}`) : t('form.error.invalid')];
}

function rowError(group: string, index: number, field: keyof PriceRowEdit): string[] {
  return errorText(props.errors[`${group}.${index}.${field}`]);
}

function groupHasErrors(group: string): boolean {
  return props.errors[group] !== undefined || Object.keys(props.errors).some((key) => key.startsWith(`${group}.`));
}

function setRows(group: string, rows: PriceRowEdit[]): void {
  const next = { ...props.modelValue };
  if (rows.length === 0) {
    delete next[group];
  } else {
    next[group] = rows;
  }
  emit('update:modelValue', next);
}

function updateRow(group: string, index: number, field: keyof PriceRowEdit, value: string): void {
  const rows = (props.modelValue[group] ?? []).map((row) => ({ ...row }));
  const row = rows[index];
  if (!row) {
    return;
  }
  row[field] = value;
  // As the price grid of the Ext JS module: discount and price of a step follow each other (against the first row)
  if (index > 0 && field === 'price') {
    const percent = percentOf(rows, index);
    row.percent = percent === null || percent === 0 ? '' : amountInput(percent, locale.value);
  } else if (index > 0 && field === 'percent') {
    const percent = Number(value.replace(',', '.'));
    const price = value.trim() !== '' && Number.isFinite(percent) ? priceFromPercent(rows, percent) : null;
    if (price !== null) {
      row.price = amountInput(price, locale.value);
    }
  }
  setRows(group, rows);
}

function amountHint(group: string, value: string): string | undefined {
  const taxInput = props.groups.find((item) => item.key === group)?.taxInput ?? false;
  const other = otherAmount(value, taxInput, props.taxRate);
  if (other === null) {
    return undefined;
  }
  return t(taxInput ? 'article.netHint' : 'article.grossHint', { amount: amountInput(other, locale.value) });
}

function ownPrices(group: string): void {
  const fallback = fallbackGroup.value;
  setRows(group, fallback && fallback.key !== group && props.modelValue[fallback.key] ? copyRows(props.modelValue[fallback.key]) : addRow([]));
}
</script>

<template>
  <div>
    <v-tabs v-model="tab" density="compact" show-arrows>
      <v-tab v-for="group in groups" :key="group.key" :value="group.key">
        {{ group.name }}
        <v-icon v-if="groupHasErrors(group.key)" color="error" size="small" class="ms-1" icon="$error" :aria-label="t('article.pricesHaveErrors')" />
      </v-tab>
    </v-tabs>
    <v-window v-model="tab" class="mt-3">
      <v-window-item v-for="group in groups" :key="group.key" :value="group.key">
        <p class="text-body-2 mb-2">
          {{ group.taxInput ? t('article.pricesGross', { rate: taxRate }) : t('article.pricesNet') }}
        </p>
        <template v-if="(modelValue[group.key] ?? []).length > 0">
          <v-table density="compact" class="price-table">
            <caption class="d-sr-only">{{ t('article.priceTable', { group: group.name }) }}</caption>
            <thead>
              <tr>
                <th scope="col">{{ t('article.from') }}</th>
                <th scope="col">{{ t('article.to') }}</th>
                <th scope="col">{{ t('article.price') }}</th>
                <th scope="col">{{ t('article.pseudoPrice') }}</th>
                <th scope="col">{{ t('article.percent') }}</th>
                <th scope="col">{{ t('article.regulationPrice') }}</th>
                <th scope="col"><span class="d-sr-only">{{ t('article.actions') }}</span></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(row, index) in modelValue[group.key]" :key="index">
                <td>
                  <v-text-field
                    :model-value="row.from"
                    :label="t('article.from')"
                    :readonly="index === 0 || !canSave"
                    inputmode="numeric"
                    density="compact"
                    :error-messages="rowError(group.key, index, 'from')"
                    @update:model-value="updateRow(group.key, index, 'from', $event)"
                  />
                </td>
                <td class="text-no-wrap">{{ rowTo(modelValue[group.key]!, index) ?? t('article.any') }}</td>
                <td>
                  <v-text-field
                    :model-value="row.price"
                    :label="t('article.price')"
                    :readonly="!canSave"
                    inputmode="decimal"
                    density="compact"
                    :hint="amountHint(group.key, row.price)"
                    persistent-hint
                    :error-messages="rowError(group.key, index, 'price')"
                    @update:model-value="updateRow(group.key, index, 'price', $event)"
                  />
                  <!-- Hint as text, not only colour; saving stays possible (decided 19.12.2026) -->
                  <div v-if="warnings[`${group.key}.${index}`] !== undefined" class="text-caption text-warning mt-1">
                    {{ t('article.priceNotLower', { from: warnings[`${group.key}.${index}`] }) }}
                  </div>
                </td>
                <td v-for="field in (['pseudoPrice', 'percent', 'regulationPrice'] as const)" :key="field">
                  <v-text-field
                    :model-value="row[field]"
                    :label="t(`article.${field}`)"
                    :readonly="!canSave"
                    inputmode="decimal"
                    density="compact"
                    :error-messages="rowError(group.key, index, field)"
                    @update:model-value="updateRow(group.key, index, field, $event)"
                  />
                </td>
                <td>
                  <v-btn
                    v-if="canSave && (index > 0 || (!group.requiresPrices && modelValue[group.key]!.length === 1))"
                    :icon="mdiDelete"
                    variant="text"
                    size="small"
                    :aria-label="t('article.removeRow', { from: row.from })"
                    @click="setRows(group.key, removeRow(modelValue[group.key]!, index))"
                  />
                </td>
              </tr>
            </tbody>
          </v-table>
          <v-btn v-if="canSave" variant="tonal" size="small" class="mt-2" :prepend-icon="mdiPlus" @click="setRows(group.key, addRow(modelValue[group.key]!))">{{ t('article.addRow') }}</v-btn>
        </template>
        <template v-else>
          <v-alert :type="group.requiresPrices ? 'error' : 'info'" variant="tonal" density="compact">
            {{ group.requiresPrices ? t('article.pricesRequired') : t('article.noOwnPrices', { group: fallbackGroup?.name ?? '' }) }}
          </v-alert>
          <v-btn v-if="canSave" variant="tonal" size="small" class="mt-2" :prepend-icon="mdiPlus" @click="ownPrices(group.key)">
            {{ t('article.ownPrices') }}
          </v-btn>
        </template>
        <div v-if="errors[group.key]" class="text-error text-body-2 mt-2" role="alert">{{ errorText(errors[group.key])[0] }}</div>
      </v-window-item>
    </v-window>
  </div>
</template>

<style scoped>
.price-table td {
  vertical-align: top;
  padding-top: 8px !important;
  min-width: 110px;
}
</style>

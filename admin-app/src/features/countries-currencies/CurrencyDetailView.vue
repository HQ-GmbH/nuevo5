<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// A currency: name, code, symbol with its place, exchange rate. An example price shows what customers see.
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { Currency, SymbolPosition } from '../../api/types/countries-currencies';
import { useShops } from '../../composables/useShops';
import { formatMoney } from '../../format';
import { priceExample, standardName, symbolText, toNumber } from './helpers';
import { useRecord } from './record';
import RecordFrame from './RecordFrame.vue';

const props = defineProps<{ id?: string }>();
const { t } = useI18n();
const { shops } = useShops();
const POSITIONS: SymbolPosition[] = [0, 16, 32];
const EXAMPLE = 10;

function editOf(source: Currency | null) {
  return {
    name: source?.name ?? '',
    code: source?.code ?? '',
    symbol: source?.symbol ?? '',
    symbolPosition: source?.symbolPosition ?? (0 as SymbolPosition),
    factor: (source?.factor ?? null) as number | string | null,
    position: (source?.position ?? 0) as number | string | null,
  };
}
const edit = ref(editOf(null));
const page = useRecord<Currency>({
  id: () => props.id,
  path: '/currencies',
  route: 'currency',
  list: 'currencies',
  type: 'currency',
  fill: (next) => {
    edit.value = editOf(next);
  },
  body: () => ({ ...edit.value, factor: toNumber(edit.value.factor), position: toNumber(edit.value.position) ?? 0 }),
  deleteText: () => t('currencies.deleteText'),
});
const { record, errors, canSave } = page;

/** Prices are stored in the currency of the default shop */
const standard = computed(() => shops.value.find((shop) => shop.default)?.currency ?? null);
const codeName = computed(() => (edit.value.code.length === 3 ? standardName('currency', edit.value.code) : null));
const unknownCode = computed(() => /^[A-Z]{3}$/.test(edit.value.code) && codeName.value === null);
const codeHint = computed(() => {
  if (record.value?.codeLocked) {
    return t('currencies.codeLocked');
  }

  return codeName.value ? `${t('currencies.codeHint')} ${t('currencies.codeName', { name: codeName.value })}` : t('currencies.codeHint');
});
const example = computed(() => {
  const factor = toNumber(edit.value.factor);

  return factor === null || factor <= 0 || edit.value.symbol.trim() === ''
    ? t('currencies.exampleMissing')
    : t('currencies.example', { from: formatMoney(EXAMPLE, standard.value), to: priceExample(EXAMPLE * factor, edit.value.symbol, edit.value.symbolPosition) });
});
const symbolHint = computed(() => (symbolText(edit.value.symbol) === edit.value.symbol ? t('currencies.symbolHint') : `${t('currencies.symbolHint')} ${t('baseData.preview')}: ${symbolText(edit.value.symbol)}`));
const positions = computed(() => POSITIONS.map((value) => ({ value, title: t(`currencies.positions.${value}`) })));
const rateChanged = computed(() => record.value !== null && toNumber(edit.value.factor) !== record.value.factor);
</script>

<template>
  <RecordFrame
    :title="id ? (record?.name ?? t('currencies.one')) : t('currencies.create')"
    :existing="!!id"
    :page="page"
    :back="{ name: 'currencies' }"
    :back-label="t('currencies.back')"
    :delete-label="record && !record.standard ? record.name : null"
  >
    <v-card variant="outlined" class="mb-4">
      <v-card-title tag="h2" class="text-subtitle-1">{{ t('currencies.baseTitle') }}</v-card-title>
      <v-card-text class="d-flex flex-wrap ga-4">
        <v-text-field v-model="edit.code" class="currency-field" :label="`${t('currencies.code')} *`" :hint="codeHint" persistent-hint maxlength="3" autocapitalize="characters" :readonly="!canSave || record?.codeLocked" :error-messages="errors('code')" :messages="unknownCode ? [t('currencies.codeUnknown')] : undefined" />
        <div class="currency-field">
          <v-text-field v-model="edit.name" :label="`${t('currencies.name')} *`" :hint="t('currencies.nameHint')" persistent-hint maxlength="255" :readonly="!canSave" :error-messages="errors('name')" />
          <v-btn v-if="canSave && codeName && codeName !== edit.name" variant="text" size="small" @click="edit.name = codeName">{{ t('baseData.useStandardName', { name: codeName }) }}</v-btn>
        </div>
        <v-text-field v-model="edit.symbol" class="currency-field" :label="`${t('currencies.symbol')} *`" :hint="symbolHint" persistent-hint maxlength="255" :readonly="!canSave" :error-messages="errors('symbol')" />
        <v-select v-model="edit.symbolPosition" class="currency-field" :items="positions" :label="t('currencies.symbolPosition')" :readonly="!canSave" :error-messages="errors('symbolPosition')" />
        <v-text-field v-model="edit.position" class="currency-field" type="number" step="1" :label="t('baseData.position')" :hint="t('baseData.positionHint')" persistent-hint :readonly="!canSave" :error-messages="errors('position')" />
      </v-card-text>
    </v-card>

    <v-card variant="outlined" class="mb-4">
      <v-card-title tag="h2" class="text-subtitle-1">{{ t('currencies.factorTitle') }}</v-card-title>
      <v-card-text>
        <v-text-field
          v-model="edit.factor"
          class="currency-field"
          type="number"
          min="0"
          step="any"
          :label="`${t('currencies.factor')} *`"
          :hint="record?.standard ? t('currencies.factorStandard') : t('currencies.factorHint', { standard: standard ?? 'EUR' })"
          persistent-hint
          :readonly="!canSave || record?.standard"
          :error-messages="errors('factor')"
        />
        <p class="mt-3 mb-0" role="status">{{ example }}</p>
        <v-alert v-if="rateChanged" type="info" variant="tonal" density="compact" class="mt-3">{{ t('currencies.rateHint') }}</v-alert>
      </v-card-text>
    </v-card>

    <p v-if="record">{{ record.shops.length === 0 ? t('currencies.noShops') : t('currencies.shopList', { names: record.shops.map((shop) => shop.name).join(', ') }) }}</p>
  </RecordFrame>
</template>

<style scoped>
.currency-field {
  flex: 1 1 260px;
  max-width: 420px;
}
</style>

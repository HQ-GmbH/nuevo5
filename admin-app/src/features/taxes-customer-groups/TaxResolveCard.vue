<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// "Which rate applies?": the server answers as the shop would choose, with an example price.
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { Tax, TaxResolution } from '../../api/types/taxes-customer-groups';
import EntityField from '../../components/EntityField.vue';
import { formatMoney, formatPercent } from '../../format';
import { useSessionStore } from '../../stores/session';
import { gross, useCurrency } from './groups';

const props = defineProps<{
  tax: Tax;
  /** Counts up when rate or rules were saved */
  version: number;
}>();
const { t } = useI18n();
const session = useSessionStore();
const currency = useCurrency();
const EXAMPLE = 100;

const customerGroupId = ref<number | null>(1);
const countryId = ref<number | null>(null);
const stateId = ref<number | null>(null);
const result = ref<TaxResolution | null>(null);
const failed = ref(false);
let request = 0;

async function check(): Promise<void> {
  const current = ++request;
  failed.value = false;
  if (customerGroupId.value === null) {
    result.value = null;
    return;
  }
  const query = new URLSearchParams({ customerGroupId: String(customerGroupId.value) });
  if (countryId.value !== null) {
    query.set('countryId', String(countryId.value));
    if (stateId.value !== null) {
      query.set('stateId', String(stateId.value));
    }
  }
  try {
    const answer = await session.api().get<TaxResolution>(`/taxes/${props.tax.id}/resolve?${query}`);
    if (current === request) {
      result.value = answer;
    }
  } catch {
    if (current === request) {
      result.value = null;
      failed.value = true;
    }
  }
}
watch([customerGroupId, countryId, stateId, () => props.version], () => void check(), { immediate: true });

const ruleName = (id: number | null): string => props.tax.rules.find((rule) => rule.id === id)?.name ?? '';
const others = computed(() => (result.value?.matchingRuleIds ?? []).slice(1).map(ruleName).filter((name) => name !== ''));
const example = computed(() => (result.value ? {
  net: formatMoney(EXAMPLE, currency.value),
  rate: formatPercent(result.value.rate),
  gross: formatMoney(gross(EXAMPLE, result.value.rate), currency.value),
} : null));
</script>

<template>
  <v-card variant="outlined">
    <v-card-title tag="h2" class="text-subtitle-1">{{ t('taxes.checkTitle') }}</v-card-title>
    <v-card-text>
      <p>{{ t('taxes.checkText') }}</p>
      <div class="d-flex flex-wrap ga-4">
        <EntityField v-model="customerGroupId" class="check-field" type="customer-group" :label="t('taxes.customerGroup')" />
        <EntityField v-model="countryId" class="check-field" type="country" :label="t('taxes.scope.country')" @update:model-value="stateId = null" />
        <EntityField v-if="countryId !== null" :key="countryId" v-model="stateId" class="check-field" type="country-state" :filter="{ countryId }" :label="t('taxes.scope.state')" />
      </div>
      <div role="status" class="mt-3">
        <template v-if="result && example">
          <p class="text-h6 mb-1">{{ t('taxes.checkRate', { rate: example.rate }) }}</p>
          <p class="mb-1">{{ result.ruleId === null ? t('taxes.checkDefault') : t('taxes.checkRule', { name: ruleName(result.ruleId) }) }}</p>
          <p v-if="others.length > 0" class="mb-1">{{ t('taxes.checkOthers', { names: others.join(', ') }) }}</p>
          <p class="mb-1">{{ t('taxes.checkExample', example) }}</p>
          <v-alert v-if="result.ambiguous" type="warning" variant="tonal" density="compact" class="mt-2">{{ t('taxes.issue.duplicate') }}</v-alert>
          <v-alert v-if="result.countryTaxFree" type="info" variant="tonal" density="compact" class="mt-2">{{ t('taxes.countryTaxFree') }}</v-alert>
          <v-alert v-else-if="result.countryTaxFreeWithVatId" type="info" variant="tonal" density="compact" class="mt-2">{{ t('taxes.countryTaxFreeVat') }}</v-alert>
        </template>
        <p v-else>{{ t(failed ? 'taxes.checkFailed' : 'taxes.checkChoose') }}</p>
      </div>
    </v-card-text>
  </v-card>
</template>

<style scoped>
.check-field {
  flex: 1 1 220px;
  max-width: 340px;
}
</style>

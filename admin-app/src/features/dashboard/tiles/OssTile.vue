<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Threshold for sales to consumers in other EU countries, measured by the DATEV export
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { formatMoney } from '../../../format';
import { type DatevOss, ossColor } from '../../datev/datev';

const props = defineProps<{ data: { active: boolean; oss: DatevOss } }>();
const { t, locale } = useI18n();
const status = computed(() => t(`datev.oss.status.${props.data.oss.status}`, { percent: props.data.oss.percent }));
const euro = (cents: number): string => formatMoney(cents / 100, 'EUR', locale.value);
const bar = computed(() => t('datev.oss.bar', { current: euro(props.data.oss.currentYearCents), threshold: euro(props.data.oss.thresholdCents), year: props.data.oss.year }));
</script>

<template>
  <p class="mb-2 mt-0">{{ status }}</p>
  <v-progress-linear :model-value="Math.min(100, data.oss.percent)" :color="ossColor(data.oss.status)" height="8" rounded :aria-label="bar" />
  <p class="text-body-2 mt-2 mb-0">{{ bar }}</p>
  <p class="text-body-2 text-medium-emphasis my-0">{{ t('datev.oss.previousYear', { amount: euro(data.oss.previousYearCents) }) }}</p>
</template>

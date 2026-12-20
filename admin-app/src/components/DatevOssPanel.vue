<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Threshold for distance sales (section 3c (4) UStG) with bar and number, on the settings page and the export page.
// Only shows: the tax calculation of the shop is not changed.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { type DatevOss, euro, ossColor } from '../datev';

const props = defineProps<{ oss: DatevOss; compact?: boolean }>();
const { t, locale } = useI18n();

const numberLocale = computed(() => (locale.value === 'en' ? 'en-GB' : 'de-DE'));
const color = computed(() => ossColor(props.oss.status));
const barValue = computed(() => Math.min(100, props.oss.percent));
const statusText = computed(() => t(`datev.oss.status.${props.oss.status}`, { percent: props.oss.percent.toLocaleString(numberLocale.value) }));
const needsAction = computed(() => props.oss.status !== 'ok');
</script>

<template>
  <section :aria-label="t('datev.oss.title')">
    <v-alert :type="color" variant="tonal" class="mb-2" :role="needsAction ? 'alert' : undefined">
      <div>{{ statusText }}</div>
      <div v-if="needsAction && oss.status !== 'voluntary'" class="mt-1">{{ t('datev.oss.action') }}</div>
    </v-alert>
    <v-progress-linear
      :model-value="barValue"
      :color="color"
      height="14"
      rounded
      :aria-label="t('datev.oss.title')"
      :aria-valuetext="t('datev.oss.bar', { current: euro(oss.currentYearCents, numberLocale), threshold: euro(oss.thresholdCents, numberLocale), year: oss.year })"
    />
    <p class="text-body-2 mt-1 mb-0">
      {{ t('datev.oss.bar', { current: euro(oss.currentYearCents, numberLocale), threshold: euro(oss.thresholdCents, numberLocale), year: oss.year }) }}
      ({{ oss.percent.toLocaleString(numberLocale) }} %) ·
      {{ t('datev.oss.previousYear', { amount: euro(oss.previousYearCents, numberLocale) }) }}
    </p>
    <template v-if="!compact">
      <v-alert v-if="oss.countriesWithoutTaxRules.length" type="warning" variant="tonal" class="mt-2">
        {{ t('datev.oss.missingRules', { countries: oss.countriesWithoutTaxRules.join(', ') }) }}
      </v-alert>
      <template v-if="oss.countries.length">
        <h3 class="text-subtitle-1 mt-3">{{ t('datev.oss.countries') }}</h3>
        <ul class="text-body-2 pl-4">
          <li v-for="entry in oss.countries" :key="entry.country">
            {{ entry.country }}: {{ euro(entry.cents, numberLocale) }}<span v-if="!entry.taxRules"> ({{ t('datev.oss.noTaxRule') }})</span>
          </li>
        </ul>
      </template>
      <p class="text-caption mt-2 mb-0">{{ t('datev.oss.measured', { source: oss.source }) }} {{ t('datev.taxAdvice') }}</p>
    </template>
  </section>
</template>

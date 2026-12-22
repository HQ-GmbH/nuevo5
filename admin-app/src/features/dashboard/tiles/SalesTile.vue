<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Figures of today and yesterday; on phones only turnover and orders of today.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { useDisplay } from 'vuetify';
import type { SalesData, SalesDay } from '../../../api/types/dashboard';
import { formatNumber } from '../../../format';
import { formatRounded } from '../dashboard';

const props = defineProps<{ data: SalesData }>();
const { t, locale } = useI18n();
const { xs } = useDisplay();

const rows = computed(() => (['turnover', 'orders', 'newCustomers', 'visitors'] as const).map((key) => {
  const text = (day: SalesDay): string => (key === 'turnover' ? formatRounded(day.turnover, props.data.currency, locale.value) : formatNumber(day[key], 0, locale.value));
  return { key, today: text(props.data.today), yesterday: text(props.data.yesterday) };
}));
</script>

<template>
  <dl v-if="xs" class="band my-0">
    <div v-for="row in rows.slice(0, 2)" :key="row.key">
      <dt class="text-body-2 text-medium-emphasis">{{ t(`dashboard.sales.${row.key}Today`) }}</dt>
      <dd>{{ row.today }}</dd>
    </div>
  </dl>
  <v-table v-else density="compact" class="figures">
    <thead>
      <tr>
        <th scope="col"><span class="d-sr-only">{{ t('dashboard.sales.figure') }}</span></th>
        <th scope="col" class="text-end">{{ t('dashboard.sales.today') }}</th>
        <th scope="col" class="text-end">{{ t('dashboard.sales.yesterday') }}</th>
      </tr>
    </thead>
    <tbody>
      <tr v-for="row in rows" :key="row.key">
        <th scope="row" class="font-weight-regular">{{ t(`dashboard.sales.${row.key}`) }}</th>
        <td class="text-end today">{{ row.today }}</td>
        <td class="text-end">{{ row.yesterday }}</td>
      </tr>
    </tbody>
  </v-table>
  <p v-if="data.shops > 1" class="text-caption text-medium-emphasis mt-2 mb-0">{{ t('dashboard.sales.allShops', { currency: data.currency }) }}</p>
</template>

<style scoped>
/* Narrow tile: three columns without scrolling sideways */
.figures :is(th, td) {
  padding-inline: 8px;
}
.band {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 16px;
}
.band dd {
  margin: 0;
  font-family: var(--v-font-heading, inherit);
  font-size: 1.5rem;
  font-weight: 700;
  line-height: 1.75rem;
}
.today {
  font-family: var(--v-font-heading, inherit);
  font-size: 1.125rem;
  font-weight: 700;
}
</style>

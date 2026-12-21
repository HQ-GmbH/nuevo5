<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Shares of a whole as bars with name, value and percentage, largest first (docs/backend/charts.md). Bars instead of
// a pie: lengths can be compared, and every bar carries its name, so colour has no meaning here. Always with a table view.
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { shares, type ShareItem } from '../charts';

const props = defineProps<{
  /** What the chart shows, e.g. "Umsatz je Zahlungsart" */
  title: string;
  items: readonly ShareItem[];
  /** Heading of the names in the table, e.g. "Zahlungsart" */
  nameTitle?: string;
  /** Heading of the values in the table, e.g. "Umsatz" */
  valueTitle?: string;
  format?: (value: number) => string;
}>();
const { t, locale } = useI18n();

const table = ref(false);
const rows = computed(() => shares(props.items));
const text = (value: number): string => (props.format ? props.format(value) : new Intl.NumberFormat(locale.value).format(value));
const percent = (share: number): string => new Intl.NumberFormat(locale.value, { style: 'percent', maximumFractionDigits: 1 }).format(share);
</script>

<template>
  <figure class="share-chart" :aria-label="title">
    <div class="d-flex justify-end">
      <v-btn variant="text" size="small" :disabled="rows.length === 0" @click="table = !table">{{ table ? t('charts.showChart') : t('charts.showTable') }}</v-btn>
    </div>
    <p v-if="rows.length === 0" class="text-body-2">{{ t('charts.none') }}</p>
    <v-table v-else-if="table" density="compact">
      <caption class="share-chart__hidden">{{ title }}</caption>
      <thead>
        <tr>
          <th scope="col">{{ nameTitle ?? t('charts.name') }}</th>
          <th scope="col" class="text-end">{{ valueTitle ?? t('charts.value') }}</th>
          <th scope="col" class="text-end">{{ t('charts.share') }}</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="row in rows" :key="row.key">
          <th scope="row" class="share-chart__row">{{ row.label }}</th>
          <td class="text-end">{{ text(row.value) }}</td>
          <td class="text-end">{{ percent(row.share) }}</td>
        </tr>
      </tbody>
    </v-table>
    <ul v-else class="share-chart__list">
      <li v-for="row in rows" :key="row.key">
        <div class="share-chart__text">
          <span>{{ row.label }}</span>
          <span><strong>{{ percent(row.share) }}</strong> ({{ text(row.value) }})</span>
        </div>
        <svg class="share-chart__track" width="100%" height="12" aria-hidden="true" focusable="false">
          <rect class="share-chart__rest" width="100%" height="12" rx="4" />
          <rect class="share-chart__bar" :width="`${row.share * 100}%`" height="12" rx="4" />
        </svg>
      </li>
    </ul>
  </figure>
</template>

<style scoped>
.share-chart {
  margin: 0;
}
.share-chart__list {
  list-style: none;
  padding: 0;
  display: grid;
  gap: 12px;
}
.share-chart__text {
  display: flex;
  justify-content: space-between;
  gap: 16px;
  font-size: 0.875rem;
}
.share-chart__track {
  display: block;
}
.share-chart__rest {
  fill: rgba(var(--v-theme-on-surface), 0.08);
}
.share-chart__bar {
  fill: rgb(var(--v-theme-primary));
}
.share-chart__row {
  font-weight: inherit;
}
.share-chart__hidden {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip-path: inset(50%);
  white-space: nowrap;
}
@media (forced-colors: active) {
  .share-chart__bar {
    fill: CanvasText;
  }
}
</style>

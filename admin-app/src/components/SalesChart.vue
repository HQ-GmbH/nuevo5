<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Sales per month as columns (C3a4): one series, so no legend; tooltip per column, table view for screen readers
// and for reading exact values. Plain SVG, no chart library. With measure "count" (C3a6) the columns show the number of
// orders and the parent shows its own table view. The article statistic (C3c11) passes its own texts: amount gross or
// net, count = quantity sold.
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { CustomerSalesChart } from '../api/types/customers';
import { axisTicks, formatAmount, formatMonth, formatTick, type SalesChartTexts } from '../features/customers/customers';

const props = withDefaults(defineProps<{ chart: CustomerSalesChart; table: boolean; measure?: 'amount' | 'count'; texts?: SalesChartTexts }>(), { measure: 'amount', texts: undefined });
const { t, locale } = useI18n();

function countText(count: number): string {
  return props.texts ? props.texts.countText(count) : t('orders.count', { count }, count);
}

const WIDTH = 640;
const HEIGHT = 220;
const PAD = { top: 12, right: 8, bottom: 28, left: 48 };
const plotWidth = WIDTH - PAD.left - PAD.right;
const plotHeight = HEIGHT - PAD.top - PAD.bottom;

const hovered = ref<number | null>(null);

function value(month: { amount: number; count: number }): number {
  return props.measure === 'count' ? month.count : month.amount;
}

function tick(value: number): string {
  return props.measure === 'count' ? new Intl.NumberFormat(locale.value).format(value) : formatTick(value, top.value, locale.value);
}

const ticks = computed(() => {
  const list = axisTicks(Math.max(0, ...props.chart.months.map(value)));
  // counts are whole numbers: no ticks between them
  return props.measure === 'count' ? list.filter((item) => Number.isInteger(item)) : list;
});
const top = computed(() => ticks.value[ticks.value.length - 1] || 1);
const slot = computed(() => plotWidth / Math.max(1, props.chart.months.length));
// at most 24px thick, the rest of the slot stays empty
const barWidth = computed(() => Math.max(2, Math.min(24, slot.value - 2, slot.value * 0.6)));
// every n-th month label, so that at most twelve fit
const labelEvery = computed(() => Math.ceil(props.chart.months.length / 12));

function y(value: number): number {
  return PAD.top + plotHeight - (value / top.value) * plotHeight;
}

/** Column with a 4px rounded top and a square end at the baseline. */
function columnPath(index: number, amount: number): string {
  const height = (amount / top.value) * plotHeight;
  if (height <= 0) {
    return '';
  }
  const x = PAD.left + index * slot.value + (slot.value - barWidth.value) / 2;
  const base = PAD.top + plotHeight;
  const r = Math.min(4, barWidth.value / 2, height);
  const w = barWidth.value;
  return `M${x},${base}V${base - height + r}Q${x},${base - height} ${x + r},${base - height}H${x + w - r}Q${x + w},${base - height} ${x + w},${base - height + r}V${base}Z`;
}

const tooltip = computed(() => {
  if (hovered.value === null) {
    return null;
  }
  const month = props.chart.months[hovered.value];
  if (!month) {
    return null;
  }
  const centre = PAD.left + (hovered.value + 0.5) * slot.value;
  return {
    month: formatMonth(month.month, locale.value, 'long'),
    amount: props.measure === 'count' ? null : formatAmount(month.amount, locale.value),
    count: countText(month.count),
    // beside the column (right of it in the left half, left of it in the right half), so it never covers the column
    left: (centre / WIDTH) * 100,
    side: centre < WIDTH / 2 ? 'right' : 'left',
  };
});

const total = computed(() => props.chart.months.reduce((sum, month) => sum + value(month), 0));
const label = computed(() => {
  if (props.measure === 'count') {
    return t('orders.countChartLabel', { total: total.value });
  }
  const amount = formatAmount(total.value, locale.value);
  return props.texts ? props.texts.chartLabel(amount) : t('orders.chartLabel', { total: amount });
});
</script>

<template>
  <div class="sales-chart">
    <div v-if="!table" class="sales-chart__plot" @mouseleave="hovered = null">
      <svg :viewBox="`0 0 ${WIDTH} ${HEIGHT}`" role="img" :aria-label="label">
        <g class="sales-chart__grid">
          <template v-for="item in ticks" :key="item">
            <line :x1="PAD.left" :x2="WIDTH - PAD.right" :y1="y(item)" :y2="y(item)" />
            <text :x="PAD.left - 6" :y="y(item)" text-anchor="end" dominant-baseline="middle">{{ tick(item) }}</text>
          </template>
        </g>
        <g>
          <template v-for="(month, index) in chart.months" :key="month.month">
            <path class="sales-chart__bar" :class="{ 'sales-chart__bar--dim': hovered !== null && hovered !== index }" :d="columnPath(index, value(month))" />
            <text
              v-if="index % labelEvery === 0"
              class="sales-chart__label"
              :x="PAD.left + (index + 0.5) * slot"
              :y="HEIGHT - 8"
              text-anchor="middle"
            >{{ formatMonth(month.month, locale) }}</text>
            <!-- hit target: the whole slot, larger than the column -->
            <rect
              class="sales-chart__hit"
              :x="PAD.left + index * slot"
              :y="PAD.top"
              :width="slot"
              :height="plotHeight"
              @mouseenter="hovered = index"
            />
          </template>
        </g>
      </svg>
      <div v-if="tooltip" class="sales-chart__tooltip" :class="`sales-chart__tooltip--${tooltip.side}`" :style="{ left: `${tooltip.left}%` }">
        <strong>{{ tooltip.month }}</strong>
        <template v-if="tooltip.amount !== null">
          <div>{{ tooltip.amount }}</div>
          <div class="text-medium-emphasis">{{ tooltip.count }}</div>
        </template>
        <div v-else>{{ tooltip.count }}</div>
      </div>
    </div>
    <v-table v-else density="compact">
      <thead>
        <tr>
          <th>{{ t('orders.month') }}</th>
          <th class="text-end">{{ texts ? texts.amount : t('orders.amount') }}</th>
          <th class="text-end">{{ texts ? texts.count : t('orders.orders') }}</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="month in chart.months" :key="month.month">
          <td>{{ formatMonth(month.month, locale, 'long') }}</td>
          <td class="text-end">{{ formatAmount(month.amount, locale) }}</td>
          <td class="text-end">{{ month.count }}</td>
        </tr>
      </tbody>
    </v-table>
  </div>
</template>

<style scoped>
.sales-chart__plot {
  position: relative;
}
.sales-chart svg {
  display: block;
  width: 100%;
  height: auto;
}
.sales-chart__grid line {
  stroke: rgba(var(--v-theme-on-surface), 0.12);
  stroke-width: 1;
}
.sales-chart__grid text,
.sales-chart__label {
  fill: rgba(var(--v-theme-on-surface), 0.7);
  font-size: 11px;
}
.sales-chart__bar {
  fill: rgb(var(--v-theme-primary));
}
.sales-chart__bar--dim {
  opacity: 0.45;
}
.sales-chart__tooltip--right {
  transform: translateX(16px);
}
.sales-chart__tooltip--left {
  transform: translateX(calc(-100% - 16px));
}
.sales-chart__hit {
  fill: transparent;
}
.sales-chart__tooltip {
  position: absolute;
  top: 0;
  pointer-events: none;
  padding: 6px 10px;
  border-radius: 4px;
  background: rgb(var(--v-theme-surface));
  box-shadow: 0 2px 8px rgba(0, 0, 0, 0.18);
  font-size: 0.8125rem;
  white-space: nowrap;
}
</style>

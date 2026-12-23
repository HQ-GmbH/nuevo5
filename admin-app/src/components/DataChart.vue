<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Chart with columns or lines, one or several series, as plain SVG (docs/backend/charts.md). Always with a table view.
// Series differ in colour and in pattern (columns) or dash and marker (lines). The values of a category appear in the
// legend below the plot, with the mouse, by touch and with the arrow keys; screen readers read them as the value of
// a slider. Texts: i18n/charts.ts in the "messages" of the module.
import { computed, onBeforeUnmount, onMounted, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';
import {
  axisTicks, CHART_DASHES, CHART_PATTERNS, chartColor, columnPath, foldSeries, formatTick, isSinglePoint, keyTarget, labelStep, linePath, markerPath,
  type ChartCategory, type ChartDetail, type ChartSeries,
} from '../charts';

const props = withDefaults(defineProps<{
  /** What the chart shows, e.g. "Umsatz je Monat"; name for screen readers and caption of the table */
  title: string;
  categories: readonly ChartCategory[];
  /** Heading of the categories in the table, e.g. "Monat" */
  categoryTitle: string;
  series: readonly ChartSeries[];
  details?: readonly ChartDetail[];
  type?: 'columns' | 'lines';
  /** Value as text, e.g. with two digits or a currency */
  format?: (value: number) => string;
  /** Counts: no ticks between whole numbers */
  whole?: boolean;
}>(), { type: 'columns', details: () => [], format: undefined, whole: false });

const { t, locale } = useI18n();
const id = useId();

const HEIGHT = 240;
const PAD = { top: 12, right: 12, bottom: 28 };

const table = ref(false);
const active = ref<number | null>(null);
const plot = ref<HTMLElement | null>(null);
const width = ref(640);

// One value per category, even if a series brings more
const shown = computed(() => foldSeries(props.series, t('charts.others')).map((item) => ({ ...item, values: item.values.slice(0, props.categories.length) })));
const empty = computed(() => props.categories.length === 0 || props.series.length === 0);
const values = computed(() => shown.value.flatMap((item) => item.values.filter((value): value is number => value !== null)));
const ticks = computed(() => axisTicks(Math.max(0, ...values.value), Math.min(0, ...values.value), props.whole));
const bottom = computed(() => ticks.value[0] ?? 0);
const top = computed(() => (ticks.value.length > 1 ? ticks.value[ticks.value.length - 1] ?? 1 : 1));
const tickTexts = computed(() => ticks.value.map((value) => ({ value, text: formatTick(value, Math.max(top.value, -bottom.value), locale.value) })));
// about 7px per character of 12px text
const left = computed(() => 14 + 7 * Math.max(...tickTexts.value.map((tick) => tick.text.length)));
const plotWidth = computed(() => Math.max(1, width.value - left.value - PAD.right));
const plotHeight = HEIGHT - PAD.top - PAD.bottom;
const slot = computed(() => plotWidth.value / Math.max(1, props.categories.length));
const every = computed(() => labelStep(props.categories.length, plotWidth.value, 20 + 7 * Math.max(4, ...props.categories.map((item) => (item.short ?? item.label).length))));

const y = (value: number): number => PAD.top + plotHeight - ((value - bottom.value) / (top.value - bottom.value)) * plotHeight;
const centre = (index: number): number => left.value + (index + 0.5) * slot.value;

// Columns of a category side by side with a gap of 2px, at most 24px wide
const barWidth = computed(() => {
  const count = Math.max(1, shown.value.length);
  return Math.max(1, Math.min(24, (slot.value * 0.8 - (count - 1) * 2) / count));
});
const columns = computed(() => {
  const group = shown.value.length * barWidth.value + (shown.value.length - 1) * 2;
  return shown.value.map((item, index) => item.values.map((value, category) => (
    value === null ? '' : columnPath(centre(category) - group / 2 + index * (barWidth.value + 2), barWidth.value, y(0), y(value))
  )));
});
const lines = computed(() => shown.value.map((item) => item.values.map((value, category) => (value === null ? null : { x: centre(category), y: y(value) }))));
/** Markers on every point only while there is room, otherwise only at the active category and at single points. */
const markers = computed(() => slot.value >= 24);

const text = (value: number | null | undefined): string => (value === null || value === undefined ? t('charts.noValue') : props.format ? props.format(value) : new Intl.NumberFormat(locale.value).format(value));
const readout = computed(() => {
  const index = active.value;
  const category = index === null ? undefined : props.categories[index];
  if (index === null || category === undefined) {
    return null;
  }
  const entries = shown.value.map((item) => `${item.name}: ${text(item.values[index])}`);
  // With one series there is room for the further values as well
  const details = shown.value.length === 1 ? props.details.map((item) => `${item.name}: ${item.values[index] ?? ''}`) : [];
  return { label: category.label, details, spoken: [category.label, ...entries, ...details].join(', ') };
});

function choose(event: PointerEvent): void {
  const box = plot.value?.getBoundingClientRect();
  if (box) {
    const index = Math.floor((event.clientX - box.left - left.value) / slot.value);
    active.value = index >= 0 && index < props.categories.length ? index : null;
  }
}
function onKey(event: KeyboardEvent): void {
  if (event.altKey || event.ctrlKey || event.metaKey) {
    return;
  }
  const target = keyTarget(event.key, active.value, props.categories.length);
  if (target !== undefined) {
    active.value = target;
    event.preventDefault();
  }
}

/** Operated with the finger: "mouse" and "arrow keys" would not help */
const touch = ref(false);
let observer: ResizeObserver | null = null;
onMounted(() => {
  touch.value = window.matchMedia('(pointer: coarse)').matches;
  observer = new ResizeObserver(([entry]) => {
    // Hidden (table view, closed tab): keep the last width
    if (entry && entry.contentRect.width > 0) {
      width.value = Math.round(entry.contentRect.width);
    }
  });
  if (plot.value) {
    observer.observe(plot.value);
  }
});
onBeforeUnmount(() => observer?.disconnect());
</script>

<template>
  <figure class="data-chart" :aria-label="title">
    <div class="d-flex justify-end">
      <v-btn variant="text" size="small" :disabled="empty" @click="table = !table">{{ table ? t('charts.showChart') : t('charts.showTable') }}</v-btn>
    </div>
    <p v-if="empty" class="text-body-2">{{ t('charts.none') }}</p>
    <div v-show="!empty && !table">
      <div
        ref="plot"
        class="data-chart__plot"
        role="slider"
        tabindex="0"
        :aria-label="title"
        aria-valuemin="1"
        :aria-valuemax="Math.max(1, categories.length)"
        :aria-valuenow="(active ?? 0) + 1"
        :aria-valuetext="readout ? readout.spoken : t(touch ? 'charts.hintTouch' : 'charts.hint')"
        @keydown="onKey"
        @focus="active = active ?? 0"
        @blur="active = null"
        @pointermove="choose"
        @pointerdown="choose"
        @pointerleave="active = null"
      >
        <svg :width="width" :height="HEIGHT" :viewBox="`0 0 ${width} ${HEIGHT}`" aria-hidden="true" focusable="false">
          <defs v-if="type === 'columns'">
            <pattern v-for="(item, index) in shown" :id="`${id}-p${index}`" :key="item.key" width="8" height="8" patternUnits="userSpaceOnUse">
              <rect width="8" height="8" :fill="chartColor(index)" />
              <path v-if="CHART_PATTERNS[index]" :d="CHART_PATTERNS[index]" class="data-chart__stripes" />
            </pattern>
          </defs>
          <g v-for="tick in tickTexts" :key="tick.value">
            <line :class="tick.value === 0 ? 'data-chart__zero' : 'data-chart__grid'" :x1="left" :x2="width - PAD.right" :y1="y(tick.value)" :y2="y(tick.value)" />
            <text class="data-chart__text" :x="left - 8" :y="y(tick.value)" text-anchor="end" dominant-baseline="middle">{{ tick.text }}</text>
          </g>
          <template v-for="(category, index) in categories" :key="category.key">
            <text v-if="index % every === 0" class="data-chart__text" :x="centre(index)" :y="HEIGHT - 8" text-anchor="middle">{{ category.short ?? category.label }}</text>
          </template>
          <rect v-if="active !== null" class="data-chart__active" :x="left + active * slot" :y="PAD.top" :width="slot" :height="plotHeight" />
          <g v-if="type === 'columns'">
            <template v-for="(item, index) in shown" :key="item.key">
              <path v-for="(path, category) in columns[index]" :key="category" :d="path" :fill="CHART_PATTERNS[index] ? `url(#${id}-p${index})` : chartColor(index)" :stroke="chartColor(index)" />
            </template>
          </g>
          <g v-else>
            <template v-for="(item, index) in shown" :key="item.key">
              <path class="data-chart__line" :d="linePath(lines[index] ?? [])" :stroke="chartColor(index)" :stroke-dasharray="CHART_DASHES[index] || undefined" />
              <template v-for="(point, category) in lines[index]" :key="category">
                <path
                  v-if="point && (markers || category === active || isSinglePoint(lines[index] ?? [], category))"
                  class="data-chart__marker"
                  :d="markerPath(index, point.x, point.y, category === active ? 6 : 4.5)"
                  :fill="chartColor(index)"
                />
              </template>
            </template>
          </g>
        </svg>
      </div>
      <!-- Legend and, for the chosen category, the values; spoken as the value of the slider above -->
      <div class="data-chart__legend" aria-hidden="true">
        <strong v-if="readout" class="data-chart__category">{{ readout.label }}</strong>
        <span v-else class="data-chart__category text-medium-emphasis">{{ t(touch ? 'charts.hintTouch' : 'charts.hint') }}</span>
        <span v-for="(item, index) in shown" :key="item.key" class="data-chart__entry">
          <svg v-if="type === 'columns'" width="14" height="14"><rect x="0.5" y="0.5" width="13" height="13" rx="2" :fill="CHART_PATTERNS[index] ? `url(#${id}-p${index})` : chartColor(index)" :stroke="chartColor(index)" /></svg>
          <svg v-else width="34" height="14">
            <line class="data-chart__line" x1="0" x2="34" y1="7" y2="7" :stroke="chartColor(index)" :stroke-dasharray="CHART_DASHES[index] || undefined" />
            <path class="data-chart__marker" :d="markerPath(index, 17, 7, 4.5)" :fill="chartColor(index)" />
          </svg>
          <span>{{ item.name }}<template v-if="active !== null">: <strong>{{ text(item.values[active]) }}</strong></template></span>
        </span>
        <span v-for="entry in readout?.details ?? []" :key="entry" class="data-chart__entry">{{ entry }}</span>
      </div>
    </div>
    <div v-if="!empty && table" class="data-chart__table">
      <v-table density="compact">
        <caption class="data-chart__hidden">{{ title }}</caption>
        <thead>
          <tr>
            <th scope="col">{{ categoryTitle }}</th>
            <!-- all series, also those folded into "others" in the chart -->
            <th v-for="item in series" :key="item.key" scope="col" class="text-end">{{ item.name }}</th>
            <th v-for="item in details" :key="item.key" scope="col" class="text-end">{{ item.name }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(category, index) in categories" :key="category.key">
            <th scope="row" class="data-chart__row">{{ category.label }}</th>
            <td v-for="item in series" :key="item.key" class="text-end">{{ text(item.values[index]) }}</td>
            <td v-for="item in details" :key="item.key" class="text-end">{{ item.values[index] }}</td>
          </tr>
        </tbody>
      </v-table>
    </div>
  </figure>
</template>

<style scoped>
.data-chart {
  margin: 0;
}
.data-chart__plot {
  touch-action: pan-y;
  margin-bottom: 6px;
  border-radius: 4px;
}
.data-chart__plot:focus-visible {
  outline: 2px solid rgb(var(--v-theme-primary));
  outline-offset: 2px;
}
.data-chart__plot svg {
  display: block;
  /* the drawing follows the measured width; it must not widen the parent itself */
  max-width: 100%;
}
.data-chart__grid {
  stroke: rgba(var(--v-theme-on-surface), 0.12);
}
.data-chart__zero {
  stroke: rgba(var(--v-theme-on-surface), 0.6);
}
.data-chart__text {
  fill: rgba(var(--v-theme-on-surface), 0.75);
  font-size: 12px;
}
.data-chart__stripes {
  fill: none;
  stroke: rgb(var(--v-theme-surface));
  stroke-width: 1.25;
}
.data-chart__line {
  fill: none;
  stroke-width: 2;
  stroke-linejoin: round;
}
.data-chart__marker {
  stroke: rgb(var(--v-theme-surface));
  stroke-width: 2;
  paint-order: stroke;
}
.data-chart__active {
  fill: rgba(var(--v-theme-on-surface), 0.08);
}
.data-chart__legend {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 16px;
  min-height: 3em;
  align-content: flex-start;
  font-size: 0.875rem;
}
.data-chart__category {
  flex-basis: 100%;
}
.data-chart__entry {
  display: inline-flex;
  align-items: center;
  gap: 6px;
}
.data-chart__entry svg {
  flex: none;
}
.data-chart__row {
  font-weight: inherit;
  white-space: nowrap;
}
.data-chart__hidden {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip-path: inset(50%);
  white-space: nowrap;
}
@media (forced-colors: active) {
  .data-chart__plot svg,
  .data-chart__entry svg {
    forced-color-adjust: none;
    background: rgb(var(--v-theme-surface));
  }
}
</style>

// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Building blocks of the charts (docs/backend/charts.md): axis, geometry, colours and patterns, without a library.
// Used by components/DataChart.vue (columns and lines) and components/ShareChart.vue (shares).

/** Position on the category axis, e.g. a month. */
export interface ChartCategory {
  key: string;
  /** Full name for the table and the readout, e.g. "März 2026" */
  label: string;
  /** Short name on the axis, e.g. "März 26"; without it the label */
  short?: string;
}

export interface ChartSeries {
  key: string;
  name: string;
  /** One value per category; null: no value (a gap, not zero) */
  values: ReadonlyArray<number | null>;
}

/** Further values per category, shown only in the table and next to a single series in the readout. */
export interface ChartDetail {
  key: string;
  name: string;
  values: readonly string[];
}

/**
 * Colours of the series, in this order and never repeated. Every colour has a contrast of at least 3:1 on white, and
 * neighbours stay distinguishable with red-green and blue-yellow colour blindness. The colour is never the only
 * difference: columns also differ in their pattern, lines in dash and marker.
 */
export const CHART_COLORS = ['#008C84', '#A32020', '#5B3FD0', '#2E7D0F', '#E0559B', '#8F6400', '#3B8BE8', '#D9601F'] as const;

/** The same series on the dark ground of the design, where the colours above would be too dull. */
export const CHART_COLORS_DARK = ['#4FD1C5', '#FF8A80', '#B5A3FF', '#8FD16A', '#F79ACB', '#E5B84B', '#7FB4FF', '#FF9E5E'] as const;

/** Colour of a series in the current theme (theme.ts). */
export function chartColor(slot: number): string {
  return `rgb(var(--v-chart-${slot + 1}))`;
}

/** Colours of the series as variables of a theme. */
export function chartVariables(colors: readonly string[]): Record<string, string> {
  return Object.fromEntries(colors.map((color, slot) => [`chart-${slot + 1}`, color]));
}

/** Dashes of the lines (stroke-dasharray), one per colour. */
export const CHART_DASHES = ['', '8 4', '2 4', '10 3 2 3', '5 3', '14 4', '2 2', '10 3 2 3 2 3'] as const;

export const MAX_SERIES = CHART_COLORS.length;

/**
 * Pattern of the columns, one per colour: path of white strokes in a square of 8 units; the first series is plain.
 */
export const CHART_PATTERNS = [
  '',
  'M-2,2L2,-2M0,8L8,0M6,10L10,6',
  'M0,2H8M0,6H8',
  'M10,2L6,-2M8,8L0,0M2,10L-2,6',
  'M2,0V8M6,0V8',
  'M0,4H8M4,0V8',
  'M0,8L8,0M0,0L8,8',
  'M2,3H4M6,7H8',
] as const;

/** Path of the marker of a series around (x, y): circle, square, triangle, diamond, and so on. */
export function markerPath(slot: number, x: number, y: number, r: number): string {
  const n = (value: number): string => String(Math.round(value * 100) / 100);
  const polygon = (points: ReadonlyArray<readonly [number, number]>): string => `M${points.map(([dx, dy]) => `${n(x + dx * r)},${n(y + dy * r)}`).join('L')}Z`;
  switch (slot % MAX_SERIES) {
    case 1:
      return polygon([[-0.9, -0.9], [0.9, -0.9], [0.9, 0.9], [-0.9, 0.9]]);
    case 2:
      return polygon([[0, -1.15], [1.1, 0.85], [-1.1, 0.85]]);
    case 3:
      return polygon([[0, -1.25], [1.25, 0], [0, 1.25], [-1.25, 0]]);
    case 4:
      return polygon([[0, 1.15], [1.1, -0.85], [-1.1, -0.85]]);
    case 5:
      return polygon([[-0.4, -1.2], [0.4, -1.2], [0.4, -0.4], [1.2, -0.4], [1.2, 0.4], [0.4, 0.4], [0.4, 1.2], [-0.4, 1.2], [-0.4, 0.4], [-1.2, 0.4], [-1.2, -0.4], [-0.4, -0.4]]);
    case 6:
      return polygon([[-0.6, -1.05], [0.6, -1.05], [1.2, 0], [0.6, 1.05], [-0.6, 1.05], [-1.2, 0]]);
    case 7:
      return polygon([[-1.2, -0.7], [1.2, -0.7], [1.2, 0.7], [-1.2, 0.7]]);
    default:
      return `M${n(x - r)},${n(y)}a${n(r)},${n(r)} 0 1,0 ${n(2 * r)},0a${n(r)},${n(r)} 0 1,0 ${n(-2 * r)},0Z`;
  }
}

/**
 * Ticks of the value axis: a clean step (1, 2 or 5 times a power of ten), at most about five steps, always with zero.
 * With whole = true there are no ticks between whole numbers (counts).
 */
export function axisTicks(max: number, min = 0, whole = false): number[] {
  const top = Math.max(0, Number.isFinite(max) ? max : 0);
  const bottom = Math.min(0, Number.isFinite(min) ? min : 0);
  if (top === 0 && bottom === 0) {
    return [0];
  }
  const rough = (top - bottom) / 4;
  const power = 10 ** Math.floor(Math.log10(rough));
  let step = [1, 2, 5, 10].map((factor) => factor * power).find((candidate) => candidate >= rough) ?? 10 * power;
  if (whole) {
    step = Math.max(1, Math.round(step));
  }
  const ticks: number[] = [];
  // whole steps from zero, so that rounding errors do not add up
  for (let index = Math.floor(bottom / step); index <= Math.ceil(top / step); index++) {
    ticks.push(index === 0 ? 0 : Number((index * step).toPrecision(12)));
  }
  return ticks;
}

/** Tick label: compact from 10,000, otherwise in full with the digits the step needs. */
export function formatTick(value: number, max: number, locale: string): string {
  const options: Intl.NumberFormatOptions = max >= 10000
    ? { notation: 'compact', maximumFractionDigits: 1 }
    : { maximumFractionDigits: max >= 5 ? 0 : 2 };
  return new Intl.NumberFormat(locale, options).format(value);
}

/** Every n-th category gets a label on the axis, so that labels of this width do not overlap. */
export function labelStep(count: number, plotWidth: number, labelWidth: number): number {
  const fit = Math.max(1, Math.floor(plotWidth / labelWidth));
  return Math.max(1, Math.ceil(count / fit));
}

/** Column from the zero line to the value, 4px rounded at the end of the value, square at the zero line. */
export function columnPath(x: number, width: number, zero: number, end: number): string {
  const height = Math.abs(zero - end);
  if (!(height > 0) || !(width > 0)) {
    return '';
  }
  const r = Math.min(4, width / 2, height);
  const inner = end < zero ? end + r : end - r;
  return `M${x},${zero}V${inner}Q${x},${end} ${x + r},${end}H${x + width - r}Q${x + width},${end} ${x + width},${inner}V${zero}Z`;
}

/** Line through the points; a missing value interrupts it. */
export function linePath(points: ReadonlyArray<{ x: number; y: number } | null>): string {
  let path = '';
  let open = false;
  for (const point of points) {
    path += point === null ? '' : `${open ? 'L' : 'M'}${point.x},${point.y}`;
    open = point !== null;
  }
  return path;
}

/** Point without a neighbour: a line does not show it, so it always needs its marker. */
export function isSinglePoint(points: ReadonlyArray<object | null>, index: number): boolean {
  return (points[index] ?? null) !== null && (points[index - 1] ?? null) === null && (points[index + 1] ?? null) === null;
}

/**
 * At most MAX_SERIES series, because further colours could not be told apart: the smallest ones become one series
 * "others" at the end. The series left keep their order.
 */
export function foldSeries(series: readonly ChartSeries[], others: string, max: number = MAX_SERIES): ChartSeries[] {
  if (series.length <= max) {
    return [...series];
  }
  const size = (item: ChartSeries): number => item.values.reduce<number>((sum, value) => sum + Math.abs(value ?? 0), 0);
  const kept = new Set([...series].sort((a, b) => size(b) - size(a)).slice(0, max - 1));
  const rest = series.filter((item) => !kept.has(item));
  const values = (rest[0]?.values ?? []).map((_, index) => {
    const known = rest.map((item) => item.values[index] ?? null).filter((value): value is number => value !== null);
    return known.length === 0 ? null : known.reduce((sum, value) => sum + value, 0);
  });
  return [...series.filter((item) => kept.has(item)), { key: 'nv5-others', name: others, values }];
}

/** Category chosen by a key: arrows, Home, End, Page up and down; undefined if the key means nothing here. */
export function keyTarget(key: string, active: number | null, count: number): number | null | undefined {
  if (count < 1) {
    return undefined;
  }
  const current = active ?? 0;
  const page = Math.max(2, Math.ceil(count / 10));
  const target = {
    ArrowRight: current + 1, ArrowUp: current + 1, ArrowLeft: current - 1, ArrowDown: current - 1,
    PageUp: current + page, PageDown: current - page, Home: 0, End: count - 1,
  }[key];
  if (key === 'Escape') {
    return null;
  }
  return target === undefined ? undefined : Math.min(count - 1, Math.max(0, target));
}

export interface ShareItem {
  key: string;
  label: string;
  value: number;
}

/** Shares of a whole, largest first; negative values have no share. */
export function shares(items: readonly ShareItem[]): Array<ShareItem & { share: number }> {
  const total = items.reduce((sum, item) => sum + Math.max(0, item.value), 0);
  return items
    .map((item) => ({ ...item, share: total > 0 ? Math.max(0, item.value) / total : 0 }))
    .sort((a, b) => b.value - a.value);
}

// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// What the report pages choose and show, without Vue: the state is part of the address, so a report can be bookmarked.
import type { ReportColumn, ReportData, ReportDrill, ReportRow, ReportValue, ReportValueType } from '../../api/types/reports';
import type { ChartCategory } from '../../charts';
import { presetRange } from '../../dates';
import { formatDate, formatMoney, formatNumber, formatPercent } from '../../format';

export const OVERVIEW = 'daily';
export const PAGE_SIZES = [25, 50, 100] as const;
export const MAX_SEARCH = 100;

export interface ReportState {
  from: string;
  to: string;
  shops: number[];
  amount: 'gross' | 'net';
  /** Value of the row the report was opened from */
  parent: string | null;
  /** Report it was opened from */
  back: string | null;
  sort: string | null;
  /** Text the rows contain, for reports that offer it */
  search: string | null;
  page: number;
  limit: number;
}

type Query = Readonly<Record<string, string | null | Array<string | null> | undefined>>;

const DAY = /^\d{4}-\d{2}-\d{2}$/;
const NAME = /^[a-z][a-z0-9-]{0,63}$/;

/** State from the address; anything that does not fit falls back to the default. */
export function readState(query: Query, today: Date = new Date()): ReportState {
  const text = (key: string): string | null => {
    const value = query[key];
    return typeof value === 'string' && value !== '' ? value : null;
  };
  const whole = (value: string | null): number => (value !== null && /^[1-9]\d{0,8}$/.test(value) ? Number(value) : 0);
  const from = text('from');
  const to = text('to');
  const range = from !== null && to !== null && DAY.test(from) && DAY.test(to) && from <= to ? { from, to } : presetRange('30d', today);
  const back = text('back');
  const limit = whole(text('limit'));

  return {
    ...range,
    shops: [...new Set((text('shops') ?? '').split(',').map(whole).filter((id) => id > 0))],
    amount: text('amount') === 'net' ? 'net' : 'gross',
    parent: text('parent'),
    back: back !== null && NAME.test(back) ? back : null,
    sort: text('sort'),
    search: text('q')?.slice(0, MAX_SEARCH) ?? null,
    page: whole(text('page')) || 1,
    limit: PAGE_SIZES.find((size) => size === limit) ?? PAGE_SIZES[0],
  };
}

/** State for the address, without what is the default anyway. */
export function writeState(state: ReportState): Record<string, string> {
  return {
    from: state.from,
    to: state.to,
    ...(state.shops.length > 0 ? { shops: state.shops.join(',') } : {}),
    ...(state.amount === 'net' ? { amount: 'net' } : {}),
    ...(state.parent !== null ? { parent: state.parent } : {}),
    ...(state.back !== null ? { back: state.back } : {}),
    ...(state.sort !== null ? { sort: state.sort } : {}),
    ...(state.search !== null ? { q: state.search } : {}),
    ...(state.page > 1 ? { page: String(state.page) } : {}),
    ...(state.limit !== PAGE_SIZES[0] ? { limit: String(state.limit) } : {}),
  };
}

/** Period and shops stay when another report is opened; sorting, search and page belong to the old one. */
export function forOtherReport(state: ReportState, parent: string | null = null, back: string | null = null): ReportState {
  return { ...state, parent, back, sort: null, search: null, page: 1 };
}

/** What changes the chart: sorting and paging do not. */
export function chartKey(name: string, state: ReportState): string {
  return JSON.stringify([name, state.from, state.to, state.shops, state.amount, state.parent, state.search]);
}

function parameters(state: ReportState): URLSearchParams {
  const query = new URLSearchParams({ from: state.from, to: state.to, amount: state.amount });
  state.shops.forEach((id) => query.append('shops[]', String(id)));
  if (state.parent !== null) {
    query.set('parent', state.parent);
  }
  if (state.search !== null) {
    query.set('q', state.search);
  }
  if (state.sort !== null) {
    query.set('sort', state.sort);
  }

  return query;
}

export function reportPath(name: string, state: ReportState, chart: boolean): string {
  const query = parameters(state);
  query.set('page', String(state.page));
  query.set('limit', String(state.limit));
  query.set('chart', chart ? '1' : '0');

  return `/reports/${encodeURIComponent(name)}?${query}`;
}

export function exportPath(name: string, state: ReportState, format: 'csv' | 'xlsx'): string {
  const query = parameters(state);
  query.set('format', format);

  return `/reports/${encodeURIComponent(name)}/export?${query}`;
}

/** Monday to Sunday in the language, 1 to 7. 5 January 2026 was a Monday. */
function weekday(day: number, locale: string): string {
  return new Intl.DateTimeFormat(locale, { weekday: 'long' }).format(new Date(2026, 0, 4 + day));
}

/** Calendar week (ISO 8601) of the Monday "2026-12-21": 52. The Thursday decides which year the week belongs to. */
export function calendarWeek(monday: string): number {
  const [year = 0, month = 1, day = 1] = monday.split('-').map(Number);
  const thursday = new Date(Date.UTC(year, month - 1, day + 3));

  return Math.floor((thursday.getTime() - Date.UTC(thursday.getUTCFullYear(), 0, 1)) / 86_400_000 / 7) + 1;
}

export type Translate = (key: string, values?: Record<string, unknown>) => string;

/** Value of a report as text for people. */
export function valueText(value: ReportValue | undefined, type: ReportValueType, currency: string, locale: string, t: Translate): string {
  if (value === null || value === undefined || value === '') {
    return '–';
  }
  const number = Number(value);
  switch (type) {
    case 'day':
      return formatDate(String(value), locale);
    case 'month': {
      const [year = 0, month = 1] = String(value).split('-').map(Number);
      return new Intl.DateTimeFormat(locale, { month: 'long', year: 'numeric' }).format(new Date(year, month - 1, 1));
    }
    case 'week':
      return t('reports.week', { week: calendarWeek(String(value)), date: formatDate(String(value), locale) });
    case 'weekday':
      return weekday(number, locale);
    case 'hour':
      return `${String(value).padStart(2, '0')}:00`;
    case 'integer':
      return formatNumber(number, 0, locale);
    case 'decimal':
      return formatNumber(number, undefined, locale);
    case 'money':
      return formatMoney(number, currency, locale);
    case 'percent':
      return formatPercent(number, locale);
    default:
      return String(value);
  }
}

/** Orders per visitor: more than 100 % only means that visits are missing from the count, e.g. blocked or imported. */
const VISITOR_RATE = /^(conversion|orderConversion|basketVisitConversion)\d*$/;

export function isImplausible(column: Pick<ReportColumn, 'name' | 'type'>, value: ReportValue | undefined): boolean {
  return column.type === 'percent' && VISITOR_RATE.test(column.name) && Number(value ?? 0) > 100;
}

/** Whether the page has to explain a missing rate; the chart also covers the rows of the other pages. */
export function hidesRates(data: Pick<ReportData, 'columns' | 'rows' | 'totals'> & Partial<Pick<ReportData, 'chart'>>): boolean {
  return data.columns.some((column) => [data.totals, ...data.rows].some((row) => isImplausible(column, row[column.name])))
    || (data.chart?.measures ?? []).some((measure) => measure.series.some((series) => series.values.some((value) => isImplausible({ name: series.name, type: measure.valueType }, value))));
}

/** Short text for the axis, undefined if the full one is short enough. */
function shortText(value: string | number, type: ReportValueType, locale: string, t: Translate): string | undefined {
  const text = String(value);
  switch (type) {
    case 'day': {
      const [year = 0, month = 1, day = 1] = text.split('-').map(Number);
      return new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'numeric' }).format(new Date(year, month - 1, day));
    }
    case 'month': {
      const [year = 0, month = 1] = text.split('-').map(Number);
      return new Intl.DateTimeFormat(locale, { month: 'short', year: '2-digit' }).format(new Date(year, month - 1, 1));
    }
    case 'week':
      return t('reports.weekShort', { week: calendarWeek(text) });
    case 'weekday':
      return weekday(Number(value), locale).slice(0, 2);
    default:
      return undefined;
  }
}

export function chartCategories(values: ReadonlyArray<string | number>, type: ReportValueType, locale: string, t: Translate): ChartCategory[] {
  return values.map((value) => {
    const short = shortText(value, type, locale, t);
    return { key: String(value), label: valueText(value, type, '', locale, t), ...(short !== undefined ? { short } : {}) };
  });
}

/** Figures above the chart: the first values of the whole period, not those of single shops. */
export function keyFigures(data: ReportData, max = 4): ReportColumn[] {
  return data.columns.filter((column) => column.shopId === null && typeof data.totals[column.name] === 'number').slice(0, max);
}

const NUMBERS: readonly ReportValueType[] = ['integer', 'decimal', 'money', 'percent'];

export function isNumber(type: ReportValueType): boolean {
  return NUMBERS.includes(type);
}

/** Links of a row to other reports, with the value they need. */
export function drillsOf(row: ReportRow, drills: readonly ReportDrill[]): Array<{ drill: ReportDrill; parent: string }> {
  return drills.flatMap((drill) => {
    const parent = row[drill.key];
    return (drill.when !== null && row[drill.when] !== true) || parent === null || parent === undefined || parent === '' ? [] : [{ drill, parent: String(parent) }];
  });
}

/** Address of another website, null if it is not one: the value comes from the browsers of visitors. */
export function webAddress(value: ReportValue | undefined): string | null {
  try {
    const url = new URL(String(value ?? ''));
    return url.protocol === 'https:' || url.protocol === 'http:' ? url.href : null;
  } catch {
    return null;
  }
}

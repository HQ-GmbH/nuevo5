// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import type { ReportColumn, ReportData } from '../src/api/types/reports';
import {
  calendarWeek, chartCategories, chartKey, drillsOf, exportPath, forOtherReport, hidesRates, isImplausible, keyFigures, readState, reportPath, valueText, webAddress, writeState,
} from '../src/features/reports/reports';

const today = new Date(2026, 11, 22);
const t = (key: string, values: Record<string, unknown> = {}): string => `${key} ${Object.values(values).join(' ')}`.trim();
const text = (value: string | number | null, type: ReportColumn['type']): string => valueText(value, type, 'EUR', 'de', t).replace(/[\u00a0\u202f]/g, ' ');

describe('state of the address', () => {
  it('starts with the last 30 days', () => {
    expect(readState({}, today)).toEqual({ from: '2026-11-23', to: '2026-12-22', shops: [], amount: 'gross', parent: null, back: null, sort: null, search: null, page: 1, limit: 25 });
  });

  it('is read as it was written', () => {
    const state = { from: '2026-01-01', to: '2026-02-01', shops: [1, 3], amount: 'net' as const, parent: '5', back: 'referrers', sort: '-turnover', search: 'Tee 50%', page: 3, limit: 50 };
    expect(readState(writeState(state), today)).toEqual(state);
    expect(writeState(readState({}, today))).toEqual({ from: '2026-11-23', to: '2026-12-22' });
  });

  it('ignores what does not fit', () => {
    const state = readState({ from: '2026-05-02', to: '2026-05-01', shops: '0,x,2,2', page: '-1', limit: '7', back: '//evil', amount: 'x' }, today);
    expect(state).toEqual(readState({ shops: '2' }, today));
  });

  it('keeps period and shops for another report', () => {
    const state = { ...readState({ shops: '2' }, today), sort: 'name', search: 'x', page: 4 };
    expect(forOtherReport(state, 'example.org', 'referrers')).toMatchObject({ from: state.from, shops: [2], sort: null, search: null, page: 1, parent: 'example.org', back: 'referrers' });
  });
});

describe('requests', () => {
  const state = { ...readState({ shops: '1,2' }, today), parent: 'a&b', page: 2 };

  it('sends the whole choice', () => {
    expect(reportPath('month', state, false)).toBe('/reports/month?from=2026-11-23&to=2026-12-22&amount=gross&shops%5B%5D=1&shops%5B%5D=2&parent=a%26b&page=2&limit=25&chart=0');
    expect(exportPath('month', state, 'xlsx')).toBe('/reports/month/export?from=2026-11-23&to=2026-12-22&amount=gross&shops%5B%5D=1&shops%5B%5D=2&parent=a%26b&format=xlsx');
  });

  it('sends the search with the figures and the export', () => {
    const searched = readState({ from: '2026-12-01', to: '2026-12-02', q: ' a&b ' }, today);
    expect(reportPath('exit-pages', searched, true)).toBe('/reports/exit-pages?from=2026-12-01&to=2026-12-02&amount=gross&q=+a%26b+&page=1&limit=25&chart=1');
    expect(exportPath('exit-pages', searched, 'csv')).toContain('q=+a%26b+');
  });

  it('loads the chart again only for other figures', () => {
    expect(chartKey('month', { ...state, page: 5, sort: 'x', limit: 100 })).toBe(chartKey('month', state));
    expect(chartKey('month', { ...state, amount: 'net' })).not.toBe(chartKey('month', state));
    expect(chartKey('month', { ...state, search: 'x' })).not.toBe(chartKey('month', state));
  });
});

describe('values', () => {
  it('are texts for people', () => {
    expect(text('2026-12-21', 'day')).toBe('21.12.2026');
    expect(text('2026-03', 'month')).toBe('März 2026');
    expect(text('2026-12-21', 'week')).toBe('reports.week 52 21.12.2026');
    expect(text(1, 'weekday')).toBe('Montag');
    expect(text(9, 'hour')).toBe('09:00');
    expect(text(1234.5, 'money')).toBe('1.234,50 €');
    expect(text(12.5, 'percent')).toBe('12,5 %');
    expect(text(0, 'integer')).toBe('0');
    expect(text(null, 'money')).toBe('–');
  });

  it('are missing if there are more orders than counted visitors, but only for rates per visitor', () => {
    const rate = (name: string, value: number | null, type: ReportColumn['type'] = 'percent'): boolean => isImplausible({ name, type }, value);
    expect([rate('conversion', 1200), rate('orderConversion3', 100.1), rate('conversion', 100), rate('conversion', null), rate('growth', 150), rate('conversion', 1200, 'integer')]).toEqual([true, true, false, false, false, false]);
    const columns = [{ name: 'conversion', type: 'percent', label: '', help: null, shopId: null, sortable: true, article: null }] as ReportColumn[];
    expect([hidesRates({ columns, rows: [{ conversion: 5 }], totals: { conversion: 101 } }), hidesRates({ columns, rows: [{ conversion: 5 }], totals: { conversion: 5 } })]).toEqual([true, false]);
    // a day of another page of the table is only in the chart
    const chart = { type: 'lines', categoryType: 'day', categoryLabel: 'Tag', categories: ['2026-12-01'], measures: [{ label: 'Bestellquote', valueType: 'percent', series: [{ name: 'conversion', label: '', values: [400] }], shares: [] }] } as ReportData['chart'];
    expect(hidesRates({ columns, rows: [], totals: { conversion: 5 }, chart })).toBe(true);
  });

  it('counts weeks as ISO 8601', () => {
    expect(['2026-12-28', '2027-01-04', '2024-12-30', '2025-12-29'].map(calendarWeek)).toEqual([53, 1, 1, 1]);
  });

  it('shortens the axis', () => {
    expect(chartCategories(['2026-12-21'], 'day', 'de', t)).toEqual([{ key: '2026-12-21', label: '21.12.2026', short: '21.12.' }]);
    expect(chartCategories([7], 'weekday', 'de', t)).toEqual([{ key: '7', label: 'Sonntag', short: 'So' }]);
    expect(chartCategories([30], 'integer', 'de', t)).toEqual([{ key: '30', label: '30' }]);
  });

  it('links only websites', () => {
    expect(webAddress('https://example.org/a')).toBe('https://example.org/a');
    expect(webAddress('javascript:alert(1)')).toBeNull();
    expect(webAddress('example.org')).toBeNull();
  });
});

describe('figures and links', () => {
  const column = (name: string, shopId: number | null = null): ReportColumn => ({ name, type: 'integer', label: name, help: null, shopId, sortable: true, article: null });

  it('shows totals of all shops only', () => {
    const data = { columns: [column('day'), column('a'), column('b1', 1), column('c'), column('d')], totals: { a: 0, b1: 5, c: null, d: 2 } } as unknown as ReportData;
    expect(keyFigures(data).map((item) => item.name)).toEqual(['a', 'd']);
  });

  it('opens only rows that have more', () => {
    const drill = { report: 'categories', label: 'Unterkategorien', key: 'categoryId', when: 'hasChildren' };
    expect(drillsOf({ categoryId: 3, hasChildren: true }, [drill])).toEqual([{ drill, parent: '3' }]);
    expect(drillsOf({ categoryId: 3, hasChildren: false }, [drill])).toEqual([]);
    expect(drillsOf({ referrer: 'example.org' }, [{ ...drill, key: 'referrer', when: null }])).toHaveLength(1);
  });
});

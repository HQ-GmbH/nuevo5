// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { createSSRApp, defineComponent, h, type Component } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { createI18n } from 'vue-i18n';
import { describe, expect, it } from 'vitest';
import {
  axisTicks, CHART_COLORS, CHART_COLORS_DARK, CHART_DASHES, CHART_PATTERNS, columnPath, foldSeries, formatTick, isSinglePoint, keyTarget, labelStep, linePath, markerPath, MAX_SERIES, shares,
} from '../src/charts';
import DataChart from '../src/components/DataChart.vue';
import ShareChart from '../src/components/ShareChart.vue';
import { amountSeries } from '../src/features/customer-streams/customerStreams';
import charts from '../src/i18n/charts';
import { THEMES } from '../src/theme';

function render(component: Component, props: Record<string, unknown>): Promise<string> {
  const app = createSSRApp({ render: () => h(component, props) });
  app.use(createI18n({ legacy: false, locale: 'de', messages: { de: charts.de, en: charts.en } }));
  app.component('VBtn', defineComponent((_, { slots }) => () => h('button', slots.default?.())));
  app.component('VTable', defineComponent((_, { slots }) => () => h('table', slots.default?.())));
  return renderToString(app);
}

/** Luminance after WCAG 2.1 */
function luminance(color: string): number {
  const [r, g, b] = [1, 3, 5].map((start) => {
    const value = Number.parseInt(color.slice(start, start + 2), 16) / 255;
    return value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
  }) as [number, number, number];
  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}
function contrast(first: string, second: string): number {
  const [light = 0, dark = 0] = [luminance(first), luminance(second)].sort((a, b) => b - a);
  return (light + 0.05) / (dark + 0.05);
}

describe('axis', () => {
  it('divides the values into clean steps from zero', () => {
    expect(axisTicks(0)).toEqual([0]);
    expect(axisTicks(Number.NaN)).toEqual([0]);
    expect(axisTicks(100.5)).toEqual([0, 50, 100, 150]);
    expect(axisTicks(20)).toEqual([0, 5, 10, 15, 20]);
    expect(axisTicks(1234)).toEqual([0, 500, 1000, 1500]);
    expect(axisTicks(0.3)).toEqual([0, 0.1, 0.2, 0.3]);
    for (const max of [1, 7, 99, 12345, 987654]) {
      const ticks = axisTicks(max);
      expect(ticks[ticks.length - 1]).toBeGreaterThanOrEqual(max);
      expect(ticks.length).toBeLessThanOrEqual(6);
    }
  });

  it('includes negative values and keeps counts whole', () => {
    expect(axisTicks(100, -40)).toEqual([-50, 0, 50, 100]);
    expect(axisTicks(0, -3)).toEqual([-3, -2, -1, 0]);
    expect(axisTicks(1, 0, true)).toEqual([0, 1]);
    expect(axisTicks(3, 0, true)).toEqual([0, 1, 2, 3]);
  });

  it('labels ticks in the language of the user', () => {
    expect(formatTick(2000, 4000, 'de-DE')).toBe('2.000');
    expect(formatTick(20000, 40000, 'en-GB')).toMatch(/^20k$/i);
    expect(formatTick(0.5, 2, 'de-DE')).toBe('0,5');
  });

  it('leaves labels out before they overlap', () => {
    expect(labelStep(12, 600, 50)).toBe(1);
    expect(labelStep(120, 600, 50)).toBe(10);
    expect(labelStep(12, 10, 50)).toBe(12);
  });
});

describe('marks', () => {
  it('draws columns up and down from zero and nothing for zero', () => {
    expect(columnPath(10, 20, 100, 100)).toBe('');
    expect(columnPath(10, 20, 100, 50)).toBe('M10,100V54Q10,50 14,50H26Q30,50 30,54V100Z');
    expect(columnPath(10, 20, 100, 150)).toBe('M10,100V146Q10,150 14,150H26Q30,150 30,146V100Z');
  });

  it('interrupts lines at missing values', () => {
    expect(linePath([{ x: 0, y: 1 }, { x: 1, y: 2 }, null, { x: 3, y: 4 }])).toBe('M0,1L1,2M3,4');
  });

  it('finds points a line cannot show', () => {
    const points = [{}, null, {}, {}, null, {}];
    expect(points.map((_, index) => isSinglePoint(points, index))).toEqual([true, false, false, false, false, true]);
  });

  it('distinguishes every series without colour and with enough contrast', () => {
    for (const list of [CHART_COLORS, CHART_COLORS_DARK, CHART_DASHES, CHART_PATTERNS, CHART_COLORS.map((_, slot) => markerPath(slot, 0, 0, 5))]) {
      expect(new Set(list).size).toBe(MAX_SERIES);
    }
    for (const [theme, colors] of [[THEMES.light, CHART_COLORS], [THEMES.dark, CHART_COLORS_DARK]] as const) {
      for (const [slot, color] of colors.entries()) {
        expect(contrast(color, String(theme.colors?.surface)), color).toBeGreaterThanOrEqual(3);
        expect(theme.variables?.[`chart-${slot + 1}`]).toBe(color);
      }
    }
  });

  it('folds the smallest series into one instead of repeating colours', () => {
    const series = Array.from({ length: 11 }, (_, index) => ({ key: `s${index}`, name: `S${index}`, values: [index, index === 0 ? null : 1] }));
    const folded = foldSeries(series, 'Übrige');
    expect(folded.map((item) => item.key)).toEqual(['s4', 's5', 's6', 's7', 's8', 's9', 's10', 'nv5-others']);
    expect(folded[7]).toEqual({ key: 'nv5-others', name: 'Übrige', values: [6, 3] });
    expect(foldSeries(series.slice(0, 8), 'x')).toEqual(series.slice(0, 8));
  });

  it('moves through the categories with the keyboard', () => {
    expect(keyTarget('ArrowRight', null, 12)).toBe(1);
    expect(keyTarget('ArrowRight', 11, 12)).toBe(11);
    expect(keyTarget('ArrowLeft', 0, 12)).toBe(0);
    expect(keyTarget('Home', 5, 12)).toBe(0);
    expect(keyTarget('End', 5, 12)).toBe(11);
    expect(keyTarget('PageUp', 5, 60)).toBe(11);
    expect(keyTarget('Escape', 5, 12)).toBeNull();
    expect(keyTarget('Tab', 5, 12)).toBeUndefined();
    expect(keyTarget('End', null, 0)).toBeUndefined();
  });

  it('calculates shares', () => {
    expect(shares([{ key: 'a', label: 'A', value: 1 }, { key: 'b', label: 'B', value: 3 }, { key: 'c', label: 'C', value: -2 }]).map((item) => [item.key, item.share])).toEqual([['b', 0.75], ['a', 0.25], ['c', 0]]);
    expect(shares([{ key: 'a', label: 'A', value: 0 }])[0]?.share).toBe(0);
  });
});

describe('components', () => {
  const props = {
    title: 'Umsatz je Monat', categoryTitle: 'Monat',
    categories: [{ key: '1', label: 'Januar 2026', short: 'Jan' }, { key: '2', label: 'Februar 2026', short: 'Feb' }],
    series: [{ key: 'a', name: 'Shop A', values: [1, 2] }, { key: 'b', name: 'Shop B', values: [3, null] }],
  };

  it.each(['columns', 'lines'])('renders %s with a control for keyboard and screen readers and a legend', async (type) => {
    const html = await render(DataChart, { ...props, type });
    expect(html).toContain('role="slider"');
    expect(html).toContain('tabindex="0"');
    expect(html).toContain('aria-label="Umsatz je Monat"');
    expect(html).toContain('aria-valuemax="2"');
    expect(html).toContain('Als Tabelle anzeigen');
    expect(html).toContain('Shop A');
    expect(html).toContain('Shop B');
    expect(html).not.toContain('NaN');
  });

  it('shows a value between gaps also without room for all markers', async () => {
    const categories = Array.from({ length: 60 }, (_, index) => ({ key: String(index), label: `M${index}` }));
    const values = categories.map((_, index) => (index === 30 || index < 3 ? 5 : null));
    const html = await render(DataChart, { ...props, type: 'lines', categories, series: [{ key: 'a', name: 'A', values }] });
    // one in the plot, one in the legend
    expect(html.match(/data-chart__marker/g)).toHaveLength(2);
  });

  it('renders no plot without data', async () => {
    const html = await render(DataChart, { ...props, categories: [], series: [] });
    expect(html).toContain('Keine Daten.');
    expect(html).not.toContain('NaN');
    expect(html).not.toContain('Infinity');
  });

  it('writes name, share and value next to every bar', async () => {
    const html = await render(ShareChart, { title: 'Zahlungsarten', items: [{ key: 'a', label: 'Vorkasse', value: 1 }, { key: 'b', label: 'Rechnung', value: 3 }] });
    expect(html.indexOf('Rechnung')).toBeLessThan(html.indexOf('Vorkasse'));
    expect(html.replace(/\s/g, ' ')).toContain('75 %');
  });
});

describe('sales per stream', () => {
  it('has a series per stream and one for customers without a stream', () => {
    expect(amountSeries({ from: '', to: '', streams: [{ id: 4, name: 'VIP' }], months: [{ month: '2026-01', unassigned: 5, streams: { 4: 7 } }, { month: '2026-02', unassigned: 0, streams: {} }] }, 'Ohne Stream')).toEqual([
      { key: '4', name: 'VIP', values: [7, 0] },
      { key: 'unassigned', name: 'Ohne Stream', values: [5, 0] },
    ]);
  });
});

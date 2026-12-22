// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Exact steps of the range slider of the shop theme (jquery.range-slider.js). The theme has no tests of its own, so the
// script runs here without a page: only its calculations are tested.
import { describe, expect, it, vi } from 'vitest';

const source = Object.values(import.meta.glob<string>('../../themes/Frontend/Responsive/frontend/_public/src/js/jquery.range-slider.js', { query: '?raw', import: 'default', eager: true }))[0];

interface Slider {
  minValue: number;
  maxValue: number;
  dragType: string;
  $container: unknown;
  computeBaseValues: () => void;
  onStartDrag: (type: string, handle: unknown) => void;
  slide: (event: unknown) => void;
  onHandleKeyDown: (type: string, event: unknown) => void;
}

function slider(options: Record<string, unknown>): Slider {
  let plugin: Record<string, unknown> & { defaults: object } = { defaults: {} };
  const jQuery = Object.assign(() => ({ trigger: () => undefined }), {
    plugin: (_name: string, definition: typeof plugin) => { plugin = definition; },
    publish: () => undefined,
  });
  // eslint-disable-next-line @typescript-eslint/no-implied-eval
  new Function('jQuery', 'window', 'document', source ?? '')(jQuery, { setTimeout: () => 0, clearTimeout: () => undefined }, {});
  const created = {
    ...plugin,
    opts: { ...plugin.defaults, ...options },
    $rangeBar: { css: () => undefined },
    $minLabel: [],
    $maxLabel: [],
    $container: { offset: () => ({ left: 0 }), innerWidth: () => 100 },
  } as unknown as Slider;
  created.computeBaseValues();

  return created;
}
const range = (min: number, max: number, stepSize: number, startMin = min, startMax = max): Slider => slider({ rangeMin: min, rangeMax: max, startMin, startMax, stepSize, digits: 1 });
const handle = { addClass: () => undefined };
const drag = (target: Slider, type: string, ...positions: number[]): void => {
  target.onStartDrag(type, handle);
  for (const pageX of positions) {
    target.slide({ pageX, originalEvent: {}, preventDefault: () => undefined });
  }
};
const key = (target: Slider, type: string, name: string): void => target.onHandleKeyDown(type, { key: name, preventDefault: vi.fn() });

// The theme is missing where only the backend is checked
describe.skipIf(source === undefined)('range slider with exact steps', () => {
  it('stops at every step without rounding errors', () => {
    const target = range(0.3, 0.7, 0.1);
    const seen: number[] = [];
    for (let index = 0; index < 5; index += 1) {
      key(target, 'min', 'ArrowRight');
      seen.push(target.minValue);
    }
    expect(seen).toEqual([0.4, 0.5, 0.6, 0.7, 0.7]);
  });

  it('can choose a single number with the keyboard and by dragging', () => {
    const target = range(1, 5, 1, 3);
    drag(target, 'max', 80, 50, 10);
    expect([target.minValue, target.maxValue]).toEqual([3, 3]);
    key(target, 'max', 'ArrowRight');
    key(target, 'min', 'End');
    expect([target.minValue, target.maxValue]).toEqual([4, 4]);
  });

  it('moves the covered handle too', () => {
    const target = range(1, 5, 1, 5);
    drag(target, 'max', 100, 50);
    expect([target.dragType, target.minValue, target.maxValue]).toEqual(['min', 3, 5]);
  });

  it('leaves sliders without exact steps as they were', () => {
    const target = range(0, 100, 0);
    drag(target, 'max', 0);
    expect(target.maxValue).toBe(1);
  });
});

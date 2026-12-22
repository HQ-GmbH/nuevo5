// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Places that depend on the size of the window: explanations of fields and tables that are too wide.
import { describe, expect, it } from 'vitest';
import { hintPlace } from '../src/hintPlace';
import { scrollEdge } from '../src/scrollAreas';

describe('explanation of a field', () => {
  const view = { width: 400, height: 600 };
  const text = { width: 300, height: 80 };

  it('opens below the symbol and stays inside the window', () => {
    expect(hintPlace({ left: 20, top: 100, bottom: 130 }, text, view)).toEqual({ left: 20, top: 130 });
    expect(hintPlace({ left: 360, top: 100, bottom: 130 }, text, view)).toEqual({ left: 92, top: 130 });
    expect(hintPlace({ left: 0, top: 100, bottom: 130 }, { width: 500, height: 80 }, view).left).toBe(8);
  });

  it('opens above the symbol at the lower end, if there is room', () => {
    expect(hintPlace({ left: 20, top: 540, bottom: 570 }, text, view).top).toBe(460);
    expect(hintPlace({ left: 20, top: 40, bottom: 70 }, { width: 300, height: 560 }, view).top).toBe(70);
  });
});

describe('table that is too wide', () => {
  it('knows on which side there is more', () => {
    const edge = (scrollLeft: number, scrollWidth = 500): string | null => scrollEdge({ clientWidth: 300, scrollLeft, scrollWidth });
    expect([edge(0), edge(50), edge(200), edge(199.4), edge(0, 300), edge(0, 301)]).toEqual(['start', 'middle', 'end', 'end', null, null]);
  });
});

// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Short notation for the grids of shopping worlds: "row/column–row/column", with "!" in front for a hidden element.
import { NO_LIMITS, normalize } from '../../src/features/emotion-designer/layout';
import { VIEWS, type Alias, type Layout, type Limits, type RawLayout, type Rect, type Result, type View } from '../../src/features/emotion-designer/types';

export function rect(text: string): Rect {
  const [startRow = 0, startCol = 0, endRow = 0, endCol = 0] = text.replace('!', '').split(/[/–]/).map(Number);
  return { startRow, startCol, endRow, endCol };
}

export function view(text: string): View {
  return { ...rect(text), visible: !text.startsWith('!') };
}

export function text(place: View | Rect): string {
  const hidden = 'visible' in place && !place.visible ? '!' : '';
  return `${hidden}${place.startRow}/${place.startCol}–${place.endRow}/${place.endCol}`;
}

export type Places = string | Partial<Record<Alias, string>>;

/** One place for all views, or "xl" with others; views that are not named are hidden. */
export function grid(elements: Record<string, Places>, options: Partial<Pick<RawLayout, 'mode' | 'rules' | 'cols' | 'rows'>> & { limits?: Record<string, Partial<Limits>> } = {}): Layout {
  const { limits, ...rest } = options;
  return normalize({
    mode: 'fluid', cols: 4, rows: 4, ...rest,
    elements: Object.entries(elements).map(([key, places]) => ({
      key,
      position: rect('1/1–1/1'),
      viewports: Object.fromEntries(VIEWS.map((alias) => [alias, view(typeof places === 'string' ? places : places[alias] ?? '!1/1–1/1')])),
      limits: { ...NO_LIMITS, ...limits?.[key] },
    })),
  });
}

export function placeOf(layout: Layout, key: string, alias: Alias = 'xl'): string {
  const element = layout.elements.find((entry) => entry.key === key);
  return element === undefined ? 'missing' : text(element.views[alias]);
}

/** Places of an element from xs to xl. */
export function placesOf(layout: Layout, key: string): string[] {
  return VIEWS.map((alias) => placeOf(layout, key, alias));
}

export function layoutOf(result: Result): Layout {
  if (!result.ok) {
    throw new Error(`Refused: ${result.problem} in ${result.views.join(', ')} with ${result.with.join(', ')}`);
  }
  return result.layout;
}

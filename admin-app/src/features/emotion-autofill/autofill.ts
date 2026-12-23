// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Settings for the articles in free areas, what the preview is asked and what it shows in the grid
// (docs/backend/emotion-autofill.md). Where articles stand is decided by the server only. Without Vue; the input is
// never changed.
import type { FieldError } from '../../api/client';
import type { AutofillPreview, AutofillPreviewInput, Emotion, EmotionAutofill, EmotionFormOptions } from '../../api/types/emotions';
import { type Components, fieldsOf, formValues, shownFields } from '../emotion-designer/document';
import type { DesignerState } from '../emotion-designer/history';
import type { GridOverlay } from '../emotion-designer/overlays';
import { type Alias, type Layout, type Rect, VIEWS } from '../emotion-designer/types';

export type AutofillSource = EmotionAutofill['sources'][number];
/** Columns and mode decide on the possible sizes */
export type AutofillGrid = Pick<Layout, 'cols' | 'mode'>;

/** Limits of the server (AutofillConfig) */
export const MAX_ROWS = 50;
export const MAX_TILE_ROWS = 12;
export const MAX_SOURCES = 5;
const MAX_NUMBERS = 1000;

/** The input may be anything while it is typed */
export type AutofillEdit = Omit<EmotionAutofill, 'rows'> & { rows: number | string | null };

/** Presets of the server for a shopping world without settings (AutofillConfig::defaults) */
export function defaultAutofill({ cols, mode }: AutofillGrid): EmotionAutofill {
  const tile = (width: number): { cols: number; rows: number } => ({ cols: width, rows: 2 });

  return fitted({
    active: false, rows: 8, tiles: { xs: tile(cols), s: tile(2), m: tile(2), l: tile(1), xl: tile(1) }, sources: [], onlyAvailable: true, imageOnly: false, noBorder: false, loadMore: false,
  }, { cols, mode });
}

/**
 * Sizes as the shop uses them: it shortens an area that is wider than the grid, and the mode "rows" has one row per
 * element. The stored sizes may be older than the grid.
 */
export function fitted<T extends Pick<EmotionAutofill, 'tiles'>>(settings: T, { cols, mode }: AutofillGrid): T {
  const tiles = Object.fromEntries(VIEWS.map((view) => {
    const tile = settings.tiles[view];
    return [view, { cols: Math.min(tile.cols, Math.max(1, cols)), rows: mode === 'rows' ? 1 : tile.rows }];
  })) as EmotionAutofill['tiles'];

  return { ...settings, tiles };
}

export function autofillState(stored: EmotionAutofill | null, grid: AutofillGrid): AutofillEdit {
  return stored === null ? defaultAutofill(grid) : fitted({ ...stored, sources: stored.sources.map((source) => ({ ...source })) }, grid);
}

/** Number of rows, null if the input is no possible one. */
export function rowsOf({ rows }: Pick<AutofillEdit, 'rows'>): number | null {
  const number = typeof rows === 'string' && rows.trim() === '' ? Number.NaN : Number(rows ?? Number.NaN);

  return Number.isInteger(number) && number >= 1 && number <= MAX_ROWS ? number : null;
}

/** Whether both mean the same; what somebody typed and took back is no change. */
export function sameAutofill(a: AutofillEdit, b: AutofillEdit): boolean {
  const normal = ({ rows, tiles, sources, active, onlyAvailable, imageOnly, noBorder, loadMore }: AutofillEdit): string => JSON.stringify([
    String(rows ?? ''), VIEWS.map((view) => [tiles[view].cols, tiles[view].rows]), sources.map(sourceKey), sources.map((source) => (source.type === 'category' ? source.sortingId : null)),
    active, onlyAvailable, imageOnly, noBorder, loadMore,
  ]);

  return normal(a) === normal(b);
}

/** Two sources with the same key would find the same articles, so the server refuses the second one. */
export function sourceKey(source: AutofillSource): string {
  return source.type === 'stream' ? `stream:${source.streamId}` : `category:${source.categoryId ?? ''}`;
}

/** A random order starts anew with every request, so further articles could be the same ones. */
export function randomSource({ sources }: Pick<EmotionAutofill, 'sources'>, sortings: EmotionFormOptions['sortings']): boolean {
  const preset = sortings.find(({ active }) => active);

  return sources.some((source) => source.type === 'category' && (source.sortingId === null ? preset : sortings.find(({ id }) => id === source.sortingId))?.random === true);
}

// Preview

/**
 * Why there is nothing to ask: "off" switched off, "masonry" cannot be filled, "mode" is a grid of a plugin the preview
 * does not know, "sources" there is none, "category" the shopping world has no categories, "rows" is no number.
 */
export type Blocked = 'off' | 'masonry' | 'mode' | 'sources' | 'category' | 'rows';

export function blockedBy(settings: AutofillEdit | null, mode: string, categoryIds: readonly number[]): Blocked | null {
  if (settings === null || !settings.active) {
    return 'off';
  }
  if (!['fluid', 'resize', 'rows'].includes(mode)) {
    return mode === 'masonry' ? 'masonry' : 'mode';
  }
  if (settings.sources.length === 0) {
    return 'sources';
  }
  if (categoryIds.length === 0 && settings.sources.some((source) => source.type === 'category' && source.categoryId === null)) {
    return 'category';
  }

  return rowsOf(settings) === null ? 'rows' : null;
}

/** Kinds of elements whose articles the shop does not show a second time, with the fields that hold their numbers */
const ARTICLE_FIELDS: Readonly<Record<string, readonly string[]>> = {
  'emotion-components-article': ['article', 'variant'],
  'emotion-components-article-slider': ['selected_articles', 'selected_variants'],
};

/** Numbers of the articles in elements that are visible in at least one view. */
export function fixedArticles({ layout, elements }: DesignerState, components: Components): string[] {
  const numbers = layout.elements.flatMap(({ key, views }) => {
    const element = elements[key];
    const component = element === undefined ? undefined : components.get(element.componentId);
    const names = component === undefined ? undefined : ARTICLE_FIELDS[component.xType];
    if (element === undefined || component === undefined || names === undefined || VIEWS.every((view) => !views[view].visible)) {
      return [];
    }
    const fields = fieldsOf(component);
    const { values } = formValues(fields, element.values);
    const shown = shownFields(fields, element.values);

    return names.filter((name) => shown.has(name)).flatMap((name) => [values[name]].flat()).filter((value): value is string => typeof value === 'string' && value !== '');
  });

  return [...new Set(numbers)].slice(0, MAX_NUMBERS);
}

const inGrid = ({ startRow, startCol, endRow, endCol }: Rect): Rect => ({ startRow: Math.max(1, startRow), startCol: Math.max(1, startCol), endRow: Math.max(1, endRow), endCol: Math.max(1, endCol) });

export function previewRequest(state: DesignerState, components: Components, { devices, categoryIds }: Pick<Emotion['settings'], 'devices' | 'categoryIds'>, settings: AutofillEdit, shopId: number | null): AutofillPreviewInput {
  const { cols, mode, elements } = state.layout;

  return {
    cols,
    mode,
    // without a device the shop calculates with the desktop
    devices: devices.length === 0 ? [0] : [...new Set(devices)],
    categoryIds: [...new Set(categoryIds)],
    autofill: { ...fitted(settings, { cols, mode }), rows: rowsOf(settings) ?? 1 },
    elements: elements.map(({ base, views, filled }) => ({
      position: inGrid(base),
      // a view that is not stored is left out: the server fills it in as normalize() does
      viewports: Object.fromEntries(VIEWS.filter((view) => !filled.includes(view)).map((view) => [view, { ...inGrid(views[view]), visible: views[view].visible }])),
    })),
    articleNumbers: fixedArticles(state, components),
    shopId,
  };
}

const overlap = (a: Rect, b: Rect): boolean => a.startRow <= b.endRow && b.startRow <= a.endRow && a.startCol <= b.endCol && b.startCol <= a.endCol;

/** With the name alone, for places too narrow for the whole text */
export type AutofillTile = GridOverlay & { name: string };

/** Places in the grid. Those under an element that was moved there are left out until the next answer. */
export function autofillOverlays(preview: AutofillPreview | null, layout: Layout, label: (name: string) => string): AutofillTile[] {
  return VIEWS.flatMap((view) => {
    const taken = layout.elements.map(({ views }) => views[view]).filter(({ visible }) => visible);

    return (preview?.items ?? []).flatMap(({ name, thumbnail, viewports }): AutofillTile[] => {
      const rect = viewports[view];
      return taken.some((other) => overlap(rect, other)) || rect.startCol > layout.cols ? [] : [{ view, rect, label: label(name), name, previewPath: thumbnail }];
    });
  });
}

/** Last row anything stands in. */
export function lastRow(overlays: readonly GridOverlay[], layout: Layout, view: Alias): number {
  return Math.max(0, ...overlays.filter((overlay) => overlay.view === view).map(({ rect }) => rect.endRow), ...layout.elements.map(({ views }) => views[view]).filter(({ visible }) => visible).map(({ endRow }) => endRow));
}

// Errors

/** Key of the text for a refused field, e.g. "autofill.sources.0.sortingId"; $known tells whether there is an own text. */
export function errorKey({ field, code }: FieldError, known: (key: string) => boolean): string {
  const own = `autofill.error.${field.split('.').at(-1) ?? ''}_${code}`;

  return known(own) ? own : known(`form.error.${code}`) ? `form.error.${code}` : 'form.error.invalid';
}

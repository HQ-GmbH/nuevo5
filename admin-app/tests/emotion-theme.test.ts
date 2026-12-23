// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// The designer against the output of the shop. fixtures/shared/emotion-theme.json holds what the templates of the theme
// write; tests/Unit/Bundle/EmotionBundle/ShopOutputTest.php renders them and compares.
import { describe, expect, it } from 'vitest';
import { boxOf, linkKind, opensNewWindow, percentOf, type BannerArea } from '../src/features/emotion-elements-catalog/bannerAreas';
import { changedPlaces, hide, lastRowOf, move, normalize, removeRow, setColumns } from '../src/features/emotion-designer/layout';
import { VIEWS, type Alias, type Layout, type RawLayout, type Rect, type View } from '../src/features/emotion-designer/types';
import fixture from './fixtures/shared/emotion-theme.json';
import { layoutOf } from './fixtures/emotionLayout';

interface World extends RawLayout {
  name: string;
  output: { classes: string[]; rows: Partial<Record<Alias | 'base', number>> };
}
const WORLDS = fixture.worlds as unknown as World[];

function world(name: string): World {
  const found = WORLDS.find((entry) => entry.name === name);
  if (found === undefined) {
    throw new Error(`No world "${name}"`);
  }
  return found;
}

function numberIn(classes: string, name: string): number | null {
  const match = new RegExp(`(?:^| )${name}-(\\d+)(?: |$)`).exec(classes);
  return match ? Number(match[1]) : null;
}

/** Place from the classes with a suffix ("-xl" or "" for the base position); null if one is missing. */
function placeIn(classes: string, suffix: string): Rect | null {
  const [col, cols, row, rows] = ['start-col', 'col', 'start-row', 'row'].map((name) => numberIn(classes, `${name}${suffix}`));
  return col == null || cols == null || row == null || rows == null ? null : { startRow: row, startCol: col, endRow: row + rows - 1, endCol: col + cols - 1 };
}

const plain = ({ startRow, startCol, endRow, endCol }: Rect): Rect => ({ startRow, startCol, endRow, endCol });

/** Whether the state of the designer is exactly what the template writes for this world. */
function expectOutput(layout: Layout, { output, cols, rows }: World): void {
  expect([layout.cols, layout.rows]).toEqual([cols, rows]);
  expect(layout.elements).toHaveLength(output.classes.length);
  layout.elements.forEach((element, index) => {
    const classes = output.classes[index] ?? '';
    expect(placeIn(classes, '')).toEqual(element.base);
    for (const view of VIEWS) {
      expect([element.key, view, placeIn(classes, `-${view}`)]).toEqual([element.key, view, plain(element.views[view])]);
      expect(classes.split(' ').includes(`is--hidden-${view}`)).toBe(!element.views[view].visible);
    }
  });
  for (const view of VIEWS) {
    expect(lastRowOf(layout, view)).toBe(output.rows[view]);
  }
}

describe('places in the shop', () => {
  it('are those of the designer, before and after changes', () => {
    const start = normalize(world('start'));
    expectOutput(start, world('start'));
    const moved = layoutOf(move(layoutOf(move(start, 'text', ['l'], { row: 6, col: 1 })), 'text', ['xl'], { row: 7, col: 1 }));
    expectOutput(moved, world('moved'));
    expectOutput(layoutOf(removeRow(start, 1, VIEWS)), world('rowRemoved'));
    expectOutput(layoutOf(hide(start, 'banner', VIEWS)), world('hidden'));
    expectOutput(layoutOf(setColumns(start, 3)), world('threeColumns'));
    expectOutput(normalize(world('rowsMode')), world('rowsMode'));
  });
});

/**
 * What the browser shows in a view, by the rules of emotions.less and jquery.emotion.js: widths work from small to large,
 * else by the base position. Heights and rows come from the classes of the view if any element has them, else from the
 * base position. The height of the world comes from the visible "sizer"; the general one is hidden as soon as there is
 * one for this or a smaller view.
 */
function shown({ output }: World, view: Alias): { visible: boolean; elements: Array<{ cols: [number, number]; rows: [number, number] | null; hidden: boolean }> } {
  const smaller = VIEWS.slice(0, VIEWS.indexOf(view) + 1);
  const suffix = output.rows[view] === undefined ? '' : `-${view}`;
  return {
    visible: output.rows[view] !== undefined || smaller.every((alias) => output.rows[alias] === undefined),
    elements: output.classes.map((classes) => {
      const from = [...smaller].reverse().find((alias) => numberIn(classes, `start-col-${alias}`) !== null);
      const across = placeIn(classes, from === undefined ? '' : `-${from}`);
      const down = placeIn(classes, suffix);
      return {
        cols: [across?.startCol ?? 0, across?.endCol ?? 0],
        rows: down === null ? null : [down.startRow, down.endRow],
        hidden: classes.split(' ').includes(`is--hidden-${view}`),
      };
    }),
  };
}

function shownIn(layout: Layout, view: Alias): Array<{ cols: [number, number]; rows: [number, number]; hidden: boolean }> {
  return layout.elements.map((element) => {
    const { startRow, startCol, endRow, endCol, visible }: View = element.views[view];
    return { cols: [startCol, endCol], rows: [startRow, endRow], hidden: !visible };
  });
}

describe('views that are not stored', () => {
  it('without a smaller view show the base position, not a larger view', () => {
    const old = world('desktopOnly');
    const layout = normalize(old);
    for (const view of VIEWS) {
      expect(shown(old, view)).toEqual({ visible: true, elements: shownIn(layout, view) });
    }
    // In this world both are the same; with another desktop view the base position still counts
    const other = normalize({ ...old, elements: old.elements.map((element) => ({ ...element, viewports: { xl: { startRow: 9, startCol: 1, endRow: 9, endCol: 1, visible: true } } })) });
    expect(other.elements.map((element) => plain(element.views.l))).toEqual(old.elements.map((element) => element.position));
  });

  it('with a smaller view keep its columns; the shop has no height for them, so the designer uses its rows too', () => {
    const gaps = world('gaps');
    const layout = normalize(gaps);
    for (const view of ['s', 'm'] as const) {
      const { visible, elements } = shown(gaps, view);
      expect(visible).toBe(false);
      expect(elements.map((element) => element.cols)).toEqual(shownIn(layout, view).map((element) => element.cols));
      expect(layout.elements.map((element) => element.views[view])).toEqual(layout.elements.map((element) => element.views.xs));
    }
  });

  it('are sent for all elements with the first change, else the shop would pile up the others', () => {
    const old = normalize(world('desktopOnly'));
    const moved = layoutOf(move(old, 'text', ['xl'], { row: 4, col: 1 }));
    expect(changedPlaces(old, moved)).toEqual(['banner', 'text', 'slider']);
    expectOutput(moved, world('desktopOnlyMoved'));

    const before = world('desktopOnly').output;
    const after = world('desktopOnlyMoved').output;
    const onlyText: World = { ...world('desktopOnly'), output: { classes: [before.classes[0] ?? '', after.classes[1] ?? '', before.classes[2] ?? ''], rows: after.rows } };
    expect(shown(onlyText, 'xs').elements.map((element) => element.rows)).toEqual([null, [2, 2], null]);
    expect(shown(world('desktopOnlyMoved'), 'xs').elements.map((element) => element.rows)).toEqual([[1, 1], [2, 2], [2, 3]]);
  });
});

describe('areas of a banner in the shop', () => {
  it.each(fixture.banners.map((banner) => [banner.name, banner] as const))('lie where the editor shows them: %s', (_name, banner) => {
    const areas = banner.areas as unknown as BannerArea[];
    const styles = areas.map((area) => {
      const box = boxOf(area);
      const { x, y, width, height } = percentOf(box ?? { x: 0, y: 0, width: 0, height: 0 }, banner.image);
      return `width:${width}%; height:${height}%; left:${x}%; top:${y}%`;
    });
    expect(styles).toEqual(banner.output);
    expect(areas.map(opensNewWindow)).toEqual(banner.newWindow);
  });

  it.each(fixture.links)('link "$link" is recognised as $kind', ({ link, kind, shop }) => {
    expect(linkKind({ link })).toBe(kind);
    // Only page and external links reach the browser as they are; an order number is looked up
    expect(shop === 'number').toBe(!link.startsWith('/') && !/^([a-z]*:\/\/|shopware\.php|mailto:)/i.test(link));
  });
});

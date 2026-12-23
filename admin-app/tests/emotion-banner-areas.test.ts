// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Clickable areas of a banner: numbers in pixels of the original picture, links, mistakes.
import { describe, expect, it } from 'vitest';
import {
  addArea, adjustAreas, boxFromShown, boxOf, checkAreas, duplicateArea, fitBox, keyStep, linkKind, linkProblem, moveBox, needsDecision, percentOf, readAreas, resizeBox, scaleOf, toImage, withBox,
  type BannerArea, type Box,
} from '../src/features/emotion-elements-catalog/bannerAreas';
import links from './fixtures/shared/emotion-links.json';

const IMAGE = { width: 1000, height: 500 };
const box = (x: number, y: number, width: number, height: number): Box => ({ x, y, width, height });
const area = (x: number, y: number, width: number, height: number, more: BannerArea = {}): BannerArea => ({ x, y, width, height, link: '/angebote', resizerIndex: 0, linkLocation: 'internal', title: 'Angebote', as_tooltip: 0, ...more });

describe('reading and writing', () => {
  it('keeps what is not changed: text numbers, unknown keys, empty lists', () => {
    const text = area(20, 40, 100, 100, { x: '20', width: '100', extra: { a: 1 } });
    expect(boxOf(text)).toEqual(box(20, 40, 100, 100));
    expect(withBox(text, box(20, 40, 100, 100))).toBe(text);
    expect(withBox(text, box(21, 40, 100, 100))).toEqual({ ...text, x: 21, y: 40, width: 100, height: 100 });
    expect(Object.keys(withBox(text, box(21, 40, 100, 100)))).toEqual(Object.keys(text));
    const list = [text];
    expect([readAreas(list), readAreas([]), readAreas(null)]).toEqual([list, [], []]);
    expect(readAreas(list)).toBe(list);
    expect([readAreas('[{'), readAreas({ 0: text }), readAreas([1]), readAreas([[1]])]).toEqual([null, null, null, null]);
  });

  it('does not invent numbers', () => {
    expect([boxOf({}), boxOf(area(0, 0, 10, 10, { x: '' })), boxOf(area(0, 0, 10, 10, { y: '5px' })), boxOf(area(0, 0, 10, 10, { y: null }))]).toEqual([null, null, null, null]);
  });
});

describe('screen and picture', () => {
  it('calculates with the size of the original', () => {
    expect(boxFromShown(box(10, 20, 50, 50), scaleOf(500, IMAGE), IMAGE)).toEqual(box(20, 40, 100, 100));
    const scale = scaleOf(333, IMAGE);
    for (const value of [0, 1, 7, 101, 333, 999]) {
      expect(toImage(value * scale, scale)).toBe(value);
    }
    const stored = area(101, 7, 333, 77);
    const place = boxOf(stored) ?? box(0, 0, 0, 0);
    expect(withBox(stored, boxFromShown(box(place.x * scale, place.y * scale, place.width * scale, place.height * scale), scale, IMAGE))).toBe(stored);
  });

  it('stays inside the picture and above the smallest size', () => {
    expect(moveBox(box(800, 0, 150, 100), 500, -20, IMAGE)).toEqual(box(850, 0, 150, 100));
    expect(fitBox(box(0, 0, 3, 3), IMAGE)).toEqual(box(0, 0, 10, 10));
    expect(fitBox(box(-5, 0, 2000, 600), IMAGE)).toEqual(box(0, 0, 1000, 500));
    expect(fitBox(box(3, 3, 3, 3), { width: 6, height: 6 })).toEqual(box(0, 0, 6, 6));
  });

  it('moves only the edges of the dragged handle', () => {
    const start = box(100, 100, 200, 100);
    expect(resizeBox(start, 'se', 50, 20, IMAGE)).toEqual(box(100, 100, 250, 120));
    expect(resizeBox(start, 'nw', -50, 20, IMAGE)).toEqual(box(50, 120, 250, 80));
    expect(resizeBox(start, 'n', 99, -500, IMAGE)).toEqual(box(100, 0, 200, 200));
    expect(resizeBox(start, 'w', 500, 99, IMAGE)).toEqual(box(290, 100, 10, 100));
    expect(resizeBox(start, 'e', 5000, 0, IMAGE)).toEqual(box(100, 100, 900, 100));
    expect(resizeBox(start, 'sw', 10, -500, IMAGE)).toEqual(box(110, 100, 190, 10));
  });

  it('has steps for the keyboard', () => {
    const key = (name: string, more = {}) => keyStep({ key: name, shiftKey: false, altKey: false, ctrlKey: false, metaKey: false, ...more });
    expect(key('ArrowLeft')).toEqual({ dx: -1, dy: 0, resize: false });
    expect(key('ArrowDown', { shiftKey: true })).toEqual({ dx: 0, dy: 10, resize: false });
    expect(key('ArrowRight', { altKey: true, shiftKey: true })).toEqual({ dx: 10, dy: 0, resize: true });
    expect([key('Enter'), key('ArrowUp', { ctrlKey: true }), key('constructor')]).toEqual([null, null, null]);
  });
});

describe('adding and copying', () => {
  it('starts with 100 x 100, moved by 10 px, at most as large as the picture', () => {
    const areas = addArea(addArea([area(500, 0, 50, 50, { resizerIndex: '4' })], IMAGE), IMAGE);
    expect(areas.slice(1).map(boxOf)).toEqual([box(0, 0, 100, 100), box(10, 10, 100, 100)]);
    expect(areas.map((entry) => entry.resizerIndex)).toEqual(['4', 5, 6]);
    expect(areas[1]).toMatchObject({ link: '', linkLocation: 'internal', title: '', as_tooltip: 0 });
    const small = { width: 60, height: 60 };
    expect(addArea(addArea([], small), small).map(boxOf)).toEqual([box(0, 0, 60, 60), box(0, 0, 60, 60)]);
    expect(addArea([], IMAGE, [area(0, 0, 10, 10, { resizerIndex: 7 })])[0]?.resizerIndex).toBe(8);
  });

  it('copies behind the source with all keys', () => {
    const copied = duplicateArea([area(0, 0, 50, 50, { extra: 1 }), area(100, 0, 50, 50, { resizerIndex: 1 })], 0, IMAGE);
    expect(copied.map((entry) => [boxOf(entry)?.x, boxOf(entry)?.y, entry.resizerIndex, entry.extra])).toEqual([[0, 0, 0, 1], [10, 10, 2, 1], [100, 0, 1, undefined]]);
    expect(duplicateArea([{ link: 'x' }], 0, IMAGE)).toEqual([{ link: 'x' }]);
  });
});

describe('another picture', () => {
  it('asks only for another size and keeps the place on the picture', () => {
    const areas = [area(20, 40, 100, 100), area(120, 40, 33, 33, { extra: 1 })];
    const double = { width: 2000, height: 1000 };
    expect([needsDecision(areas, IMAGE, { ...IMAGE }), needsDecision(areas, IMAGE, double), needsDecision([], IMAGE, double), needsDecision(areas, null, IMAGE)]).toEqual([false, true, false, true]);
    expect(adjustAreas(areas, IMAGE, double)).toEqual([{ ...areas[0], x: 40, y: 80, width: 200, height: 200 }, { ...areas[1], x: 240, y: 80, width: 66, height: 66 }]);
    const third = adjustAreas(areas, IMAGE, { width: 333, height: 167 }).map((entry) => boxOf(entry) ?? box(0, 0, 0, 0));
    expect((third[0]?.x ?? 0) + (third[0]?.width ?? 0)).toBe(third[1]?.x);
    expect(percentOf(box(40, 80, 200, 200), double)).toEqual(percentOf(box(20, 40, 100, 100), IMAGE));
    expect(adjustAreas([{ link: 'x' }], IMAGE, double)).toEqual([{ link: 'x' }]);
  });
});

describe('mistakes', () => {
  it('in links that are typed in', () => {
    expect([linkProblem('/angebote', 'page'), linkProblem('shopware.php?sViewport=cat&sCategory=3', 'page'), linkProblem('SW10178.1', 'article'), linkProblem('https://example.com/a?b=c', 'external'), linkProblem('mailto:info@example.com', 'external')])
      .toEqual([null, null, null, null, null]);
    expect(linkProblem(' ', 'page')).toBe('required');
    for (const link of ['angebote', '//example.com', 'https://example.com/', '/a b', '/"onclick="x', ' /a']) {
      expect([link, linkProblem(link, 'page')]).toEqual([link, 'format']);
    }
    for (const link of ['javascript:alert(1)', 'JavaScript://x', 'data:text/html,x', 'tel:+49123', 'ftp://example.com', 'https://', 'mailto:', '/a', 'java\tscript:alert(1)']) {
      expect([link, linkProblem(link, 'external')]).toEqual([link, 'format']);
      expect([link, link === '/a' ? 'format' : linkProblem(link, 'article')]).toEqual([link, 'format']);
    }
  });

  it('in links are the same as on the server (tests/Unit/AdminApi/Emotion/EmotionListsTest.php)', () => {
    for (const { link, problem } of links) {
      const kind = linkKind({ link });
      const kinds = kind === 'empty' || kind === 'other' ? (['page', 'article', 'external'] as const) : [kind];
      expect([link, ...kinds.map((entry) => linkProblem(link, entry))]).toEqual([link, ...kinds.map(() => problem)]);
    }
  });

  it('are errors in new areas and changed links, warnings in old ones', () => {
    const old = [area(0, 0, 50, 50, { link: 'javascript:alert(1)', title: '' }), area(990, 0, 50, 50, { resizerIndex: 1 })];
    const moved = [withBox(old[0] ?? {}, box(5, 5, 50, 50)), old[1] ?? {}];
    expect(checkAreas(moved, old, IMAGE)).toEqual([
      { index: 0, code: 'title', level: 'warning' }, { index: 0, code: 'link', level: 'warning' }, { index: 1, code: 'outside', level: 'warning' },
    ]);
    expect(checkAreas([{ ...old[0], link: 'javascript:alert(2)' }], old, IMAGE)[1]).toEqual({ index: 0, code: 'link', level: 'error' });
    expect(checkAreas(addArea([], IMAGE), [], IMAGE)).toEqual([{ index: 0, code: 'title', level: 'error' }, { index: 0, code: 'link', level: 'error' }]);
  });

  it('are found without the size of the picture, except places outside', () => {
    const areas = [area(0, 0, 50, 50), area(49, 49, 5000, 50, { resizerIndex: 1 }), area(0, 50, 49, 10, { resizerIndex: 2 }), { ...area(0, 0, 1, 1), x: 'a' }];
    expect(checkAreas(areas, areas, null)).toEqual([{ index: 0, code: 'overlap', level: 'warning', with: 1 }, { index: 3, code: 'numbers', level: 'warning' }]);
  });
});

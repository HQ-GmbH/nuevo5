// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// State of the area editor: keys, numbers, dragging and that nothing changes by looking only.
import { describe, expect, it } from 'vitest';
import { useAreaList } from '../src/features/emotion-elements-catalog/areaList';

const SIZE = { width: 1000, height: 400 };
const AREAS = [
  { x: '10', y: '20', width: '100', height: '50', link: 'SW1', resizerIndex: 0, linkLocation: 'internal', title: 'A', as_tooltip: 0, extra: 'x' },
  { x: 950, y: 300, width: 200, height: 50, link: 'SW2', resizerIndex: 1, linkLocation: 'external', title: 'B', as_tooltip: 1 },
];
const key = (name: string, more: object = {}) => ({ key: name, shiftKey: false, altKey: false, ctrlKey: false, metaKey: false, ...more });
const box = (area: Readonly<Record<string, unknown>> | undefined) => [area?.x, area?.y, area?.width, area?.height];

describe('area editor', () => {
  it('changes nothing by choosing areas, typing the same number or a click', () => {
    const list = useAreaList(AREAS, SIZE);
    list.selected.value = 1;
    list.typeNumber('x', '950');
    expect(list.commitNumbers()).toBe(true);
    list.drag(1, AREAS[1]!, null, 0, 0);
    list.selected.value = 0;
    expect(list.changed.value).toBe(false);
    expect(list.areas().every((area, index) => area === AREAS[index])).toBe(true);
  });

  it('moves and resizes with the keys, inside the picture', () => {
    const list = useAreaList(AREAS, SIZE);
    expect([list.press(0, key('ArrowRight')), list.press(0, key('ArrowDown', { shiftKey: true })), list.press(0, key('ArrowLeft', { altKey: true }))]).toEqual([true, true, true]);
    expect(box(list.areas()[0])).toEqual([11, 30, 99, 50]);
    expect(list.areas()[0]).toMatchObject({ extra: 'x', link: 'SW1' });
    expect([list.press(0, key('Enter')), list.press(99, key('ArrowUp'))]).toEqual([false, false]);
    expect(list.changed.value).toBe(true);
  });

  it('takes numbers over when the field is left', () => {
    const list = useAreaList(AREAS, SIZE);
    list.typeNumber('width', '');
    expect([list.commitNumbers(), list.numberOf('width'), list.changed.value]).toEqual([false, '', true]);
    list.typeNumber('width', '5000');
    expect([list.commitNumbers(), box(list.areas()[0])]).toEqual([true, [0, 20, 1000, 50]]);
    list.typeNumber('height', '3');
    list.selected.value = 1;
    expect(box(list.areas()[0])[3]).toBe(10);
  });

  it('takes a typed number over before another choice and reports a wrong one only as long as it is there', () => {
    const list = useAreaList(AREAS, SIZE);
    list.typeNumber('width', '200');
    list.selected.value = 0;
    expect(box(list.current.value?.area)).toEqual([10, 20, 200, 50]);
    const leave: Array<() => unknown> = [
      () => { list.selected.value = 1; }, () => list.press(1, key('ArrowUp')), () => list.drag(1, AREAS[1]!, null, 5, 5), () => { list.typeNumber('x', '5'); list.commitNumbers(); }, () => list.remove(1),
    ];
    for (const action of leave) {
      list.typeNumber('x', '');
      expect([list.commitNumbers(), list.numbersWrong.value]).toEqual([false, true]);
      action();
      expect([list.numbersWrong.value, list.numberOf('x') === '']).toEqual([false, false]);
    }
  });

  it('drags from the start, so small steps do not add up', () => {
    const list = useAreaList(AREAS, SIZE);
    list.drag(0, AREAS[0]!, null, 5, 5);
    list.drag(0, AREAS[0]!, null, 20, 10);
    expect(box(list.areas()[0])).toEqual([30, 30, 100, 50]);
    list.drag(0, AREAS[0]!, 'se', 10, 10);
    expect(box(list.areas()[0])).toEqual([10, 20, 110, 60]);
    list.drag(0, AREAS[0]!, null, 0, 0);
    expect(list.changed.value).toBe(false);
  });

  it('adds, duplicates, orders and removes', () => {
    const list = useAreaList(AREAS, SIZE);
    const added = list.add();
    expect([added, list.selected.value, list.areas().length]).toEqual([2, 2, 3]);
    const copy = list.duplicate(0);
    expect([copy === list.selected.value, new Set(list.areas().map((area) => String(area.resizerIndex))).size]).toEqual([true, 4]);
    expect([list.move(0, -1), list.move(0, 1), list.entries.value.findIndex((entry) => entry.key === 0)]).toEqual([false, true, 1]);
    expect(list.remove(copy!)).toBeGreaterThanOrEqual(0);
    expect(list.current.value).not.toBeNull();
    for (const entry of [...list.entries.value]) {
      list.remove(entry.key);
    }
    expect([list.selected.value, list.areas()]).toEqual([null, []]);
  });

  it('reports new areas without a link and a name', () => {
    const list = useAreaList([], SIZE);
    list.add();
    expect(list.problems.value.filter(({ level }) => level === 'error').map(({ code }) => code).sort()).toEqual(['link', 'title']);
  });

  it('only changes numbers without the size of the picture', () => {
    const list = useAreaList(AREAS, null);
    list.typeNumber('x', '5000');
    list.commitNumbers();
    expect([box(list.areas()[0]), list.add(), list.duplicate(0)]).toEqual([[5000, 20, 100, 50], null, null]);
  });
});

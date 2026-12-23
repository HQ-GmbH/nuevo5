// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// State of the area editor (BannerAreaEditor.vue), without DOM: areas with a key of their own for the page, choice, number
// fields, dragging. The calculation is in bannerAreas.ts; until "apply" nothing leaves the editor.
import { computed, type ComputedRef, ref, type Ref, type ShallowRef, shallowRef } from 'vue';
import { moveItem } from '../../sorting';
import { sameValue } from '../emotion-designer/values';
import { addArea, type AreaProblem, type BannerArea, type Box, boxOf, checkAreas, duplicateArea, fitBox, type Handle, type ImageSize, keyStep, moveBox, resizeBox, withBox } from './bannerAreas';

export interface AreaEntry {
  key: number;
  area: BannerArea;
}

export const SIDES = ['x', 'y', 'width', 'height'] as const;
export type Side = (typeof SIDES)[number];

/** Without the size of the picture the numbers have no upper limit. */
const UNLIMITED: ImageSize = { width: Number.POSITIVE_INFINITY, height: Number.POSITIVE_INFINITY };

export interface AreaList {
  entries: ShallowRef<readonly AreaEntry[]>;
  selected: Ref<number | null>;
  current: ComputedRef<AreaEntry | null>;
  problems: ComputedRef<AreaProblem[]>;
  changed: ComputedRef<boolean>;
  areas: () => readonly BannerArea[];
  /** Text of a number field: what is typed, else the stored number */
  numberOf: (side: Side) => string;
  typeNumber: (side: Side, text: string) => void;
  /** Takes over what was typed; false if there is no number */
  commitNumbers: () => boolean;
  /** The last try to take numbers over failed, and they are still there */
  numbersWrong: Readonly<Ref<boolean>>;
  update: (key: number, changes: BannerArea) => void;
  add: () => number | null;
  duplicate: (key: number) => number | null;
  /** Returns the index of the removed area */
  remove: (key: number) => number;
  move: (key: number, by: -1 | 1) => boolean;
  /** Arrow key on an area; false: not a key of the editor */
  press: (key: number, event: Parameters<typeof keyStep>[0]) => boolean;
  /** Moves or resizes from the state at the start of dragging */
  drag: (key: number, start: BannerArea, handle: Handle | null, dx: number, dy: number) => void;
}

export function useAreaList(original: readonly BannerArea[], size: ImageSize | null): AreaList {
  let nextKey = 0;
  const entries = shallowRef<readonly AreaEntry[]>(original.map((area) => ({ key: nextKey++, area })));
  const selected = ref<number | null>(entries.value[0]?.key ?? null);
  const typed = ref<Partial<Record<Side, string>>>({});
  const numbersWrong = ref(false);
  const limits = size ?? UNLIMITED;

  const areas = (): readonly BannerArea[] => entries.value.map(({ area }) => area);
  const entryOf = (key: number | null): AreaEntry | null => entries.value.find((entry) => entry.key === key) ?? null;
  const current = computed(() => entryOf(selected.value));

  function replace(key: number, area: BannerArea): void {
    entries.value = entries.value.map((entry) => (entry.key === key && entry.area !== area ? { key, area } : entry));
  }

  /** Areas that stayed keep their key; the new one is chosen. */
  function take(next: readonly BannerArea[]): number | null {
    let added: number | null = null;
    entries.value = next.map((area) => {
      const known = entries.value.find((entry) => entry.area === area);
      if (known !== undefined) {
        return known;
      }
      added = nextKey++;
      return { key: added, area };
    });
    if (added !== null) {
      select(added);
    }
    return added;
  }

  function select(key: number | null): void {
    if (selected.value !== key) {
      selected.value = key;
    }
  }

  const stored = (side: Side): string => {
    const value = current.value?.area[side];
    return typeof value === 'number' || typeof value === 'string' ? String(value) : '';
  };

  function forgetTyped(): void {
    typed.value = {};
    numbersWrong.value = false;
  }

  function commitNumbers(): boolean {
    const entry = current.value;
    if (entry === null || Object.keys(typed.value).length === 0) {
      return true;
    }
    const box = Object.fromEntries(SIDES.map((side) => {
      const text = (typed.value[side] ?? stored(side)).trim();
      return [side, text === '' ? Number.NaN : Number(text)];
    })) as unknown as Box;
    if (!Object.values(box).every(Number.isFinite)) {
      numbersWrong.value = true;
      return false;
    }
    const old = boxOf(entry.area);
    // the same numbers again leave an old area outside of the picture where it is
    replace(entry.key, old !== null && SIDES.every((side) => old[side] === box[side]) ? entry.area : withBox(entry.area, fitBox(box, limits)));
    forgetTyped();
    return true;
  }

  return {
    entries,
    selected: computed({
      get: () => selected.value,
      set: (key) => {
        commitNumbers();
        forgetTyped();
        select(key);
      },
    }),
    current,
    problems: computed(() => checkAreas(areas(), original, size)),
    changed: computed(() => Object.keys(typed.value).length > 0 || !sameValue(areas(), original)),
    areas,
    numberOf: (side) => typed.value[side] ?? stored(side),
    typeNumber: (side, text) => { typed.value = { ...typed.value, [side]: text }; },
    commitNumbers,
    numbersWrong,
    update(key, changes) {
      const entry = entryOf(key);
      if (entry !== null) {
        replace(key, { ...entry.area, ...changes });
      }
    },
    add: () => (size === null || !commitNumbers() ? null : take(addArea(areas(), size, original))),
    duplicate(key) {
      const index = entries.value.findIndex((entry) => entry.key === key);
      return size === null || index < 0 || !commitNumbers() ? null : take(duplicateArea(areas(), index, size, original));
    },
    remove(key) {
      const index = entries.value.findIndex((entry) => entry.key === key);
      entries.value = entries.value.filter((entry) => entry.key !== key);
      forgetTyped();
      select(entries.value[Math.min(index, entries.value.length - 1)]?.key ?? null);
      return index;
    },
    move(key, by) {
      const from = entries.value.findIndex((entry) => entry.key === key);
      const to = from + by;
      if (from < 0 || to < 0 || to >= entries.value.length) {
        return false;
      }
      entries.value = moveItem(entries.value, from, to);
      return true;
    },
    press(key, event) {
      const step = keyStep(event);
      const entry = entryOf(key);
      const box = entry === null ? null : boxOf(entry.area);
      if (step === null || entry === null || box === null) {
        return false;
      }
      forgetTyped();
      replace(key, withBox(entry.area, step.resize ? resizeBox(box, 'se', step.dx, step.dy, limits) : moveBox(box, step.dx, step.dy, limits)));
      return true;
    },
    drag(key, start, handle, dx, dy) {
      const box = boxOf(start);
      if (box === null) {
        return;
      }
      forgetTyped();
      // a click without moving changes nothing
      replace(key, dx === 0 && dy === 0 ? start : withBox(start, handle === null ? moveBox(box, dx, dy, limits) : resizeBox(box, handle, dx, dy, limits)));
    },
  };
}

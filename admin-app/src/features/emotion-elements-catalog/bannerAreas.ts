// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Clickable areas of a banner (field bannerMapping), in pixels of the original picture. An area is the stored object
// itself: what is not changed is saved as it was read, unknown keys stay. See docs/backend/emotion-elements-catalog.md.

export interface ImageSize {
  width: number;
  height: number;
}

export interface Box {
  x: number;
  y: number;
  width: number;
  height: number;
}

/** Entry of the stored list: x, y, width, height, link, resizerIndex, linkLocation, title, as_tooltip. */
export type BannerArea = Readonly<Record<string, unknown>>;

export const MIN_SIZE = 10;
const NEW_SIZE = 100;
const OFFSET = 10;

/** Areas of the raw value; null: not a list of areas, show it only. */
export function readAreas(raw: unknown): readonly BannerArea[] | null {
  const list = raw ?? [];

  return Array.isArray(list) && list.every((area) => typeof area === 'object' && area !== null && !Array.isArray(area)) ? list : null;
}

/** Numbers may be stored as text. NaN: not a number. */
function toNumber(value: unknown): number {
  return typeof value === 'number' ? value : typeof value === 'string' && value.trim() !== '' ? Number(value) : Number.NaN;
}

function toText(value: unknown): string {
  return typeof value === 'string' ? value : typeof value === 'number' ? String(value) : '';
}

/** Place of an area; null if a number is missing or cannot be read. */
export function boxOf(area: BannerArea): Box | null {
  const box = { x: toNumber(area.x), y: toNumber(area.y), width: toNumber(area.width), height: toNumber(area.height) };

  return Object.values(box).every(Number.isFinite) ? box : null;
}

/** Area with another place, as whole numbers; the same object if the place is the same. */
export function withBox(area: BannerArea, box: Box): BannerArea {
  const old = boxOf(area);
  if (old !== null && old.x === box.x && old.y === box.y && old.width === box.width && old.height === box.height) {
    return area;
  }

  return { ...area, x: Math.round(box.x), y: Math.round(box.y), width: Math.round(box.width), height: Math.round(box.height) };
}

function clamp(value: number, min: number, max: number): number {
  return Math.min(Math.max(value, min), Math.max(min, max));
}

/** Whole numbers, not below the smallest size and inside the picture. */
export function fitBox(box: Box, image: ImageSize): Box {
  const width = clamp(Math.round(box.width), Math.min(MIN_SIZE, image.width), image.width);
  const height = clamp(Math.round(box.height), Math.min(MIN_SIZE, image.height), image.height);

  return { x: clamp(Math.round(box.x), 0, image.width - width), y: clamp(Math.round(box.y), 0, image.height - height), width, height };
}

/** Shown pixels for one pixel of the original. */
export function scaleOf(shownWidth: number, image: ImageSize): number {
  return shownWidth / image.width;
}

/** Pixels of the original for a distance on the screen. */
export function toImage(shown: number, scale: number): number {
  return Math.round(shown / scale);
}

export function boxFromShown(shown: Box, scale: number, image: ImageSize): Box {
  return fitBox({ x: toImage(shown.x, scale), y: toImage(shown.y, scale), width: toImage(shown.width, scale), height: toImage(shown.height, scale) }, image);
}

/** Place in percent of the picture, as the template of the shop writes it (component_banner.tpl). */
export function percentOf(box: Box, image: ImageSize): Box {
  const percent = (value: number, whole: number): number => Math.round((value / (whole / 100)) * 1000) / 1000;

  return { x: percent(box.x, image.width), y: percent(box.y, image.height), width: percent(box.width, image.width), height: percent(box.height, image.height) };
}

export function moveBox(box: Box, dx: number, dy: number, image: ImageSize): Box {
  return fitBox({ ...box, x: box.x + dx, y: box.y + dy }, image);
}

export type Handle = 'n' | 'ne' | 'e' | 'se' | 's' | 'sw' | 'w' | 'nw';

/** Drags a handle; the opposite edges stay where they are. */
export function resizeBox(box: Box, handle: Handle, dx: number, dy: number, image: ImageSize): Box {
  const { x, y, width, height } = fitBox(box, image);
  const [left, right] = dragEdges(x, x + width, handle.includes('w') ? dx : 0, handle.includes('e') ? dx : 0, image.width);
  const [top, bottom] = dragEdges(y, y + height, handle.includes('n') ? dy : 0, handle.includes('s') ? dy : 0, image.height);

  return { x: left, y: top, width: right - left, height: bottom - top };
}

function dragEdges(start: number, end: number, atStart: number, atEnd: number, whole: number): [number, number] {
  const min = Math.min(MIN_SIZE, whole);

  return [
    atStart === 0 ? start : clamp(Math.round(start + atStart), 0, end - min),
    atEnd === 0 ? end : clamp(Math.round(end + atEnd), start + min, whole),
  ];
}

const ARROWS: ReadonlyMap<string, readonly [number, number]> = new Map([['ArrowLeft', [-1, 0]], ['ArrowRight', [1, 0]], ['ArrowUp', [0, -1]], ['ArrowDown', [0, 1]]]);

/** Arrow keys on an area: 1 px, with Shift 10 px, with Alt the size instead of the place; null for other keys. */
export function keyStep(input: { key: string; shiftKey: boolean; altKey: boolean; ctrlKey: boolean; metaKey: boolean }): { dx: number; dy: number; resize: boolean } | null {
  const direction = ARROWS.get(input.key);
  if (direction === undefined || input.ctrlKey || input.metaKey) {
    return null;
  }
  const step = input.shiftKey ? 10 : 1;

  return { dx: direction[0] * step, dy: direction[1] * step, resize: input.altKey };
}

/** Next free number; $original: the saved areas, so the number of a removed one is not used again. */
function nextIndex(areas: readonly BannerArea[], original: readonly BannerArea[]): number {
  return [...areas, ...original].reduce((next, area) => {
    const index = toNumber(area.resizerIndex);
    return Number.isInteger(index) && index >= next ? index + 1 : next;
  }, 0);
}

/** First place from the upper left corner, in steps of 10 px, where no area begins. */
function freeCorner(areas: readonly BannerArea[], from: Box, image: ImageSize): Box {
  const taken = new Set(areas.map(boxOf).map((box) => `${box?.x}/${box?.y}`));
  let box = fitBox(from, image);
  for (;;) {
    const next = moveBox(box, OFFSET, OFFSET, image);
    if (!taken.has(`${box.x}/${box.y}`) || (next.x === box.x && next.y === box.y)) {
      return box;
    }
    box = next;
  }
}

/** Adds an area of 100 x 100 px, at most as large as the picture. */
export function addArea(areas: readonly BannerArea[], image: ImageSize, original: readonly BannerArea[] = []): BannerArea[] {
  const box = freeCorner(areas, { x: 0, y: 0, width: NEW_SIZE, height: NEW_SIZE }, image);

  return [...areas, { ...box, link: '', resizerIndex: nextIndex(areas, original), linkLocation: 'internal', title: '', as_tooltip: 0 }];
}

/** Copy with all keys right behind its source, moved by 10 px. */
export function duplicateArea(areas: readonly BannerArea[], index: number, image: ImageSize, original: readonly BannerArea[] = []): BannerArea[] {
  const source = areas[index];
  const box = source === undefined ? null : boxOf(source);
  if (source === undefined || box === null) {
    return [...areas];
  }
  const copy = { ...source, ...freeCorner(areas, moveBox(box, OFFSET, OFFSET, image), image), resizerIndex: nextIndex(areas, original) };

  return [...areas.slice(0, index + 1), copy, ...areas.slice(index + 1)];
}

/** Whether another picture needs a decision: adjust, keep or remove the areas. */
export function needsDecision(areas: readonly BannerArea[], from: ImageSize | null, to: ImageSize | null): boolean {
  return areas.length > 0 && (from === null || to === null || from.width !== to.width || from.height !== to.height);
}

/** Areas at the same place of a picture with another size. Edges are rounded, so areas side by side stay side by side. */
export function adjustAreas(areas: readonly BannerArea[], from: ImageSize, to: ImageSize): BannerArea[] {
  const edges = (start: number, size: number, factor: number): [number, number] => {
    const first = Math.round(start * factor);
    return [first, Math.max(Math.round((start + size) * factor) - first, 1)];
  };

  return areas.map((area) => {
    const box = boxOf(area);
    if (box === null) {
      return area;
    }
    const [x, width] = edges(box.x, box.width, to.width / from.width);
    const [y, height] = edges(box.y, box.height, to.height / from.height);
    return withBox(area, { x, y, width, height });
  });
}

/**
 * What the shop makes of a link (BannerComponentHandler): page: "/" gets the address of the shop, shopware.php stays;
 * external: http, https, mailto; other: address with another scheme; article: everything else is an order number.
 */
export type LinkKind = 'empty' | 'page' | 'article' | 'external' | 'other';

export function linkKind(area: BannerArea): LinkKind {
  const link = toText(area.link);
  if (link.trim() === '') {
    return 'empty';
  }
  if (/^(https?:\/\/|mailto:)/i.test(link)) {
    return 'external';
  }
  if (/^(\/|shopware\.php)/i.test(link)) {
    return 'page';
  }
  // Browsers ignore spaces and control characters in front of and inside a scheme
  return /^([a-z][a-z0-9+.-]*:|:\/\/)/i.test(link.replace(/[\u0000-\u0020]/g, '')) ? 'other' : 'article';
}

/** Opens a new window. Everything else, also the old spelling "interal", stays in the same one. */
export function opensNewWindow(area: BannerArea): boolean {
  return area.linkLocation === 'external';
}

/** Mistake in a link that is typed in, for the kind the user chose; null: fine. */
export function linkProblem(link: string, kind: 'page' | 'article' | 'external'): 'required' | 'format' | null {
  if (link.trim() === '') {
    return 'required';
  }
  // Characters no address and no order number has
  if (link !== link.trim() || /["<>\\]/.test(link) || (kind !== 'article' && /\s/.test(link))) {
    return 'format';
  }
  if (linkKind({ link }) !== kind || (kind === 'page' && link.startsWith('//')) || /^(https?:\/\/|mailto:)$/i.test(link)) {
    return 'format';
  }
  return null;
}

/** numbers: place cannot be read; outside: not inside the picture; link, title: missing or not allowed; overlap */
export interface AreaProblem {
  index: number;
  code: 'numbers' | 'outside' | 'link' | 'title' | 'overlap';
  /** Warnings do not prevent saving: old areas, and everything the shop can show */
  level: 'error' | 'warning';
  /** For "overlap": the later area, which lies on top */
  with?: number;
}

/** Checks all areas; $original are the saved ones, whose old mistakes are only reported. */
export function checkAreas(areas: readonly BannerArea[], original: readonly BannerArea[], image: ImageSize | null): AreaProblem[] {
  const problems: AreaProblem[] = [];
  const known = new Set(original.map((area) => toText(area.resizerIndex)));
  const oldLinks = new Set(original.map((area) => toText(area.link)));
  const boxes = areas.map(boxOf);
  areas.forEach((area, index) => {
    const isNew = !known.has(toText(area.resizerIndex));
    const box = boxes[index] ?? null;
    const link = toText(area.link);
    const kind = linkKind(area);
    if (box === null) {
      problems.push({ index, code: 'numbers', level: 'warning' });
    } else if (image !== null && (box.x < 0 || box.y < 0 || box.width <= 0 || box.height <= 0 || box.x + box.width > image.width || box.y + box.height > image.height)) {
      problems.push({ index, code: 'outside', level: 'warning' });
    }
    // in the order of the form: the first mistake gets the focus
    if (toText(area.title).trim() === '') {
      problems.push({ index, code: 'title', level: isNew ? 'error' : 'warning' });
    }
    if (kind === 'empty' || kind === 'other' || linkProblem(link, kind) !== null) {
      problems.push({ index, code: 'link', level: isNew || !oldLinks.has(link) ? 'error' : 'warning' });
    }
    if (box !== null) {
      boxes.forEach((other, later) => {
        if (later > index && other !== null && box.x < other.x + other.width && other.x < box.x + box.width && box.y < other.y + other.height && other.y < box.y + box.height) {
          problems.push({ index, code: 'overlap', level: 'warning', with: later });
        }
      });
    }
  });

  return problems;
}

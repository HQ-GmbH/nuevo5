// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Pictures of a banner slider (field banner_slider). A slide is the stored object itself: what is not changed is saved as
// it was read, unknown keys stay. See docs/backend/emotion-elements-catalog.md.
import type { Medium } from '../../api/types/common';
import type { ElementValue, JsonRow } from '../emotion-designer/types';
import { linkError } from './bannerLinks';

/** Slides of a value of the form; null: not a list. */
export function readSlides(value: ElementValue | undefined): readonly JsonRow[] | null {
  return Array.isArray(value) && value.every((row: unknown) => typeof row === 'object' && row !== null) ? value as unknown as readonly JsonRow[] : null;
}

export function slideText(slide: JsonRow, name: 'link' | 'altText' | 'title' | 'path'): string {
  const value = slide[name];
  return typeof value === 'string' ? value : typeof value === 'number' ? String(value) : '';
}

/** Files the shop can show as a picture; vector graphics are not of the type IMAGE. */
export function isPicture(medium: Pick<Medium, 'type' | 'file'>): boolean {
  return medium.file !== null && (medium.type === 'IMAGE' || isVectorGraphic(medium.file));
}

export function isVectorGraphic(path: string): boolean {
  return /\.svg$/i.test(path);
}

/** Numbers the slides from 0 on, without gaps; slides with the right number stay the same objects. */
export function numberSlides(slides: readonly JsonRow[]): JsonRow[] {
  return slides.map((slide, index) => ((typeof slide.position === 'number' || typeof slide.position === 'string') && String(slide.position) === String(index) ? slide : { ...slide, position: index }));
}

const mediumId = (slide: JsonRow): string => String(slide.mediaId ?? '');

/** Adds pictures at the end. The shop finds the texts by picture, so each can be there only once. */
export function addSlides(slides: readonly JsonRow[], media: readonly Medium[], max: number): { slides: JsonRow[]; twice: Medium[]; left: number } {
  const known = new Set(slides.map(mediumId));
  const twice: Medium[] = [];
  const added: JsonRow[] = [];
  for (const medium of media.filter(isPicture)) {
    if (known.has(String(medium.mediaId))) {
      twice.push(medium);
    } else {
      known.add(String(medium.mediaId));
      added.push({ position: 0, path: medium.file, link: '', altText: '', title: '', mediaId: medium.mediaId });
    }
  }
  const room = Math.max(0, max - slides.length);

  return { slides: numberSlides([...slides, ...added.slice(0, room)]), twice, left: Math.max(0, added.length - room) };
}

/** Indexes of the slides whose picture also stands further down: the shop shows the texts of the last one for all. */
export function repeatedSlides(slides: readonly JsonRow[]): number[] {
  return slides.flatMap((slide, index) => (mediumId(slide) !== '' && slides.some((other, later) => later > index && mediumId(other) === mediumId(slide)) ? [index] : []));
}

/**
 * Indexes of the slides with a link the server refuses. Links that were stored before stay valid: each counts for one
 * slide, first for the one with the same picture (EmotionLists::newSlideLinks() of the server).
 */
export function wrongSlideLinks(slides: readonly JsonRow[], saved: readonly JsonRow[]): number[] {
  const open = new Set(slides.flatMap((slide, index) => (slide.link === undefined || slide.link === null || slide.link === '' ? [] : [index])));
  const before = [...saved];
  for (const samePicture of [true, false]) {
    for (const index of [...open]) {
      const slide = slides[index];
      const found = before.findIndex((stored) => stored.link === slide?.link && (!samePicture || (stored.path === slide?.path && stored.mediaId === slide?.mediaId)));
      if (found >= 0) {
        before.splice(found, 1);
        open.delete(index);
      }
    }
  }

  return [...open].filter((index) => linkError(slideText(slides[index] ?? {}, 'link'), 'slide') !== null);
}

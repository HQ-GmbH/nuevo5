// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Reviews without Vue: stars and the part of a review the shop may change.
import type { Review } from '../../api/types/reviews';

export type Star = 'full' | 'half' | 'empty';

/** Five stars for 0.5 to 5 points, rounded to halves. */
export function stars(points: number): Star[] {
  const halves = Math.round(points * 2);

  return [1, 2, 3, 4, 5].map((star) => (halves >= star * 2 ? 'full' : halves === star * 2 - 1 ? 'half' : 'empty'));
}

export interface ReviewEdit {
  answer: string;
  shopId: number | null;
}

export type ReviewBody = Partial<{ answer: string | null; shopId: number | null }>;

export function reviewState(data: Review | null): ReviewEdit {
  return { answer: data?.answer ?? '', shopId: data?.shopId ?? null };
}

/** Text of an answer without its markup; empty paragraphs of the editor are no answer. */
export function hasText(html: string): boolean {
  return html.replace(/<[^>]*>/g, '').replace(/&nbsp;|\u00a0/g, ' ').trim() !== '';
}

/** Only what has changed, so an old answer with other markup does not block the shop. */
export function reviewBody(stored: ReviewEdit, edit: ReviewEdit): ReviewBody {
  const body: ReviewBody = {};
  if (edit.answer !== stored.answer && (hasText(edit.answer) || hasText(stored.answer))) {
    body.answer = hasText(edit.answer) ? edit.answer : null;
  }
  if (edit.shopId !== stored.shopId) {
    body.shopId = edit.shopId;
  }

  return body;
}

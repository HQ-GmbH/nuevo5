// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Banners: form state and changes to send, without Vue.
import type { Banner, BannerStatus } from '../../api/types/banners-partners';
import type { FieldValue } from '../../api/types/common';
import { changedFields, type RecordBody, textOf } from './bodies';

export const LIMITS = { description: 60, link: 255 } as const;

export const STATUS_COLORS: Record<BannerStatus, string> = { active: 'success', planned: 'info', expired: 'secondary' };

/** Album "Banner" of the media manager, whose pictures get the sizes the shop shows */
export const BANNER_ALBUM = -2;

export interface BannerEdit {
  description: string;
  categoryId: number | null;
  image: string | null;
  link: string;
  linkTarget: string;
  validFrom: string | null;
  validTo: string | null;
  attributes: Record<string, FieldValue>;
}

export function bannerState(data: Banner | null, categoryId: number | null = null): BannerEdit {
  return {
    description: data?.description ?? '',
    categoryId: data ? data.categoryId : categoryId,
    image: data?.image ?? null,
    link: data?.link ?? '',
    // older entries without a target open in the same window
    linkTarget: data?.linkTarget === '_blank' ? '_blank' : '_parent',
    validFrom: data?.validFrom ?? null,
    validTo: data?.validTo ?? null,
    attributes: { ...data?.attributes },
  };
}

function fields(edit: BannerEdit): Record<string, FieldValue> {
  return {
    description: textOf(edit.description),
    categoryId: edit.categoryId,
    image: edit.image || null,
    link: textOf(edit.link),
    linkTarget: edit.linkTarget,
    validFrom: edit.validFrom,
    validTo: edit.validTo,
  };
}

export function bannerBody(stored: BannerEdit | null, edit: BannerEdit): RecordBody {
  return changedFields(stored && fields(stored), fields(edit), stored?.attributes ?? null, edit.attributes);
}

/** A copy shows nothing until the user has checked it: picture, category and texts, but no period. */
export function copyState(data: Banner, description: string): BannerEdit {
  return { ...bannerState(data), description: description.slice(0, LIMITS.description), validFrom: null, validTo: null };
}

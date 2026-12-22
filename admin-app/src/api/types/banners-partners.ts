// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Banners and partner program (docs/admin-api/banners-partners.md)
import type { FieldValue, Medium } from './common';

export type BannerStatus = 'active' | 'planned' | 'expired';

/** Row of GET /v1/banners. */
export interface BannerListItem {
  id: number;
  description: string;
  /** null: the file is not in the media manager any more */
  image: Pick<Medium, 'type' | 'path' | 'previewPath'> | null;
  categoryId: number | null;
  /** null: the category was deleted */
  category: string | null;
  categoryPath: string | null;
  status: BannerStatus;
  link: string | null;
  validFrom: string | null;
  validTo: string | null;
  views: number;
  clicks: number;
}

/** Answer of GET, POST and PUT /v1/banners/{id}. */
export interface Banner {
  id: number;
  description: string | null;
  categoryId: number | null;
  /** Stored path of the file in the media manager */
  image: string | null;
  link: string | null;
  /** "_parent" (same window) or "_blank" (new window); older entries can have other values */
  linkTarget: string;
  /** "YYYY-MM-DD hh:mm:ss" */
  validFrom: string | null;
  validTo: string | null;
  status: BannerStatus;
  imageMedium: Medium | null;
  /** Why the shop does not show the picture */
  imageProblem: 'missing' | 'no_thumbnails' | null;
  /** Number of further banners of the category */
  otherBanners: number;
  attributes: Record<string, FieldValue>;
  changed: string;
}

/** Answer of GET /v1/banners/{id}/statistic. */
export interface BannerStatistic {
  from: string;
  to: string;
  views: number;
  clicks: number;
  days: Array<{ day: string; views: number; clicks: number }>;
}

/** Answer of POST /v1/banners/delete. */
export interface BannerDeleteResult {
  deleted: number[];
  notFound: number[];
}

/** Row of GET /v1/partners. */
export interface PartnerListItem {
  id: number;
  company: string | null;
  trackingCode: string | null;
  active: boolean;
  date: string | null;
  percent: number;
  contact: string | null;
  email: string | null;
  /** Net turnover since the beginning of the month and of the year */
  monthTurnover: number;
  yearTurnover: number;
  currency: string | null;
}

/** Answer of GET, POST and PUT /v1/partners/{id}. */
export interface Partner {
  id: number;
  company: string | null;
  trackingCode: string | null;
  active: boolean;
  /** Percent of the net turnover */
  percent: number;
  /** Seconds; 0: until the browser is closed */
  cookieLifeTime: number;
  customerId: number | null;
  contact: string | null;
  street: string | null;
  zipCode: string | null;
  city: string | null;
  country: string | null;
  phone: string | null;
  fax: string | null;
  email: string | null;
  web: string | null;
  profile: string | null;
  /** Day the partner was created */
  date: string | null;
  orderCount: number;
  links: Array<{ shopId: number; shop: string; url: string }>;
  attributes: Record<string, FieldValue>;
  changed: string;
}

export type PartnerInterval = 'month' | 'week';

/** Answer of GET /v1/partners/{id}/statistic. */
export interface PartnerStatistic {
  from: string;
  to: string;
  interval: PartnerInterval;
  currency: string | null;
  percent: number;
  orders: number;
  turnover: number;
  commission: number;
  steps: Array<{ start: string; orders: number; turnover: number; commission: number }>;
}

/** Row of GET /v1/partners/{id}/orders. */
export interface PartnerOrder {
  id: number;
  orderTime: string | null;
  number: string;
  orderStatusId: number;
  orderStatus: string;
  netAmount: number;
  commission: number;
  currency: string | null;
  /** null without the right to see customers, or if the account was deleted */
  customerId: number | null;
  customerNumber: string | null;
  customer: string | null;
}

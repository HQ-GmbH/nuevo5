// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { FieldValue, Medium } from './common';

export type GpsrMissingDetail = 'address' | 'email' | 'responsiblePerson';

/** Row of GET /v1/manufacturers. */
export interface ManufacturerListItem {
  id: number;
  name: string;
  articles: number;
  link: string | null;
  hasLogo: boolean;
  logo: Pick<Medium, 'type' | 'path' | 'previewPath'> | null;
  description: string | null;
  gpsrMissing: GpsrMissingDetail[];
  changed: string | null;
}

/** Details of the manufacturer for product safety (Art. 19 Regulation (EU) 2023/988). */
export interface ManufacturerGpsr {
  tradeName: string | null;
  address: string | null;
  email: string | null;
  outsideEu: boolean;
  responsibleName: string | null;
  responsibleAddress: string | null;
  responsibleEmail: string | null;
}

/** Answer of GET, POST and PUT /v1/manufacturers. */
export interface Manufacturer {
  id: number;
  name: string;
  link: string | null;
  description: string | null;
  metaTitle: string | null;
  metaDescription: string | null;
  metaKeywords: string | null;
  /** Stored path, also if the file is missing in the media manager */
  logo: string | null;
  logoMedium: Medium | null;
  articles: number;
  gpsr: ManufacturerGpsr;
  gpsrMissing: GpsrMissingDetail[];
  /** The shop shows the details */
  gpsrActive: boolean;
  attributes: Record<string, FieldValue>;
  shopPages: Array<{ shopId: number; shop: string; url: string; seo: boolean }>;
  changed: string | null;
}

/** Answer of POST /v1/manufacturers/delete. */
export interface ManufacturerDeleteResult {
  deleted: number[];
  notFound: number[];
  inUse: Array<{ id: number; name: string; forceable: boolean }>;
}

/** Row of GET /v1/premiums. */
export interface PremiumListItem {
  id: number;
  number: string;
  exportNumber: string;
  articleId: number | null;
  name: string | null;
  active: boolean | null;
  /** 0: all shops */
  shopId: number;
  shop: string | null;
  startPrice: number;
  currency: string | null;
  /** The article no longer exists */
  orphaned: boolean;
  duplicate: boolean;
}

/** Answer of GET, POST and PUT /v1/premiums/{id}. */
export interface Premium extends PremiumListItem {
  changed: string;
}

/** Answer of GET /v1/premiums/form-options; the first shop (id 0, name null) stands for all shops. */
export interface PremiumFormOptions {
  shops: Array<{ id: number; name: string | null; currency: string | null }>;
}

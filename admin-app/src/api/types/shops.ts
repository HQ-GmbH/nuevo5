// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Shops and language shops (docs/admin-api/shops.md).
import type { Problem } from '../client';
import type { FieldValue } from './common';

/** Fields of the form. A language shop takes those of MAIN_FIELDS (features/shops/shopForm.ts) from its main shop. */
export interface ShopValues {
  mainId: number | null;
  name: string;
  title: string;
  position: number;
  active: boolean;
  host: string;
  basePath: string;
  baseUrl: string;
  aliases: string[];
  secure: boolean;
  templateId: number | null;
  documentTemplateId: number | null;
  categoryId: number | null;
  localeId: number | null;
  currencyId: number | null;
  customerGroupId: number | null;
  fallbackId: number | null;
  customerScope: boolean;
  currencyIds: number[];
  pageGroupIds: number[];
}

export interface ShopDetail extends ShopValues {
  id: number;
  attributes: Record<string, FieldValue>;
  changed: string;
  default: boolean;
  /** Stays a main shop and cannot be deleted */
  protected: boolean;
  url: string | null;
  languageShops: Array<{ id: number; name: string; active: boolean; url: string | null }>;
  /** Only after saving */
  notices: Array<'seo_urls' | 'cache_failed'>;
}

export type ShopListItem = {
  id: number;
  name: string;
  mainId: number | null;
  mainName: string | null;
  host: string;
  baseUrl: string;
  url: string | null;
  locale: string;
  currency: string;
  active: boolean;
  default: boolean;
  position: number;
};

export interface ShopFormOptions {
  /** Of the default shop, for a new one */
  defaults: Pick<ShopValues, 'templateId' | 'documentTemplateId' | 'localeId' | 'currencyId' | 'customerGroupId'>;
  templates: Array<{ id: number; name: string; directory: string }>;
  pageGroups: Array<{ id: number; name: string; active: boolean; replaces: string | null }>;
  /** Address under which the backend is in use */
  installation: { host: string; basePath: string; secure: boolean; adminPath: string };
}

export interface ShopConsequence {
  type: string;
  /** Needs the password: shop or backend can become unreachable */
  critical: boolean;
  from: string | null;
  to: string | null;
  count: number;
  names: string[];
}

export interface ShopProblem extends Problem {
  consequences?: ShopConsequence[];
  /** The active shop that has the address already */
  conflict?: { id: number; name: string; value: string };
}

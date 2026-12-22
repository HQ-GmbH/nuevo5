// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { FieldGroup } from './common';
import type { SettingsField } from './settings';

/** Schema CacheName. */
export type CacheName = 'config' | 'search' | 'router' | 'template' | 'theme' | 'http' | 'proxy';

/** Answer of POST /v1/caches/clear. */
export interface CacheClearResult {
  cleared: CacheName[];
  failed: CacheName[];
}

/** Entry of GET /v1/caches. */
export interface CacheInfo {
  name: string;
  clearedBy: CacheName;
  status: 'ok' | 'empty' | 'off' | 'not_writable' | 'unavailable';
  backend: string | null;
  directory: string | null;
  files: number | null;
  size: number | null;
  freeSpace: number | null;
}

/** Answer of GET/PUT /v1/performance/mode. */
export interface ProductionMode {
  available: boolean;
  active: boolean;
  serverEnabled: boolean;
}

/** Entry of GET /v1/performance/checks. */
export interface ServerCheck {
  name: 'php' | 'opcache' | 'apcu';
  status: 'ok' | 'warning' | 'error';
  value: string | null;
}

export interface CacheTimeRule {
  page: string;
  /** null: the stored line is invalid */
  seconds: number | null;
}

export interface CacheExceptionRule {
  page: string;
  tags: string[];
}

export interface CacheRules {
  cacheTimes: CacheTimeRule[];
  cacheExceptions: CacheExceptionRule[];
}

/** Answer of GET/PUT /v1/performance/settings. */
export interface PerformanceSettings {
  shopId: number;
  changed: string;
  groups: FieldGroup[];
  fields: SettingsField[];
  httpCache: (CacheRules & { readOnly: boolean; defaults: CacheRules }) | null;
  lastRuns: { seo: string | null; search: string | null; sitemap: string | null };
}

/** Entry of GET /v1/sitemap/shops. */
export interface SitemapShop {
  shopId: number;
  name: string;
  url: string | null;
  files: number;
  generatedAt: string | null;
}

export type ChangeFrequency = 'always' | 'hourly' | 'daily' | 'weekly' | 'monthly' | 'yearly' | 'never';

export interface SitemapCustomUrl {
  url: string;
  priority: number;
  changeFrequency: ChangeFrequency;
  lastModified: string | null;
  shopId: number | null;
  /** Entry of a plugin, shown only */
  locked: boolean;
}

export type ExclusionType = 'article' | 'category' | 'manufacturer' | 'blog-article' | 'landing-page' | 'shop-page';

export interface SitemapExclusion {
  type: ExclusionType | 'other';
  resource: string;
  all: boolean;
  recordIds: number[];
  shopId: number | null;
  locked: boolean;
}

/** Answer of GET/PUT /v1/sitemap/custom-urls and /v1/sitemap/exclusions. */
export interface SitemapList<T> {
  changed: string;
  items: T[];
}

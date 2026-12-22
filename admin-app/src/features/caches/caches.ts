// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Rules of the pages for caches, performance and sitemap, without Vue.
import type { FieldError } from '../../api/client';
import type { CacheExceptionRule, CacheRules, CacheTimeRule, ChangeFrequency, ExclusionType, SitemapCustomUrl, SitemapExclusion, SitemapShop } from '../../api/types/caches';
import type { EntityFieldOptions, FieldGroup } from '../../api/types/common';
import type { SettingsField } from '../../api/types/settings';

/** Rows of a list get a key, so that inputs keep their content when a row above is removed. */
export type Keyed<T> = T & { key: number };

let lastKey = 0;
export function keyed<T extends object>(row: T): Keyed<T> {
  return { ...row, key: ++lastKey };
}

/** The groups of one page; the sitemap has a page of its own. */
export function pageGroups(groups: readonly FieldGroup[], area: 'performance' | 'sitemap'): FieldGroup[] {
  return groups.filter((group) => (group.name === 'sitemap') === (area === 'sitemap'));
}

export function pageFields(fields: readonly SettingsField[], area: 'performance' | 'sitemap'): SettingsField[] {
  return fields.filter((field) => (field.group === 'sitemap') === (area === 'sitemap'));
}

/** Rule of the HTTP cache as typed into the form. */
export interface TimeInput {
  page: string;
  /** Text of the input, whole minutes or seconds are decided by the unit */
  amount: string;
  unit: 1 | 60 | 3600;
}

export interface ExceptionInput {
  page: string;
  /** Marks, separated by commas */
  tags: string;
}

/** 3600 becomes "1 hour", 90 stays "90 seconds". */
export function timeInput(rule: CacheTimeRule): TimeInput {
  const { page, seconds } = rule;
  if (seconds === null) {
    return { page, amount: '', unit: 1 };
  }
  const unit = seconds > 0 && seconds % 3600 === 0 ? 3600 : seconds > 0 && seconds % 60 === 0 ? 60 : 1;

  return { page, amount: String(seconds / unit), unit };
}

export function timeRule(input: TimeInput): CacheTimeRule {
  const amount = input.amount.trim();

  return { page: input.page.trim(), seconds: /^\d{1,9}$/.test(amount) ? Number(amount) * input.unit : null };
}

export function exceptionInput(rule: CacheExceptionRule): ExceptionInput {
  return { page: rule.page, tags: rule.tags.join(', ') };
}

export function exceptionRule(input: ExceptionInput): CacheExceptionRule {
  return { page: input.page.trim(), tags: input.tags.split(/[\s,]+/).filter((tag) => tag !== '') };
}

/** Only the lists the user has changed are sent: the server rejects an invalid stored line as soon as its list is saved. */
export function changedRules(before: CacheRules, times: readonly TimeInput[], exceptions: readonly ExceptionInput[]): Partial<CacheRules> {
  const cacheTimes = times.map(timeRule);
  const cacheExceptions = exceptions.map(exceptionRule);

  return {
    ...(JSON.stringify(cacheTimes) !== JSON.stringify(before.cacheTimes.map(({ page, seconds }) => ({ page, seconds }))) ? { cacheTimes } : {}),
    ...(JSON.stringify(cacheExceptions) !== JSON.stringify(before.cacheExceptions.map(({ page, tags }) => ({ page, tags }))) ? { cacheExceptions } : {}),
  };
}

/** Pages with a name; other ones are shown as they are stored. */
export const KNOWN_PAGES = [
  'frontend/index', 'frontend/listing', 'frontend/detail', 'frontend/campaign', 'frontend/custom', 'frontend/forms', 'frontend/sitemap', 'frontend/blog',
  'widgets/index', 'widgets/listing', 'widgets/checkout', 'widgets/compare', 'widgets/emotion', 'widgets/recommendation', 'widgets/lastArticles', 'widgets/campaign',
] as const;

/** Key of the name of a page, null if it has none. */
export function pageKey(page: string): string | null {
  const known = KNOWN_PAGES.find((name) => name.toLowerCase() === page.trim().toLowerCase());

  return known === undefined ? null : `caches.page.${known.replace('/', '_')}`;
}

/** Error codes of a list by "row.field", e.g. "2.page"; errors of the whole row as "2.", of the list as "". */
export function rowErrors(errors: readonly FieldError[], list: string): Record<string, string> {
  const result: Record<string, string> = {};
  for (const { field, code } of errors) {
    if (field === list) {
      result[''] ??= code;
    } else if (field.startsWith(`${list}.`)) {
      const [row = '', name = ''] = field.slice(list.length + 1).split('.');
      result[`${row}.${name}`] ??= code;
    }
  }

  return result;
}

/** Fields that calculate during page views of customers ("At once"): slow in large shops. */
export function liveFields(fields: readonly SettingsField[], values: Readonly<Record<string, unknown>>): string[] {
  return fields.filter((field) => field.name.endsWith('RefreshStrategy') && Number(values[field.name]) === 3).map((field) => field.label);
}

export const FREQUENCIES: readonly ChangeFrequency[] = ['always', 'hourly', 'daily', 'weekly', 'monthly', 'yearly', 'never'];

/** Priorities 1.0 to 0.0 */
export const PRIORITIES: readonly number[] = Array.from({ length: 11 }, (_, index) => (10 - index) / 10);

/** How the records of a kind are found (GET /v1/entities/{type}). */
export const EXCLUSION_ENTITIES: Readonly<Record<ExclusionType, Pick<EntityFieldOptions, 'type' | 'filter'>>> = {
  article: { type: 'article' },
  category: { type: 'category' },
  manufacturer: { type: 'manufacturer' },
  'blog-article': { type: 'blog-article' },
  'landing-page': { type: 'emotion', filter: { landingPage: true } },
  'shop-page': { type: 'shop-page' },
};
export const EXCLUSION_TYPES = Object.keys(EXCLUSION_ENTITIES) as ExclusionType[];

export function newCustomUrl(): SitemapCustomUrl {
  return { url: '', priority: 0.5, changeFrequency: 'weekly', lastModified: null, shopId: null, locked: false };
}

export function newExclusion(): SitemapExclusion {
  return { type: 'article', resource: '', all: false, recordIds: [], shopId: null, locked: false };
}

/** Body of PUT /v1/sitemap/custom-urls: without the entries of plugins, they stay on the server. */
export function customUrlItems(items: readonly SitemapCustomUrl[]): object[] {
  return items.filter((item) => !item.locked).map(({ url, priority, changeFrequency, lastModified, shopId }) => ({ url: url.trim(), priority, changeFrequency, lastModified, shopId }));
}

export function exclusionItems(items: readonly SitemapExclusion[]): object[] {
  return items.filter((item) => !item.locked).map(({ type, all, recordIds, shopId }) => ({ type, all, recordIds: all ? [] : recordIds, shopId }));
}

/** An entry without records would exclude nothing or, in the classic module, everything: it has to be completed. */
export function incompleteExclusions(items: readonly SitemapExclusion[]): number[] {
  return items.filter((item) => !item.locked).flatMap((item, index) => (!item.all && item.recordIds.length === 0 ? [index] : []));
}

/**
 * True if search engines ignore the address: a sitemap may only name addresses of its own host. Unfinished input and
 * shops without an address are not judged.
 */
export function foreignHost(url: string, shopId: number | null, shops: readonly SitemapShop[]): boolean {
  const host = hostOf(url);
  const hosts = shops.filter((shop) => shopId === null || shop.shopId === shopId).flatMap((shop) => hostOf(shop.url ?? '') ?? []);

  return host !== null && hosts.length > 0 && !hosts.includes(host);
}

function hostOf(url: string): string | null {
  try {
    const parsed = new URL(url.trim());
    return /^https?:$/.test(parsed.protocol) && parsed.host !== '' ? parsed.host.toLowerCase() : null;
  } catch {
    return null;
  }
}

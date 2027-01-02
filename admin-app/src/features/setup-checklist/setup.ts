// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Where the items of the setup checklist lead. The texts are "setupChecklist.items.<key>" and "setupChecklist.page.<page>".
import type { RouteLocationRaw } from 'vue-router';
import type { SetupCounts, SetupItem } from '../../api/types/setup-checklist';

type Can = (resource: string, privilege: string) => boolean;

export interface SetupPage {
  page: string;
  to: RouteLocationRaw;
}

const settings = (name: string): RouteLocationRaw => ({ name: 'settings-form', params: { name } });

const PAGES: Readonly<Record<string, { to: RouteLocationRaw; right: readonly [string, string] }>> = {
  masterData: { to: settings('MasterData'), right: ['config', 'read'] },
  mailSettings: { to: settings('Mail'), right: ['config', 'read'] },
  shopPages: { to: { name: 'shop-pages' }, right: ['site', 'read'] },
  forms: { to: { name: 'forms' }, right: ['form', 'read'] },
  themes: { to: { name: 'shop-themes' }, right: ['theme', 'read'] },
  documents: { to: { name: 'document-types' }, right: ['config', 'read'] },
  taxes: { to: { name: 'taxes' }, right: ['config', 'read'] },
  shippingMethods: { to: { name: 'shipping-methods' }, right: ['shipping', 'read'] },
  paymentMethods: { to: { name: 'payment-methods' }, right: ['payment', 'read'] },
  mailTemplates: { to: { name: 'mail-templates' }, right: ['mail', 'read'] },
  newArticle: { to: { name: 'article-new' }, right: ['article', 'save'] },
  articles: { to: { name: 'articles' }, right: ['article', 'read'] },
  shops: { to: { name: 'shops' }, right: ['config', 'read'] },
  cronjobs: { to: { name: 'cronjobs' }, right: ['config', 'read'] },
  softwareUpdates: { to: { name: 'software-updates' }, right: ['swagupdate', 'read'] },
  turnOnUpdates: { to: { name: 'software-updates' }, right: ['swagupdate', 'read'] },
  locales: { to: { name: 'locales' }, right: ['config', 'read'] },
  snippets: { to: { name: 'snippets' }, right: ['snippet', 'read'] },
  plugins: { to: { name: 'plugins' }, right: ['pluginmanager', 'read'] },
  systemCheck: { to: { name: 'system-checks' }, right: ['systeminfo', 'read'] },
  migration: { to: { name: 'migration-report' }, right: ['config', 'read'] },
};

const ITEMS: Readonly<Record<string, readonly string[]>> = {
  'shop-data': ['masterData'],
  'legal-pages': ['shopPages'],
  mail: ['masterData', 'mailSettings', 'forms'],
  theme: ['themes'],
  'document-logo': ['documents'],
  taxes: ['taxes'],
  shipping: ['shippingMethods'],
  payment: ['paymentMethods', 'masterData', 'mailTemplates'],
  articles: ['newArticle', 'articles'],
  https: ['shops'],
  cronjobs: ['cronjobs'],
  'software-updates': ['softwareUpdates', 'turnOnUpdates'],
};

/** Findings that are solved on one certain page of the item */
const BY_FINDING: Readonly<Record<string, Readonly<Record<string, string>>>> = {
  mail: { example_address: 'masterData', only_file: 'mailSettings', example_form: 'forms' },
  payment: { no_method: 'paymentMethods', 'payment-unusable': 'paymentMethods', no_bank_account: 'masterData', bank_placeholder: 'mailTemplates' },
  articles: { no_article: 'newArticle', none_active: 'articles' },
  'software-updates': { off: 'turnOnUpdates' },
};

/** Pages after the setup, for what the assistant of the classic backend offered as well */
export const MORE = ['themes', 'documents', 'locales', 'snippets', 'plugins', 'systemCheck', 'migration'] as const;

function allowed(pages: readonly string[], can: Can): SetupPage[] {
  return pages.flatMap((page) => {
    const entry = PAGES[page];

    return entry && can(...entry.right) ? [{ page, to: entry.to }] : [];
  });
}

/** Pages that help with the open findings; without a finding, all pages of the item. */
export function itemPages(item: SetupItem, can: Can): SetupPage[] {
  const byFinding = BY_FINDING[item.key];
  const all = ITEMS[item.key] ?? [];
  const wanted = byFinding && item.findings.length > 0 ? all.filter((page) => item.findings.some(({ code }) => byFinding[code] === page)) : all.slice(0, 1);
  const pages = allowed(wanted, can);
  const check = item.findings.find((finding) => finding.check !== null)?.check;

  return check ? [...pages, ...allowed(['systemCheck'], can).map((page) => ({ ...page, to: { name: 'system-checks', query: { tab: check === 'https-shop' ? 'security' : 'data' } } }))] : pages;
}

export function morePages(can: Can): SetupPage[] {
  return allowed(MORE, can);
}

/** Items nobody has to do anything about any more, and all */
export function progress(counts: SetupCounts): { finished: number; total: number; percent: number } {
  const finished = counts.done + counts.skipped;
  const total = finished + counts.open + counts.unknown;

  return { finished, total, percent: total > 0 ? Math.round((finished / total) * 100) : 0 };
}

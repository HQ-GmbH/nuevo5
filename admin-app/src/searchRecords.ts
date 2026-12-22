// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Orders, articles, customers, settings and hits of plugins for the search of the header (GET /v1/search). Loaded with
// its texts when somebody searches for the first time (layouts/ShellLayout.vue).
import type { AdminApiClient } from './api/client';
import type { MenuItem } from './api/types/common';
import type { ArticleHit, CustomerHit, OrderHit, PluginHit, SearchGroup, SettingsHit } from './api/types/dashboard';
import { linkTarget } from './backendLink';
import { entryTarget } from './features/settings/settings';
import { formatMoney, formatNumber } from './format';
import { loadSearchMessages } from './i18n';
import type { SearchAnswer, SearchHit } from './shellSearch';

/** Longest text the server accepts */
const MAX_LENGTH = 100;

interface Context {
  t: (key: string, values?: Record<string, unknown>) => string;
  locale: string;
  menu: readonly MenuItem[];
  hasRoute: (name: string) => boolean;
}

export async function searchRecords(api: AdminApiClient, text: string, context: Context): Promise<SearchAnswer> {
  const [{ groups }] = await Promise.all([api.get<{ groups: SearchGroup[] }>(`/search?q=${encodeURIComponent(text.slice(0, MAX_LENGTH))}`), loadSearchMessages()]);

  return {
    hits: groups.flatMap((group) => serverHits(group, context)),
    failed: groups.filter((group) => group.failed).map((group) => (group.plugin !== null ? context.t('searchRecords.ofPlugin', { name: group.plugin }) : context.t(`searchRecords.group.${group.name}`))),
  };
}

/** Hits of a group as entries of the search. */
export function serverHits(group: SearchGroup, { t, locale, menu, hasRoute }: Context): SearchHit[] {
  if (group.plugin !== null) {
    const source = t('searchRecords.ofPlugin', { name: group.plugin });
    return (group.items as unknown as PluginHit[]).flatMap((item, index) => {
      const to = linkTarget(item.link, menu, hasRoute);
      return to === null ? [] : [{ key: `${group.name}-${index}`, kind: t('searchRecords.plugin'), label: item.label, place: item.place ?? '', source, to }];
    });
  }
  switch (group.name) {
    case 'orders':
      return (group.items as unknown as OrderHit[]).map((item) => ({
        key: `order-${item.id}`,
        kind: t('searchRecords.kind.orders'),
        label: [item.number, item.customer].filter((part) => part !== '').join(', '),
        place: `${formatMoney(item.amount, item.currency, locale)}, ${item.status.name}`,
        to: { name: 'order', params: { id: String(item.id) } },
      }));
    case 'articles':
      return (group.items as unknown as ArticleHit[]).map((item) => ({
        key: `article-${item.id}-${item.number}`,
        kind: t('searchRecords.kind.articles'),
        label: item.name,
        place: [item.number, t('searchRecords.inStock', { n: formatNumber(item.inStock, 0, locale) }), ...(item.active ? [] : [t('searchRecords.inactive')])].join(', '),
        to: { name: 'article', params: { id: String(item.id) } },
      }));
    case 'customers':
      return (group.items as unknown as CustomerHit[]).map((item) => ({
        key: `customer-${item.id}`,
        kind: t('searchRecords.kind.customers'),
        label: item.company !== null ? `${item.company}, ${item.name}` : item.name,
        place: [item.number, item.email, item.city].filter((part) => part !== null && part !== '').join(', '),
        to: { name: 'customer', params: { id: String(item.id) } },
      }));
    case 'settings':
      return (group.items as unknown as SettingsHit[]).map((item) => ({
        key: `setting-${item.name}`,
        kind: t('searchRecords.kind.settings'),
        label: item.label,
        place: [t('searchRecords.settings'), item.group].join(' › ') + (item.fields.length > 0 ? `: ${item.fields.map((field) => field.label).join(', ')}` : ''),
        source: item.plugin !== null ? t('searchRecords.ofPlugin', { name: item.plugin }) : null,
        to: entryTarget(item, item.fields[0]?.name ?? null),
      }));
    default:
      return [];
  }
}

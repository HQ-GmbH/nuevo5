// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Values and texts of the page of a shop, without Vue.
import type { Problem } from '../../api/client';
import type { FieldValue } from '../../api/types/common';
import type { ShopConsequence, ShopDetail, ShopFormOptions, ShopProblem, ShopValues } from '../../api/types/shops';

/** A language shop takes them from its main shop */
export const MAIN_FIELDS = ['host', 'basePath', 'aliases', 'secure', 'templateId', 'documentTemplateId', 'customerScope', 'currencyIds'] as const;

/** Name of a theme with its folder, unless both are the same word ("nuevo5", folder "Nuevo5"). */
export function themeLabel(theme: ShopFormOptions['templates'][number]): string {
  return theme.name.toLowerCase() === theme.directory.toLowerCase() ? theme.name : `${theme.name} (${theme.directory})`;
}

/** State of the input: number fields are text while typing, the aliases are one per line. */
export interface ShopEdit extends Omit<ShopValues, 'aliases' | 'position'> {
  languageShop: boolean;
  aliases: string;
  position: number | string | null;
  attributes: Record<string, FieldValue>;
}

export function editOf(shop: ShopDetail | null, defaults: Partial<ShopFormOptions['defaults']> = {}): ShopEdit {
  return {
    languageShop: shop !== null && shop.mainId !== null,
    mainId: shop?.mainId ?? null,
    name: shop?.name ?? '',
    title: shop?.title ?? '',
    position: shop?.position ?? 0,
    // A new shop is prepared first and activated when it is complete
    active: shop?.active ?? false,
    host: shop?.host ?? '',
    basePath: shop?.basePath ?? '',
    baseUrl: shop?.baseUrl ?? '',
    aliases: (shop?.aliases ?? []).join('\n'),
    // A language shop has no own value: if it becomes a shop of its own, it starts with https
    secure: shop?.mainId === null ? shop.secure : true,
    templateId: shop?.templateId ?? defaults.templateId ?? null,
    documentTemplateId: shop?.documentTemplateId ?? defaults.documentTemplateId ?? null,
    categoryId: shop?.categoryId ?? null,
    localeId: shop?.localeId ?? defaults.localeId ?? null,
    currencyId: shop?.currencyId ?? defaults.currencyId ?? null,
    customerGroupId: shop?.customerGroupId ?? defaults.customerGroupId ?? null,
    fallbackId: shop?.fallbackId ?? null,
    customerScope: shop?.customerScope ?? false,
    currencyIds: [...(shop?.currencyIds ?? [])],
    pageGroupIds: [...(shop?.pageGroupIds ?? [])],
    attributes: { ...shop?.attributes },
  };
}

/** Address fields as they are saved: tidied up, but unchanged stored values as they are. */
export function tidied(edit: ShopEdit, stored: ShopDetail | null): Pick<ShopValues, 'host' | 'basePath' | 'baseUrl' | 'aliases'> {
  const text = (field: 'host' | 'basePath' | 'baseUrl', tidy: (value: string) => string): string => (edit[field] === stored?.[field] ? edit[field] : tidy(edit[field]));

  return {
    host: text('host', normalizeHost),
    basePath: text('basePath', normalizePath),
    baseUrl: text('baseUrl', normalizePath),
    aliases: edit.aliases === stored?.aliases.join('\n') ? [...stored.aliases] : aliasList(edit.aliases),
  };
}

/** Request for saving. The fields of main shops are left out for a language shop, the server would refuse them. */
export function bodyOf(edit: ShopEdit, stored: ShopDetail | null = null): Partial<ShopValues> & { attributes: Record<string, FieldValue> } {
  const { languageShop, position, ...values } = edit;
  const currencyIds = values.currencyIds.length > 0 && values.currencyId !== null && !values.currencyIds.includes(values.currencyId)
    ? [...values.currencyIds, values.currencyId]
    : values.currencyIds;
  const number = typeof position === 'string' ? Number(position.trim() || 0) : position ?? 0;
  const body: Partial<ShopValues> & { attributes: Record<string, FieldValue> } = {
    ...values,
    ...tidied(edit, stored),
    mainId: languageShop ? values.mainId : null,
    position: Number.isFinite(number) ? number : 0,
    currencyIds: [...currencyIds].sort((a, b) => a - b),
    pageGroupIds: [...values.pageGroupIds].sort((a, b) => a - b),
  };
  if (languageShop) {
    MAIN_FIELDS.forEach((field) => delete body[field]);
  }

  return body;
}

/** Host of what the user typed or pasted, e.g. "https://München.example/de" => "xn--mnchen-3ya.example". Unknown forms stay as they are. */
export function normalizeHost(value: string): string {
  const text = value.trim();
  if (text === '' || /\s/.test(text)) {
    return text;
  }
  try {
    return new URL(/^[a-z][a-z0-9+.-]*:\/\//i.test(text) ? text : `https://${text}`).host || text;
  } catch {
    return text;
  }
}

/** One host per line, as in the field. */
export function aliasList(text: string): string[] {
  return [...new Set(text.split(/[\n,;]/).map(normalizeHost).filter((host) => host !== ''))];
}

/** "en/" => "/en"; "/" => "" */
export function normalizePath(value: string): string {
  const path = value.trim().replace(/^\/+|\/+$/g, '');

  return path === '' ? '' : `/${path}`;
}

/** Address of the main shop: its own input, or that of the chosen main shop */
export interface ShopOwner {
  host: string;
  basePath: string;
  secure: boolean;
}

/** Public address; null as long as the host is missing. */
export function shopUrl(owner: ShopOwner | null, baseUrl: string): string | null {
  if (owner === null || owner.host === '') {
    return null;
  }

  return `${owner.secure ? 'https' : 'http'}://${owner.host}${normalizePath(baseUrl) || normalizePath(owner.basePath)}/`;
}

/** Sign-in of the new backend under another host: it opens under every host that points to this server. */
export function checkUrl(owner: ShopOwner, installation: ShopFormOptions['installation']): string {
  return `${owner.secure ? 'https' : 'http'}://${owner.host}${normalizePath(owner.basePath)}/${installation.adminPath}/`;
}

/** Text of a consequence: key and values for its placeholders. An empty path is the root "/". */
export function consequenceText(item: ShopConsequence): [key: string, values: Record<string, string | number>] {
  const path = item.type === 'base_path' || item.type === 'base_url' || item.type === 'base_path_mismatch';
  const shown = (value: string | null): string => (path && !value ? '/' : value ?? '–');
  // "to" of a closed language shop is its main shop: its customers get there
  const variant = item.type === 'current_host' && item.to === null ? '_none' : item.type === 'deactivated' && item.to !== null ? '_language' : '';

  return [`shopForm.consequence.${item.type}${variant}`, { from: shown(item.from), to: shown(item.to), count: item.count, names: item.names.join(', ') }];
}

/** Critical ones first. */
export function sortConsequences(items: readonly ShopConsequence[]): { critical: ShopConsequence[]; other: ShopConsequence[] } {
  return { critical: items.filter((item) => item.critical), other: items.filter((item) => !item.critical) };
}

/** Own text for a problem; null: the general one. */
export function shopProblemKey(problem: Problem): string | [string, Record<string, string>] | null {
  const { conflict } = problem as ShopProblem;
  if (conflict) {
    return ['shopForm.problem.conflict', { name: conflict.name, value: conflict.value }];
  }

  return problem.code === 'default_shop' || problem.code === 'session_required' ? `shopForm.problem.${problem.code}` : null;
}

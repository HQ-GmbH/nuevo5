// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { RouteLocationRaw } from 'vue-router';
import type { FieldValue } from '../../api/types/common';
import type { SettingsEntry, SettingsField, SettingsForm } from '../../api/types/settings';
import { formatStored } from '../../format';
import { visibleFields } from '../../forms';
import { type AdminModule, MODULES } from '../../modules';

/** Name of the route that a module declares for an area of the settings (settingsPages). */
export function settingsRoute(form: string, modules: readonly AdminModule[] = MODULES): string | null {
  for (const module of modules) {
    const page = module.settingsPages?.find((entry) => entry.form === form);
    if (page) {
      return page.route;
    }
  }

  return null;
}

/** Page that opens for an entry: the page of a module, the configuration of the plugin, else the generic form. */
export function entryTarget(entry: Pick<SettingsEntry, 'name' | 'kind' | 'plugin'>, field: string | null = null, modules: readonly AdminModule[] = MODULES): RouteLocationRaw {
  const route = settingsRoute(entry.name, modules);
  const query = field !== null ? { query: { field } } : {};
  if (route !== null) {
    return { name: route, ...query };
  }
  if (entry.kind === 'plugin' && entry.plugin !== null) {
    return { name: 'plugin-config', params: { name: entry.plugin } };
  }

  return { name: 'settings-form', params: { name: entry.name }, ...query };
}

/** Questions to ask before these changes are saved. */
export function confirmations(fields: readonly SettingsField[], changes: Readonly<Record<string, FieldValue>>): string[] {
  return fields.flatMap((field) => {
    if (field.confirm === undefined || !(field.name in changes)) {
      return [];
    }
    // null: back to the inherited value or the default
    const next = changes[field.name] ?? field.fallback;

    return field.confirmValue === undefined || field.confirmValue === next ? [`${field.label}: ${field.confirm}`] : [];
  });
}

/**
 * What applies without an own value, as text; null for fields whose value says nothing without its record or markup.
 */
export function fallbackText(field: SettingsField, words: { yes: string; no: string; empty: string }): string | null {
  const value = field.fallback;
  if (['password', 'entity', 'media', 'html'].includes(field.type)) {
    return null;
  }
  if (field.type === 'boolean') {
    return value === true ? words.yes : words.no;
  }
  const texts = (Array.isArray(value) ? value : [value])
    .filter((item) => item !== null && item !== '')
    .map((item) => field.options?.find((option) => option.value === item)?.label ?? formatStored(item));
  const text = texts.join(', ');

  return text === '' ? words.empty : text.length > 120 ? `${text.slice(0, 120)}…` : text;
}

/** Labels of the settings a hidden field depends on; null if the field is shown or not part of the form. */
export function hiddenField(fields: readonly SettingsField[], values: Readonly<Record<string, FieldValue>>, name: string | null): { label: string; sources: string } | null {
  const field = fields.find((entry) => entry.name === name);
  if (field === undefined || visibleFields(fields, values).some((entry) => entry.name === name)) {
    return null;
  }
  const sources = (field.visibleWhen ?? []).map((condition) => fields.find((entry) => entry.name === condition.field)?.label ?? condition.field);

  return { label: field.label, sources: sources.join(', ') };
}

/** True if the SEO URLs have to be generated again after these changes. */
export function needsSeoRefresh(fields: readonly SettingsField[], changes: Readonly<Record<string, FieldValue>>): boolean {
  return fields.some((field) => field.followUp === 'seo' && field.name in changes);
}

/** The group with the field open, e.g. for a link from the search. */
export function groupsWithOpenField(form: Pick<SettingsForm, 'groups' | 'fields'>, name: string | null): SettingsForm['groups'] {
  const group = name !== null ? form.fields.find((field) => field.name === name)?.group : undefined;

  return group === undefined ? form.groups : form.groups.map((entry) => (entry.name === group ? { ...entry, collapsed: false } : entry));
}

/** "51,51,51" as CSS colour, null if it is none. */
export function rgbColor(value: FieldValue): string | null {
  const parts = typeof value === 'string' ? value.split(',').map((part) => part.trim()) : [];

  return parts.length === 3 && parts.every((part) => /^\d{1,3}$/.test(part) && Number(part) <= 255) ? `rgb(${parts.join(', ')})` : null;
}

/** HTML with template placeholders for the preview: "{config name=shopName}" becomes "[shopName]", other tags vanish. */
export function previewHtml(html: string): string {
  return html
    .replace(/\{\*[\s\S]*?\*\}/g, '')
    .replace(/\{config\s+name=["']?([A-Za-z0-9_]+)["']?[^{}]*\}/g, '[$1]')
    .replace(/\{\$([A-Za-z0-9_.]+)[^{}]*\}/g, '[$1]')
    .replace(/\{\/?[a-z]+(?:\s[^{}:]*)?\}/g, '');
}

// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Logic of the theme pages without components (docs/backend/shop-themes.md).
import type { Problem } from '../../api/client';
import type { ShopTheme, ShopThemeShop, ThemeConfigSet, ThemeContrast, ThemeField, ThemeTab } from '../../api/types/shop-themes';
import { archiveProblem } from '../../archive';

/** Problem of the API with the details of this module */
export interface ThemeProblem extends Problem {
  reason?: string;
  parent?: string;
  replaceable?: boolean;
  themes?: string[];
  usedBy?: Array<{ shopName: string }>;
  childNames?: string[];
}

/** Codes with a text of their own in the section "themes.problem" */
const CODES: readonly string[] = [
  'compile_failed', 'busy', 'language_shop', 'theme_missing', 'theme_unsupported', 'shop_inactive', 'session_required',
  'upload_disabled', 'not_writable', 'bundled_theme', 'plugin_theme', 'in_use', 'theme_exists', 'theme_error',
  'no_zip', 'size', 'theme_no_folder', 'theme_empty', 'theme_several', 'theme_name', 'theme_no_class', 'theme_syntax',
  'theme_class', 'theme_parent', 'theme_no_parent', 'theme_parent_missing',
];

/** Text key with values; null: the general text */
export function themeProblem(problem: Problem): [string, Record<string, string>] | null {
  const archive = archiveProblem(problem);
  if (archive !== null) {
    return archive;
  }
  const { code } = problem;
  if (code === undefined || !CODES.includes(code)) {
    return null;
  }
  const { reason, parent, themes, usedBy, childNames } = problem as ThemeProblem;

  return [`themes.problem.${code}`, {
    reason: reason ?? '–',
    parent: parent ?? '–',
    names: [...(themes ?? []), ...(usedBy ?? []).map((use) => use.shopName), ...(childNames ?? [])].join(', '),
  }];
}

/** The theme of the shop first, then the own ones, those of plugins and those of nuevo5; each by name. */
export function visibleThemes(themes: readonly ShopTheme[], shop: ShopThemeShop | null, search: string, locale: string): ShopTheme[] {
  const words = search.toLocaleLowerCase(locale).split(/\s+/).filter(Boolean);
  const rank = (theme: ShopTheme): number => (theme.id === shop?.themeId ? 0 : theme.bundled ? 3 : theme.plugin !== null ? 2 : 1);

  return themes
    .filter((theme) => {
      const text = [theme.name, theme.key, theme.author, theme.description].join(' ').toLocaleLowerCase(locale);

      return words.every((word) => text.includes(word));
    })
    .sort((a, b) => rank(a) - rank(b) || a.name.localeCompare(b.name, locale));
}

/** Name for the code from the visible name: "Mein Theme 2" => "MeinTheme2" */
export function suggestKey(name: string): string {
  return name
    .replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue')
    .replace(/Ä/g, 'Ae').replace(/Ö/g, 'Oe').replace(/Ü/g, 'Ue')
    .replace(/ß/g, 'ss')
    .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
    .split(/[^A-Za-z0-9]+/).filter(Boolean)
    .map((word) => word.charAt(0).toUpperCase() + word.slice(1))
    .join('')
    .replace(/^\d+/, '');
}

export const KEY = /^[A-Za-z][A-Za-z0-9_]*$/;

/**
 * Tabs with names people understand: a setting labelled with its LESS variable gets a name, the variable moves to the
 * explanation because values refer to it. $text returns null if there is no text for the setting.
 */
export function namedTabs(tabs: readonly ThemeTab[], text: (section: 'fieldName' | 'fieldHint', name: string) => string | null): ThemeTab[] {
  return tabs.map((tab) => ({
    ...tab,
    groups: tab.groups.map((group) => ({
      ...group,
      fields: group.fields.map((field) => {
        const name = field.label.startsWith('@') ? text('fieldName', field.name) : null;
        const hint = text('fieldHint', field.name);

        return {
          ...field,
          label: name ?? field.label,
          support: [name === null ? null : field.label, field.support].filter(Boolean).join(' · ') || null,
          help: [field.help, hint].filter(Boolean).join(' ') || null,
        };
      }),
    })),
  }));
}

export function allFields(tabs: readonly ThemeTab[]): ThemeField[] {
  return tabs.flatMap((tab) => tab.groups.flatMap((group) => group.fields));
}

/** Values that differ from the saved ones, as the API takes them; null: back to the default */
export function changedValues(stored: Record<string, unknown>, edited: Record<string, unknown>): Record<string, unknown> {
  return Object.fromEntries(Object.entries(edited).filter(([name, value]) => (stored[name] ?? null) !== (value ?? null)));
}

export function shownValue(field: ThemeField, values: Record<string, unknown>): unknown {
  return values[field.name] ?? field.default;
}

/** Text of a default value; null: there is none worth showing */
export function defaultText(field: ThemeField, yes: string, no: string): string | null {
  if (field.type === 'checkbox') {
    return field.default === true ? yes : no;
  }
  const value = field.default;
  if (value === null || value === undefined || value === '') {
    return null;
  }
  const text = field.options.find((option) => option.value === value)?.text ?? String(value);
  const complete = field.type === 'length' && field.unit !== null && /^-?\d+(\.\d+)?$/.test(text) ? `${text}${field.unit}` : text;

  return complete.length > 60 ? `${complete.slice(0, 57)}…` : complete;
}

/** Pairs a colour takes part in. An entry names a colour "@setting" or gives a fixed one. */
export function contrastsOf(name: string, contrast: readonly ThemeContrast[]): Array<ThemeContrast & { other: string; otherColor: string }> {
  const own = `@${name}`;

  return contrast.filter((entry) => entry.foreground === own || entry.background === own).map((entry) => (
    entry.foreground === own
      ? { ...entry, other: entry.background, otherColor: entry.backgroundColor }
      : { ...entry, other: entry.foreground, otherColor: entry.foregroundColor }
  ));
}

/** Label of a colour of a pair for people: name of the field, or the colour itself */
export function colorLabel(reference: string, fields: readonly ThemeField[]): string {
  const name = reference.replace(/^@/, '');

  return fields.find((field) => field.name === name)?.label ?? reference;
}

/** Settings a set would change: only those the theme has */
export function setChanges(set: ThemeConfigSet, fields: readonly ThemeField[], values: Record<string, unknown>): ThemeField[] {
  return fields.filter((field) => field.name in set.values && String(shownValue(field, values) ?? '') !== String(set.values[field.name] ?? ''));
}

/** Tab with the field, to open it after an error */
export function tabOf(name: string, tabs: readonly ThemeTab[]): string | null {
  return tabs.find((tab) => tab.groups.some((group) => group.fields.some((field) => field.name === name)))?.name ?? null;
}

const PREVIEWS = 'nuevo5-theme-previews';

/** Previews started in this tab: shop => theme. Only a reminder, the session of the shop decides. */
export function readPreviews(storage: Pick<Storage, 'getItem'> | undefined): Record<string, number> {
  try {
    const data: unknown = JSON.parse(storage?.getItem(PREVIEWS) ?? '{}');

    return typeof data === 'object' && data !== null && !Array.isArray(data) ? data as Record<string, number> : {};
  } catch {
    return {};
  }
}

export function writePreviews(storage: Pick<Storage, 'setItem'> | undefined, previews: Record<string, number>): void {
  try {
    storage?.setItem(PREVIEWS, JSON.stringify(previews));
  } catch {
    // private window without storage: only the reminder is missing
  }
}

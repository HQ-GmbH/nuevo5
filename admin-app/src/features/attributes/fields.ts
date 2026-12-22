// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Free text fields: name from the label, checks of the name, preview of the field in a form.
import type { FreeTextEntity, FreeTextField, FreeTextOption, FreeTextSettings, FreeTextTranslation, FreeTextType } from '../../api/types/attributes';
import type { ConfigField, FieldType } from '../../api/types/common';

/** Areas of the overview, in this order */
export const GROUPS = ['articles', 'catalog', 'customers', 'orders', 'content', 'settings', 'other'] as const;

export const NAME_LENGTH = 64;

/** Row of the choice list with a key of its own, as value and label can both change */
export interface OptionRow extends FreeTextOption {
  key: number;
  /** Stored value, null for a new row */
  stored: string | null;
}

const LETTERS: Record<string, string> = { ä: 'ae', ö: 'oe', ü: 'ue', ß: 'ss', æ: 'ae', ø: 'oe', å: 'a', ł: 'l' };

/** Technical name from a text: "Größe (cm)" becomes "groesse_cm". Empty if nothing usable is left. */
export function nameFromLabel(label: string): string {
  const name = label.toLowerCase()
    .replace(/[äöüßæøåł]/g, (letter) => LETTERS[letter] ?? '')
    .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
    .replace(/[^a-z0-9]+/g, '_')
    .replace(/^[^a-z]+/, '')
    .slice(0, NAME_LENGTH)
    .replace(/_+$/, '');

  return name.length > 1 ? name : '';
}

/** Suggestion that is neither reserved nor used: "order" becomes "order_2" … */
export function freeName(label: string, reserved: readonly string[], used: readonly string[]): string {
  const base = nameFromLabel(label);
  if (base === '') {
    return '';
  }
  let name = base;
  for (let number = 2; nameError(name, reserved, used) !== null && number < 100; number += 1) {
    name = `${base.slice(0, NAME_LENGTH - 3)}_${number}`;
  }

  return name;
}

export type NameError = 'required' | 'invalid' | 'too_long' | 'reserved' | 'taken' | 'similar';

/** Methods of every generated model */
const MODEL_METHODS = ['onetoone', 'onetomany', 'manytoone'];

/** The same rules as the server, so that a mistake shows while typing. */
export function nameError(name: string, reserved: readonly string[], used: readonly string[]): NameError | null {
  if (name === '') {
    return 'required';
  }
  if (name.length > NAME_LENGTH) {
    return 'too_long';
  }
  if (!/^[a-z][a-z0-9_]+$/.test(name)) {
    return 'invalid';
  }
  if (name === 'this' || MODEL_METHODS.includes(name.replaceAll('_', '')) || reserved.includes(name)) {
    return 'reserved';
  }
  if (used.some((other) => other.toLowerCase() === name)) {
    return 'taken';
  }
  const plain = (text: string): string => text.toLowerCase().replaceAll('_', '');

  return used.some((other) => plain(other) === plain(name)) ? 'similar' : null;
}

const FORM_TYPES: Record<FreeTextType, FieldType> = {
  string: 'text',
  text: 'textarea',
  html: 'html',
  integer: 'integer',
  float: 'float',
  boolean: 'boolean',
  date: 'date',
  datetime: 'datetime',
  combobox: 'select',
  single_selection: 'entity',
  multi_selection: 'entity',
};

export function isSelection(type: FreeTextType): boolean {
  return type === 'single_selection' || type === 'multi_selection';
}

function baseField(name: string, type: FieldType, label: string, help: string | null): ConfigField {
  return { name, type, label, help, required: false, scope: 'record', default: null, value: null, inherited: false, readOnly: false };
}

/** The field as the forms of the new backend show it; null if they cannot show it. */
export function previewField(settings: FreeTextSettings, entity: FreeTextEntity | undefined, label: string): ConfigField | null {
  const help = [settings.helpText, settings.supportText].map((text) => text.replace(/<[^>]*>/g, ' ').trim()).filter((text) => text !== '').join(' ');
  const field: ConfigField = {
    ...baseField('preview', FORM_TYPES[settings.type], label, help !== '' ? help : null),
    default: settings.defaultValue,
    value: settings.defaultValue ?? (settings.type === 'boolean' ? false : null),
    readOnly: settings.readOnly,
  };
  if (settings.type === 'combobox') {
    return { ...field, options: settings.options.filter((option) => option.value !== '') };
  }
  if (!isSelection(settings.type)) {
    return field;
  }
  if (!entity?.type) {
    return null;
  }
  const multiple = settings.type === 'multi_selection';
  if (entity.type === 'media') {
    return { ...field, type: 'media', multiple, media: { accept: 'any', albumId: null, store: 'id', allowExternal: false } };
  }

  return { ...field, multiple, entity: { type: entity.type, key: ['article', 'variant'].includes(entity.type) ? 'number' : 'id', ...(multiple ? { sortable: true } : {}) } };
}

/** Input for the default value, null for types without one. */
export function defaultField(type: FreeTextType, label: string, help: string): ConfigField | null {
  return ['integer', 'float', 'boolean', 'date', 'datetime'].includes(type) ? baseField('defaultValue', FORM_TYPES[type], label, help) : null;
}

/** Fields the user sees in the forms: with settings and switched on. */
export function isVisible(field: FreeTextField): boolean {
  return field.configured && field.displayInBackend;
}

export type Section = 'own' | 'prepared' | 'locked';

/** Sections of the list: own fields, fields every shop has, fields of plugins and of the shop. */
export function sectionOf(field: FreeTextField): Section {
  return field.kind === 'own' ? 'own' : field.kind === 'core' ? 'prepared' : 'locked';
}

export function matches(texts: readonly string[], search: string): boolean {
  const words = search.toLowerCase().split(/\s+/).filter((word) => word !== '');
  const text = texts.join(' ').toLowerCase();

  return words.every((word) => text.includes(word));
}

/** Texts per language as the API wants them: only languages with a text. */
export function filledTranslations(translations: readonly FreeTextTranslation[], options: readonly FreeTextOption[]): FreeTextTranslation[] {
  const text = (value: string | null): string | null => (value?.trim() ? value.trim() : null);

  return translations.map((translation) => ({
    localeId: translation.localeId,
    label: text(translation.label),
    helpText: text(translation.helpText),
    supportText: text(translation.supportText),
    options: translation.options.filter((option) => option.label.trim() !== '' && options.some((known) => known.value === option.value)),
  })).filter((translation) => translation.label !== null || translation.helpText !== null || translation.supportText !== null || translation.options.length > 0);
}

/** Stored values that would no longer have a text: options that were removed or got another value. Without numbers (null) all of them. */
export function droppedOptions(stored: readonly FreeTextOption[], current: readonly FreeTextOption[], counts: ReadonlyArray<{ value: string; count: number }> | null): Array<{ label: string; count: number | null }> {
  return stored
    .filter((option) => !current.some((next) => next.value === option.value))
    .map((option) => ({ label: option.label, count: counts === null ? null : counts.find((entry) => entry.value === option.value)?.count ?? 0 }))
    .filter((option) => option.count !== 0);
}

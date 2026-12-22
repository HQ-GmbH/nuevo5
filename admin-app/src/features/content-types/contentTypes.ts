// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Content types: names from labels, checks of the input, what goes to the server, preview of the form.
import type { ConfigField } from '../../api/types/common';
import type {
  ContentTypeDetail, ContentTypeField, ContentTypeFieldKind, ContentTypeImpact, ContentTypeOptions, ContentTypeSettings,
} from '../../api/types/content-types';
import { nameFromLabel, type OptionRow } from '../attributes/fields';

export const TYPE_NAME_LENGTH = 50;
export const FIELD_NAME_LENGTH = 64;

/** Field in the form; the key stays while the name still follows the label */
export interface EditField extends Omit<ContentTypeField, 'options'> {
  key: number;
  /** Exists on the server: the name is fixed */
  stored: boolean;
  options: OptionRow[];
}

export function editField(field: ContentTypeField, key: number): EditField {
  return { ...field, key, stored: true, options: field.options.map((option, index) => ({ ...option, key: index + 1, stored: option.value })) };
}

/** Choices of the storefront: which field is the title, the text … */
export const VIEW_FIELDS = ['titleField', 'descriptionField', 'imageField', 'metaTitleField', 'metaDescriptionField'] as const;
export type ViewField = (typeof VIEW_FIELDS)[number];

export type NameError = 'required' | 'invalid' | 'too_long' | 'reserved' | 'taken';

/** The same rules as the server, so that a mistake shows while typing. */
export function nameError(name: string, length: number, reserved: readonly string[], used: readonly string[]): NameError | null {
  if (name === '') {
    return 'required';
  }
  if (name.length > length) {
    return 'too_long';
  }
  if (!/^[a-z][a-z0-9_]*$/.test(name)) {
    return 'invalid';
  }
  if (reserved.includes(name) || name.startsWith('nuevo5_')) {
    return 'reserved';
  }

  return used.some((other) => other.toLowerCase() === name) ? 'taken' : null;
}

/** Free technical name from a label: "Häufige Fragen" becomes "haeufige_fragen", if taken "haeufige_fragen_2". */
export function freeName(label: string, length: number, reserved: readonly string[], used: readonly string[]): string {
  const base = nameFromLabel(label).slice(0, length).replace(/_+$/, '');
  let name = base;
  for (let number = 2; base !== '' && nameError(name, length, reserved, used) !== null && number < 100; number += 1) {
    name = `${base.slice(0, length - 3)}_${number}`;
  }

  return name;
}

/** Starts like in the classic module: without a column the list of the entries would stay empty */
export function emptyField(key: number): EditField {
  return {
    key, stored: false, name: '', label: '', type: 'text', required: false, helpText: '', supportText: '', showListing: true, searchable: true,
    translatable: true, min: null, max: null, options: [],
  };
}

export function kindOf(type: string, options: Pick<ContentTypeOptions, 'fieldTypes'> | null): ContentTypeFieldKind | null {
  return options?.fieldTypes.find((entry) => entry.name === type) ?? null;
}

/** Links to other records can be neither searched nor shown in the list of the entries. */
export function isLink(kind: ContentTypeFieldKind | null): boolean {
  return kind?.target != null;
}

const TEXT_KINDS: ReadonlyArray<ContentTypeFieldKind['kind']> = ['text', 'long', 'html', 'code', 'choice', 'integer', 'date'];

/** Whether the shop can use the field as title, text or picture. */
export function suits(view: ViewField, kind: ContentTypeFieldKind | null): boolean {
  return kind !== null && (view === 'imageField' ? kind.target === 'media' : TEXT_KINDS.includes(kind.kind));
}

export function fieldBody(field: EditField, kind: ContentTypeFieldKind | null): ContentTypeField {
  const link = isLink(kind);

  return {
    name: field.name.trim(),
    label: field.label.trim(),
    type: field.type,
    required: field.required,
    helpText: field.helpText.trim(),
    supportText: field.supportText.trim(),
    showListing: field.showListing && !link,
    searchable: field.searchable && !link,
    translatable: field.translatable,
    min: kind?.kind === 'integer' ? field.min : null,
    max: kind?.kind === 'integer' ? field.max : null,
    options: kind?.kind === 'choice' ? field.options.map(({ value, label }) => ({ value: value.trim(), label: label.trim() })) : [],
  };
}

/** Settings of a new type; the values of the classic module. */
export function emptyType(options: ContentTypeOptions): ContentTypeSettings {
  return {
    name: '', label: '', showInFrontend: false, ...options.defaults, titleField: null, descriptionField: null, imageField: null, metaTitleField: null, metaDescriptionField: null, fields: [],
  };
}

export function settingsOf(detail: ContentTypeDetail): ContentTypeSettings {
  const { name, label, showInFrontend, menuIcon, menuPosition, menuParent, titleField, descriptionField, imageField, metaTitleField, metaDescriptionField, urlTemplate, robots, fields } = detail;

  return { name, label, showInFrontend, menuIcon, menuPosition, menuParent, titleField, descriptionField, imageField, metaTitleField, metaDescriptionField, urlTemplate, robots, fields };
}

/** Fields the shop needs but nobody has chosen: the first one that suits. */
export function suggestedViews(form: Pick<ContentTypeSettings, ViewField>, fields: readonly ContentTypeField[], options: ContentTypeOptions | null): Partial<Record<ViewField, string>> {
  const suggested: Partial<Record<ViewField, string>> = {};
  const candidates = (view: ViewField): string[] => fields.filter((field) => field.name !== '' && suits(view, kindOf(field.type, options))).map((field) => field.name);
  if (form.titleField === null) {
    suggested.titleField = candidates('titleField')[0];
  }
  if (form.descriptionField === null) {
    const texts = fields.filter((field) => ['long', 'html'].includes(kindOf(field.type, options)?.kind ?? '')).map((field) => field.name);
    suggested.descriptionField = texts[0] ?? candidates('descriptionField')[0];
  }
  if (form.imageField === null) {
    suggested.imageField = candidates('imageField')[0];
  }

  return Object.fromEntries(Object.entries(suggested).filter(([, name]) => name !== undefined && name !== ''));
}

/** Whether saving changes the table or could leave values behind: then the page shows the preview first. */
export function needsQuestion(impact: ContentTypeImpact): boolean {
  return impact.losesData || impact.choices.length > 0
    || [...impact.added, ...impact.changed, ...impact.removed].length > 0;
}

const FORM_TYPES: Partial<Record<ContentTypeFieldKind['kind'], ConfigField['type']>> = {
  text: 'text', long: 'textarea', html: 'html', code: 'textarea', integer: 'integer', boolean: 'boolean', date: 'date', choice: 'select', media: 'media', record: 'entity',
};

/** The field as the form of an entry shows it; null for kinds only a plugin knows. */
export function previewField(field: ContentTypeField, kind: ContentTypeFieldKind | null, label: string): ConfigField | null {
  const type = kind === null ? undefined : FORM_TYPES[kind.kind];
  if (kind === null || type === undefined) {
    return null;
  }
  const help = [field.helpText, field.supportText].map((text) => text.replace(/<[^>]*>/g, ' ').trim()).filter((text) => text !== '').join(' ');
  const base: ConfigField = {
    name: field.name, type, label, help: help !== '' ? help : null, required: field.required, scope: 'record', default: null, value: null, inherited: false, readOnly: false,
  };
  if (kind.kind === 'code') {
    return { ...base, code: true };
  }
  if (type === 'integer') {
    return { ...base, ...(field.min !== null ? { min: field.min } : {}), ...(field.max !== null ? { max: field.max } : {}) };
  }
  if (type === 'select') {
    return { ...base, options: field.options.filter((option) => option.value !== '') };
  }
  if (type === 'media') {
    return { ...base, multiple: kind.multiple, media: { accept: 'any', albumId: null, store: 'id', allowExternal: false } };
  }
  if (type === 'entity') {
    const entity = kind.contentType !== null ? `content-type-${kind.contentType.toLowerCase().replaceAll('_', '-')}` : kind.target === 'product' ? 'variant' : kind.target;

    return entity === null ? null : { ...base, multiple: kind.multiple, entity: { type: entity, key: entity === 'variant' ? 'number' : 'id', ...(kind.multiple ? { sortable: true } : {}) } };
  }

  return base;
}

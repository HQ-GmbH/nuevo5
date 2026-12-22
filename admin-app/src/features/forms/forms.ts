// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Forms of the shop: form states, the changes to send, names and placeholders of the fields, without Vue.
import type { FieldValue } from '../../api/types/common';
import type { ShopForm, ShopFormField, ShopFormMailProblem } from '../../api/types/forms';
import type { CodeVariable } from '../../code';

/** Limits of the API */
export const LIMITS = { name: 255, email: 255, emailSubject: 255, emailTemplate: 100000, metaTitle: 255, metaKeywords: 5000, metaDescription: 5000, field: 255 } as const;

/** Types to choose from, the usual ones first */
export const FIELD_TYPES = ['text', 'textarea', 'email', 'select', 'radio', 'checkbox', 'date', 'text2', 'nourl', 'hidden'] as const;
export type FieldType = (typeof FIELD_TYPES)[number];

/** Names the shop fills itself if the form is opened from a product page or the cart */
export const FILLED_BY_SHOP = ['sordernumber', 'inquiry'] as const;

const TEXTS = ['name', 'email', 'emailSubject', 'emailTemplate', 'text', 'text2', 'metaTitle', 'metaKeywords', 'metaDescription'] as const;
type FormText = (typeof TEXTS)[number];

/** Texts the preview shows before they are saved */
const PREVIEWED = ['name', 'email', 'emailSubject', 'emailTemplate', 'text', 'text2'] as const;

export type FormEdit = Record<FormText, string> & {
  active: boolean;
  shopIds: number[];
  attributes: Record<string, FieldValue>;
};
export type FormBody = Partial<FormEdit>;

export function formState(data: ShopForm | null): FormEdit {
  const texts = Object.fromEntries(TEXTS.map((name) => [name, data?.[name] ?? ''])) as Record<FormText, string>;

  return { ...texts, active: data?.active ?? false, shopIds: [...(data?.shopIds ?? [])], attributes: { ...data?.attributes } };
}

function sameSet(a: readonly number[], b: readonly number[]): boolean {
  return a.length === b.length && a.every((id) => b.includes(id));
}

/** Empty text, empty list, "off" and no value are the same. */
function sameValue(a: FieldValue | undefined, b: FieldValue | undefined): boolean {
  const normal = (value: FieldValue | undefined): FieldValue => (value === undefined || value === '' || value === false || (Array.isArray(value) && value.length === 0) ? null : value);

  return JSON.stringify(normal(a)) === JSON.stringify(normal(b));
}

/** Only the changed values: an old one the API would refuse today does not block the others. */
export function formBody(stored: FormEdit, edit: FormEdit): FormBody {
  const body: FormBody = {};
  for (const name of TEXTS) {
    // a cleared input can be null
    const value = (edit[name] as string | null) ?? '';
    if (value !== stored[name]) {
      body[name] = value;
    }
  }
  if (edit.active !== stored.active) {
    body.active = edit.active;
  }
  if (!sameSet(edit.shopIds, stored.shopIds)) {
    body.shopIds = [...edit.shopIds];
  }
  const attributes = Object.entries(edit.attributes).filter(([name, value]) => !sameValue(value, stored.attributes[name]));
  if (attributes.length > 0) {
    body.attributes = Object.fromEntries(attributes);
  }

  return body;
}

/** Unsaved texts for the preview */
export function previewValues(edit: FormEdit): Record<string, string> {
  return Object.fromEntries(PREVIEWED.map((name) => [name, (edit[name] as string | null) ?? '']));
}

/**
 * Edit state after a field was changed: the texts of the form come from the server, input that is not saved yet stays.
 * $names: names of fields that were changed, also in the unsaved mail.
 */
export function mergeEdit(stored: FormEdit, edit: FormEdit, next: FormEdit, names: Readonly<Record<string, string>>): FormEdit {
  const changes = formBody(stored, edit);
  for (const name of ['emailSubject', 'emailTemplate'] as const) {
    const text = changes[name];
    if (text !== undefined) {
      changes[name] = renamePlaceholders(text, names);
    }
  }

  return { ...next, ...changes, attributes: { ...next.attributes, ...changes.attributes } };
}

// Placeholders

export function placeholder(name: string): string {
  return `{sVars.${name}}`;
}

/** Names of the inputs of a field */
export function inputNames(field: Pick<ShopFormField, 'type' | 'name'>): string[] {
  return field.type === 'text2' ? field.name.split(';').filter((name) => name !== '') : [field.name];
}

export function renamePlaceholders(text: string, names: Readonly<Record<string, string>>): string {
  return text.replace(/\{sVars\.([^{}]+)\}/g, (found, name: string) => (Object.hasOwn(names, name) ? placeholder(names[name] ?? name) : found));
}

/** State after the server has renamed placeholders in the mail */
export function renamedMail(state: FormEdit, names: Readonly<Record<string, string>>): FormEdit {
  return { ...state, emailSubject: renamePlaceholders(state.emailSubject, names), emailTemplate: renamePlaceholders(state.emailTemplate, names) };
}

/** Old name => new name of each input that got another one */
export function changedNames(before: Pick<ShopFormField, 'type' | 'name'>, after: Pick<ShopFormField, 'type' | 'name'>): Record<string, string> {
  const next = inputNames(after);

  return Object.fromEntries(inputNames(before).map((name, index) => [name, next[index] ?? name] as const).filter(([name, renamed]) => name !== renamed));
}

/** Whether the mail contains the input of the field */
export function usesField(texts: readonly string[], field: Pick<ShopFormField, 'type' | 'name'>): boolean {
  return inputNames(field).some((name) => texts.some((text) => text.includes(placeholder(name))));
}

/** Label as plain text: it can contain HTML, e.g. a link. */
export function plainLabel(label: string): string {
  return label.replace(/<[^>]*>/g, '').replace(/&nbsp;/g, ' ').replace(/&quot;/g, '"').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;/g, '&').trim();
}

/** Label of the field in the lists of the backend, e.g. "Straße / Hausnummer" */
export function fieldTitle(field: Pick<ShopFormField, 'type' | 'name' | 'label'>): string {
  const label = plainLabel(field.label);

  return (field.type === 'text2' ? label.split(';').map((part) => part.trim()).join(' / ') : label) || field.name;
}

/** Placeholders for "insert variable", those of the fields first. */
export function variables(fields: readonly ShopFormField[], texts: { fields: string; general: string; shopName: string; dateTime: string; ip: string }): CodeVariable[] {
  return [
    ...fields.flatMap((field) => {
      const names = inputNames(field);
      const labels = plainLabel(field.label).split(';');

      return names.map((name, index) => ({ value: placeholder(name), label: (names.length > 1 ? labels[index]?.trim() : plainLabel(field.label)) || name, group: texts.fields }));
    }),
    { value: '{sShopname}', label: texts.shopName, group: texts.general },
    { value: '{sDateTime}', label: texts.dateTime, group: texts.general },
    { value: '{sIP}', label: texts.ip, group: texts.general },
  ];
}

/** Replaces the place a problem names by its suggestion, everywhere in the text. */
export function applySuggestion(text: string, problem: Pick<ShopFormMailProblem, 'text' | 'suggestion'>): string {
  return problem.suggestion === null ? text : text.split(problem.text).join(problem.suggestion);
}

// Fields

export interface FieldEdit {
  type: string;
  /** Second entry: second input of the type "text2" */
  names: [string, string];
  labels: [string, string];
  classes: [string, string];
  /** Preset, or the text a ticked checkbox sends */
  value: string;
  /** Answers of a selection, one per line */
  choices: string;
  note: string;
  errorMessage: string;
  required: boolean;
}

export type FieldBody = Partial<Record<'name' | 'label' | 'type' | 'class' | 'value' | 'note' | 'errorMessage', string> & { required: boolean }>;

export function hasChoices(type: string): boolean {
  return type === 'select' || type === 'radio';
}

/** The shop does not show a preset for two inputs. */
export function hasPreset(type: string): boolean {
  return !hasChoices(type) && type !== 'text2';
}

const pairOf = (text: string): [string, string] => {
  const at = text.indexOf(';');

  return at < 0 ? [text, ''] : [text.slice(0, at), text.slice(at + 1)];
};

export function fieldState(field: ShopFormField | null): FieldEdit {
  if (field === null) {
    return { type: 'text', names: ['', ''], labels: ['', ''], classes: ['', ''], value: '', choices: '', note: '', errorMessage: '', required: false };
  }
  const pair = field.type === 'text2';
  const split = (text: string): [string, string] => (pair ? pairOf(text) : [text, '']);

  return {
    type: field.type,
    names: split(field.name),
    labels: split(field.label),
    classes: split(field.class),
    value: hasChoices(field.type) ? '' : field.value,
    choices: hasChoices(field.type) ? field.value.split(';').join('\n') : '',
    note: field.note,
    errorMessage: field.errorMessage,
    required: field.required,
  };
}

/** Values as the API stores them */
function fieldValues(edit: FieldEdit): Required<FieldBody> {
  const pair = edit.type === 'text2';
  const join = (values: [string, string]): string => (pair ? `${values[0] ?? ''};${values[1] ?? ''}` : values[0] ?? '');
  const value = hasChoices(edit.type)
    ? (edit.choices ?? '').split('\n').map((choice) => choice.trim()).filter((choice) => choice !== '').join(';')
    : edit.value ?? '';

  return {
    name: join(edit.names),
    label: join(edit.labels),
    type: edit.type,
    class: edit.classes.every((name) => (name ?? '') === '') ? '' : join(edit.classes),
    value,
    note: edit.note ?? '',
    errorMessage: edit.errorMessage ?? '',
    required: edit.required,
  };
}

/** Changed values; for a new field all that are filled, so that the API adds its defaults. */
export function fieldBody(stored: ShopFormField | null, edit: FieldEdit): FieldBody {
  const values = fieldValues(edit);
  if (stored === null) {
    return Object.fromEntries(Object.entries(values).filter(([name, value]) => name === 'name' || name === 'label' || (value !== '' && value !== false)));
  }
  const before = fieldValues(fieldState(stored));

  return Object.fromEntries(Object.entries(values).filter(([name, value]) => value !== before[name as keyof FieldBody]));
}

/** A new type has other values: a class for two inputs, answers instead of a preset. */
export function changeType(edit: FieldEdit, type: string): FieldEdit {
  const next: FieldEdit = { ...edit, names: [...edit.names], labels: [...edit.labels], classes: [...edit.classes], type };
  if ((type === 'text2') !== (edit.type === 'text2')) {
    next.classes = ['', ''];
  }
  if (type === 'date' || edit.type === 'date' || edit.type === 'checkbox' || !hasPreset(type)) {
    next.value = '';
  }
  if (type === 'checkbox') {
    next.value = '1';
  }
  if (type === 'hidden') {
    next.required = false;
  }

  return next;
}

/** Technical name for a label, unique in the form, e.g. "Straße" => "strasse". */
export function proposedName(label: string, used: readonly string[]): string {
  const words = plainLabel(label).replace(/ä/gi, 'ae').replace(/ö/gi, 'oe').replace(/ü/gi, 'ue').replace(/ß/g, 'ss')
    .normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().split(/[^a-z0-9]+/).filter((word) => word !== '');
  const base = words.join('_').slice(0, 60).replace(/_+$/, '') || 'feld';
  const start = /^[a-z]/.test(base) && !RESERVED.includes(base) ? base : `feld_${base}`;
  const taken = new Set(used.map((name) => name.toLowerCase()));
  let name = start;
  for (let number = 2; taken.has(name); number++) {
    name = `${start}_${number}`;
  }

  return name;
}

/** Parameters of the page of the form, from Nuevo5\AdminApi\ShopForm\FieldInput::RESERVED, and names with a meaning */
const RESERVED: readonly string[] = ['action', 'controller', 'id', 'module', 'submit', 'success', ...FILLED_BY_SHOP];

/** Whether a text field probably asks for the mail address */
export function looksLikeEmail(edit: Pick<FieldEdit, 'type' | 'labels'>): boolean {
  return ['text', 'nourl'].includes(edit.type) && /\be-?mail\b|mail-?adress/i.test(edit.labels[0] ?? '');
}

// New form

export type Starter = 'contact' | 'empty';

interface StarterText {
  emailSubject: string;
  emailTemplate: string;
  text2: string;
  fields: FieldBody[];
}

/** What a new form begins with, in the language of the backend */
export function starter(kind: Starter, locale: string): StarterText {
  const german = locale.startsWith('de');
  if (kind === 'empty') {
    return {
      emailSubject: german ? 'Neue Nachricht über {sShopname}' : 'New message from {sShopname}',
      emailTemplate: german ? 'Gesendet am {sDateTime}' : 'Sent on {sDateTime}',
      text2: german ? '<p>Vielen Dank für die Nachricht.</p>' : '<p>Thank you for your message.</p>',
      fields: [],
    };
  }

  return german
    ? {
        emailSubject: 'Kontaktanfrage von {sVars.name}',
        emailTemplate: 'Kontaktanfrage über {sShopname}, gesendet am {sDateTime}\n\nName: {sVars.name}\nE-Mail: {sVars.email}\nTelefon: {sVars.telefon}\n\nNachricht:\n{sVars.nachricht}\n',
        text2: '<p>Vielen Dank für die Nachricht. Wir melden uns so schnell wie möglich.</p>',
        fields: [
          { name: 'name', label: 'Name', type: 'text', required: true },
          { name: 'email', label: 'E-Mail-Adresse', type: 'email', required: true, errorMessage: 'Bitte eine gültige E-Mail-Adresse eingeben.' },
          { name: 'telefon', label: 'Telefon', type: 'text' },
          { name: 'nachricht', label: 'Nachricht', type: 'textarea', required: true },
        ],
      }
    : {
        emailSubject: 'Contact request from {sVars.name}',
        emailTemplate: 'Contact request from {sShopname}, sent on {sDateTime}\n\nName: {sVars.name}\nMail: {sVars.email}\nPhone: {sVars.phone}\n\nMessage:\n{sVars.message}\n',
        text2: '<p>Thank you for your message. We will reply as soon as possible.</p>',
        fields: [
          { name: 'name', label: 'Name', type: 'text', required: true },
          { name: 'email', label: 'Mail address', type: 'email', required: true, errorMessage: 'Please enter a valid mail address.' },
          { name: 'phone', label: 'Phone', type: 'text' },
          { name: 'message', label: 'Message', type: 'textarea', required: true },
        ],
      };
}

/** Name of a copy, cut to the length the shop stores */
export function copyName(text: string): string {
  return text.slice(0, LIMITS.name);
}

/** Address of the form for texts and for the link of a shop page, as the classic module showed it */
export function formLink(id: number): string {
  return `shopware.php?sViewport=forms&sFid=${id}`;
}

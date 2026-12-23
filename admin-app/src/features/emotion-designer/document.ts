// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Between the Admin API and the designer: shopping world => state of the history, state => body of a request, fields and
// values of an element for its form (docs/backend/emotion-designer.md). Without Vue and DOM; the input is never changed.
import type { FieldError } from '../../api/client';
import type { Emotion, EmotionChange, EmotionComponent, EmotionComponentField, EmotionElementInput, EmotionFieldForm, EmotionSettings } from '../../api/types/emotions';
import { visibleFields } from '../../forms';
import type { ConfigField, FieldValue } from '../../api/types/common';
import type { EmotionPresetDraft } from '../../api/types/emotion-transfer';
import type { DesignerState, ElementData, SavedChanges } from './history';
import { baseFromDesktop, changedPlaces, normalize } from './layout';
import { type Alias, type ElementValue, type Layout, type ModeRules, type Rect, VIEWS } from './types';
import { changedRaw, editedValue, hasFormat, missingValues, readValue, sameValue, writeValue } from './values';

export type Components = ReadonlyMap<number, EmotionComponent>;
type RawValues = Readonly<Record<number, unknown>>;

export function openEmotion(emotion: Emotion, components: Components, rules: (mode: string) => ModeRules | null): DesignerState {
  const { mode, cols, rows, cellSpacing, cellHeight } = emotion.settings;

  return {
    layout: normalize({
      mode,
      rules: rules(mode) ?? undefined,
      cols,
      rows,
      elements: emotion.elements.map((element) => ({ key: `e${element.id}`, position: element.position, viewports: element.viewports, limits: components.get(element.componentId)?.limits })),
    }),
    cellSpacing,
    cellHeight,
    elements: Object.fromEntries(emotion.elements.map((element): [string, ElementData] => [`e${element.id}`, {
      id: element.id,
      componentId: element.componentId,
      xType: element.xType ?? '',
      cssClass: element.cssClass,
      values: Object.fromEntries(element.values.map(({ fieldId, value }) => [fieldId, value])),
      copyOf: null,
    }])),
  };
}

/** Content of a preset as new elements; fields the preset does not name get their preset of the element. */
export function presetState(draft: EmotionPresetDraft, before: DesignerState, components: Components, rules: (mode: string) => ModeRules | null, nextKey: () => string): DesignerState {
  const mode = draft.settings.mode ?? before.layout.mode;
  const elements = draft.elements.map((element) => ({ ...element, key: nextKey() }));

  return {
    layout: normalize({
      mode,
      rules: rules(mode) ?? undefined,
      cols: draft.settings.cols ?? before.layout.cols,
      rows: draft.settings.rows ?? before.layout.rows,
      elements: elements.map(({ key, position, viewports, componentId }) => ({ key, position, viewports, limits: components.get(componentId)?.limits })),
    }),
    cellSpacing: draft.settings.cellSpacing ?? before.cellSpacing,
    cellHeight: draft.settings.cellHeight ?? before.cellHeight,
    elements: Object.fromEntries(elements.map(({ key, componentId, xType, cssClass, values }): [string, ElementData] => {
      const component = components.get(componentId);
      const fields = component === undefined ? [] : fieldsOf(component);
      const all: Record<number, unknown> = component === undefined ? {} : { ...newElement(component).values };
      for (const { fieldId, value } of values) {
        // radio buttons: only the field of the chosen one
        fields.find(({ ids }) => ids.includes(fieldId))?.ids.forEach((id) => delete all[id]);
        all[fieldId] = value;
      }
      return [key, { id: null, componentId, xType, cssClass, values: all, copyOf: null }];
    })),
  };
}

// Fields and values of an element

/** Field with all IDs its value may be stored under: radio buttons have one per choice. */
export type DesignerField = EmotionComponentField & { ids: readonly number[] };

/** One entry per name; the first radio button describes its group. */
export function fieldsOf(component: EmotionComponent): DesignerField[] {
  return component.fields
    .filter((field) => field.reason !== 'radio_group')
    .map((field) => ({ ...field, ids: component.fields.filter((other) => other === field || (other.reason === 'radio_group' && other.name === field.name)).map((other) => other.id) }));
}

/** Stored value; null if there is none. */
export function rawOf(field: DesignerField, values: RawValues): unknown {
  return values[field.ids.filter((id) => id in values).at(-1) ?? field.id] ?? null;
}

export interface FormValues {
  values: Record<string, ElementValue>;
  /** Raw values that cannot be edited, by field name */
  unreadable: Record<string, unknown>;
}

export function formValues(fields: readonly DesignerField[], raw: RawValues): FormValues {
  const result: FormValues = { values: {}, unreadable: {} };
  for (const field of fields) {
    const value = readValue(field, rawOf(field, raw));
    if (value.readable) {
      result.values[field.name] = value.value;
    } else {
      result.unreadable[field.name] = value.raw;
    }
  }
  return result;
}

/** For conditions and missing values: a value that cannot be read counts as its text. */
function withRawTexts({ values, unreadable }: FormValues): Record<string, ElementValue> {
  return { ...values, ...Object.fromEntries(Object.entries(unreadable).map(([name, raw]) => [name, rawText(raw)])) };
}

export function rawText(raw: unknown): string {
  return typeof raw === 'string' ? raw : raw === null || raw === undefined ? '' : JSON.stringify(raw);
}

function forms(fields: readonly DesignerField[]): EmotionFieldForm[] {
  return fields.flatMap(({ form }) => (form === null ? [] : [form]));
}

/** Names of the required fields without a value. */
export function missingFields(fields: readonly DesignerField[], raw: RawValues): string[] {
  return missingValues(forms(fields), withRawTexts(formValues(fields, raw)));
}

/** Names of the fields that apply to the other values, also of those without a form. */
export function shownFields(fields: readonly DesignerField[], raw: RawValues): Set<string> {
  const described = forms(fields).filter((form) => form.hidden !== true);
  // conditions compare simple values only, so lists of rows do no harm here
  const shown = visibleFields(described as unknown as ConfigField[], withRawTexts(formValues(fields, raw)) as Record<string, FieldValue>);

  return new Set([...shown.map((field) => field.name), ...fields.filter((field) => field.form === null).map((field) => field.name)]);
}

/** Value as the control delivers it: numbers come as text. */
function fromControl(form: EmotionFieldForm | null, value: ElementValue): ElementValue {
  if ((form?.type === 'integer' || form?.type === 'float') && typeof value === 'string') {
    const number = Number(value);
    return value.trim() === '' ? null : Number.isFinite(number) ? number : value;
  }
  return value;
}

/**
 * Element after an input in its form; the same object if nothing changed. $saved: values of the server, null for new
 * elements. If the form shows the saved value again, its spelling comes back.
 */
export function withValue(field: DesignerField, element: ElementData, saved: RawValues | null, input: ElementValue): ElementData {
  const value = fromControl(field.form, input);
  const current = rawOf(field, element.values);
  if (sameValue(editedValue(field, current, value), current)) {
    return element;
  }
  const values: Record<number, unknown> = { ...element.values };
  field.ids.forEach((id) => delete values[id]);
  const before = saved === null ? null : rawOf(field, saved);
  if (saved !== null && sameValue(editedValue(field, before, value), before)) {
    field.ids.filter((id) => id in saved).forEach((id) => { values[id] = saved[id]; });
  } else {
    values[optionField(field, value) ?? field.ids.find((id) => id in element.values) ?? field.id] = writeValue(field, value);
  }
  return { ...element, values };
}

/** Radio buttons: the field of the chosen button. */
function optionField(field: DesignerField, value: ElementValue): number | undefined {
  return field.form?.options?.find((option) => option.value === value)?.fieldId;
}

/** Fields the user cannot fill: without a form, which own forms do not get either, or a list whose own form is not there. */
function isEditable(field: DesignerField, ownForm: boolean): boolean {
  return field.form !== null && (ownForm || field.form.type !== 'json');
}

/** Records of a field with the type the other values decide, e.g. the chosen content type; null: not known. */
export function entityOf(form: EmotionFieldForm, fields: readonly DesignerField[], values: Readonly<Record<string, ElementValue>>): EmotionFieldForm['entity'] | null {
  if (form.entity === undefined || form.entityTypeFrom === undefined) {
    return form.entity ?? null;
  }
  const source = fields.find((field) => field.name === form.entityTypeFrom)?.form;
  const type = source?.options?.find((option) => option.value === values[form.entityTypeFrom ?? ''])?.entityType;
  return type === undefined ? null : { ...form.entity, type };
}

/** Entries that are stored although nobody knows their type any more, e.g. because the content type is gone. */
export function hasOrphans(field: DesignerField, fields: readonly DesignerField[], values: Readonly<Record<string, ElementValue>>): boolean {
  const value = values[field.name] ?? null;
  return field.form?.type === 'entity' && value !== null && !(Array.isArray(value) && value.length === 0) && entityOf(field.form, fields, values) === null;
}

/**
 * Why an element of this kind cannot be added: "plugin" is not active; "field": a required field can only be filled in
 * the classic module. null: it can.
 */
export function addProblem(component: EmotionComponent, ownForm: boolean): 'plugin' | 'field' | null {
  if (component.plugin !== null && !component.plugin.active) {
    return 'plugin';
  }
  const fields = fieldsOf(component);
  const missing = missingFields(fields, newElement(component).values);

  return fields.some((field) => !isEditable(field, ownForm) && (field.form === null ? field.required : missing.includes(field.name))) ? 'field' : null;
}

/** New element with a value for every field: a translation only shows up in the shop if there is one. */
export function newElement(component: EmotionComponent): ElementData {
  const values = Object.fromEntries(fieldsOf(component).map((field): [number, unknown] => {
    if (field.form === null) {
      return [field.id, field.valueType.toLowerCase() === 'json' ? [] : field.defaultValue];
    }
    return [optionField(field, field.form.default) ?? field.id, writeValue(field, field.form.default ?? null)];
  }));

  return { id: null, componentId: component.id, xType: component.xType, cssClass: null, values, copyOf: null };
}

// What an element shows in the grid

export interface ShortText {
  text: string;
  /** Stored path of a picture */
  mediaPath: string | null;
  /** Record whose name is the text, if there is no other */
  record: { type: string; key: 'id' | 'number'; value: number | string } | null;
}

/** Text of HTML for a label. Nothing is rendered: the result is shown as text. */
export function plainText(html: string): string {
  return html.replace(/<(style|script)\b[^>]*>[\s\S]*?<\/\1>/gi, ' ').replace(/<[^>]*>/g, ' ').replace(/&nbsp;/g, ' ').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&quot;/g, '"').replace(/&amp;/g, '&')
    .replace(/\s+/g, ' ').trim();
}

/** For elements without a summary of their own (registry.ts): title, else text, else the chosen record or address. */
export function shortText(fields: readonly DesignerField[], raw: RawValues): ShortText {
  const { values } = formValues(fields, raw);
  const shown = shownFields(fields, raw);
  const filled = forms(fields).filter((form) => shown.has(form.name) && values[form.name] !== null && values[form.name] !== '' && values[form.name] !== undefined);
  const textOf = (accept: (form: EmotionFieldForm) => boolean): string => filled.filter(accept).map((form) => plainText(String(values[form.name]))).find((text) => text !== '') ?? '';
  const isTitle = (form: EmotionFieldForm): boolean => form.type === 'text' && form.format === undefined && !/link|url/i.test(form.name);
  const text = textOf(isTitle) || textOf((form) => form.type === 'html');
  const entity = filled.find((form) => form.type === 'entity' && form.entity !== undefined && form.entityTypeFrom === undefined);
  const first = entity === undefined ? null : [values[entity.name]].flat()[0];
  const record = entity?.entity !== undefined && (typeof first === 'number' || typeof first === 'string') ? { type: entity.entity.type, key: entity.entity.key, value: first } : null;
  const media = filled.filter((form) => form.type === 'media').map((form) => [values[form.name]].flat()[0]).find((path) => typeof path === 'string');
  const rows = filled.filter((form) => form.type === 'json').flatMap((form) => [values[form.name]].flat() as unknown[]);
  const rowPath = rows.map((row) => (typeof row === 'object' && row !== null ? (row as Record<string, unknown>).path : null)).find((path) => typeof path === 'string');

  return {
    text: (text || (record === null ? textOf((form) => form.type === 'text') : '')).slice(0, 80),
    mediaPath: (media ?? rowPath ?? null) as string | null,
    record: text === '' ? record : null,
  };
}

// Saving

/** Rule of the server; an old class that breaks it stays until it is changed. */
export function isCssClass(value: string): boolean {
  return value.length <= 255 && /^[A-Za-z0-9-_ ]*$/.test(value) && value.split(' ').every((name) => !/^[0-9_-]/.test(name));
}

function gridSettings({ layout, cellSpacing, cellHeight }: DesignerState): Pick<EmotionSettings, 'mode' | 'cols' | 'rows' | 'cellSpacing' | 'cellHeight'> {
  return { mode: layout.mode, cols: layout.cols, rows: layout.rows, cellSpacing, cellHeight };
}

/** Elements that get their base position with this saving. */
function withBase(state: DesignerState): Layout {
  const isNew = state.layout.elements.filter(({ key }) => state.elements[key]?.id === null).map(({ key }) => key);

  return isNew.length === 0 ? state.layout : baseFromDesktop(state.layout, isNew);
}

export interface PreparedChange {
  body: EmotionChange;
  /** Key of the element at each index of the body, for the errors of the answer */
  keys: string[];
  /** State that is on the server after saving */
  sent: DesignerState;
  placesSent: boolean;
  /** Something differs from the saved state */
  changed: boolean;
}

/**
 * Body of a request: all elements, but only the values and places that changed. $everything is for overwriting the
 * change of someone else: then the whole own state counts. $storedRows: rows of the server, which may be fewer than the
 * grid shows.
 */
export function prepareChange(saved: DesignerState, current: DesignerState, storedRows: number, components: Components, everything = false): PreparedChange {
  const layout = withBase(current);
  const places = new Set(everything ? layout.elements.map(({ key }) => key) : changedPlaces(saved.layout, layout));
  const before = gridSettings(saved);
  const settings = Object.fromEntries(Object.entries(gridSettings({ ...current, layout })).filter(([name, value]) => everything || value !== before[name as keyof typeof before])) as Partial<EmotionSettings>;
  if (places.size > 0 && layout.rows > storedRows) {
    settings.rows = layout.rows;
  }
  let changed = Object.keys(settings).length > 0 || places.size > 0 || saved.layout.elements.length !== layout.elements.length;
  const elements = layout.elements.map(({ key, base, views }): EmotionElementInput => {
    const element = dataOf(current, key);
    const old = element.id === null ? undefined : saved.elements[key];
    const values = changedRaw(everything ? null : old?.values ?? null, sendable(element, components.get(element.componentId)));
    changed ||= old === undefined || values.length > 0 || old.cssClass !== element.cssClass;

    return {
      id: element.id,
      ...(element.id === null ? { key } : {}),
      ...(element.id === null && element.copyOf !== null ? { copyOf: element.copyOf } : {}),
      componentId: element.componentId,
      cssClass: element.cssClass,
      position: { ...base },
      ...(places.has(key) ? { viewports: { xs: { ...views.xs }, s: { ...views.s }, m: { ...views.m }, l: { ...views.l }, xl: { ...views.xl } } } : {}),
      values,
    };
  });

  return {
    body: { ...(Object.keys(settings).length > 0 ? { settings } : {}), elements },
    keys: layout.elements.map(({ key }) => key),
    sent: { ...current, layout },
    placesSent: places.size > 0,
    changed,
  };
}

/** A new element gets the preset of the server for fields without a form: it refuses every other value there. */
function sendable({ id, copyOf, values }: ElementData, component: EmotionComponent | undefined): RawValues {
  if (id !== null || copyOf !== null || component === undefined) {
    return values;
  }
  const locked = new Set(component.fields.filter(({ form }) => form === null).map((field) => field.id));

  return Object.fromEntries(Object.entries(values).filter(([fieldId]) => !locked.has(Number(fieldId))));
}

export function dataOf(state: DesignerState, key: string): ElementData {
  const element = state.elements[key];
  if (element === undefined) {
    throw new Error(`Unknown element "${key}"`);
  }
  return element;
}

/** What saving did, for afterSaving() of the history. */
export function savedChanges(saved: DesignerState, { sent, placesSent }: PreparedChange, created: Readonly<Record<string, number>>): SavedChanges {
  const ids = new Set(sent.layout.elements.map(({ key }) => sent.elements[key]?.id));

  return {
    created: Object.fromEntries(sent.layout.elements.flatMap(({ key, base }): Array<[string, { id: number; base: Rect }]> => (created[key] === undefined ? [] : [[key, { id: created[key], base }]]))),
    deleted: saved.layout.elements.flatMap(({ key }) => {
      const id = saved.elements[key]?.id ?? null;
      return id === null || ids.has(id) ? [] : [id];
    }),
    placesSent,
  };
}

/** What a copy leaves out because the server refuses it in a new shopping world */
export interface LeftOut {
  elements: readonly string[];
  attributes: readonly string[];
  settings: ReadonlyArray<keyof EmotionSettings>;
  autofill: boolean;
}

/** The whole state as a new, inactive shopping world: only new elements, so without translations and unknown values. */
export function copyBody(emotion: Emotion, all: DesignerState, name: string, components: Components, without: LeftOut = { elements: [], attributes: [], settings: [], autofill: false }): { settings: Partial<EmotionSettings>; autofill?: Emotion['autofill']; attributes: Emotion['attributes']; elements: EmotionElementInput[] } {
  const state = { ...all, layout: { ...all.layout, elements: all.layout.elements.filter(({ key }) => !without.elements.includes(key)) } };
  const elements = Object.fromEntries(Object.entries(state.elements).map(([key, element]) => [key, { ...element, id: null, copyOf: null }]));
  const { body } = prepareChange(state, { ...state, elements }, state.layout.rows, components, true);

  return {
    settings: Object.fromEntries(Object.entries({ ...emotion.settings, ...gridSettings(state), name: name.slice(0, 255), active: false }).filter(([setting]) => !without.settings.includes(setting as keyof EmotionSettings))) as Partial<EmotionSettings>,
    ...(emotion.autofill === null || without.autofill ? {} : { autofill: emotion.autofill }),
    attributes: Object.fromEntries(Object.entries(emotion.attributes).filter(([field, value]) => value !== null && value !== '' && !without.attributes.includes(field))),
    // existing elements keep their base position: it is the order for screen readers
    elements: body.elements.map((element, index) => ({ ...element, position: { ...(state.elements[element.key ?? '']?.id === null ? element.position : state.layout.elements[index]?.base ?? element.position) } })),
  };
}

/** Mistake the page can lead to. */
export interface ElementProblem {
  /** null: not about an element */
  key: string | null;
  /** Name of the field, "cssClass", "place"; null: the element itself */
  field: string | null;
  code: string;
  /** View of a refused place */
  view?: Alias;
}

/** Errors of the answer 422; "elements.3.values.file" names the index in the body, "….bannerMapping.0.link" a place in a list. */
export function elementProblems(errors: readonly FieldError[], keys: readonly string[]): ElementProblem[] {
  const found = errors.map(({ field, code }): ElementProblem => {
    const [, index, part, name] = /^elements\.(\d+)(?:\.([A-Za-z]+)(?:\.(.+))?)?$/.exec(field) ?? [];
    const key = index === undefined ? undefined : keys[Number(index)];
    if (key === undefined) {
      return { key: null, field, code };
    }
    const view = part === 'viewports' ? VIEWS.find((entry) => entry === name) : undefined;
    return { key, ...(view === undefined ? {} : { view }), field: part === 'values' ? name?.split('.')[0] ?? null : part === 'viewports' || part === 'position' ? 'place' : part === 'id' ? null : part ?? null, code };
  });

  return found.filter((problem, index) => found.findIndex((other) => other.key === problem.key && other.field === problem.field) === index);
}

/**
 * What the server would refuse: required fields without a value and classes, of new elements and where something changed.
 * Old elements with a gap can still be saved.
 */
export function findProblems(saved: DesignerState, current: DesignerState, components: Components, validate: (xType: string, values: Record<string, ElementValue>, saved: Record<string, ElementValue> | null) => Record<string, string>): ElementProblem[] {
  return current.layout.elements.flatMap(({ key }): ElementProblem[] => {
    const element = dataOf(current, key);
    const old = element.id === null ? undefined : saved.elements[key];
    const component = components.get(element.componentId);
    if (element === old || component === undefined) {
      return [];
    }
    const fields = fieldsOf(component);
    const known = old === undefined ? [] : missingFields(fields, old.values);
    const missing = missingFields(fields, element.values).filter((name) => !known.includes(name));
    // What is stored may stay, even if it would be refused today; the server compares a copy with its source
    const before = old ?? (element.copyOf === null ? undefined : Object.values(saved.elements).find(({ id }) => id === element.copyOf));
    const own = sameValue(old?.values, element.values) ? {} : validate(element.xType, formValues(fields, element.values).values, before === undefined ? null : formValues(fields, before.values).values);
    const wrong = fields.filter((field) => {
      const raw = rawOf(field, element.values);
      return !hasFormat(field.form?.format, raw) && !(before !== undefined && sameValue(raw, rawOf(field, before.values)));
    }).map(({ name }) => name).filter((name) => !missing.includes(name));

    return [
      ...missing.map((field) => ({ key, field, code: 'required' })),
      ...wrong.map((field) => ({ key, field, code: 'format' })),
      ...Object.entries(own).filter(([field]) => !missing.includes(field) && !wrong.includes(field)).map(([field, code]) => ({ key, field, code })),
      ...(element.cssClass !== (old?.cssClass ?? null) && !isCssClass(element.cssClass ?? '') ? [{ key, field: 'cssClass', code: 'format' }] : []),
    ];
  });
}

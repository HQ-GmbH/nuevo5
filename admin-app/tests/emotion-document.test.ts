// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Shopping world of the API <=> state of the designer. fixtures/shared/emotion-components.json holds the element kinds of
// the core as GET /v1/emotions/components describes them, emotion.json is the detail the tests of the server use.
import { describe, expect, it } from 'vitest';
import type { Emotion, EmotionComponent } from '../src/api/types/emotions';
import {
  addProblem, copyBody, dataOf, elementProblems, entityOf, fieldsOf, findProblems, formValues, hasOrphans, isCssClass, missingFields, newElement, openEmotion, prepareChange, rawOf, savedChanges, shortText, shownFields, withValue,
} from '../src/features/emotion-designer/document';
import { afterSaving, type DesignerState } from '../src/features/emotion-designer/history';
import { CORE_MODES, duplicate, move, remove, type NewElement, add } from '../src/features/emotion-designer/layout';
import { libraryItems } from '../src/features/emotion-designer/library';
import type { Layout, Result } from '../src/features/emotion-designer/types';
import detail from './fixtures/shared/emotion.json';
import core from './fixtures/shared/emotion-components.json';

const EMOTION = detail as unknown as Emotion;
const CORE = core as unknown as EmotionComponent[];
const COMPONENTS = new Map(CORE.map((component) => [component.id, component]));
const open = (): DesignerState => openEmotion(EMOTION, COMPONENTS, (mode) => CORE_MODES[mode] ?? null);
const STORED_ROWS = EMOTION.settings.rows;

function kind(name: string): EmotionComponent {
  const component = CORE.find((entry) => entry.xType === `emotion-components-${name}`);
  if (component === undefined) {
    throw new Error(name);
  }
  return component;
}

function laidOut(result: Result): Layout {
  if (!result.ok) {
    throw new Error(result.problem);
  }
  return result.layout;
}
const field = (component: EmotionComponent, name: string) => fieldsOf(component).find((entry) => entry.name === name)!;

describe('opening and saving', () => {
  it('sends no value and no place if nothing changed', () => {
    const state = open();
    const { body, changed, placesSent } = prepareChange(state, state, STORED_ROWS, COMPONENTS);
    expect([changed, placesSent, body.settings]).toEqual([false, false, undefined]);
    expect(body.elements.map(({ id }) => id)).toEqual(EMOTION.elements.map(({ id }) => id));
    body.elements.forEach((element, index) => {
      const stored = EMOTION.elements[index]!;
      expect(element).toEqual({ id: stored.id, componentId: stored.componentId, cssClass: stored.cssClass, position: stored.position, values: [] });
    });
  });

  it('sends all views of every element with missing views as soon as one place changes', () => {
    const state = open();
    const layout = laidOut(move(state.layout, 'e101', ['xl'], { row: 21, col: 1 }));
    const { body, placesSent } = prepareChange(state, { ...state, layout }, STORED_ROWS, COMPONENTS);
    expect(placesSent).toBe(true);
    const sent = body.elements.filter((element) => element.viewports !== undefined).map(({ id }) => id);
    expect(sent).toContain(101);
    // 105 is stored for the desktop only
    expect(sent).toContain(105);
    expect(Object.keys(body.elements.find(({ id }) => id === 101)?.viewports ?? {})).toEqual(['xs', 's', 'm', 'l', 'xl']);
    // the reading order does not follow by itself
    expect(body.elements[0]?.position).toEqual(EMOTION.elements[0]?.position);
    expect(body.settings).toEqual({ rows: layout.rows });
  });

  it('gives a new element its base position and all its values', () => {
    const state = open();
    const banner = kind('banner');
    const entry: NewElement = { key: 'n1', limits: banner.limits };
    const layout = laidOut(add(state.layout, entry, ['xl', 'l']));
    const next = { ...state, layout, elements: { ...state.elements, n1: newElement(banner) } };
    const prepared = prepareChange(state, next, STORED_ROWS, COMPONENTS);
    const sent = prepared.body.elements.at(-1)!;
    const { visible: _visible, ...place } = layout.elements.at(-1)!.views.xl;
    expect(sent).toMatchObject({ id: null, key: 'n1', componentId: 3, position: place });
    expect(sent.values).toHaveLength(banner.fields.length);
    expect(sent.values).toContainEqual({ fieldId: 7, value: [] });
    expect(prepared.keys.at(-1)).toBe('n1');

    const changes = savedChanges(state, prepared, { n1: 200 });
    const after = afterSaving(prepared.sent, changes);
    expect(after.elements.n1?.id).toBe(200);
    expect(prepareChange(after, after, layout.rows, COMPONENTS).changed).toBe(false);
  });

  it('names deleted elements, and copies with their source', () => {
    const state = open();
    const without = { ...state, layout: laidOut(remove(state.layout, 'e102')) };
    const gone = prepareChange(state, without, STORED_ROWS, COMPONENTS);
    expect(gone.changed).toBe(true);
    expect(savedChanges(state, gone, {}).deleted).toEqual([102]);

    const source = dataOf(state, 'e102');
    const copied = { ...state, layout: laidOut(duplicate(state.layout, 'e102', 'n1')), elements: { ...state.elements, n1: { ...source, id: null, copyOf: 102 } } };
    expect(prepareChange(state, copied, STORED_ROWS, COMPONENTS).body.elements.at(-1)).toMatchObject({ id: null, key: 'n1', copyOf: 102 });
  });

  it('sends the whole own state when it overwrites the change of someone else', () => {
    const state = open();
    const { body } = prepareChange(state, state, STORED_ROWS, COMPONENTS, true);
    expect(body.settings).toEqual({ mode: 'fluid', cols: 4, rows: state.layout.rows, cellSpacing: 10, cellHeight: 185 });
    expect(body.elements.every((element) => element.viewports !== undefined)).toBe(true);
    expect(body.elements.map(({ values }) => values.length)).toEqual(EMOTION.elements.map(({ values }) => values.length));
  });

  it('makes a copy inactive, with new elements in the same reading order', () => {
    const state = open();
    const copy = copyBody(EMOTION, state, 'Copy', COMPONENTS);
    expect(copy.settings).toMatchObject({ name: 'Copy', active: false, categoryIds: EMOTION.settings.categoryIds });
    expect(copy.elements.every(({ id, copyOf }) => id === null && copyOf === undefined)).toBe(true);
    expect(copy.elements.map(({ position }) => position)).toEqual(EMOTION.elements.map(({ position }) => position));
    expect(state.elements.e101?.id).toBe(101);
  });

  it('leaves values without a form to the server in new elements, and to the source in copies', () => {
    const banner = kind('banner');
    const [first, ...others] = banner.fields;
    const locked = new Map(COMPONENTS).set(banner.id, { ...banner, fields: [{ ...first!, form: null }, ...others] });
    const state = open();
    const fieldIds = (elements: Array<{ values: Array<{ fieldId: number }> }>): number[] => elements[0]!.values.map(({ fieldId }) => fieldId).sort((a, b) => a - b);
    const stored = fieldIds(EMOTION.elements);
    expect(stored).toContain(first!.id);
    expect(fieldIds(copyBody(EMOTION, state, 'Copy', locked).elements)).toEqual(stored.filter((id) => id !== first!.id));
    expect(fieldIds(prepareChange(state, state, STORED_ROWS, locked, true).body.elements)).toEqual(stored);
  });
});

describe('values', () => {
  const youtube = kind('youtube');

  it('gives the stored spelling back when the form shows the stored value again', () => {
    const video = kind('html-video');
    const scale = field(video, 'scale');
    const saved = { ...newElement(video), id: 5, values: { ...newElement(video).values, 73: '1.0' } };
    const changed = withValue(scale, saved, saved.values, '1.5');
    expect(changed.values[73]).toBe('1.5');
    expect(withValue(scale, changed, saved.values, '1').values[73]).toBe('1.0');
    // the same number in another spelling is no change
    expect(withValue(scale, saved, saved.values, '1')).toBe(saved);
  });

  it('does not add a row for a value that is not stored and still empty', () => {
    const element = { ...newElement(youtube), id: 5, values: { 22: 'abc' } };
    expect(withValue(field(youtube, 'video_start'), element, element.values, '')).toBe(element);
    expect(withValue(field(youtube, 'video_hd'), element, element.values, false)).toBe(element);
  });

  it('keeps what it cannot read and does not call it missing', () => {
    const slider = kind('banner-slider');
    const state = open();
    const values = state.elements.e103!.values;
    const { unreadable } = formValues(fieldsOf(slider), values);
    expect(unreadable).toEqual({ banner_slider_arrows: 'false' });
    expect(missingFields(fieldsOf(slider), values)).not.toContain('banner_slider_arrows');
    // replaced on request
    const arrows = field(slider, 'banner_slider_arrows');
    expect(rawOf(arrows, withValue(arrows, state.elements.e103!, values, false).values)).toBe('');
  });

  it('stores a radio button under the field of the chosen one', () => {
    const radio = (id: number, reason: 'radio_group' | null): object => ({
      id, name: 'size', xType: 'radio', valueType: '', label: 'Size', defaultValue: '', required: false, translatable: false, reason,
      form: reason === null ? { name: 'size', type: 'select', label: 'Size', help: null, required: false, scope: 'record', default: null, readOnly: false, options: [{ value: 's', label: 'S', fieldId: 1 }, { value: 'l', label: 'L', fieldId: 2 }] } : null,
    });
    const component = { ...youtube, plugin: { name: 'Example', label: 'Example', active: true }, fields: [radio(1, null), radio(2, 'radio_group')] } as unknown as EmotionComponent;
    const [group, ...rest] = fieldsOf(component);
    expect(rest).toEqual([]);
    const element = { ...newElement(component), id: 9, values: { 1: 's' } };
    expect(withValue(group!, element, element.values, 'l').values).toEqual({ 2: 'l' });
    expect(rawOf(group!, { 2: 'l' })).toBe('l');
  });

  it('shows and requires only fields that apply', () => {
    const article = kind('article');
    const values = { ...newElement(article).values, 8: 'selected_article' };
    expect([...shownFields(fieldsOf(article), values)]).toContain('article');
    expect([...shownFields(fieldsOf(article), values)]).not.toContain('variant');
    expect(missingFields(fieldsOf(article), values)).toEqual(['article']);
  });
});

describe('kinds of elements', () => {
  it('offers only what can be filled in', () => {
    // slides are required and have no form yet
    expect(CORE.filter((component) => addProblem(component, false) !== null).map(({ xType }) => xType)).toEqual(['emotion-components-banner-slider']);
    expect(addProblem(kind('banner-slider'), true)).toBeNull();
    expect(addProblem({ ...kind('banner'), plugin: { name: 'Example', label: 'Example', active: false } }, false)).toBe('plugin');
    // an own form does not get fields without a description, e.g. of a plugin
    const unknown = { ...kind('banner').fields[0]!, id: 9001, name: 'unknown', required: true, form: null, reason: 'unknown_type' as const };
    expect(addProblem({ ...kind('blog'), fields: [...kind('blog').fields, unknown] }, true)).toBe('field');
    expect(addProblem({ ...kind('blog'), fields: [...kind('blog').fields, { ...unknown, required: false }] }, true)).toBeNull();
  });

  it('finds entries whose content type is gone', () => {
    const fields = fieldsOf(kind('content-type'));
    const ids = field(kind('content-type'), 'ids');
    const orphans = (contentType: string, stored: string): boolean => hasOrphans(ids, fields, formValues(fields, { 1003: contentType, 1004: stored, 1005: '2' }).values);
    expect([orphans('gone', '|7|8|'), orphans('', '|7|'), orphans('gone', ''), orphans('store_event', '|7|')]).toEqual([true, true, false, false]);
    expect(entityOf(ids.form!, fields, { content_type: 'store_event' })?.type).toBe('content-type-store-event');
    // the type of other records is fixed
    const teaser = fieldsOf(kind('category-teaser'));
    expect(hasOrphans(field(kind('category-teaser'), 'category_selection'), teaser, { category_selection: 987654 })).toBe(false);
  });

  it('lists the core first', () => {
    const plugin = { ...kind('banner'), id: 99, xType: 'emotion-components-example', name: 'A', plugin: { name: 'Example', label: 'Example', active: true } };
    const items = libraryItems([plugin, ...CORE], () => null, (name) => `${name} (Plugin)`, 'de');
    expect(items[0]?.component.xType).toBe('emotion-components-banner');
    expect(items.at(-1)?.name).toBe('A (Plugin)');
  });

  it('describes an element with text only', () => {
    const text = kind('html-element');
    const base = newElement(text).values;
    expect(shortText(fieldsOf(text), { ...base, 4: '<script>alert(1)</script><p>Hello &amp; <b>welcome</b></p>' }).text).toBe('Hello & welcome');
    expect(shortText(fieldsOf(text), { ...base, 4: '<p>Text</p>', 6: 'Title' }).text).toBe('Title');
    const blog = kind('blog');
    expect(shortText(fieldsOf(blog), { ...newElement(blog).values, 68: '7' }).record).toEqual({ type: 'category', key: 'id', value: 7 });
    const state = open();
    expect(shortText(fieldsOf(kind('banner')), state.elements.e101!.values).mediaPath).toBe('media/image/example-start.jpg');
  });
});

describe('mistakes', () => {
  it('finds missing fields of new elements, not the gaps of old ones', () => {
    const state = open();
    const banner = kind('banner');
    const none = (): Record<string, string> => ({});
    expect(findProblems(state, state, COMPONENTS, none)).toEqual([]);
    const next = { ...state, layout: laidOut(add(state.layout, { key: 'n1' }, ['xl'])), elements: { ...state.elements, n1: { ...newElement(banner), cssClass: '1a' } } };
    expect(findProblems(state, next, COMPONENTS, none)).toEqual([{ key: 'n1', field: 'file', code: 'required' }, { key: 'n1', field: 'cssClass', code: 'format' }]);
    const emptied = { ...state, elements: { ...state.elements, e101: withValue(field(banner, 'file'), state.elements.e101!, state.elements.e101!.values, null) } };
    expect(findProblems(state, emptied, COMPONENTS, none)).toEqual([{ key: 'e101', field: 'file', code: 'required' }]);
  });

  it('assigns the errors of the server', () => {
    expect(elementProblems([
      { field: 'elements.1.values.file', code: 'required' },
      { field: 'elements.1.values.bannerMapping.0.link', code: 'format' },
      { field: 'elements.0.viewports.xl', code: 'overlap' },
      { field: 'elements.0.viewports.l', code: 'overlap' },
      { field: 'elements.0.id', code: 'unknown' },
      { field: 'settings.cols', code: 'max' },
    ], ['e1', 'n1'])).toEqual([
      { key: 'n1', field: 'file', code: 'required' },
      { key: 'n1', field: 'bannerMapping', code: 'format' },
      { key: 'e1', view: 'xl', field: 'place', code: 'overlap' },
      { key: 'e1', field: null, code: 'unknown' },
      { key: null, field: 'settings.cols', code: 'max' },
    ]);
  });

  it('knows the rule for classes', () => {
    expect(['', 'a', 'a-1 b_2'].every(isCssClass)).toBe(true);
    expect(['1a', '-a', 'a.b', 'a"b', 'a'.repeat(256)].some(isCssClass)).toBe(false);
  });
});

// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Management of the content types: names, fields of the shop, what is sent, preview of the form, icons, texts.
import { describe, expect, it } from 'vitest';
import { ref } from 'vue';
import type { ContentTypeFieldKind, ContentTypeImpact, ContentTypeOptions } from '../src/api/types/content-types';
import {
  editField, type EditField, emptyField, emptyType, fieldBody, freeName, kindOf, nameError, needsQuestion, previewField, suggestedViews, suits,
} from '../src/features/content-types/contentTypes';
import texts from '../src/features/content-types/i18n';
import { isKnownIcon, MENU_ICONS, menuIcon, OTHER_ICON, useIconChoice } from '../src/features/content-types/menuIcons';

const kind = (name: string, part: Partial<ContentTypeFieldKind> = {}): ContentTypeFieldKind => ({ name, kind: 'text', target: null, contentType: null, contentTypeLabel: null, multiple: false, ...part });
const options: ContentTypeOptions = {
  fieldTypes: [
    kind('text'), kind('nourl'), kind('textarea', { kind: 'long' }), kind('tinymce', { kind: 'html' }), kind('aceeditor', { kind: 'code' }), kind('integer', { kind: 'integer' }),
    kind('checkbox', { kind: 'boolean' }), kind('date', { kind: 'date' }), kind('combobox', { kind: 'choice' }), kind('media', { kind: 'media', target: 'media' }),
    kind('media-grid', { kind: 'media', target: 'media', multiple: true }), kind('product-field', { kind: 'record', target: 'product' }),
    kind('product-grid', { kind: 'record', target: 'product', multiple: true }), kind('shop-field', { kind: 'record', target: 'shop' }), kind('shop-grid', { kind: 'record', target: 'shop', multiple: true }),
    kind('my_news-field', { kind: 'record', target: 'content-type', contentType: 'my_news', contentTypeLabel: 'News' }), kind('plugin-kind', { kind: 'other', target: 'plugin' }),
  ],
  menuParents: [{ controller: 'Content', label: 'Inhalte' }],
  robots: ['index,follow', 'index,nofollow', 'noindex,follow', 'noindex,nofollow'],
  reservedFieldNames: ['id', 'order'],
  reservedNames: ['er'],
  defaults: { menuIcon: 'sprite-application-block', menuPosition: 200, menuParent: 'Content', urlTemplate: '{$type.name}', robots: 'index,follow' },
};
const field = (part: Partial<EditField> = {}): EditField => ({ ...emptyField(1), name: 'question', label: 'Frage', ...part });
const body = (part: Partial<EditField> = {}) => fieldBody(field(part), kindOf(part.type ?? 'text', options));

describe('names', () => {
  it('are made from the label and free', () => {
    expect(freeName('Häufige Fragen', 50, [], [])).toBe('haeufige_fragen');
    expect(freeName('Order', 64, ['order'], [])).toBe('order_2');
    expect(freeName('FAQ', 50, [], ['faq', 'faq_2'])).toBe('faq_3');
    expect(freeName('a'.repeat(80), 50, [], ['a'.repeat(50)]).length).toBeLessThanOrEqual(50);
    expect(freeName('漢字', 50, [], [])).toBe('');
  });

  it('are checked like on the server', () => {
    const check = (name: string) => nameError(name, 50, ['er'], ['News']);
    expect(['', 'FAQ', '1a', 'my-faq', 'er', 'nuevo5_x', 'news', 'a'.repeat(51), 'faq_2'].map(check))
      .toEqual(['required', 'invalid', 'invalid', 'invalid', 'reserved', 'reserved', 'taken', 'too_long', null]);
  });
});

describe('fields', () => {
  it('send only what their kind has', () => {
    expect(body({ min: 1, max: 5, options: [{ key: 1, value: 'a', label: 'A', stored: null }] })).toMatchObject({ min: null, max: null, options: [] });
    expect(body({ type: 'integer', min: 1, max: 5 })).toMatchObject({ min: 1, max: 5 });
    expect(body({ type: 'combobox', options: [{ key: 1, value: ' a ', label: ' A ', stored: null }] }).options).toEqual([{ value: 'a', label: 'A' }]);
    expect(body({ type: 'product-field', showListing: true })).toMatchObject({ showListing: false, searchable: false });
    // A kind of a plugin that is gone: its settings stay as they are
    expect(kindOf('gone', options)).toBeNull();
  });

  it('come back the same after loading', () => {
    const stored = body({ type: 'combobox', options: [{ key: 1, value: 'a', label: 'A', stored: null }] });
    expect(fieldBody(editField(stored, 7), kindOf('combobox', options))).toEqual(stored);
    expect(editField(stored, 7)).toMatchObject({ key: 7, stored: true, options: [{ stored: 'a' }] });
  });

  it('suit as title, text or picture', () => {
    const suiting = (view: 'titleField' | 'imageField') => options.fieldTypes.filter((entry) => suits(view, entry)).map((entry) => entry.name);
    expect(suiting('titleField')).toEqual(['text', 'nourl', 'textarea', 'tinymce', 'aceeditor', 'integer', 'date', 'combobox']);
    expect(suiting('imageField')).toEqual(['media', 'media-grid']);
  });

  it('are suggested for the shop, chosen ones stay', () => {
    const fields = [body(), body({ name: 'answer', type: 'tinymce' }), body({ name: 'picture', type: 'media' })];
    const empty = emptyType(options);
    expect(suggestedViews(empty, fields, options)).toEqual({ titleField: 'question', descriptionField: 'answer', imageField: 'picture' });
    expect(suggestedViews({ ...empty, titleField: 'answer' }, fields.slice(0, 2), options)).toEqual({ descriptionField: 'answer' });
  });
});

describe('a new field', () => {
  it('is a column of the list and can be translated, as in the classic module', () => {
    expect(emptyField(1)).toMatchObject({ showListing: true, searchable: true, translatable: true });
  });
});

describe('preview of the form', () => {
  const preview = (type: string, part: Partial<EditField> = {}) => previewField(body({ type, ...part }), kindOf(type, options), 'x');

  it('shows every kind of the core', () => {
    for (const { name, kind: group } of options.fieldTypes) {
      expect(preview(name) === null, name).toBe(group === 'other');
    }
  });

  it('describes limits, choices and links', () => {
    expect(preview('integer', { min: 0, helpText: '<b>Hilfe</b>', supportText: 'kurz' })).toMatchObject({ min: 0, help: 'Hilfe kurz' });
    expect(preview('integer', { min: 0 })).not.toHaveProperty('max');
    expect(preview('product-grid')).toMatchObject({ multiple: true, entity: { type: 'variant', key: 'number', sortable: true } });
    expect(preview('aceeditor')).toMatchObject({ type: 'textarea', code: true });
    expect(preview('my_news-field')).toMatchObject({ multiple: false, entity: { type: 'content-type-my-news', key: 'id' } });
  });
});

describe('question before saving', () => {
  const impact: ContentTypeImpact = { entries: 3, added: [], changed: [], removed: [], choices: [], translations: 0, losesData: false, confirm: null };

  it('comes whenever the table changes or values stay behind', () => {
    expect(needsQuestion(impact)).toBe(false);
    expect(needsQuestion({ ...impact, added: [{ name: 'a', label: 'A', type: 'text', column: 'VARCHAR(255)', toFill: 0 }] })).toBe(true);
    expect(needsQuestion({ ...impact, choices: [{ name: 'a', label: 'A', values: [{ value: 'x', count: 1 }] }] })).toBe(true);
    expect(needsQuestion({ ...impact, losesData: true })).toBe(true);
  });
});

describe('icons and texts', () => {
  it('keeps a class nobody knows and shows a general symbol', () => {
    expect(isKnownIcon('sprite-of-a-plugin')).toBe(false);
    expect(isKnownIcon('toString')).toBe(false);
    expect(menuIcon('sprite-of-a-plugin')).not.toBe('');
    expect(isKnownIcon(options.defaults.menuIcon)).toBe(true);
  });

  it('takes any other class of the classic backend', () => {
    const value = ref('sprite-star');
    const { isOther, choice, type } = useIconChoice(value);
    expect([isOther.value, choice.value]).toEqual([false, 'sprite-star']);
    choice.value = OTHER_ICON;
    expect([isOther.value, value.value]).toEqual([true, 'sprite-star']);
    type(' sprite-pin ');
    expect([isOther.value, value.value], 'still typing').toEqual([true, 'sprite-pin']);
    type('my-plugin-icon');
    expect([choice.value, value.value]).toEqual([OTHER_ICON, 'my-plugin-icon']);
    choice.value = 'sprite-clock';
    expect([isOther.value, value.value]).toEqual([false, 'sprite-clock']);
    // a stored class of a plugin
    value.value = 'sprite-of-a-plugin';
    expect([isOther.value, choice.value]).toEqual([true, OTHER_ICON]);
  });

  it('names every icon, kind and robots value', () => {
    for (const { contentTypes } of [texts.de, texts.en]) {
      expect(Object.keys(contentTypes.icon).sort()).toEqual(Object.keys(MENU_ICONS).sort());
      expect(new Set(Object.values(contentTypes.icon)).size).toBe(Object.keys(MENU_ICONS).length);
      const kinds = options.fieldTypes.filter((entry) => entry.contentType === null && entry.kind !== 'other').map((entry) => entry.name);
      expect(Object.keys(contentTypes.kind)).toEqual([...kinds, 'entry', 'entries']);
      expect(Object.keys(contentTypes.kindText)).toEqual([...kinds, 'entry', 'entries', 'plugin', 'unknown']);
      expect(Object.keys(contentTypes.robots)).toEqual(options.robots.map((value) => value.replace(',', '_')));
    }
  });
});

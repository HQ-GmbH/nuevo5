// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Management of the free text fields: name from the label, checks of the name, preview, sections, texts per language.
import { describe, expect, it } from 'vitest';
import type { FreeTextField, FreeTextSettings, FreeTextType } from '../src/api/types/attributes';
import { defaultField, droppedOptions, filledTranslations, freeName, GROUPS, isVisible, matches, nameError, nameFromLabel, previewField, sectionOf } from '../src/features/attributes/fields';
import texts from '../src/features/attributes/i18n';

const TYPES: FreeTextType[] = ['string', 'text', 'html', 'integer', 'float', 'boolean', 'date', 'datetime', 'combobox', 'single_selection', 'multi_selection'];
const settings = (part: Partial<FreeTextSettings> = {}): FreeTextSettings => ({
  name: 'material', type: 'string', entity: null, options: [], label: 'Material', helpText: '', supportText: '', position: 1,
  displayInBackend: true, translatable: false, readOnly: false, defaultValue: null, ...part,
});
const field = (part: Partial<FreeTextField> = {}): FreeTextField => ({
  ...settings(), kind: 'own', configured: true, permissions: { edit: true, rename: true, changeType: true, delete: true }, ...part,
});

describe('name of a field', () => {
  it('is made from the label', () => {
    expect(nameFromLabel('Größe (cm)')).toBe('groesse_cm');
    expect(nameFromLabel('  Café & Crème ')).toBe('cafe_creme');
    expect(nameFromLabel('3 Jahre Garantie')).toBe('jahre_garantie');
    expect(nameFromLabel('x')).toBe('');
    expect(nameFromLabel('漢字')).toBe('');
    expect(nameFromLabel('a'.repeat(100))).toHaveLength(64);
  });

  it('is free', () => {
    expect(freeName('Order', ['order'], [])).toBe('order_2');
    expect(freeName('Farbe', [], ['farbe', 'farbe_2'])).toBe('farbe_3');
    expect(freeName('!', [], [])).toBe('');
    expect(freeName('b'.repeat(80), [], ['b'.repeat(64)]).length).toBeLessThanOrEqual(64);
  });

  it('is checked like on the server', () => {
    const check = (name: string): string | null => nameError(name, ['select'], ['attr1', 'articledetailsID']);
    expect(check('')).toBe('required');
    expect(check('Farbe')).toBe('invalid');
    expect(check('f')).toBe('invalid');
    expect(check('1a')).toBe('invalid');
    expect(check('a'.repeat(65))).toBe('too_long');
    expect(check('select')).toBe('reserved');
    expect(check('this')).toBe('reserved');
    expect(check('one_to_many')).toBe('reserved');
    expect(check('attr1')).toBe('taken');
    expect(check('articledetailsid')).toBe('taken');
    expect(check('attr_1')).toBe('similar');
    expect(check('farbe_2')).toBeNull();
  });
});

describe('preview', () => {
  const entity = (type: string | null) => ({ name: 'X', label: 'X', type });

  it('shows every type', () => {
    for (const type of TYPES) {
      expect(previewField(settings({ type, entity: 'X' }), entity('article'), 'x'), type).not.toBeNull();
    }
    expect(previewField(settings({ type: 'boolean' }), undefined, 'x')).toMatchObject({ type: 'boolean', value: false });
    expect(previewField(settings({ type: 'integer', defaultValue: 5, helpText: '<b>Hilfe</b>', supportText: 'in cm' }), undefined, 'x')).toMatchObject({ value: 5, help: 'Hilfe in cm' });
  });

  it('stores what the forms of the records store', () => {
    expect(previewField(settings({ type: 'multi_selection' }), entity('variant'), 'x')).toMatchObject({ type: 'entity', multiple: true, entity: { type: 'variant', key: 'number' } });
    expect(previewField(settings({ type: 'single_selection' }), entity('category'), 'x')).toMatchObject({ multiple: false, entity: { type: 'category', key: 'id' } });
    expect(previewField(settings({ type: 'single_selection' }), entity('media'), 'x')).toMatchObject({ type: 'media' });
  });

  it('says when only the classic backend can fill the field', () => {
    expect(previewField(settings({ type: 'single_selection' }), entity(null), 'x')).toBeNull();
    expect(previewField(settings({ type: 'single_selection' }), undefined, 'x')).toBeNull();
  });

  it('leaves out choices without a value', () => {
    expect(previewField(settings({ type: 'combobox', options: [{ value: 's', label: 'S' }, { value: '', label: '' }] }), undefined, 'x')?.options).toEqual([{ value: 's', label: 'S' }]);
  });

  it('offers a default only where the database can store one', () => {
    expect(TYPES.filter((type) => defaultField(type, 'x', 'y') !== null)).toEqual(['integer', 'float', 'boolean', 'date', 'datetime']);
  });
});

describe('list', () => {
  it('puts fields into sections', () => {
    expect([field(), field({ kind: 'core' }), field({ kind: 'system' })].map(sectionOf)).toEqual(['own', 'prepared', 'locked']);
    expect(isVisible(field())).toBe(true);
    expect(isVisible(field({ configured: false }))).toBe(false);
    expect(isVisible(field({ displayInBackend: false }))).toBe(false);
  });

  it('searches all words', () => {
    expect(matches(['Größe', 'dress_size'], 'grö size')).toBe(true);
    expect(matches(['Größe'], 'grö farbe')).toBe(false);
    expect(matches(['Größe'], '')).toBe(true);
  });
});

describe('input', () => {
  it('sends only languages with a text and known choices', () => {
    const empty = { label: '', helpText: null, supportText: ' ', options: [] };
    expect(filledTranslations([
      { localeId: 1, ...empty },
      { localeId: 2, ...empty, label: ' Size ', options: [{ value: 's', label: 'Small' }, { value: 'gone', label: 'Gone' }] },
    ], [{ value: 's', label: 'Klein' }])).toEqual([{ localeId: 2, label: 'Size', helpText: null, supportText: null, options: [{ value: 's', label: 'Small' }] }]);
  });

  it('finds removed choices that records still use', () => {
    const stored = [{ value: 's', label: 'Klein' }, { value: 'm', label: 'Mittel' }, { value: 'l', label: 'Groß' }];
    expect(droppedOptions(stored, [{ value: 's', label: 'Small' }], [{ value: 's', count: 9 }, { value: 'm', count: 4 }])).toEqual([{ label: 'Mittel', count: 4 }]);
    // The numbers could not be loaded: ask anyway
    expect(droppedOptions(stored, [{ value: 's', label: 'Small' }], null)).toEqual([{ label: 'Mittel', count: null }, { label: 'Groß', count: null }]);
  });
});

describe('texts', () => {
  it('names every type and group', () => {
    for (const messages of [texts.de.freeTextFields, texts.en.freeTextFields]) {
      expect(Object.keys(messages.type)).toEqual(TYPES);
      expect(Object.keys(messages.typeText)).toEqual(TYPES);
      expect(Object.keys(messages.group)).toEqual([...GROUPS]);
    }
  });
});

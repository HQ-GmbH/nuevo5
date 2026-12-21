// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import type { ArticleAttributeColumn, ArticleListItem } from '../src/api/types/articles';
import {
  attributeField,
  attributeText,
  cellError,
  draftFrom,
  parseAttributeColumns,
  parseNumber,
  ROW_FIELDS,
  rowChanges,
  withArticleFields,
  type RowField,
} from '../src/features/articles/articleRowEdit';

function row(changes: Partial<ArticleListItem> = {}): ArticleListItem {
  return {
    id: 7,
    articleId: 3,
    number: 'SW10007',
    name: 'Shirt',
    additionalText: null,
    supplier: { id: 1, name: 'Maker' },
    active: true,
    variantActive: true,
    mainVariant: true,
    price: 11.9,
    pseudoPrice: null,
    tax: { id: 1, name: '19 %', rate: 19 },
    inStock: 5,
    stockMin: 0,
    lastStock: false,
    highlight: false,
    ean: null,
    supplierNumber: null,
    added: '2026-12-01',
    changed: '2026-12-20T10:00:00+01:00',
    releaseDate: null,
    configurator: false,
    hasImage: true,
    hasCategory: true,
    attributes: { attr1: 'blue', attr2: 4, attr3: false, attr4: '2026-12-24 18:30:00' },
    ...changes,
  };
}

const TEXT: ArticleAttributeColumn = { name: 'attr.attr1', column: 'attr1', label: 'Note', type: 'text', editable: true, maxLength: 20 };
const BOOLEAN: ArticleAttributeColumn = { name: 'attr.attr3', column: 'attr3', label: 'Bulky', type: 'boolean', editable: true };
const HTML: ArticleAttributeColumn = { name: 'attr.attr5', column: 'attr5', label: 'Long text', type: 'html', editable: true };
const SELECT: ArticleAttributeColumn = { name: 'attr.attr7', column: 'attr7', label: 'Colour', type: 'select', editable: true, options: [{ value: 'red', label: 'Red' }] };
const ATTRIBUTES: ArticleAttributeColumn[] = [
  TEXT,
  { name: 'attr.attr2', column: 'attr2', label: 'Pieces', type: 'integer', editable: true },
  BOOLEAN,
  { name: 'attr.attr4', column: 'attr4', label: 'Available', type: 'datetime', editable: true },
  HTML,
  { name: 'attr.attr6', column: 'attr6', label: 'Locked', type: 'text', editable: false },
  SELECT,
];

const FIELDS: RowField[] = [
  ROW_FIELDS.number,
  ROW_FIELDS.name,
  ROW_FIELDS.active,
  ROW_FIELDS.price,
  ROW_FIELDS.pseudoPrice,
  ROW_FIELDS.inStock,
  ROW_FIELDS.stockMin,
  ROW_FIELDS.ean,
  ROW_FIELDS.releaseDate,
  ...ATTRIBUTES.map(attributeField).filter((field): field is RowField => field !== null),
];

describe('row editing of the article list (C3c13)', () => {
  it('offers free text fields of simple types that can be changed', () => {
    expect(ATTRIBUTES.map(attributeField).map((field) => field?.key ?? null)).toEqual(['attr.attr1', 'attr.attr2', 'attr.attr3', 'attr.attr4', null, null, 'attr.attr7']);
    expect(attributeField(TEXT)).toEqual({ key: 'attr.attr1', type: 'text', label: 'Note', maxLength: 20 });
  });

  it('fills the inputs from the row, numbers in the language of the page', () => {
    const draft = draftFrom(row({ pseudoPrice: 14.5 }), FIELDS, 'de');
    expect(draft).toMatchObject({
      number: 'SW10007',
      name: 'Shirt',
      active: true,
      price: '11,9',
      pseudoPrice: '14,5',
      inStock: '5',
      ean: '',
      releaseDate: '',
      'attr.attr1': 'blue',
      'attr.attr2': '4',
      'attr.attr3': false,
      'attr.attr4': '2026-12-24T18:30',
      'attr.attr7': '',
    });
    expect(draftFrom(row(), [ROW_FIELDS.price], 'en')).toEqual({ price: '11.9' });
  });

  it('sends only changed values', () => {
    const original = row();
    const draft = draftFrom(original, FIELDS, 'de');
    expect(rowChanges(original, draft, FIELDS)).toEqual({ values: {}, errors: [] });

    const changed = {
      ...draft,
      name: '  Shirt  ',
      price: '12,50',
      pseudoPrice: '',
      inStock: '-2',
      active: false,
      ean: ' 4006381333931',
      releaseDate: '2027-01-15',
      'attr.attr1': '',
      'attr.attr3': true,
      'attr.attr4': '2026-12-24T19:00',
      'attr.attr7': 'red',
    };
    expect(rowChanges(original, changed, FIELDS)).toEqual({
      values: {
        price: 12.5,
        inStock: -2,
        active: false,
        ean: ' 4006381333931',
        releaseDate: '2027-01-15',
        'attr.attr1': null,
        'attr.attr3': true,
        'attr.attr4': '2026-12-24 19:00:00',
        'attr.attr7': 'red',
      },
      errors: [],
    });
  });

  it('finds errors before sending', () => {
    const original = row();
    const draft = { ...draftFrom(original, FIELDS, 'de'), number: ' ', price: '0', inStock: '1,5', stockMin: '-1', pseudoPrice: 'abc', releaseDate: '24.12.', 'attr.attr1': 'x'.repeat(21) };
    const { values, errors } = rowChanges(original, draft, FIELDS);
    expect(values).toEqual({});
    expect(errors).toEqual([
      { field: 'number', code: 'required' },
      { field: 'price', code: 'min' },
      { field: 'pseudoPrice', code: 'type' },
      { field: 'inStock', code: 'type' },
      { field: 'stockMin', code: 'min' },
      { field: 'releaseDate', code: 'type' },
      { field: 'attr.attr1', code: 'length' },
    ]);
    expect(cellError(errors, 'price')).toBe('min');
    expect(cellError(errors, 'name')).toBeNull();
  });

  it('parses numbers with comma or point', () => {
    expect(parseNumber(' 1,25 ')).toBe(1.25);
    expect(parseNumber('-3')).toBe(-3);
    expect(parseNumber('')).toBeNull();
    expect(parseNumber('1.000,5')).toBeNaN();
    expect(parseNumber('1e3')).toBeNaN();
  });

  it('updates the other rows of the article after saving', () => {
    const saved = row({ name: 'Hemd', active: false, inStock: 9, changed: '2026-12-20T11:00:00+01:00' });
    const sibling = row({ id: 8, mainVariant: false, number: 'SW10007.1', inStock: 2 });
    const other = row({ id: 9, articleId: 4, name: 'Other' });
    const [first, second, third] = [row(), sibling, other].map((item) => withArticleFields(item, saved));
    expect(first).toEqual(saved);
    expect(second).toMatchObject({ id: 8, name: 'Hemd', active: false, inStock: 2, changed: '2026-12-20T11:00:00+01:00' });
    expect(third).toBe(other);
  });
});

describe('free text fields as columns (C3c13)', () => {
  it('reads the chosen columns from the browser storage', () => {
    expect(parseAttributeColumns(null)).toEqual([]);
    expect(parseAttributeColumns('{')).toEqual([]);
    expect(parseAttributeColumns('["attr.attr1","attr.attr1","attr.a-b",5,"name"]')).toEqual(['attr.attr1']);
    expect(parseAttributeColumns('["attr.attr1","attr.attr9"]', ATTRIBUTES)).toEqual(['attr.attr1']);
  });

  it('shows values as text', () => {
    expect(attributeText(true, BOOLEAN, 'Ja', 'Nein', 'de')).toBe('Ja');
    expect(attributeText(false, BOOLEAN, 'Ja', 'Nein', 'de')).toBe('Nein');
    expect(attributeText(2.5, { type: 'float' }, 'Ja', 'Nein', 'de')).toBe('2,5');
    expect(attributeText('red', SELECT, 'Ja', 'Nein', 'de')).toBe('Red');
    expect(attributeText('<b>bold</b>', HTML, 'Ja', 'Nein', 'de')).toBe('<b>bold</b>');
    expect(attributeText('x'.repeat(100), TEXT, 'Ja', 'Nein', 'de')).toHaveLength(80);
    expect(attributeText(null, TEXT, 'Ja', 'Nein', 'de')).toBe('');
  });
});

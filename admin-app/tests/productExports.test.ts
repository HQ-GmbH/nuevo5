// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Product exports: only changes are sent, templates keep every character, and the preview reads the rows of the file.
import { describe, expect, it } from 'vitest';
import type { ProductExport } from '../src/api/types/product-exports';
import texts from '../src/features/product-exports/i18n';
import { durationText, exampleTemplates, exportBody, exportState, previewRows, restoreLineBreaks, templateVariables, TEMPLATES, unevenRows, visibleSpaces } from '../src/features/product-exports/productExports';

const EXPORT: ProductExport = {
  id: 3, name: 'Portal', active: true, fileName: 'portal.csv', formatId: 1, encodingId: 1, interval: 5400, shopId: 1, categoryId: null, customerGroupId: null, currencyId: null, partnerId: '',
  allVariants: false, activeOnly: true, withImageOnly: false, aboveMinStock: false, minStock: null, minPrice: 9.5, limit: null, ownFilter: null,
  header: 'id\tname \r\n', body: ' {$sArticle.name}\t\r\n\r\n', footer: '', blockedCategoryIds: [5], blockedManufacturerIds: [], blockedArticleIds: [1, 2], attributes: { attr1: 'x' },
  hasOwnFilter: true, ownFilterEditable: false, url: 'https://shop.example/x', lastExport: null, articleCount: 0, shopInactive: false, categoryMissing: false, customerGroupMissing: false, currencyMissing: false, runId: null, changed: 'abc',
};

describe('changes of a product export', () => {
  const stored = exportState(EXPORT, 'de-DE');

  it('sends nothing without a change, although the text area has other line breaks', () => {
    expect(stored).toMatchObject({ interval: 'custom', minutes: '90', minPrice: '9,5', header: 'id\tname \n' });
    expect(exportBody(EXPORT, stored, exportState(EXPORT, 'de-DE'))).toEqual({});
  });

  it('sends only what was changed: lists and the hidden own filter stay', () => {
    expect(exportBody(EXPORT, stored, { ...stored, name: ' Neu ', minutes: '1,5', minPrice: '', limit: '50', minStock: 'viel' }))
      .toEqual({ name: 'Neu', interval: 90, minPrice: null, limit: 50, minStock: 'viel' });
    expect(exportBody(EXPORT, stored, { ...stored, blockedArticleIds: [] })).toEqual({ blockedArticleIds: [] });
  });

  it('gives changed templates the line breaks they had', () => {
    expect(exportBody(EXPORT, stored, { ...stored, header: `${stored.header}x\n` })).toEqual({ header: 'id\tname \r\nx\r\n' });
  });

  it('sends the needed fields and the defaults of the free text fields for a new one', () => {
    const empty = { ...exportState(null, 'de-DE'), attributes: { attr1: false } };
    expect(exportBody(null, empty, empty)).toEqual({ name: '', fileName: '', attributes: { attr1: false } });
  });
});

describe('restoreLineBreaks', () => {
  it.each([
    ['nothing changed', 'a\r\nb\nc\r\n', 'a\nb\nc\n', 'a\r\nb\nc\r\n'],
    ['only \\n', 'a\nb', 'a\nb\nc', 'a\nb\nc'],
    ['a changed and a new line: the last one before the unchanged end keeps the old break', 'a\r\nb\nc\r\nd', 'a\nx\ny\nc\nd', 'a\r\nx\r\ny\nc\r\nd'],
    ['mixed breaks around the change', 'a\nb\r\nc\r\nd\ne', 'a\nb\nX\nd\ne', 'a\nb\r\nX\r\nd\ne'],
    ['a removed line', 'a\r\nb\r\nc\r\n', 'a\nc\n', 'a\r\nc\r\n'],
    ['everything removed', 'a\r\nb', '', ''],
    ['spaces at the ends', ' \t\r\n\r\n ', ' \t\n\n  ', ' \t\r\n\r\n  '],
  ])('%s', (_name, before, edited, expected) => {
    expect(restoreLineBreaks(before, edited)).toBe(expected);
  });
});

describe('preview of the file', () => {
  it('reads quoted cells', () => {
    expect(previewRows('id;name\r\n1;"a ""b"";\nc"\r\n2;5" x\r\n', 1)).toEqual([['id', 'name'], ['1', 'a "b";\nc'], ['2', '5" x']]);
    expect(previewRows('a\t"b\n', 2)).toEqual([['a', '"b']]);
    expect(previewRows('<a/>', 3)).toBeNull();
  });

  it('finds rows with another number of columns', () => {
    expect(unevenRows([['a', 'b'], ['1', '2'], ['1'], [''], ['1', '2', '3']])).toEqual([3, 5]);
    expect(unevenRows([])).toEqual([]);
  });

  it('shows spaces and line breaks', () => {
    expect(visibleSpaces('a b\tc\r\nd\n')).toBe('a·b→\tc↵\nd¶\n');
  });
});

describe('templates', () => {
  it('offers article data only for the articles, each with a text', () => {
    const labels = texts.de.productExports.variable as Record<string, string>;
    const groups = texts.de.productExports.variableGroup as Record<string, string>;
    const all = templateVariables('body', (key) => labels[key]!, (key) => groups[key]!);
    expect(all.filter((item) => !item.label || !item.group)).toEqual([]);
    expect(all).toHaveLength(Object.keys(labels).length);
    expect(templateVariables('header', (key) => key, (key) => key).some((item) => item.value.includes('$sArticle'))).toBe(false);
  });

  it('has an example for each format', () => {
    for (const format of [1, 2, 3, 4]) {
      expect(TEMPLATES.every((name) => typeof exampleTemplates(format)[name] === 'string')).toBe(true);
    }
  });

  it('names intervals', () => {
    expect([durationText(3600, 'de-DE'), durationText(172800, 'de-DE'), durationText(300, 'en-GB')]).toEqual(['1 Stunde', '2 Tage', '5 minutes']);
  });
});

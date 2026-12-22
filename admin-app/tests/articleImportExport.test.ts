// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { beforeAll, describe, expect, it } from 'vitest';
import {
  delimiterTitle,
  duplicateFields,
  exportProgress,
  fieldHelp,
  fieldLabel,
  FIXED_FIELDS,
  hasWork,
  importProgress,
  LEGAL_FIELDS,
  mappingFromApi,
  mappingToApi,
  megabytes,
  proposeMapping,
  type ImportExportField,
  type ImportRun,
} from '../src/features/article-import/articleImportExport';
import { i18n, loadModuleMessages } from '../src/i18n';
import texts from '../src/features/article-import/i18n';

const FIELDS: ImportExportField[] = [
  { name: 'number', group: 'key', type: 'text', clear: false, createOnly: false },
  { name: 'name', group: 'article', type: 'text', clear: false, createOnly: false },
  { name: 'inStock', group: 'variant', type: 'integer', clear: false, createOnly: false },
  { name: 'ean', group: 'variant', type: 'text', clear: true, createOnly: false },
  { name: 'price.EK', group: 'price', type: 'prices', clear: false, createOnly: false, customerGroup: 'EK', label: 'Shopkunden' },
  { name: 'pseudoPrice.EK', group: 'price', type: 'number', clear: true, createOnly: false, customerGroup: 'EK', label: 'Shopkunden' },
  { name: 'legal.identifier', group: 'legal', type: 'text', clear: true, createOnly: false, label: 'Produktkennung' },
  { name: 'attr.attr1', group: 'attribute', type: 'integer', clear: true, createOnly: false, label: 'Farbe', help: 'Aus der Freitextfeld-Verwaltung.' },
];

// The router loads these texts with the article pages
beforeAll(() => loadModuleMessages('articles'));

function translate(locale: 'de' | 'en') {
  return (key: string, values?: Record<string, unknown>): string => i18n.global.t(key, values ?? {}, { locale });
}

function run(partial: Partial<ImportRun>): ImportRun {
  return {
    id: 1,
    status: 'checking',
    createdAt: null,
    finishedAt: null,
    userName: '',
    file: 'a.csv',
    format: 'csv',
    mapping: {},
    options: {},
    total: 10,
    plans: { new: 0, change: 0, unchanged: 0, error: 0, skip: 0, pending: 10 },
    counts: { open: 10, changed: 0, created: 0, unchanged: 0, skipped: 0, failed: 0, restored: 0, restoreFailed: 0 },
    warnings: 0,
    canCheck: true,
    background: false,
    backgroundError: null,
    canRun: false,
    canRestore: false,
    ...partial,
  };
}

describe('import and export of articles', () => {
  it('proposes an assignment by field name or label in both languages', () => {
    const labels = (field: ImportExportField): string[] => [fieldLabel(field, translate('de')), fieldLabel(field, translate('en'))];
    const headers = ['number', 'Artikelname', 'Stock', 'Preis Shopkunden', 'EAN', 'ean', 'Farbe', 'Sonstiges', ''];

    expect(proposeMapping(headers, FIELDS, labels)).toEqual({
      number: 'number',
      Artikelname: 'name',
      Stock: 'inStock',
      'Preis Shopkunden': 'price.EK',
      EAN: 'ean',
      Farbe: 'attr.attr1',
    });
  });

  it('recognises the columns of base price and dimensions', () => {
    const labels = (field: ImportExportField): string[] => [fieldLabel(field, translate('de')), fieldLabel(field, translate('en'))];
    const field = (name: string, type: string): ImportExportField => ({ name, group: 'variant', type, clear: true, createOnly: false });
    const fields = [
      field('additionalText', 'text'), field('width', 'number'), field('height', 'number'), field('length', 'number'), field('unit', 'unit'),
      field('purchaseUnit', 'number'), field('referenceUnit', 'number'), field('packUnit', 'text'), field('images', 'images'),
      { ...field('attr.attr2', 'text'), group: 'attribute' as const, label: 'Einheit' },
    ];

    expect(proposeMapping(['Breite', 'Höhe (cm)', 'Length', 'Maßeinheit', 'Inhalt', 'Grundeinheit', 'Verpackungseinheit', 'Zusatztext', 'Bilder'], fields, labels)).toEqual({
      Breite: 'width',
      'Höhe (cm)': 'height',
      Length: 'length',
      Maßeinheit: 'unit',
      Inhalt: 'purchaseUnit',
      Grundeinheit: 'referenceUnit',
      Verpackungseinheit: 'packUnit',
      Zusatztext: 'additionalText',
      Bilder: 'images',
    });
    expect(proposeMapping(['Einheit'], fields, labels), 'a label comes before other names').toEqual({ Einheit: 'attr.attr2' });
    expect(proposeMapping(['Einheit'], fields.slice(0, -1), labels)).toEqual({ Einheit: 'unit' });
  });

  it('prefers exact column names regardless of their order', () => {
    const labels = (field: ImportExportField): string[] => [fieldLabel(field, translate('de')), fieldLabel(field, translate('en'))];
    const field = (name: string): ImportExportField => ({ name, group: 'variant', type: 'number', clear: true, createOnly: false });

    expect(proposeMapping(['Einheit', 'Maßeinheit', 'Breite', 'width'], [field('unit'), field('width')], labels)).toEqual({ Maßeinheit: 'unit', width: 'width' });
  });

  it('never shortens the names of customer groups and free text fields', () => {
    const labels = (field: ImportExportField): string[] => [fieldLabel(field, translate('de')), fieldLabel(field, translate('en'))];
    const price = (key: string, label: string): ImportExportField => ({ name: `price.${key}`, group: 'price', type: 'prices', clear: false, createOnly: false, customerGroup: key, label });
    const fields = [
      price('HN', 'Händler (netto)'), price('HB', 'Händler (brutto)'),
      { name: 'attr.attr3', group: 'attribute' as const, type: 'text', clear: true, createOnly: false, label: 'Farbe (Filter)' },
    ];

    expect(proposeMapping(['Preis Händler', 'Farbe'], fields, labels)).toEqual({});
    expect(proposeMapping(['Preis Händler (brutto)', 'Farbe (Filter)'], fields, labels)).toEqual({ 'Preis Händler (brutto)': 'price.HB', 'Farbe (Filter)': 'attr.attr3' });
  });

  it('turns the assignment into the body of the server and back', () => {
    const columns = { Nummer: 'number', Bestand: 'inStock', Notiz: null, Lager: 'inStock' };

    expect(mappingToApi(columns)).toEqual({ number: 'Nummer', inStock: 'Bestand' });
    expect(duplicateFields(columns)).toEqual(['inStock']);
    expect(mappingFromApi({ number: 'Nummer', name: 'Fehlt' }, ['Nummer', 'Bestand'])).toEqual({ Nummer: 'number' });
  });

  it('labels and helps every field', () => {
    const t = translate('de');
    expect(fieldLabel(FIELDS[4]!, t)).toBe('Preis Shopkunden');
    expect(fieldLabel(FIELDS[5]!, t)).toBe('Pseudopreis Shopkunden');
    expect(fieldLabel(FIELDS[6]!, t)).toBe('Produktkennung (GPSR)');
    expect(fieldLabel(FIELDS[7]!, t)).toBe('Farbe');
    expect(fieldHelp(FIELDS[7]!, t)).toBe('Aus der Freitextfeld-Verwaltung. Ganze Zahl.');
    expect(fieldHelp(FIELDS[4]!, t)).toContain('1:19,99|10:17,99');

    for (const locale of ['de', 'en'] as const) {
      const fields = texts[locale].importExport.fields as unknown as Record<string, { label: string; help: string }>;
      for (const name of FIXED_FIELDS) {
        expect(fields[name]?.label, `${locale} ${name}`).toBeTruthy();
        expect(fields[name]?.help, `${locale} ${name}`).toBeTruthy();
      }
      for (const name of LEGAL_FIELDS) {
        expect(texts[locale].importExport.fields.legal[name].help, `${locale} legal ${name}`).toBeTruthy();
      }
    }
  });

  it('shows the progress of test run, import, undo and export', () => {
    expect(importProgress(run({ plans: { new: 0, change: 0, unchanged: 0, error: 0, skip: 0, pending: 7 } }))).toBe(30);
    expect(importProgress(run({ status: 'open', counts: { open: 5, changed: 5, created: 0, unchanged: 0, skipped: 0, failed: 0, restored: 0, restoreFailed: 0 } }))).toBe(50);
    expect(importProgress(run({ status: 'restoring', counts: { open: 0, changed: 2, created: 0, unchanged: 0, skipped: 0, failed: 0, restored: 8, restoreFailed: 0 } }))).toBe(80);
    expect(importProgress(run({ total: 0 }))).toBe(100);
    expect(exportProgress({ total: 200, done: 50 })).toBe(25);
    expect(hasWork(run({ plans: { new: 0, change: 1, unchanged: 0, error: 0, skip: 0, pending: 0 } }))).toBe(true);
    expect(hasWork(run({ plans: { new: 0, change: 0, unchanged: 9, error: 1, skip: 0, pending: 0 } }))).toBe(false);
  });

  it('formats sizes and separators', () => {
    const t = translate('de');
    expect(megabytes(20 * 1024 * 1024)).toBe('20 MB');
    expect(delimiterTitle('\t', t)).toBe('Tabulator');
    expect(delimiterTitle('|', t)).toBe('Senkrechter Strich (|)');
  });
});

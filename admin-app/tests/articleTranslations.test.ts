// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import {
  plainText, shopLabel, translationBody, translationState, variantState, variantsBody, type ArticleTranslation, type VariantTranslation,
} from '../src/articleTranslations';
import articleTranslations from '../src/i18n/articleTranslations';

const field = (original: string | null, value: string | null) => ({ original, value });

const stored: ArticleTranslation = {
  changed: '2026-12-19 10:00:00',
  shopId: 2,
  values: {
    name: field('Hut', 'Hat'),
    description: field('Kurz', null),
    descriptionLong: field('<p>Lang</p>', null),
    keywords: field(null, 'hat'),
    metaTitle: field('Hut kaufen', 'Buy hat'),
    additionalText: field(null, null),
    packUnit: field(null, null),
    shippingTime: field(null, null),
  },
  attributes: { nuevo5_gpsr_warnings: field('Feuer', null) },
  links: [{ id: 4, original: 'Anleitung', value: null }],
  downloads: [{ id: 7, original: 'Datenblatt', value: 'Data sheet' }],
  canSave: true,
};

describe('article translation (C3c10)', () => {
  it('sends nothing without changes', () => {
    expect(translationBody(translationState(stored), stored)).toEqual({});
  });

  it('sends only changed fields; emptied fields remove the translation', () => {
    const edit = translationState(stored);
    edit.values.name = 'Sun hat';
    edit.values.keywords = '  ';
    edit.attributes.nuevo5_gpsr_warnings = 'Keep away from fire.';
    edit.links[4] = 'Manual';
    edit.downloads[7] = '';
    expect(translationBody(edit, stored)).toEqual({
      values: { name: 'Sun hat', keywords: null },
      attributes: { nuevo5_gpsr_warnings: 'Keep away from fire.' },
      links: [{ id: 4, value: 'Manual' }],
      downloads: [{ id: 7, value: null }],
    });
  });
});

describe('variant texts (C3c10)', () => {
  const rows: VariantTranslation[] = [
    { id: 11, number: 'SW-1', optionText: 'rot', fields: { additionalText: field('rot', 'red'), packUnit: field(null, null), shippingTime: field('3', null) } },
    { id: 12, number: 'SW-2', optionText: 'blau', fields: { additionalText: field('blau', null), packUnit: field(null, null), shippingTime: field(null, null) } },
  ];

  it('sends only changed rows and fields', () => {
    const edit = variantState(rows);
    expect(variantsBody(edit, rows)).toEqual([]);
    edit[11]!.additionalText = '';
    edit[12]!.shippingTime = '2 days';
    expect(variantsBody(edit, rows)).toEqual([
      { id: 11, values: { additionalText: null } },
      { id: 12, values: { shippingTime: '2 days' } },
    ]);
  });
});

describe('display helpers (C3c10)', () => {
  it('shows HTML originals as plain text, never as markup', () => {
    expect(plainText('<p>Ein <b>Hut</b>&nbsp;&amp; mehr</p><script>alert(1)</script>')).toBe('Ein Hut & mehr');
    expect(plainText(null)).toBe('');
    expect(plainText('x'.repeat(400), 10)).toBe(`${'x'.repeat(9)}…`);
  });

  it('names a shop with its language', () => {
    expect(shopLabel({ name: 'English', locale: 'en_GB' })).toBe('English (en_GB)');
    expect(shopLabel({ name: 'Outlet', locale: null })).toBe('Outlet');
  });

  function keys(value: unknown, prefix = ''): string[] {
    return value !== null && typeof value === 'object'
      ? Object.entries(value).flatMap(([key, item]) => keys(item, `${prefix}${key}.`))
      : [prefix];
  }

  it('has the same keys in German and English', () => {
    expect(keys(articleTranslations.en)).toEqual(keys(articleTranslations.de));
  });
});

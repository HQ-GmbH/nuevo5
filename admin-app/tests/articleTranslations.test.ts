// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import {
  configuratorBody, configuratorState, plainText, shopLabel, translationBody, translationState, variantAttributeState, variantState, variantsBody,
  type ArticleTranslation, type ConfiguratorTranslation, type VariantTranslation,
} from '../src/features/articles/articleTranslations';
import articleTranslations from '../src/features/articles/i18n/articleTranslations';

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
  images: [{ id: 9, file: 'hut.jpg', main: true, original: '', value: 'Front' }],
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
    edit.images[9] = 'Hat from the front';
    expect(translationBody(edit, stored)).toEqual({
      values: { name: 'Sun hat', keywords: null },
      attributes: { nuevo5_gpsr_warnings: 'Keep away from fire.' },
      links: [{ id: 4, value: 'Manual' }],
      downloads: [{ id: 7, value: null }],
      images: [{ id: 9, value: 'Hat from the front' }],
    });
  });
});

describe('variant texts (C3c10)', () => {
  const rows: VariantTranslation[] = [
    { id: 11, number: 'SW-1', optionText: 'rot', fields: { additionalText: field('rot', 'red'), packUnit: field(null, null), shippingTime: field('3', null) }, attributes: { nuevo5_gpsr_warnings: field('Feuer', null) } },
    { id: 12, number: 'SW-2', optionText: 'blau', fields: { additionalText: field('blau', null), packUnit: field(null, null), shippingTime: field(null, null) }, attributes: { nuevo5_gpsr_warnings: field(null, 'Fire') } },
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

  it('sends changed free text fields of variants', () => {
    const edit = variantState(rows);
    const attributes = variantAttributeState(rows);
    expect(variantsBody(edit, rows, attributes)).toEqual([]);
    attributes[11]!.nuevo5_gpsr_warnings = 'Keep away from fire.';
    attributes[12]!.nuevo5_gpsr_warnings = ' ';
    edit[12]!.packUnit = 'box';
    expect(variantsBody(edit, rows, attributes)).toEqual([
      { id: 11, attributes: { nuevo5_gpsr_warnings: 'Keep away from fire.' } },
      { id: 12, values: { packUnit: 'box' }, attributes: { nuevo5_gpsr_warnings: null } },
    ]);
  });
});

describe('configurator groups and options (C3c10)', () => {
  const data: ConfiguratorTranslation = {
    changed: null,
    shopId: 2,
    canSave: true,
    groups: [{
      id: 1,
      articles: 3,
      fields: { name: field('Farbe', 'Colour'), description: field(null, null) },
      options: [{ id: 5, fields: { name: field('rot', null) } }, { id: 6, fields: { name: field('blau', 'blue') } }],
    }],
  };

  it('sends only changed groups and options', () => {
    const edit = configuratorState(data);
    expect(configuratorBody(edit, data)).toEqual({});
    edit.groups[1]!.description = 'Colour of the hat';
    edit.options[5] = 'red';
    edit.options[6] = '';
    expect(configuratorBody(edit, data)).toEqual({
      groups: [{ id: 1, values: { description: 'Colour of the hat' } }],
      options: [{ id: 5, values: { name: 'red' } }, { id: 6, values: { name: null } }],
    });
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

// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import {
  addPropertyValue, blogBody, crossSellingBody, crossSellingState, foreignValues, guaranteeYearsError, guaranteeYearsWarning, isWebLink, legalBody, legalHints, legalState,
  propertiesBody, propertyState, withoutLegalAttributes, type ArticleBlog, type ArticleCrossSelling, type ArticleLegal, type PropertyGroup,
} from '../src/features/articles/articleTabs';
import articleTabs from '../src/features/articles/i18n/articleTabs';

const group: PropertyGroup = { id: 3, name: 'Kleidung', sortMode: 3, options: [{ id: 5, name: 'Material', filterable: true }, { id: 4, name: 'Farbe', filterable: true }] };

describe('properties (C3c7)', () => {
  const stored = { changed: null, groupId: 3, canSave: true, values: [{ id: 1, optionId: 4, value: 'rot' }, { id: 2, optionId: 5, value: 'Wolle' }, { id: 9, optionId: 8, value: 'alt' }] };

  it('sends only properties of the group, in its order, new values by text', () => {
    const state = propertyState(stored);
    state[4] = addPropertyValue(state[4]!, { id: null, value: ' blau ' });
    expect(propertiesBody(3, state, group)).toEqual({
      groupId: 3,
      values: [{ optionId: 5, id: 2 }, { optionId: 4, id: 1 }, { optionId: 4, value: 'blau' }],
    });
    expect(foreignValues(state, group)).toBe(1);
    expect(propertiesBody(null, state, group)).toEqual({ groupId: null, values: [] });
  });

  it('does not add a value twice', () => {
    const values = [{ id: 1, value: 'rot' }];
    expect(addPropertyValue(values, { id: null, value: 'ROT' })).toEqual(values);
    expect(addPropertyValue(values, { id: 1, value: 'rot' })).toEqual(values);
    expect(addPropertyValue(values, { id: null, value: '  ' })).toEqual(values);
  });
});

describe('cross-selling (C3c8)', () => {
  const data: ArticleCrossSelling = {
    changed: null,
    accessories: [{ id: 7, number: 'SW7', name: 'Tasche', active: true, mutual: true }],
    similar: [],
    streams: [{ id: 2, name: 'Neu', description: null }],
    links: [{ id: 4, name: 'Hersteller', link: 'https://example.org', newWindow: true, webLink: true }],
    downloads: [{ id: 6, name: 'Anleitung', file: 'media/pdf/a.pdf', url: null }],
    canSave: true,
    canSearchMedia: true,
    canUploadMedia: true,
  };

  it('sends only the changed parts', () => {
    const stored = crossSellingState(data);
    const edit = crossSellingState(data);
    expect(crossSellingBody(edit, stored)).toEqual({});
    edit.accessories[0]!.mutual = false;
    edit.links.push({ id: null, name: ' Video ', link: 'https://example.org/v', newWindow: false });
    expect(crossSellingBody(edit, stored)).toEqual({
      accessories: [{ id: 7, mutual: false }],
      links: [{ id: 4, name: 'Hersteller', link: 'https://example.org', newWindow: true }, { name: 'Video', link: 'https://example.org/v', newWindow: false }],
    });
  });

  it.each([
    ['https://example.org/a?b=1', true],
    ['HTTP://example.org', true],
    ['javascript:alert(1)', false],
    ['javascript://example.org/%0Aalert(1)', false],
    ['data:text/html,x', false],
    ['/relative', false],
    ['//example.org', false],
    ['https:///path', false],
    ['https://example.org/a b', false],
    ['', false],
  ])('isWebLink(%s) = %s', (link, valid) => {
    expect(isWebLink(link)).toBe(valid);
  });
});

describe('blog articles', () => {
  const entry = (id: number) => ({ id, title: `B${id}`, active: true, planned: false, displayDate: null, category: null });
  const stored: ArticleBlog = { changed: 'h:1', blogArticles: [entry(4), entry(7)], shops: [], canSave: true };

  it('sends the assignment only after a change; the order has no meaning', () => {
    expect(blogBody([4, 7], null)).toBeNull();
    expect(blogBody([7, 4], stored)).toBeNull();
    expect(blogBody([7, 9], stored)).toEqual({ blogArticleIds: [7, 9] });
    expect(blogBody([], stored)).toEqual({ blogArticleIds: [] });
  });

  it('has the same texts in both languages', () => {
    expect(Object.keys(articleTabs.en.articleTabs.blog)).toEqual(Object.keys(articleTabs.de.articleTabs.blog));
  });
});

describe('legal information (C3c9)', () => {
  const data: ArticleLegal = {
    changed: null,
    values: { identifier: 'Typ A', warnings: null, guaranteeYears: '5', guaranteeLabel: 'media/image/l.png', perishableNotice: null },
    guaranteeLabelUrl: null,
    hints: [],
    warnings: [],
    manufacturer: null,
    missing: ['manufacturer'],
    settings: { gpsrActive: true, guaranteeLabelActive: true, lowestPriceActive: true },
    manufacturerModuleId: null,
    canSave: true,
    canSearchMedia: true,
    canUploadMedia: true,
  };

  it('sends changed fields, emptied ones as null', () => {
    const edit = legalState(data);
    expect(legalBody(edit, data.values)).toEqual({});
    edit.identifier = '';
    edit.warnings = 'Achtung\r\nheiß ';
    expect(legalBody(edit, data.values)).toEqual({ identifier: null, warnings: 'Achtung\nheiß' });
    edit.perishableNotice = ' Reduziert wegen kurzer Haltbarkeit ';
    expect(legalBody(edit, data.values)).toEqual({ identifier: null, warnings: 'Achtung\nheiß', perishableNotice: 'Reduziert wegen kurzer Haltbarkeit' });
  });

  it('checks the years as the server', () => {
    expect(guaranteeYearsError('')).toBeNull();
    expect(guaranteeYearsError('3,5')).toBeNull();
    expect(guaranteeYearsError('10')).toBeNull();
    expect(guaranteeYearsError('2')).toBeNull();
    expect(guaranteeYearsError('5 Jahre')).toBe('years_format');
  });

  it('only warns about a guarantee of two years or less', () => {
    expect(guaranteeYearsWarning('2')).toBe('years_min');
    expect(guaranteeYearsWarning('2,0')).toBe('years_min');
    expect(guaranteeYearsWarning('1.5')).toBe('years_min');
    expect(guaranteeYearsWarning('2,5')).toBeNull();
    expect(guaranteeYearsWarning('')).toBeNull();
    expect(guaranteeYearsWarning('5 Jahre')).toBeNull();
  });

  it('gives hints for label and years', () => {
    expect(legalHints({ guaranteeYears: '', guaranteeLabel: 'x.png' })).toEqual(['label_without_years']);
    expect(legalHints({ guaranteeYears: '5', guaranteeLabel: '' })).toEqual(['years_without_label']);
    expect(legalHints({ guaranteeYears: '5', guaranteeLabel: 'x.png' })).toEqual([]);
  });

  it('leaves the legal fields out of the attributes card', () => {
    expect(withoutLegalAttributes([{ name: 'attr1' }, { name: 'nuevo5_gpsr_warnings' }, { name: 'nuevo5_guarantee_label' }, { name: 'nuevo5_perishable_notice' }])).toEqual([{ name: 'attr1' }]);
  });
});

describe('texts', () => {
  function keys(value: unknown, prefix = ''): string[] {
    return typeof value === 'object' && value !== null
      ? Object.entries(value).flatMap(([key, item]) => keys(item, `${prefix}${key}.`))
      : [prefix];
  }

  it('has the same keys in German and English', () => {
    expect(keys(articleTabs.en)).toEqual(keys(articleTabs.de));
  });
});

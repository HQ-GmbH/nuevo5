// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import type { ArticleField, Facet, Sorting } from '../src/api/types/search-settings';
import texts from '../src/features/search-settings/i18n';
import {
  changedSettings, criterionKey, facetBody, facetState, hasRange, isEmptyView, ownErrorKey, parameterFor, previewStateOf, removedUnsupported, sortingBody, sortingState, suggestedMode,
} from '../src/features/search-settings/searchSettings';

function facet(extra: Partial<Facet> = {}): Facet {
  return { id: 4, changed: 'x', name: 'Material', active: true, displayInCategories: true, deletable: true, type: 'attribute', className: null, defaultLabel: null, settings: { label: 'Material', field: 'attr1', mode: 'value_list', parameter: 'material' }, ...extra };
}

describe('filters', () => {
  it('sends only what has changed', () => {
    const original = facetState(facet());
    expect(facetBody(original, facetState(facet()))).toEqual({});
    const edited = facetState(facet());
    edited.active = false;
    edited.settings.label = 'Stoff';
    expect(facetBody(original, edited)).toEqual({ active: false, settings: { label: 'Stoff' } });
  });

  it('never sends settings for the filter of a plugin', () => {
    const unknown = facet({ type: 'unknown', className: 'Acme\\ColourFacet', settings: {} });
    const edited = { ...facetState(unknown), name: 'Farbe' };
    expect(facetBody(facetState(unknown), edited)).toEqual({ name: 'Farbe' });
  });

  it('sends everything for a new filter, but no empty choices', () => {
    const edited = facetState(null, 'attribute');
    edited.name = 'Material';
    expect(facetBody(facetState(null, 'attribute'), edited, 'attribute')).toEqual({
      type: 'attribute', name: 'Material', active: true, displayInCategories: true, settings: { label: '', suffix: '', digits: 2, template: null },
    });
  });

  it('leaves the conditions out once a product stream is chosen', () => {
    const conditions = [{ type: 'isNew' }];
    expect(changedSettings({ streamId: null, conditions }, { streamId: 3, conditions: [] })).toEqual({ streamId: 3 });
    expect(changedSettings({ streamId: 3, conditions: [] }, { streamId: null, conditions })).toEqual({ streamId: null, conditions });
  });

  it('suggests a name for the address', () => {
    expect(parameterFor('Größe & Farbe')).toBe('groesse_farbe');
    expect(parameterFor('  2. Wahl ')).toBe('wahl');
    expect(parameterFor('Crème')).toBe('creme');
    expect(parameterFor('A')).toBe('');
    expect(parameterFor('材料')).toBe('');
  });

  it('suggests a presentation that fits the field', () => {
    const field = (input: ArticleField['input'], modes: ArticleField['modes']): ArticleField => ({ name: 'a', label: 'a', help: null, input, modes });
    expect(suggestedMode(field('number', ['value_list', 'radio', 'boolean', 'range']))).toBe('range');
    expect(suggestedMode(field('boolean', ['boolean']))).toBe('boolean');
    expect(suggestedMode(field('text', ['value_list', 'radio', 'boolean']))).toBe('value_list');
    expect(suggestedMode(undefined)).toBe('');
  });

  it('asks for unit and decimals only with a slider', () => {
    expect(hasRange('weight', {})).toBe(true);
    expect(hasRange('attribute', { mode: 'range' })).toBe(true);
    expect(hasRange('attribute', { mode: 'radio' })).toBe(false);
  });
});

describe('sortings', () => {
  const sorting: Sorting = {
    id: 1, changed: 'x', label: 'Preis', defaultLabel: false, active: true, displayInCategories: true, streamCount: 0,
    criteria: [{ type: 'price', direction: 'ASC' }, { type: 'unknown', key: 'Acme\\Margin' }],
  };

  it('names the criteria of plugins the user has removed', () => {
    const edited = sortingState(sorting);
    edited.criteria.pop();
    expect(removedUnsupported(sorting.criteria, edited.criteria)).toEqual(['Acme\\Margin']);
    expect(sortingBody(sortingState(sorting), edited, false)).toEqual({ criteria: [{ type: 'price', direction: 'ASC' }], removeUnsupported: ['Acme\\Margin'] });
  });

  it('notices a new order of the criteria', () => {
    const edited = sortingState(sorting);
    edited.criteria.reverse();
    expect(sortingBody(sortingState(sorting), edited, false)).toEqual({ criteria: edited.criteria });
  });

  it('allows each free text field once', () => {
    expect(criterionKey({ type: 'attribute', field: 'attr1', direction: 'ASC' })).not.toBe(criterionKey({ type: 'attribute', field: 'attr2', direction: 'ASC' }));
  });
});

describe('preview and errors', () => {
  it('tells missing input from an inactive shop and an error', () => {
    expect(previewStateOf({ status: 422, errors: [{ field: 'shopId', code: 'option' }] })).toBe('shop');
    expect(previewStateOf({ status: 422, errors: [{ field: 'settings.field', code: 'required' }] })).toBe('incomplete');
    expect(previewStateOf({ status: 500 })).toBe('failed');
  });

  it('treats a list without values as hidden', () => {
    const view = { label: '', values: [], valueCount: 0, min: null, max: null, suffix: '', digits: 0 };
    expect(isEmptyView({ ...view, kind: 'list' })).toBe(true);
    expect(isEmptyView({ ...view, kind: 'checkbox' })).toBe(false);
  });

  it('has a text for each code and type in both languages', () => {
    for (const { searchSettings } of [texts.de, texts.en]) {
      expect(Object.keys(searchSettings.error)).toEqual(['html', 'template', 'parameter', 'reserved']);
      for (const type of ['price', 'name', 'number', 'popularity', 'releaseDate', 'stock', 'manufacturer', 'deliveryTime', 'manual']) {
        expect(searchSettings.criterion).toHaveProperty(type);
        expect(searchSettings.directions).toHaveProperty(`${type}ASC`);
        expect(searchSettings.directions).toHaveProperty(`${type}DESC`);
      }
    }
    expect(ownErrorKey('reserved')).toBe('searchSettings.error.reserved');
    expect(ownErrorKey('required')).toBeNull();
  });
});

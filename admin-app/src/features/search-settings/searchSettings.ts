// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Search, filters and sortings: edit states, what is sent when saving, and what the pages derive from the data.
import type { Problem } from '../../api/client';
import type { ArticleField, Facet, FacetSettings, FacetView, NewFacetType, Sorting, SortingCriterion } from '../../api/types/search-settings';

export const DEFAULT_SHOP = 1;

/** Highest value a relevance usually has; the bar in the list ends there. */
export const USUAL_RELEVANCE = 100;

function differs(a: unknown, b: unknown): boolean {
  return JSON.stringify(a) !== JSON.stringify(b);
}

export interface FacetEdit {
  name: string;
  active: boolean;
  displayInCategories: boolean;
  settings: FacetSettings;
}

const NEW_SETTINGS: Record<NewFacetType, FacetSettings> = {
  attribute: { label: '', field: '', mode: '', parameter: '', suffix: '', digits: 2, template: null },
  combined: { label: '', parameter: '', streamId: null, conditions: [], unsupportedConditions: [] },
};

export function facetState(facet: Facet | null, type: NewFacetType = 'attribute'): FacetEdit {
  // As text, because the state may be a proxy of Vue
  return JSON.parse(JSON.stringify(facet
    ? { name: facet.name, active: facet.active, displayInCategories: facet.displayInCategories, settings: facet.settings }
    : { name: '', active: true, displayInCategories: true, settings: NEW_SETTINGS[type] })) as FacetEdit;
}

/** Settings that differ from the saved ones; with a stream the conditions are left out, as the filter then has none. */
export function changedSettings(original: FacetSettings, edited: FacetSettings, all = false): FacetSettings {
  const entries = Object.entries(edited).filter(([key, value]) => all || differs(original[key as keyof FacetSettings], value));
  const settings = Object.fromEntries(entries) as FacetSettings;
  if (typeof edited.streamId === 'number') {
    delete settings.conditions;
    delete settings.unsupportedConditions;
  }

  return settings;
}

/** Fields that differ from the saved state; for a new filter ($type) everything. */
export function facetBody(original: FacetEdit, edited: FacetEdit, type: NewFacetType | null = null): Record<string, unknown> {
  const body: Record<string, unknown> = type !== null ? { type } : {};
  for (const key of ['name', 'active', 'displayInCategories'] as const) {
    if (type !== null || original[key] !== edited[key]) {
      body[key] = edited[key];
    }
  }
  const settings = changedSettings(original.settings, edited.settings, type !== null);
  if (type !== null) {
    // Empty values: the API then says "please fill in" instead of "choose from the list"
    delete settings.unsupportedConditions;
    for (const key of ['field', 'mode', 'parameter'] as const) {
      if (settings[key] === '') {
        delete settings[key];
      }
    }
  }
  if (Object.keys(settings).length > 0) {
    body.settings = settings;
  }

  return body;
}

const UMLAUTS: Record<string, string> = { ä: 'ae', ö: 'oe', ü: 'ue', ß: 'ss' };

/** Name in the address suggested for a label: "Größe & Farbe" becomes "groesse_farbe"; empty if nothing is left. */
export function parameterFor(label: string): string {
  const name = label
    .toLowerCase()
    .replace(/[äöüß]/g, (letter) => UMLAUTS[letter] ?? letter)
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .replace(/[^a-z0-9]+/g, '_')
    .replace(/^[0-9_]+|_+$/g, '')
    .slice(0, 100);

  return name.length > 1 ? name : '';
}

/** Way to show a field that suits most: a tick for yes/no, a slider for numbers, else several values. */
export function suggestedMode(field: ArticleField | undefined): string {
  if (field === undefined) {
    return '';
  }

  return field.input === 'number' && field.modes.includes('range') ? 'range' : field.modes[0] ?? '';
}

/** Whether a slider belongs to the filter, so that unit and decimals matter. */
export function hasRange(type: string, settings: FacetSettings): boolean {
  return ['weight', 'length', 'height', 'width'].includes(type) || (type === 'attribute' && settings.mode === 'range');
}

export interface SortingEdit {
  label: string;
  active: boolean;
  displayInCategories: boolean;
  criteria: SortingCriterion[];
}

export function sortingState(sorting: Sorting | null): SortingEdit {
  return JSON.parse(JSON.stringify({
    label: sorting?.label ?? '',
    active: sorting?.active ?? true,
    displayInCategories: sorting?.displayInCategories ?? true,
    criteria: sorting?.criteria ?? [],
  })) as SortingEdit;
}

/** Name of a criterion within a sorting; each may be there once. */
export function criterionKey(criterion: SortingCriterion): string {
  return [criterion.type, criterion.field ?? criterion.key ?? ''].join('|');
}

/** Stored criteria of plugins that the user has removed. */
export function removedUnsupported(original: SortingCriterion[], edited: SortingCriterion[]): string[] {
  const kept = new Set(edited.map((criterion) => criterion.key));

  return original.flatMap((criterion) => (criterion.key !== undefined && !kept.has(criterion.key) ? [criterion.key] : []));
}

/** Fields that differ from the saved state; for a new sorting everything. */
export function sortingBody(original: SortingEdit, edited: SortingEdit, isNew: boolean): Record<string, unknown> {
  const body: Record<string, unknown> = {};
  for (const key of ['label', 'active', 'displayInCategories', 'criteria'] as const) {
    if (isNew || differs(original[key], edited[key])) {
      body[key] = edited[key];
    }
  }
  const removed = removedUnsupported(original.criteria, edited.criteria);

  return removed.length > 0 ? { ...body, removeUnsupported: removed } : body;
}

export type PreviewState = 'idle' | 'incomplete' | 'shop' | 'failed';

/** Why there is no preview: something not filled in yet, a shop that is not active, or an error. */
export function previewStateOf(problem: Pick<Problem, 'status' | 'errors'>): PreviewState {
  if (problem.status !== 422) {
    return 'failed';
  }

  return (problem.errors ?? []).some((error) => error.field === 'shopId') ? 'shop' : 'incomplete';
}

/** Whether visitors see the filter: with one value there is nothing to choose, but the shop shows it. */
export function isEmptyView(view: FacetView): boolean {
  return ['list', 'radio', 'tree', 'rating'].includes(view.kind) && view.valueCount === 0;
}

/** Whether categories without an own choice show it; the shop removes the category filter from every category page. */
export function shownInCategories(item: { type?: string; displayInCategories: boolean }): boolean {
  return item.displayInCategories && item.type !== 'category';
}

/** Key of a text for error codes that only this module has. */
export function ownErrorKey(code: string): string | null {
  return ['html', 'template', 'parameter', 'reserved'].includes(code) ? `searchSettings.error.${code}` : null;
}

// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Form of a category and helpers of the pages, without Vue
import type { Category, CategoryValues } from '../../api/types/categories';

/** The root of the tree; categories below it are main categories. */
export const ROOT = 1;

/** The form keeps empty texts as "", the API stores them as "not set". */
export type CategoryForm = { [K in keyof CategoryValues]: CategoryValues[K] extends string | null ? string : CategoryValues[K] };

export const EMPTY_FORM: Readonly<CategoryForm> = {
  name: '', active: true, blog: false, hideTop: false, external: '', externalTarget: '', template: '', productBoxLayout: 'extend',
  streamId: null, mediaId: null, cmsHeadline: '', cmsText: '', metaTitle: '', metaDescription: '', metaKeywords: '', shopIds: [], blockedCustomerGroupIds: [],
};

export function categoryForm(category: CategoryValues | null): CategoryForm {
  const form: Record<string, unknown> = {};
  for (const key of Object.keys(EMPTY_FORM) as Array<keyof CategoryForm>) {
    const value = (category ?? EMPTY_FORM)[key];
    form[key] = Array.isArray(value) ? [...value] : value ?? (typeof EMPTY_FORM[key] === 'string' ? '' : null);
  }

  return form as CategoryForm;
}

/** Without a layout of its own a category takes the one above, just as with "extend". */
export function shownLayout(form: Pick<CategoryForm, 'productBoxLayout'>): string {
  return form.productBoxLayout || 'extend';
}

/** Fields that differ from the saved ones; the order of shops and customer groups does not matter. */
export function categoryChanges(form: CategoryForm, saved: CategoryForm): Partial<CategoryForm> {
  const comparable = (value: unknown): string => JSON.stringify(Array.isArray(value) ? [...value].sort((a, b) => a - b) : value ?? '');

  return Object.fromEntries(Object.entries(form).filter(([key, value]) => comparable(value) !== comparable(saved[key as keyof CategoryForm])));
}

export type SearchPreview = { title: string; url: string; description: string };

/** Lengths search engines usually show; longer texts are cut off there. */
export const TITLE_LENGTH = 60;
export const DESCRIPTION_LENGTH = 155;

function shorten(text: string, length: number): string {
  const plain = text.replace(/\s+/g, ' ').trim();

  return plain.length > length ? `${plain.slice(0, length).trimEnd()} …` : plain;
}

/** Search result as the shop's data would show it: without own texts the name and the start of the description. */
export function searchPreview(form: Pick<CategoryForm, 'name' | 'metaTitle' | 'metaDescription' | 'cmsText'>, url: string | null): SearchPreview {
  // only shown as text, never as HTML
  const text = form.cmsText.replace(/<(script|style)\b[\s\S]*?<\/\1>|<[^>]*>/gi, ' ').replace(/&nbsp;/g, ' ').replace(/&amp;/g, '&');

  return {
    title: shorten(form.metaTitle || form.name, TITLE_LENGTH),
    url: url ?? '',
    description: shorten(form.metaDescription || text, DESCRIPTION_LENGTH),
  };
}

/** "Shop > Clothing > Shoes" */
export function pathText(category: Pick<Category, 'path'>): string {
  return category.path.map((item) => item.name).join(' › ');
}

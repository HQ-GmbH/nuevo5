// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import type { CategoryValues } from '../src/api/types/categories';
import { categoryChanges, categoryForm, EMPTY_FORM, pathText, searchPreview, shownLayout } from '../src/features/categories/categories';
import { categoryTabs } from '../src/features/categories/categoryTabs';

const STORED: CategoryValues = {
  name: 'Schuhe', active: true, blog: false, hideTop: false, external: null, externalTarget: null, template: null, productBoxLayout: null,
  streamId: null, mediaId: 7, cmsHeadline: null, cmsText: '<p>Hallo</p>', metaTitle: null, metaDescription: null, metaKeywords: null, shopIds: [1, 2], blockedCustomerGroupIds: [],
};

describe('form of a category', () => {
  it('sends nothing without a change', () => {
    expect(categoryChanges(categoryForm(STORED), categoryForm(STORED))).toEqual({});
    expect(categoryForm(null)).toEqual(EMPTY_FORM);
    expect(categoryForm(null).shopIds).not.toBe(EMPTY_FORM.shopIds);
  });

  it('keeps unset texts apart from the defaults of a new category', () => {
    expect(categoryForm(STORED)).toMatchObject({ external: '', productBoxLayout: '', streamId: null, mediaId: 7 });
  });

  it('shows the effective layout of a category without its own', () => {
    expect(shownLayout(categoryForm(STORED))).toBe('extend');
    expect(shownLayout({ productBoxLayout: 'image' })).toBe('image');
  });

  it('sends changed fields only, without the order of lists', () => {
    const form = { ...categoryForm(STORED), name: 'Stiefel', mediaId: null, shopIds: [2, 1] };
    expect(categoryChanges(form, categoryForm(STORED))).toEqual({ name: 'Stiefel', mediaId: null });
  });
});

describe('texts beside the form', () => {
  it('shows the search result with the fallbacks', () => {
    const form = { name: 'Schuhe', metaTitle: '', metaDescription: '', cmsText: '<p>Alle  <b>Schuhe</b></p><script>x</script>' };
    expect(searchPreview(form, null)).toMatchObject({ title: 'Schuhe', url: '' });
    expect(searchPreview(form, null).description).toContain('Alle Schuhe');
    const long = searchPreview({ ...form, metaTitle: 'a'.repeat(100), metaDescription: 'Kurz' }, 'https://example.org/');
    expect(long.title).toBe(`${'a'.repeat(60)} …`);
    expect(long.description).toBe('Kurz');
  });

  it('names the categories above', () => {
    expect(pathText({ path: [{ id: 3, name: 'Deutsch' }, { id: 5, name: 'Mode' }] })).toBe('Deutsch › Mode');
  });
});

describe('tabs of other modules', () => {
  it('sorts them and knows their module', () => {
    const component = (): Promise<never> => Promise.reject(new Error());
    const tabs = categoryTabs({
      '../b/categoryTabs.ts': [{ key: 'late', title: 'b.late', order: 20, component }],
      '../a/categoryTabs.ts': [{ key: 'early', title: 'a.early', order: 10, component }],
    });
    expect(tabs.map((tab) => [tab.key, tab.module])).toEqual([['early', 'a'], ['late', 'b']]);
  });
});

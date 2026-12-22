// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import type { BlogArticle, BlogCategory } from '../src/api/types/blog';
import { blogBody, blogState, blogStatus, categoryLoader, cleanTags, copyTitle, escapeHtml, previewOf, stars } from '../src/features/blog/blog';

const STORED: BlogArticle = {
  id: 7, title: 'Holz pflegen', active: true, planned: false, displayDate: '2026-12-01 08:30:15', categoryId: 5, category: 'Deutsch > Magazin', categoryActive: true, authorId: 2, author: 'Demo', views: 3,
  pendingComments: 1, comments: 2, shopIds: [2, 1], shortDescription: 'Kurz', description: '<p>a</p>\r\n', template: '', metaTitle: '', metaKeywords: '', metaDescription: '', tags: ['Holz'], mediaIds: [11, 12],
  previewMediaId: 12, media: [], articleIds: [21, 22], attributes: { own: null, attribute1: 'x' }, addresses: [], changed: 'h',
};

describe('form of an article', () => {
  it('sends nothing when nothing changed', () => {
    expect(blogBody(blogState(STORED), blogState(STORED))).toEqual({});
    const same = { ...blogState(STORED), shopIds: [1, 2], attributes: { own: '', attribute1: 'x' } };
    expect(blogBody(blogState(STORED), same)).toEqual({});
  });

  it('sends only what changed', () => {
    const edit = { ...blogState(STORED), title: 'Neu', time: '09:00', categoryId: 6, authorId: null, mediaIds: [12, 11], tags: [], attributes: { own: 'y', attribute1: 'x' } };
    expect(blogBody(blogState(STORED), edit)).toEqual({ title: 'Neu', displayDate: '2026-12-01 09:00', categoryId: 6, authorId: null, mediaIds: [12, 11], tags: [], attributes: { own: 'y' } });
    // without a date the API names the missing field
    expect(blogBody(blogState(STORED), { ...blogState(STORED), date: '' })).toEqual({ displayDate: '' });
    // a cleared input
    expect(blogBody(blogState({ ...STORED, metaTitle: 'a' }), { ...blogState(STORED), metaTitle: null as unknown as string })).toEqual({ metaTitle: '' });
  });

  it('starts a new article inactive and now', () => {
    expect(blogState(null, new Date(2026, 11, 3, 7, 5))).toMatchObject({ active: false, date: '2026-12-03', time: '07:05', categoryId: null });
  });

  it('always has exactly one preview picture', () => {
    expect(previewOf([1, 2], 2)).toBe(2);
    expect(previewOf([1, 3], 2)).toBe(1);
    expect(previewOf([1, 3], null)).toBe(1);
    expect(previewOf([], 2)).toBeNull();
  });

  it('cleans tags', () => {
    expect(cleanTags([' Holz ', 'holz', 'Küche, Bad,', ''])).toEqual(['Holz', 'Küche', 'Bad']);
  });

  it('keeps the title of a copy within the column and never cuts a character in two', () => {
    expect(copyTitle('ä'.repeat(300))).toHaveLength(255);
    expect(copyTitle(` ${'a'.repeat(10)} `)).toBe('a'.repeat(10));
  });

  it('shows typed text in the preview as text', () => {
    expect(escapeHtml('<b>&</b>')).toBe('&lt;b&gt;&amp;&lt;/b&gt;');
  });
});

describe('overview', () => {
  const category = (id: number, parentId: number, blog = true): BlogCategory => ({ id, parentId, name: `C${id}`, path: '', active: true, blog });
  const load = categoryLoader(() => Promise.resolve([category(3, 1, false), category(5, 3), category(6, 5), category(9, 8)]));

  it('builds the tree and keeps categories without their parent', async () => {
    expect(await load(null, 0)).toMatchObject({ total: 2, items: [{ id: 3, childCount: 1, blog: false }, { id: 9, childCount: 0 }] });
    expect(await load(5, 0)).toMatchObject({ total: 1, items: [{ id: 6, childCount: 0 }] });
  });

  it('names the status', () => {
    expect([blogStatus({ active: true, planned: true }), blogStatus({ active: true, planned: false }), blogStatus({ active: false, planned: false })]).toEqual(['planned', 'active', 'inactive']);
  });

  it('turns points into stars', () => {
    expect(stars(7)).toEqual(['full', 'full', 'full', 'half', 'empty']);
    expect(stars(0)).toEqual(Array(5).fill('empty'));
    expect(stars(99)).toEqual(Array(5).fill('full'));
  });
});

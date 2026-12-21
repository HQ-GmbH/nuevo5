// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import {
  addCategory, categoriesBody, categoryLabel, childCategory, inShopTree, removeCategory, seoChoices, setSeoCategory, treeEntry,
  type ArticleCategory,
} from '../src/features/articles/articleCategories';
import {
  addMedia, addRule, imagesBody, imagesSignature, imageState, mediaSrc, missingAlt, missingAltCount, moveImage, removeImage, ruleLabel, setMain,
  type ArticleImage, type ArticleMedia, type ConfiguratorGroup,
} from '../src/features/articles/articleImages';
import i18n from '../src/features/articles/i18n/articleCategoriesImages';

function category(id: number, name: string, pathIds: number[] = [], path: string[] = []): ArticleCategory {
  return { id, name, path, pathIds, active: true, blog: false };
}

describe('article categories', () => {
  const tea = category(7, 'Tee', [3, 5], ['Deutsch', 'Getränke']);
  const english = category(9, 'Tea', [4], ['English']);

  it('labels a category with its path', () => {
    expect(categoryLabel(tea)).toBe('Deutsch › Getränke › Tee');
    expect(categoryLabel(category(3, 'Deutsch'))).toBe('Deutsch');
  });

  it('offers only categories of the shop tree as SEO category', () => {
    const shop = { id: 1, name: 'Deutsch', mainId: null, categoryId: 3 };
    expect(inShopTree(tea, shop)).toBe(true);
    expect(inShopTree(category(3, 'Deutsch'), shop)).toBe(true);
    expect(inShopTree(english, shop)).toBe(false);
    expect(inShopTree(tea, { categoryId: null })).toBe(false);
    expect(seoChoices([tea, english], shop)).toEqual([tea]);
  });

  it('adds once, sorted by name, and removes with the SEO choice', () => {
    const list = addCategory(addCategory([tea], english), english);
    expect(list.map((item) => item.id)).toEqual([9, 7]);
    const removed = removeCategory(list, [{ shopId: 1, categoryId: 7 }, { shopId: 2, categoryId: 9 }], 7);
    expect(removed.categories.map((item) => item.id)).toEqual([9]);
    expect(removed.seo).toEqual([{ shopId: 2, categoryId: 9 }]);
  });

  it('sets and clears the SEO category per shop', () => {
    let seo = setSeoCategory([], 2, 9);
    seo = setSeoCategory(seo, 1, 7);
    expect(seo).toEqual([{ shopId: 1, categoryId: 7 }, { shopId: 2, categoryId: 9 }]);
    seo = setSeoCategory(seo, 1, 9);
    expect(seo).toEqual([{ shopId: 1, categoryId: 9 }, { shopId: 2, categoryId: 9 }]);
    expect(setSeoCategory(seo, 2, null)).toEqual([{ shopId: 1, categoryId: 9 }]);
  });

  it('builds the request body without SEO categories of removed categories', () => {
    expect(categoriesBody([tea, english], [{ shopId: 2, categoryId: 9 }, { shopId: 1, categoryId: 99 }])).toEqual({
      categories: [7, 9],
      seoCategories: [{ shopId: 2, categoryId: 9 }],
    });
  });

  it('derives the path of tree children from their parent', () => {
    const node = { id: 11, name: 'Grüner Tee', active: false, blog: false, childCount: 0 };
    expect(childCategory(node, tea)).toEqual({ id: 11, name: 'Grüner Tee', path: ['Deutsch', 'Getränke', 'Tee'], pathIds: [3, 5, 7], active: false, blog: false });
    expect(childCategory(node, null).pathIds).toEqual([]);
    expect(treeEntry(tea, 2)).toMatchObject({ open: false, loading: false, children: [], total: 0, childCount: 2 });
  });
});

function image(id: number, description = '', main = false): ArticleImage {
  return {
    id, mediaId: id + 100, main, position: id, description, name: `bild${id}`, extension: 'jpg', width: 800, height: 600,
    url: null, previewPath: `media/image/thumbnail/bild${id}_140x140.jpg`, path: `media/image/bild${id}.jpg`, mappings: [], variantImages: 0,
  };
}

function media(id: number): ArticleMedia {
  return { mediaId: id, name: `neu${id}`, extension: 'png', width: 10, height: 10, albumId: -1, album: 'Artikel', created: null, url: null, path: null, previewPath: null, type: 'IMAGE', file: null };
}

const groups: ConfiguratorGroup[] = [
  { id: 1, name: 'Farbe', options: [{ id: 10, name: 'Rot' }, { id: 11, name: 'Blau' }] },
  { id: 2, name: 'Größe', options: [{ id: 20, name: 'L' }] },
];

describe('article images', () => {
  it('orders by buttons and dragging', () => {
    const state = imageState([image(1, 'a', true), image(2), image(3)]);
    expect(moveImage(state, 2, 0).map((item) => item.id)).toEqual([3, 1, 2]);
    expect(moveImage(state, 0, 1).map((item) => item.id)).toEqual([2, 1, 3]);
    expect(moveImage(state, 0, -1)).toBe(state);
    expect(moveImage(state, 2, 3)).toBe(state);
  });

  it('sets one main image and keeps one after removing', () => {
    const state = setMain(imageState([image(1, 'a', true), image(2)]), 1);
    expect(state.map((item) => item.main)).toEqual([false, true]);
    expect(removeImage(state, 1).map((item) => [item.id, item.main])).toEqual([[1, true]]);
    expect(removeImage(state, 0).map((item) => [item.id, item.main])).toEqual([[2, true]]);
  });

  it('adds media once; the first image becomes main', () => {
    const first = addMedia([], media(5));
    expect(first).toHaveLength(1);
    expect(first[0]).toMatchObject({ id: null, mediaId: 5, main: true, description: '' });
    expect(addMedia(first, media(5))).toBe(first);
    expect(addMedia(first, media(6))[1]?.main).toBe(false);
  });

  it('counts missing alternative texts (hint only)', () => {
    const state = imageState([image(1, 'Kanne'), image(2, '  '), image(3)]);
    expect(missingAlt(state[1]!)).toBe(true);
    expect(missingAltCount(state)).toBe(2);
  });

  it('builds the request body; rules only when changed', () => {
    const state = addMedia(imageState([image(1, ' Kanne ', true)]), media(5));
    expect(imagesBody(state)).toEqual({ images: [
      { id: 1, main: true, description: 'Kanne' },
      { mediaId: 5, main: false, description: '' },
    ] });
    const ruled = state.map((item, index) => (index === 0 ? { ...item, mappings: [[10, 20]], mappingsChanged: true } : item));
    expect(imagesBody(ruled).images[0]).toEqual({ id: 1, main: true, description: 'Kanne', mappings: [[10, 20]] });
    expect(imagesSignature(ruled)).not.toBe(imagesSignature(state));
  });

  it('builds image addresses only for plain media paths', () => {
    expect(mediaSrc('/shop', 'media/image/thumbnail/a b_140x140.jpg')).toBe('/shop/media/image/thumbnail/a%20b_140x140.jpg');
    expect(mediaSrc('', 'media/image/a.jpg')).toBe('/media/image/a.jpg');
    expect(mediaSrc('/shop', null)).toBeNull();
    expect(mediaSrc('/shop', 'https://example.org/a.jpg')).toBeNull();
    expect(mediaSrc('/shop', 'media/../config.php')).toBeNull();
    expect(mediaSrc('/shop', 'media//a.jpg')).toBeNull();
  });

  it('describes and checks variant rules', () => {
    expect(ruleLabel([10, 20], groups, 'und')).toBe('Farbe: Rot und Größe: L');
    expect(ruleLabel([99], groups, 'und')).toBe('#99');
    expect(addRule([], [20, 10], groups)).toEqual([[10, 20]]);
    expect(addRule([[10, 20]], [20, 10], groups)).toBe('duplicate');
    expect(addRule([], [10, 11], groups)).toBe('same_group');
    expect(addRule([], [], groups)).toBe('empty');
  });
});

describe('texts', () => {
  function keys(value: unknown, prefix = ''): string[] {
    if (typeof value !== 'object' || value === null) {
      return [prefix];
    }
    return Object.entries(value).flatMap(([key, child]) => keys(child, prefix ? `${prefix}.${key}` : key)).sort();
  }

  it('has the same keys in German and English', () => {
    expect(keys(i18n.en)).toEqual(keys(i18n.de));
  });
});

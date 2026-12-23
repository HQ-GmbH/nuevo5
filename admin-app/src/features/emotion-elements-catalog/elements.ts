// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Article, article slider, category teaser, manufacturer slider, blog and content type: all have the same form
// (docs/backend/emotion-elements-catalog.md).
import type { EmotionElementType, ElementValues } from '../emotion-designer/registry';
import { manufacturerNames } from './catalogForm';

const form: EmotionElementType['form'] = () => import('./CatalogForm.vue');

/**
 * Without a category the shop shows nothing in these sliders. The classic module saved them nevertheless, so the general
 * check leaves old gaps alone; as soon as the content of the element changes, the category is required.
 */
function missingCategory({ article_slider_type: type, article_slider_category: category }: ElementValues): boolean {
  return typeof type === 'string' && !['selected_article', 'selected_variant', 'product_stream'].includes(type) && category === null;
}

export const CATALOG_ELEMENTS: readonly EmotionElementType[] = [
  { xType: 'emotion-components-article', form },
  { xType: 'emotion-components-article-slider', form, validate: (values): Record<string, string> => (missingCategory(values) ? { article_slider_category: 'required' } : {}) },
  { xType: 'emotion-components-category-teaser', form },
  {
    xType: 'emotion-components-manufacturer-slider',
    form,
    summary: ({ manufacturer_type: type, manufacturer_slider_title: title, selected_manufacturers: rows }) => {
      const text = type === 'selected_manufacturers' && !title ? manufacturerNames(rows) : '';
      return text === '' ? {} : { text };
    },
  },
  { xType: 'emotion-components-blog', form },
  { xType: 'emotion-components-content-type', form },
];

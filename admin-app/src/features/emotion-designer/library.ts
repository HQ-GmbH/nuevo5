// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { EmotionComponent } from '../../api/types/emotions';

export interface LibraryItem {
  component: EmotionComponent;
  name: string;
  /** Path data; only plugins bring one */
  icon: string | null;
  /** Why it cannot be added; null: it can */
  problem: 'plugin' | 'field' | null;
}

/** Order of the core in the library, most used first; elements of plugins follow by name. */
const ORDER = [
  'banner', 'banner-slider', 'article', 'article-slider', 'category-teaser', 'manufacturer-slider', 'blog', 'html-element', 'html-video', 'youtube', 'html-code', 'iframe', 'content-type',
].map((name) => `emotion-components-${name}`);

export function libraryItems(components: Iterable<EmotionComponent>, problem: (component: EmotionComponent) => LibraryItem['problem'], pluginName: (name: string) => string, locale: string, icon: (xType: string) => string | null = () => null): LibraryItem[] {
  const rank = ({ component }: LibraryItem): number => {
    const index = component.plugin === null ? ORDER.indexOf(component.xType) : -1;
    return index < 0 ? ORDER.length : index;
  };

  return [...components]
    .map((component): LibraryItem => ({ component, name: component.plugin === null ? component.name : pluginName(component.name), icon: icon(component.xType), problem: problem(component) }))
    .sort((a, b) => rank(a) - rank(b) || a.name.localeCompare(b.name, locale));
}

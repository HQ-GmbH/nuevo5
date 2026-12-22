// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Further tabs of a category page. Another module adds them with a file src/features/<module>/categoryTabs.ts whose
// default export is a list of CategoryTab; no file of this module changes. Its texts come from its module.ts.
import type { Component } from 'vue';

export interface CategoryTab {
  key: string;
  /** i18n key of the title */
  title: string;
  order: number;
  /**
   * Gets the prop "category" (Category) and emits "changed" after saving something the page shows, with { from, to } if the
   * time of change of the category itself has moved. Stays in memory while another tab is open (KeepAlive): load again in
   * onActivated(), and use a single root element. Unsaved input is reported with "dirty" (boolean), the page asks before it is lost.
   */
  component: () => Promise<{ default: Component }>;
  /** Not for new or blog categories by default; answers whether the tab is shown for the category */
  visible?: (category: { blog: boolean; parentId: number }) => boolean;
}

export interface RegisteredCategoryTab extends CategoryTab {
  /** Folder of the module that adds the tab */
  module: string;
}

/** Tabs of all modules in their order; $files as import.meta.glob() returns them. */
export function categoryTabs(files: Record<string, readonly CategoryTab[]>): RegisteredCategoryTab[] {
  return Object.entries(files)
    .flatMap(([path, tabs]) => tabs.map((tab) => ({ ...tab, module: path.split('/').at(-2) ?? path })))
    .sort((a, b) => a.order - b.order || a.key.localeCompare(b.key));
}

export const CATEGORY_TABS = categoryTabs(import.meta.glob<CategoryTab[]>(['../*/categoryTabs.ts', '!./categoryTabs.ts'], { eager: true, import: 'default' }));

// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Shared components loaded on demand together with their texts (i18n/shared.ts), for components used on pages that do not
// list these texts in their module.ts (ConfigForm, ResourceList, HtmlEditor).
import { type Component, defineAsyncComponent } from 'vue';
import { loadSharedMessages } from './i18n';

export function sharedComponent<T extends Component>(load: () => Promise<{ default: T }>): T {
  return defineAsyncComponent(async (): Promise<T> => {
    const [component] = await Promise.all([load(), loadSharedMessages()]);
    return component.default;
  });
}

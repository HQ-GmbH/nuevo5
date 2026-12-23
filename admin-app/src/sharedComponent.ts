// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Shared components loaded on demand together with their texts (i18n/shared.ts), for components used on pages that do not
// list these texts in their module.ts (ConfigForm, ResourceList, HtmlEditor).
import { type Component, defineAsyncComponent } from 'vue';
import { loadExportMessages, loadExtensionMessages, loadSharedMessages } from './i18n';

type Loader<T> = () => Promise<{ default: T }>;

function withTexts<T extends Component>(load: Loader<T>, texts: () => Promise<void>): T {
  return defineAsyncComponent(async (): Promise<T> => {
    const [component] = await Promise.all([load(), texts()]);
    return component.default;
  });
}

export function sharedComponent<T extends Component>(load: Loader<T>): T {
  return withTexts(load, loadSharedMessages);
}

/** Parts of the shell for plugins with their own texts */
export function extensionComponent<T extends Component>(load: Loader<T>): T {
  return withTexts(load, loadExtensionMessages);
}

/** The export button of ResourceList with its own texts */
export function exportComponent<T extends Component>(load: Loader<T>): T {
  return withTexts(load, loadExportMessages);
}

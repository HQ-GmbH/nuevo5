// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// The global search for the head of the layout, loaded with its texts when it is opened for the first time:
//
//   const search = ref(false);
//   <GlobalSearch v-if="searchRequested" v-model:open="search" :entries="navigation" />
//
// "entries" is the main menu as shown (label, route, legacyId, shortcut, children); without it the menu of
// buildNavigation() is searched. The search gives the focus back to the button when it closes.
import { defineAsyncComponent } from 'vue';
import { loadSearchMessages } from './i18n';

export const GlobalSearch = defineAsyncComponent(async () => {
  const [component] = await Promise.all([import('./components/GlobalSearch.vue'), loadSearchMessages()]);
  return component.default;
});

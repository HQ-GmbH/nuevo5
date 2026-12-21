// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import 'vuetify/styles';
import { createVuetify } from 'vuetify';
import { aliases, mdi } from 'vuetify/iconsets/mdi-svg';
import {
  VAlert, VApp, VAppBar, VAppBarNavIcon, VAppBarTitle, VAutocomplete, VBtn, VCard, VCardActions, VCardText, VCardTitle,
  VCheckbox, VChip, VCol, VCombobox, VContainer, VDataTable, VDataTableServer, VDialog, VDivider, VFileInput, VForm, VIcon, VInput, VList, VListGroup, VListItem, VListSubheader, VMain, VMenu, VNavigationDrawer, VPagination, VProgressLinear,
  VRow, VSelect, VSpacer, VSwitch, VTab, VTable, VTabs, VTextarea, VTextField,
  VBtnToggle, VCardItem, VCardSubtitle, VCheckboxBtn, VChipGroup, VRadio, VRadioGroup, VSheet, VSnackbar, VWindow, VWindowItem,
} from 'vuetify/components';

/** Reads the CSP nonce the server put into the page, so Vuetify's theme styles are allowed. */
function cspNonce(): string | undefined {
  return document.querySelector<HTMLMetaElement>('meta[name="csp-nonce"]')?.content || undefined;
}

export const vuetify = createVuetify({
  components: {
    VAlert, VApp, VAppBar, VAppBarNavIcon, VAppBarTitle, VAutocomplete, VBtn, VCard, VCardActions, VCardText, VCardTitle,
    VCheckbox, VChip, VCol, VCombobox, VContainer, VDataTable, VDataTableServer, VDialog, VDivider, VFileInput, VForm, VIcon, VInput, VList, VListGroup, VListItem, VListSubheader, VMain, VMenu, VNavigationDrawer, VPagination, VProgressLinear,
    VRow, VSelect, VSpacer, VSwitch, VTab, VTable, VTabs, VTextarea, VTextField,
    VBtnToggle, VCardItem, VCardSubtitle, VCheckboxBtn, VChipGroup, VRadio, VRadioGroup, VSheet, VSnackbar, VWindow, VWindowItem,
  },
  icons: { defaultSet: 'mdi', aliases, sets: { mdi } },
  theme: {
    cspNonce: cspNonce(),
    defaultTheme: 'nuevo5',
    themes: {
      nuevo5: {
        dark: false,
        // warning and success darker than Vuetify's defaults: text in tonal chips and alerts keeps a contrast of at least 4.5:1
        // primary: nuevo5 petrol (build/branding/nuevo5-signet.svg), white text on it 6.1:1
        colors: { primary: '#0B6E69', secondary: '#4A6572', error: '#B00020', warning: '#8A4F00', success: '#1B5E20' },
      },
    },
  },
});

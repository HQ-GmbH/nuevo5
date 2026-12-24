// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import 'vuetify/styles';
import { createVuetify } from 'vuetify';
import { storedTheme, THEMES, themeName } from '../theme';
import { aliases, mdi } from 'vuetify/iconsets/mdi-svg';
import { de, en } from 'vuetify/locale';
import {
  VAlert, VApp, VAppBar, VAppBarNavIcon, VAppBarTitle, VAutocomplete, VBtn, VCard, VCardActions, VCardText,
  VCheckbox, VChip, VCol, VCombobox, VContainer, VDivider, VFileInput, VForm, VIcon, VInput, VList, VListGroup, VListItem, VListSubheader, VMain, VMenu, VNavigationDrawer, VPagination, VProgressLinear, VThemeProvider,
  VRow, VSelect, VSpacer, VSwitch, VTab, VTable, VTabs, VTextarea, VTextField,
  VBtnToggle, VCardItem, VCardSubtitle, VCheckboxBtn, VChipGroup, VRadio, VRadioGroup, VSheet, VSnackbar, VWindow, VWindowItem,
} from 'vuetify/components';
import { NamedCardTitle as VCardTitle, NamedDialog as VDialog } from '../components/namedDialog';
import { QuietDataTable as VDataTable, QuietDataTableServer as VDataTableServer } from '../components/quietDataTable';

/** Reads the CSP nonce the server put into the page, so Vuetify's theme styles are allowed. */
function cspNonce(): string | undefined {
  return document.querySelector<HTMLMetaElement>('meta[name="csp-nonce"]')?.content || undefined;
}

export const vuetify = createVuetify({
  components: {
    VAlert, VApp, VAppBar, VAppBarNavIcon, VAppBarTitle, VAutocomplete, VBtn, VCard, VCardActions, VCardText, VCardTitle,
    VCheckbox, VChip, VCol, VCombobox, VContainer, VDataTable, VDataTableServer, VDialog, VDivider, VFileInput, VForm, VIcon, VInput, VList, VListGroup, VListItem, VListSubheader, VMain, VMenu, VNavigationDrawer, VPagination, VProgressLinear, VThemeProvider,
    VRow, VSelect, VSpacer, VSwitch, VTab, VTable, VTabs, VTextarea, VTextField,
    VBtnToggle, VCardItem, VCardSubtitle, VCheckboxBtn, VChipGroup, VRadio, VRadioGroup, VSheet, VSnackbar, VWindow, VWindowItem,
  },
  // names of buttons inside the components, e.g. "Clear"; the language follows the backend (main.ts)
  locale: { locale: 'de', fallback: 'en', messages: { de, en } },
  icons: { defaultSet: 'mdi', aliases, sets: { mdi } },
  theme: {
    cspNonce: cspNonce(),
    defaultTheme: themeName(storedTheme()),
    themes: { ...THEMES },
  },
  // Radii and fields of the design (docs/backend/shell.md); sizes and fonts are in styles/backend.css
  defaults: {
    VBtn: { rounded: 'lg' },
    VCard: { rounded: 'lg', flat: true, border: true },
    VAlert: { rounded: 'lg' },
    VChip: { rounded: 'pill' },
    VTextField: { variant: 'outlined' },
    VTextarea: { variant: 'outlined' },
    VSelect: { variant: 'outlined' },
    VAutocomplete: { variant: 'outlined' },
    VCombobox: { variant: 'outlined' },
    VFileInput: { variant: 'outlined' },
    VTabs: { color: 'primary' },
    VMenu: { VCard: { flat: false }, VList: { rounded: 'lg' } },
    VDialog: { VCard: { rounded: 'xl', border: false } },
  },
});

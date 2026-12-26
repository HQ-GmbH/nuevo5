// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { createPinia } from 'pinia';
import { createApp, watch } from 'vue';
import { AdminApiClient } from './api/client';
import App from './App.vue';
import { readConfig } from './config';
import { closeDeleted } from './deletedRecords';
import { i18n, toLocale } from './i18n';
import { askForPassword } from './passwordPrompt';
import { vuetify } from './plugins/vuetify';
import { reportPageFailure } from './pageFailure';
import { createAdminRouter } from './router';
import { useOpenTabsStore } from './stores/openTabs';
import { useSessionStore } from './stores/session';
import { applyTheme, followSystem, storedTheme } from './theme';
import './styles/backend.css';

const config = readConfig();
const app = createApp(App);
const pinia = createPinia();
app.use(pinia);

const router = createAdminRouter(config);
const session = useSessionStore();
const api = new AdminApiClient(config, undefined, () => {
  session.expired();
  // The emergency page explains what works without a session: signing in may fail as well while a plugin stops the shop
  if (router.currentRoute.value.name !== 'plugin-rescue') {
    void router.replace({ name: 'login' });
  }
});
api.setPasswordPrompt(askForPassword);
api.setDeletionListener((...request) => closeDeleted(useOpenTabsStore(), ...request));
session.use(api);

// Language of the signed-in user, once known. Other changes of the store keep the language chosen in the account menu.
let appliedLocale: string | null | undefined;
session.$subscribe((_mutation, state) => {
  const userLocale = state.session?.user.locale;
  if (userLocale === appliedLocale) {
    return;
  }
  appliedLocale = userLocale;
  if (userLocale) {
    i18n.global.locale.value = toLocale(userLocale);
    document.documentElement.lang = i18n.global.locale.value;
  }
});

watch(i18n.global.locale, (locale) => {
  vuetify.locale.current.value = locale;
}, { immediate: true });

// Before the first paint; the layout applies the setting of the user
applyTheme(storedTheme(), vuetify.theme.change);
followSystem(vuetify.theme.change);
router.onError((_error, to) => reportPageFailure(to.fullPath));

app.provide('config', config);
app.use(i18n);
app.use(vuetify);
app.use(router);
app.mount('#app');

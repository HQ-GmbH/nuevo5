<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
import { mdiLogout, mdiTranslate } from '@mdi/js';
import { inject, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import BrandSignet from '../components/BrandSignet.vue';
import LegalNotice from '../components/LegalNotice.vue';
import MainMenu from '../components/MainMenu.vue';
import { legacyBackendUrl, type AdminConfig } from '../config';
import { LOCALES, type Locale } from '../i18n';
import { useSessionStore } from '../stores/session';

defineProps<{ fluid?: boolean }>();

const { t, locale } = useI18n();
const session = useSessionStore();
const router = useRouter();
const config = inject<AdminConfig>('config')!;

const drawer = ref(true);
const menuError = ref(false);

onMounted(async () => {
  try {
    await session.loadMenu();
  } catch {
    menuError.value = true;
  }
});

function setLocale(value: Locale): void {
  locale.value = value;
  document.documentElement.lang = value;
}

async function logout(): Promise<void> {
  await session.logout().catch(() => undefined);
  await router.replace({ name: 'login' });
}
</script>

<template>
  <a href="#main" class="skip-link">{{ t('app.skipToContent') }}</a>
  <v-app-bar color="primary" density="comfortable">
    <v-app-bar-nav-icon :aria-label="t('shell.toggleMenu')" @click="drawer = !drawer" />
    <BrandSignet :size="30" outline class="ml-1" />
    <v-app-bar-title class="ml-3">nuevo5</v-app-bar-title>
    <v-btn :href="legacyBackendUrl(config)" target="_blank" rel="noopener" variant="text">{{ t('shell.classicBackend') }}</v-btn>
    <v-menu>
      <template #activator="{ props }">
        <v-btn v-bind="props" :icon="mdiTranslate" :aria-label="t('shell.language')" />
      </template>
      <v-list>
        <v-list-item v-for="code in LOCALES" :key="code" :title="code.toUpperCase()" :active="locale === code" @click="setLocale(code)" />
      </v-list>
    </v-menu>
    <LegalNotice />
    <v-btn :prepend-icon="mdiLogout" variant="text" @click="logout">{{ t('shell.logout') }}</v-btn>
  </v-app-bar>
  <v-navigation-drawer v-model="drawer" width="300">
    <nav :aria-label="t('shell.menu')">
      <p v-if="session.session" class="px-4 pt-4 text-body-2">{{ t('shell.signedInAs', { name: session.session.user.name || session.session.user.username }) }}</p>
      <v-alert v-if="menuError" type="warning" variant="tonal" class="ma-2">{{ t('menu.loadFailed') }}</v-alert>
      <v-list density="compact" open-strategy="multiple">
        <MainMenu :items="session.menu" />
      </v-list>
      <v-divider />
      <v-list density="compact">
        <v-list-item :title="t('customers.nav')" :to="{ name: 'customers' }" />
        <v-list-item :title="t('streams.nav')" :to="{ name: 'customer-streams' }" />
        <v-list-item :title="t('orderList.nav')" :to="{ name: 'orders' }" />
        <v-list-item :title="t('articles.nav')" :to="{ name: 'articles' }" />
        <v-list-item :title="t('importExport.nav')" :to="{ name: 'article-import' }" />
        <v-list-item :title="t('gpsr.nav')" :to="{ name: 'gpsr' }" />
        <v-list-item :title="t('datev.nav')" :to="{ name: 'datev-export' }" />
        <v-list-item :title="t('datev.navSettings')" :to="{ name: 'datev-settings' }" />
        <v-list-item :title="t('cancelledOrders.nav')" :to="{ name: 'cancelled-orders' }" />
        <v-list-item :title="t('plugins.nav')" :to="{ name: 'plugins' }" />
        <v-list-item :title="t('pluginConfig.nav')" :to="{ name: 'plugin-config' }" />
        <v-list-item v-if="session.session?.user.role?.admin" :title="t('migration.nav')" :to="{ name: 'plugin-migration' }" />
        <v-list-item :title="t('tokens.nav')" :to="{ name: 'integration-tokens' }" />
      </v-list>
    </nav>
  </v-navigation-drawer>
  <v-main id="main" tabindex="-1">
    <v-container :fluid="fluid" :class="{ 'pa-0': fluid }">
      <slot />
    </v-container>
  </v-main>
</template>

<style scoped>
.skip-link {
  position: absolute;
  left: -9999px;
  z-index: 10000;
}
.skip-link:focus {
  left: 8px;
  top: 8px;
  padding: 8px 12px;
  background: #fff;
  color: #000;
}
</style>

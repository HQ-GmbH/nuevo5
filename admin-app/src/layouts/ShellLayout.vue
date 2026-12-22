<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Head, main menu and content area around every page except the sign-in (parent route in router.ts)
import { mdiAccountCircleOutline, mdiAccountCogOutline, mdiBroom, mdiHomeOutline, mdiLogout, mdiOpenInNew, mdiPlusCircleMultipleOutline, mdiTranslate } from '@mdi/js';
import { computed, inject, onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { useDisplay } from 'vuetify';
import { askToClearCaches, CLEAR_RIGHTS, clearRequested, isClearShortcut } from '../clearCaches';
import BrandSignet from '../components/BrandSignet.vue';
import LegalNotice from '../components/LegalNotice.vue';
import MainMenu from '../components/MainMenu.vue';
import { legacyBackendUrl, type AdminConfig } from '../config';
import { LOCALES, type Locale } from '../i18n';
import { useMenuReload } from '../menuReload';
import { buildNavigation } from '../navigation';
import { passwordQuestion } from '../passwordPrompt';
import { sharedComponent } from '../sharedComponent';
import { useSessionStore } from '../stores/session';

// only when an action asks for the password
const PasswordPrompt = sharedComponent(() => import('../components/PasswordPrompt.vue'));

// with the first question about clearing caches
const ClearCaches = sharedComponent(() => import('../components/ClearCaches.vue'));

const { t, locale } = useI18n();
const session = useSessionStore();
const route = useRoute();
const router = useRouter();
// Whole width instead of a centred column
const fluid = computed(() => route.meta.fluid === true);
const config = inject<AdminConfig>('config')!;
const { smAndDown } = useDisplay();

// null: Vuetify decides (open on wide screens, closed on small ones)
const drawer = ref<boolean | null>(null);
const { failed: menuError } = useMenuReload(route, session);

// Classic menu with the pages of the new backend in place of their Ext JS modules (navigation.ts)
const navigation = computed(() => buildNavigation(session.menu, (key, values) => t(key, values ?? {}), { admin: session.session?.user.role?.admin === true }));
const userName = computed(() => session.session?.user.name || session.session?.user.username || '');

const canClearCaches = computed(() => session.canAny(CLEAR_RIGHTS));

/** Shortcut of the classic backend; not while another dialog is open. */
function onKeydown(event: KeyboardEvent): void {
  if (canClearCaches.value && isClearShortcut(event) && document.querySelector('.v-dialog.v-overlay--active') === null) {
    event.preventDefault();
    void askToClearCaches();
  }
}
onMounted(() => window.addEventListener('keydown', onKeydown));
onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown));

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
  <v-app-bar color="primary" density="compact" flat>
    <v-app-bar-nav-icon :aria-label="t('shell.toggleMenu')" :aria-expanded="drawer !== false" aria-controls="main-menu" @click="drawer = !drawer" />
    <router-link :to="{ name: 'home' }" class="shell-brand" :aria-label="t('shell.home')">
      <BrandSignet :size="26" outline />
      <span class="shell-brand__name">nuevo5</span>
    </router-link>
    <v-spacer />
    <v-btn v-if="canClearCaches" :icon="mdiBroom" :aria-label="t('shell.clearCaches')" :title="t('shell.clearCaches')" aria-haspopup="dialog" aria-keyshortcuts="Control+Alt+X" @click="askToClearCaches()" />
    <v-btn
      :href="legacyBackendUrl(config)"
      target="_blank"
      rel="noopener"
      variant="text"
      :icon="smAndDown"
      :append-icon="smAndDown ? undefined : mdiOpenInNew"
      :aria-label="smAndDown ? t('shell.classicBackend') : undefined"
      :title="t('shell.classicBackendHint')"
    >
      <v-icon v-if="smAndDown" :icon="mdiOpenInNew" />
      <template v-else>{{ t('shell.classicBackend') }}</template>
    </v-btn>
    <v-menu>
      <template #activator="{ props }">
        <v-btn v-bind="props" :icon="mdiTranslate" :aria-label="t('shell.language')" :title="t('shell.language')" />
      </template>
      <v-list density="compact" :aria-label="t('shell.language')">
        <v-list-item v-for="code in LOCALES" :key="code" :title="t(`shell.locales.${code}`)" :active="locale === code" :lang="code" @click="setLocale(code)" />
      </v-list>
    </v-menu>
    <v-menu>
      <template #activator="{ props }">
        <v-btn v-bind="props" :icon="mdiAccountCircleOutline" :aria-label="t('shell.account', { name: userName })" :title="userName" class="mr-1" />
      </template>
      <v-list density="compact" min-width="220">
        <v-list-item v-if="userName" :title="userName" :subtitle="session.session?.user.role?.name ?? undefined" />
        <v-divider v-if="userName" class="my-1" />
        <v-list-item :prepend-icon="mdiAccountCogOutline" :title="t('shell.profile')" :to="{ name: 'profile' }" />
        <v-list-item :prepend-icon="mdiLogout" :title="t('shell.logout')" @click="logout" />
      </v-list>
    </v-menu>
  </v-app-bar>
  <v-navigation-drawer id="main-menu" v-model="drawer" width="280">
    <nav :aria-label="t('shell.menu')" class="shell-nav">
      <v-alert v-if="menuError" type="warning" variant="tonal" density="compact" class="ma-2">{{ t('menu.loadFailed') }}</v-alert>
      <!-- "group": the entries are links and buttons, which the role "list" of Vuetify does not allow as children -->
      <v-list density="compact" nav open-strategy="multiple" class="shell-nav__list" role="group">
        <v-list-item :title="t('shell.home')" :prepend-icon="mdiHomeOutline" :to="{ name: 'home' }" exact />
        <MainMenu :items="navigation.entries" />
        <!-- Pages of the new backend without a matching entry in the classic menu for this role -->
        <v-list-group v-if="navigation.others.length > 0" value="others">
          <template #activator="{ props, isOpen }">
            <v-list-item v-bind="props" role="button" :aria-expanded="isOpen" :aria-selected="undefined" :title="t('shell.morePages')" :prepend-icon="mdiPlusCircleMultipleOutline" />
          </template>
          <MainMenu :items="navigation.others" />
        </v-list-group>
      </v-list>
    </nav>
    <template #append>
      <div class="shell-nav__footer">
        <LegalNotice variant="plain" />
      </div>
    </template>
  </v-navigation-drawer>
  <v-main id="main" tabindex="-1">
    <v-container :fluid="fluid" :class="{ 'pa-0': fluid }">
      <router-view />
    </v-container>
  </v-main>
  <ClearCaches v-if="clearRequested" />
  <PasswordPrompt v-if="passwordQuestion" :question="passwordQuestion" />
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
.shell-brand {
  display: inline-flex;
  align-items: center;
  gap: 10px;
  margin-left: 4px;
  padding: 4px 8px;
  border-radius: 4px;
  color: inherit;
  text-decoration: none;
}
.shell-brand:focus-visible {
  outline: 2px solid #fff;
  outline-offset: 2px;
}
.shell-brand__name {
  font-size: 1.125rem;
  font-weight: 500;
  letter-spacing: 0.01em;
}
.shell-nav__list :deep(.v-list-group__items .v-list-item) {
  padding-inline-start: 44px !important;
}
.shell-nav__list :deep(.v-list-group__items .v-list-group__items .v-list-item) {
  padding-inline-start: 60px !important;
}
.shell-nav__footer {
  padding: 4px 8px 8px;
  border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}
</style>

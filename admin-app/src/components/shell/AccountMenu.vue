<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Account of the signed-in user: profile, language, light or dark, signing out.
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { LOCALES, type Locale } from '../../i18n';
import { useShellSettings } from '../../shellSettings';
import { useSessionStore } from '../../stores/session';
import { THEME_CHOICES } from '../../theme';
import { initials } from './initials';

const emit = defineEmits<{ logout: [] }>();
const { t, locale } = useI18n();
const session = useSessionStore();
const settings = useShellSettings();
const open = ref(false);
const name = computed(() => session.session?.user.name || session.session?.user.username || '');

function setLocale(value: Locale): void {
  locale.value = value;
  document.documentElement.lang = value;
}
</script>

<template>
  <v-menu v-model="open" :close-on-content-click="false" location="bottom end">
    <template #activator="{ props: activator }">
      <button v-bind="activator" type="button" class="account" :aria-label="`${initials(name)}, ${t('shell.account', { name })}`" :title="name" aria-haspopup="true">
        <span class="account__initials" aria-hidden="true">{{ initials(name) }}</span>
      </button>
    </template>
    <div class="account-menu">
      <div class="account-menu__head">
        <strong>{{ name }}</strong>
        <span v-if="session.session?.user.role?.name">{{ session.session.user.role.name }}</span>
      </div>
      <router-link :to="{ name: 'profile' }" class="account-menu__item" @click="open = false">{{ t('shell.profile') }}</router-link>
      <div class="account-menu__group" role="group" :aria-label="t('shell.language')">
        <div class="account-menu__caption" aria-hidden="true">{{ t('shell.language') }}</div>
        <div class="account-menu__choices">
          <button v-for="code in LOCALES" :key="code" type="button" :lang="code" :aria-pressed="locale === code" class="account-menu__choice" @click="setLocale(code)">{{ t(`shell.locales.${code}`) }}</button>
        </div>
      </div>
      <div class="account-menu__group" role="group" :aria-label="t('shell.theme')">
        <div class="account-menu__caption" aria-hidden="true">{{ t('shell.theme') }}</div>
        <div class="account-menu__choices">
          <button v-for="choice in THEME_CHOICES" :key="choice" type="button" :aria-pressed="settings.value.value.theme === choice" class="account-menu__choice" @click="settings.update({ theme: choice })">{{ t(`shell.themes.${choice}`) }}</button>
        </div>
      </div>
      <button type="button" class="account-menu__item account-menu__item--last" @click="emit('logout')">{{ t('shell.logout') }}</button>
    </div>
  </v-menu>
</template>

<style scoped>
.account {
  flex: none;
  width: 44px;
  height: 44px;
  padding: 6px;
  border: 0;
  border-radius: 8px;
  background: transparent;
  cursor: pointer;
}
.account__initials {
  display: grid;
  place-items: center;
  width: 32px;
  height: 32px;
  border-radius: 50%;
  background: #dce4e2;
  color: #0f2524;
  font: 600 0.75rem/1rem var(--v-font-body);
}
.account-menu {
  width: 300px;
  max-width: calc(100vw - 32px);
  padding: 8px 0;
  overflow-y: auto;
  border: 1px solid rgb(var(--v-border-color));
  border-radius: 12px;
  background: rgb(var(--v-theme-surface-bright));
  color: rgb(var(--v-theme-on-surface));
  box-shadow: 0 8px 24px rgba(15, 37, 36, 0.24);
}
.account-menu__head {
  display: flex;
  flex-direction: column;
  padding: 8px 16px 12px;
  border-bottom: 1px solid rgb(var(--v-border-color));
}
.account-menu__head span,
.account-menu__caption {
  color: rgb(var(--v-theme-muted));
}
.account-menu__item {
  display: flex;
  align-items: center;
  width: 100%;
  min-height: 44px;
  padding: 0 16px;
  border: 0;
  background: transparent;
  color: inherit;
  font: inherit;
  text-align: start;
  text-decoration: none;
  cursor: pointer;
}
.account-menu__item:hover {
  background: rgb(var(--v-theme-selection));
}
.account-menu__item:focus-visible {
  outline-offset: -3px;
}
.account-menu__item--last {
  margin-top: 8px;
  border-top: 1px solid rgb(var(--v-border-color));
}
.account-menu__group {
  padding: 8px 16px;
}
.account-menu__caption {
  margin-bottom: 6px;
  font-size: 0.75rem;
  line-height: 1rem;
}
.account-menu__choices {
  display: flex;
  gap: 6px;
}
.account-menu__choice {
  flex: 1 1 0;
  min-height: 40px;
  padding: 0 8px;
  border: 1px solid rgb(var(--v-theme-muted));
  border-radius: 8px;
  background: transparent;
  color: inherit;
  font: inherit;
  cursor: pointer;
}
.account-menu__choice[aria-pressed='true'] {
  border-color: rgb(var(--v-theme-primary));
  background: rgb(var(--v-theme-selection));
  font-weight: 600;
}
</style>

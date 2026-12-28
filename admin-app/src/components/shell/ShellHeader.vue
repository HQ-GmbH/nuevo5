<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Header: brand, search, new records, caches, shop, classic backend, help and account. On phones only the title of the
// page with the way back and the classic backend; the rest is in the menu page (MobileNav.vue).
import { mdiArrowLeft, mdiHelpCircleOutline, mdiMagnify, mdiOpenInNew, mdiPlus, mdiSwapHorizontal } from '@mdi/js';
import { useI18n } from 'vue-i18n';
import type { RouteLocationRaw } from 'vue-router';
import BrandSignet from '../BrandSignet.vue';
import AccountMenu from './AccountMenu.vue';
import type { HelpItem, ShopLink } from './shellActions';
import { searchProviders } from '../../shellSearch';

defineProps<{
  mobile: boolean;
  /** Between phone and desktop: buttons without text where it does not fit */
  narrow: boolean;
  /** Shown on phones; empty: the brand instead, as on the start page */
  title: string;
  /** Page of a single record: the way back instead of the brand (phones) */
  back: RouteLocationRaw | null;
  creatable: ReadonlyArray<{ route: string; label: string }>;
  canClearCaches: boolean;
  shops: readonly ShopLink[];
  help: readonly HelpItem[];
  /** Address of the classic backend */
  classic: string;
}>();
const emit = defineEmits<{ search: []; clearCaches: []; logout: [] }>();
const { t } = useI18n();
</script>

<template>
  <v-app-bar color="bar" height="56" flat class="shell-header">
    <div class="shell-header__row">
      <template v-if="mobile">
        <router-link v-if="back" :to="back" class="shell-header__back" :aria-label="t('shell.back')"><v-icon :icon="mdiArrowLeft" /></router-link>
        <!-- the heading of the page itself follows in the content -->
        <span v-if="title" class="shell-header__title" aria-hidden="true">{{ title }}</span>
        <router-link v-else :to="{ name: 'home' }" class="shell-header__brand" :aria-label="t('shell.home')">
          <BrandSignet :size="28" outline /><span>nuevo<span class="shell-header__five">5</span></span>
        </router-link>
        <span v-if="!back && shops[0]" class="shell-header__shop">{{ shops[0].name }}</span>
        <v-btn :href="classic" target="_blank" rel="noopener" :icon="mdiSwapHorizontal" variant="text" class="shell-header__classic" :aria-label="t('shell.classicBackend')" :title="t('shell.classicBackend')" />
      </template>
      <template v-else>
        <router-link :to="{ name: 'home' }" class="shell-header__brand" :class="{ 'shell-header__brand--wide': !narrow }" :aria-label="t('shell.home')">
          <BrandSignet :size="28" outline /><span>nuevo<span class="shell-header__five">5</span></span>
        </router-link>
        <button type="button" class="shell-header__search" aria-haspopup="dialog" aria-keyshortcuts="Control+K" @click="emit('search')">
          <v-icon :icon="mdiMagnify" size="20" />
          <span class="shell-header__search-text">{{ t(searchProviders().length > 0 ? 'shell.searchLong' : 'shell.searchPages') }}</span>
          <kbd class="shell-header__key">{{ t('shell.searchKey') }}</kbd>
        </button>
        <div class="shell-header__actions">
          <v-menu v-if="creatable.length > 0" location="bottom end">
            <template #activator="{ props: activator }">
              <v-btn v-bind="activator" color="primary" variant="flat" :prepend-icon="mdiPlus" class="shell-header__new">{{ t('shell.create') }}</v-btn>
            </template>
            <v-list>
              <!-- An entry with an address has the role "link", which a list may only contain inside a list item -->
              <div v-for="item in creatable" :key="item.route" role="listitem">
                <v-list-item :title="item.label" :to="{ name: item.route }" :active="false" />
              </div>
            </v-list>
          </v-menu>
          <v-btn v-if="canClearCaches" variant="text" class="shell-header__plain" :title="t('shell.clearCachesKey')" aria-haspopup="dialog" aria-keyshortcuts="Control+Alt+X" @click="emit('clearCaches')">{{ t('shell.clearCaches') }}</v-btn>
          <v-btn v-if="shops.length === 1" :href="shops[0]!.href" target="_blank" rel="noopener" variant="text" class="shell-header__plain" :title="t('shell.newTab')">{{ t('shell.viewShop') }}</v-btn>
          <v-menu v-else-if="shops.length > 1" location="bottom end">
            <template #activator="{ props: activator }">
              <v-btn v-bind="activator" variant="text" class="shell-header__plain">{{ t('shell.viewShop') }}</v-btn>
            </template>
            <v-list :aria-label="t('shell.viewShop')">
              <!-- An entry with an address has the role "link", which a list may only contain inside a list item -->
              <div v-for="shop in shops" :key="shop.id" role="listitem">
                <v-list-item :title="shop.name" :href="shop.href" target="_blank" rel="noopener" :append-icon="mdiOpenInNew" />
              </div>
            </v-list>
          </v-menu>
          <v-btn v-if="narrow" :href="classic" target="_blank" rel="noopener" :icon="mdiSwapHorizontal" variant="text" density="comfortable" :aria-label="t('shell.classicBackend')" :title="t('shell.classicBackend')" />
          <v-btn v-else :href="classic" target="_blank" rel="noopener" variant="text" :prepend-icon="mdiSwapHorizontal" class="shell-header__plain" :title="t('shell.newTab')">{{ t('shell.classicBackend') }}</v-btn>
          <v-menu location="bottom end">
            <template #activator="{ props: activator }">
              <v-btn v-bind="activator" :icon="mdiHelpCircleOutline" variant="text" density="comfortable" :aria-label="t('shell.help')" :title="t('shell.help')" />
            </template>
            <v-list :aria-label="t('shell.help')">
              <template v-for="item in help" :key="item.key">
                <div v-if="item.href || item.to" role="listitem">
                  <v-list-item
                    :title="item.label"
                    :href="item.href"
                    :to="item.to"
                    :target="item.href ? '_blank' : undefined"
                    :rel="item.href ? 'noopener' : undefined"
                    :append-icon="item.href ? mdiOpenInNew : undefined"
                    :active="false"
                    @click="item.run?.()"
                  />
                </div>
                <v-list-item v-else :title="item.label" :active="false" @click="item.run?.()" />
              </template>
            </v-list>
          </v-menu>
          <AccountMenu @logout="emit('logout')" />
        </div>
      </template>
    </div>
  </v-app-bar>
</template>

<style scoped>
.v-theme--dark.shell-header {
  border-bottom: 1px solid rgb(var(--v-border-color));
}
.shell-header__row {
  display: flex;
  align-items: center;
  gap: 16px;
  width: 100%;
  height: 100%;
  padding: 6px 16px;
}
.shell-header__brand {
  display: inline-flex;
  flex: none;
  align-items: center;
  gap: 8px;
  min-height: 44px;
  color: #fff;
  font: 700 1.25rem/1.5rem var(--v-font-heading);
  text-decoration: none;
}
.shell-header__brand--wide {
  min-width: 300px;
}
.shell-header__five {
  color: #ff8a5b;
}
.shell-header__search {
  display: flex;
  flex: 0 1 520px;
  align-items: center;
  gap: 10px;
  min-width: 44px;
  min-height: 40px;
  padding: 0 12px;
  border: 1px solid #6f8683;
  border-radius: 8px;
  background: transparent;
  color: #dce4e2;
  font: inherit;
  text-align: start;
  cursor: pointer;
}
.shell-header__search:hover {
  border-color: #dce4e2;
}
.shell-header__search-text {
  flex: 1;
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.shell-header__key {
  flex: none;
  padding: 1px 6px;
  border: 1px solid #6f8683;
  border-radius: 4px;
  background: transparent;
  font: 400 0.75rem/1rem var(--v-font-body);
}
.shell-header__actions {
  display: flex;
  flex: 1 0 auto;
  align-items: center;
  justify-content: flex-end;
  gap: 4px;
}
.shell-header__plain {
  padding: 0 12px;
  font-weight: 400;
}
.shell-header__new {
  --v-theme-primary: 11, 110, 105;
  --v-theme-on-primary: 255, 255, 255;
  padding: 0 12px;
}
.shell-header__title {
  flex: 1;
  min-width: 0;
  overflow: hidden;
  font: 600 1.125rem/1.5rem var(--v-font-heading);
  text-overflow: ellipsis;
  white-space: nowrap;
}
.shell-header__shop {
  margin-inline-start: auto;
  max-width: 45%;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.shell-header__classic {
  flex: none;
  margin-inline: auto -12px;
}
.shell-header__title ~ .shell-header__classic,
.shell-header__shop ~ .shell-header__classic {
  margin-inline-start: 0;
}
.shell-header__back {
  display: grid;
  flex: none;
  place-items: center;
  width: 44px;
  height: 44px;
  margin-inline-start: -12px;
  color: #fff;
}
</style>

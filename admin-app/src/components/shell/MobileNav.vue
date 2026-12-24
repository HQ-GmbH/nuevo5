<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Phones: bar at the bottom with the most used areas, the search and the page with the whole menu.
import { mdiArrowLeft, mdiChevronRight } from '@mdi/js';
import { computed, nextTick, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { type RouteLocationRaw, useRoute } from 'vue-router';
import { entryRoute } from '../../navigation';
import { useShellSettings } from '../../shellSettings';
import AccountMenu from './AccountMenu.vue';
import AreaIcon from './AreaIcon.vue';
import NavPanel from './NavPanel.vue';
import type { HelpItem, ShopLink } from './shellActions';
import type { PanelArea } from './shellNavigation';

const props = defineProps<{
  areas: PanelArea[];
  activeArea: string;
  activeEntry: string | null;
  canClearCaches: boolean;
  shops: readonly ShopLink[];
  help: readonly HelpItem[];
  failed: boolean;
}>();
const emit = defineEmits<{ search: []; clearCaches: []; about: []; favorites: []; logout: [] }>();
const { t, te } = useI18n();
const route = useRoute();
const settings = useShellSettings();

const open = ref(false);
const chosen = ref<string | null>(null);
const showHelp = ref(false);
const area = computed(() => props.areas.find((item) => item.id === chosen.value) ?? null);
const heading = ref<HTMLElement | null>(null);

/** The first entry of the area, e.g. the list of the orders */
const quick = computed(() => (['orders', 'articles'] as const).flatMap((id) => {
  const entry = props.areas.find((item) => item.id === id)?.sections[0]?.entries[0];
  return entry === undefined ? [] : [{ id, label: t(`nav.areas.${id}`), to: entryRoute(entry) as RouteLocationRaw }];
}));

watch(() => route.fullPath, () => {
  open.value = false;
});
watch(open, (value) => {
  if (value) {
    chosen.value = null;
    showHelp.value = false;
  }
});

function pick(id: string | null): void {
  chosen.value = id;
  void nextTick(() => heading.value?.focus());
}

/** Closes the menu first: the dialogs give the focus back to the page. */
function leave(action: () => void): void {
  open.value = false;
  action();
}

function short(item: PanelArea): string {
  return te(`nav.short.${item.id}`) ? t(`nav.short.${item.id}`) : item.sections.flatMap((section) => section.entries.map((entry) => entry.label)).slice(0, 3).join(', ');
}
</script>

<template>
  <nav :aria-label="t('nav.menu')" class="mobile-nav bg-bar">
    <router-link :to="{ name: 'home' }" class="mobile-nav__item" :class="{ 'mobile-nav__item--active': activeArea === 'today' && !open }" active-class="" exact-active-class="" :aria-current="route.name === 'home' ? 'page' : undefined"><AreaIcon name="today" />{{ t('nav.areas.today') }}</router-link>
    <router-link v-for="item in quick" :key="item.id" :to="item.to" class="mobile-nav__item" :class="{ 'mobile-nav__item--active': activeArea === item.id && !open }" active-class="" exact-active-class="" :aria-current="activeArea === item.id ? 'true' : undefined"><AreaIcon :name="item.id" />{{ item.label }}</router-link>
    <button type="button" class="mobile-nav__item" aria-haspopup="dialog" @click="leave(() => emit('search'))"><AreaIcon name="search" />{{ t('shell.search') }}</button>
    <button type="button" class="mobile-nav__item" :class="{ 'mobile-nav__item--active': open }" aria-haspopup="dialog" :aria-expanded="open" @click="open = !open"><AreaIcon name="menu" />{{ t('shell.menu') }}</button>
  </nav>

  <v-dialog v-model="open" fullscreen :scrim="false" transition="dialog-bottom-transition" :aria-label="t('nav.menu')">
    <div class="mobile-menu">
      <div class="mobile-menu__head bg-bar">
        <button v-if="area" type="button" class="mobile-menu__back" :aria-label="t('shell.back')" @click="pick(null)"><v-icon :icon="mdiArrowLeft" /></button>
        <h2 ref="heading" tabindex="-1" class="mobile-menu__title">{{ area ? area.title : t('shell.menu') }}</h2>
        <v-spacer />
        <AccountMenu v-if="!area" @logout="emit('logout')" />
        <button type="button" class="mobile-menu__close" @click="open = false">{{ t('about.close') }}</button>
      </div>
      <div class="mobile-menu__body">
        <v-alert v-if="failed" type="warning" variant="tonal" density="compact" class="mb-2">{{ t('menu.loadFailed') }}</v-alert>
        <template v-if="area">
          <NavPanel :sections="area.sections" :active="activeEntry" :hints="settings.value.value.menuHints" @open="open = false" />
        </template>
        <template v-else>
          <ul class="mobile-menu__areas">
            <li v-for="item in areas" :key="item.id">
              <button type="button" class="mobile-menu__area" @click="pick(item.id)">
                <span><strong>{{ item.id === 'today' ? item.title : item.label }}</strong><span>{{ short(item) }}</span></span>
                <v-icon :icon="mdiChevronRight" size="20" />
              </button>
            </li>
          </ul>
          <div class="mobile-menu__actions">
            <v-btn v-if="canClearCaches" variant="outlined" @click="leave(() => emit('clearCaches'))">{{ t('shell.clearCaches') }}</v-btn>
            <v-btn v-for="shop in shops" :key="shop.id" variant="outlined" :href="shop.href" target="_blank" rel="noopener">{{ shops.length > 1 ? `${t('shell.viewShop')}: ${shop.name}` : t('shell.viewShop') }}</v-btn>
            <v-btn variant="outlined" :aria-expanded="showHelp" @click="showHelp = !showHelp">{{ t('shell.help') }}</v-btn>
            <v-btn variant="outlined" @click="leave(() => emit('favorites'))">{{ t('nav.favoritesEdit') }}</v-btn>
          </div>
          <v-list v-if="showHelp" :aria-label="t('shell.help')">
            <template v-for="item in help" :key="item.key">
              <!-- An entry with an address has the role "link", which a list may only contain inside a list item -->
              <div v-if="item.href || item.to" role="listitem">
                <v-list-item :title="item.label" :href="item.href" :to="item.to" :target="item.href ? '_blank' : undefined" :rel="item.href ? 'noopener' : undefined" :active="false" @click="item.run && leave(item.run)" />
              </div>
              <v-list-item v-else :title="item.label" :active="false" @click="item.run && leave(item.run)" />
            </template>
          </v-list>
          <v-btn variant="text" color="primary" class="align-self-start" @click="leave(() => emit('about'))">{{ t('nav.license') }}</v-btn>
        </template>
      </div>
    </div>
  </v-dialog>
</template>

<style scoped>
.mobile-nav {
  position: fixed;
  right: 0;
  bottom: 0;
  left: 0;
  z-index: 1005;
  display: flex;
  gap: 2px;
  padding: 6px 6px calc(6px + env(safe-area-inset-bottom));
}
.mobile-nav__item {
  display: flex;
  flex: 1 1 0;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 2px;
  min-width: 0;
  min-height: 60px;
  padding: 0 2px;
  border: 0;
  border-radius: 8px;
  background: transparent;
  color: #fff;
  font: 400 0.75rem/1rem var(--v-font-body);
  text-decoration: none;
  cursor: pointer;
}
.mobile-nav__item--active {
  background: #0b6e69;
}
.mobile-nav__item:focus-visible {
  outline-offset: -3px;
}
.mobile-menu {
  display: flex;
  flex-direction: column;
  height: 100%;
  background: rgb(var(--v-theme-surface));
  color: rgb(var(--v-theme-on-surface));
}
.mobile-menu__head {
  display: flex;
  flex: none;
  align-items: center;
  gap: 8px;
  min-height: 56px;
  padding: 6px 16px;
}
.mobile-menu__title:focus-visible {
  outline: none;
}
.mobile-menu__back,
.mobile-menu__close {
  min-width: 44px;
  min-height: 44px;
  border: 0;
  background: transparent;
  color: #fff;
  font: inherit;
  cursor: pointer;
}
.mobile-menu__back {
  margin-inline-start: -12px;
}
.mobile-menu__body {
  display: flex;
  flex: 1;
  flex-direction: column;
  gap: 8px;
  padding: 16px;
  overflow-y: auto;
}
.mobile-menu__areas {
  margin: 0;
  padding: 0;
  list-style: none;
}
.mobile-menu__area {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  width: 100%;
  min-height: 60px;
  padding: 0;
  border: 0;
  border-bottom: 1px solid rgb(var(--v-border-color));
  background: transparent;
  color: inherit;
  font: inherit;
  text-align: start;
  cursor: pointer;
}
.mobile-menu__area strong {
  display: block;
  font-size: 1rem;
  line-height: 1.375rem;
}
.mobile-menu__area span span {
  color: rgb(var(--v-theme-muted));
}
.mobile-menu__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
</style>

<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Main menu on wide screens: the bar with the areas and beside it the list of the chosen one. Below 1280 px the list
// opens over the page and closes with the choice, Escape or a click beside it.
import { mdiChevronLeft, mdiStarOutline } from '@mdi/js';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute } from 'vue-router';
import { useShellSettings } from '../../shellSettings';
import AreaIcon from './AreaIcon.vue';
import NavPanel from './NavPanel.vue';
import type { PanelArea } from './shellNavigation';

const props = defineProps<{
  areas: PanelArea[];
  /** Area and entry of the current page */
  activeArea: string;
  activeEntry: string | null;
  /** The list opens over the page */
  overlay: boolean;
  failed: boolean;
}>();
const emit = defineEmits<{ about: []; favorites: [] }>();
/** The list beside the bar takes up space */
const docked = defineModel<boolean>('docked', { required: true });

const { t } = useI18n();
const route = useRoute();
const settings = useShellSettings();

const chosen = ref(props.activeArea);
const over = ref(false);
const area = computed(() => props.areas.find((item) => item.id === chosen.value) ?? props.areas[0]);
const visible = computed(() => (props.overlay ? over.value : docked.value));
const root = ref<HTMLElement | null>(null);

watch(() => props.activeArea, (value) => {
  chosen.value = value;
});
watch([() => route.fullPath, () => props.overlay], () => {
  over.value = false;
});

function pick(id: string): void {
  const same = visible.value && chosen.value === id;
  chosen.value = id;
  if (props.overlay) {
    over.value = !same;
  } else {
    docked.value = !same;
  }
}

function close(): void {
  if (!props.overlay || !over.value) {
    return;
  }
  over.value = false;
  void nextTick(() => root.value?.querySelector<HTMLElement>(`[data-area="${chosen.value}"]`)?.focus());
}

function onPointer(event: PointerEvent): void {
  if (over.value && event.target instanceof Node && root.value?.contains(event.target) !== true) {
    over.value = false;
  }
}
onMounted(() => document.addEventListener('pointerdown', onPointer));
onBeforeUnmount(() => document.removeEventListener('pointerdown', onPointer));
</script>

<template>
  <nav id="main-menu" ref="root" :aria-label="t('nav.menu')" class="main-nav" @keydown.esc="close">
    <div class="main-nav__bar bg-bar">
      <button
        v-for="item in areas"
        :key="item.id"
        type="button"
        class="main-nav__area"
        :class="{ 'main-nav__area--active': item.id === (visible ? chosen : activeArea), 'main-nav__area--apart': item.id === 'settings' }"
        :aria-expanded="visible && item.id === chosen"
        aria-controls="main-nav-panel"
        :aria-current="item.id === activeArea ? 'true' : undefined"
        :data-area="item.id"
        @click="pick(item.id)"
      >
        <AreaIcon :name="item.id" />
        <span>{{ item.label }}</span>
      </button>
    </div>
    <div v-show="visible" id="main-nav-panel" class="main-nav__panel" :class="{ 'main-nav__panel--over': overlay }">
      <template v-if="area">
        <h2 class="main-nav__title">{{ area.title }}</h2>
        <v-alert v-if="failed" type="warning" variant="tonal" density="compact" class="mb-2">{{ t('menu.loadFailed') }}</v-alert>
        <NavPanel :sections="area.sections" :active="activeEntry" :hints="settings.value.value.menuHints" @open="over = false" />
        <v-btn v-if="area.id === 'today'" variant="text" color="primary" size="small" :prepend-icon="mdiStarOutline" class="align-self-start mt-2" @click="emit('favorites')">{{ t('nav.favoritesEdit') }}</v-btn>
      </template>
      <div class="main-nav__foot">
        <v-checkbox
          :model-value="settings.value.value.menuHints"
          :label="t('nav.showHints')"
          density="compact"
          color="primary"
          hide-details
          @update:model-value="settings.update({ menuHints: $event === true })"
        />
        <button type="button" class="main-nav__license" @click="emit('about')">{{ t('nav.license') }}</button>
        <v-btn v-if="overlay" variant="text" size="small" :prepend-icon="mdiChevronLeft" class="align-self-start" @click="close">{{ t('nav.close') }}</v-btn>
      </div>
    </div>
  </nav>
</template>

<style scoped>
.main-nav {
  display: flex;
  height: 100%;
}
.main-nav__bar {
  display: flex;
  flex: none;
  flex-direction: column;
  gap: 2px;
  width: 96px;
  padding: 8px 6px;
  overflow-y: auto;
}
.v-theme--dark .main-nav__bar {
  border-right: 1px solid rgb(var(--v-border-color));
}
.main-nav__area {
  display: flex;
  flex: none;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 4px;
  min-height: 60px;
  padding: 6px 0;
  border: 0;
  border-radius: 8px;
  background: transparent;
  color: #fff;
  font: 500 0.75rem/1rem var(--v-font-body);
  letter-spacing: 0;
  text-align: center;
  overflow-wrap: break-word;
  cursor: pointer;
}
.main-nav__area:hover {
  background: rgba(255, 255, 255, 0.12);
}
.main-nav__area:focus-visible {
  outline-offset: -3px;
}
.main-nav__area--active,
.main-nav__area--active:hover {
  background: #0b6e69;
  box-shadow: inset 0 -4px 0 #fff;
}
.main-nav__area--apart {
  margin-top: 16px;
}
.main-nav__panel {
  display: flex;
  flex: 1;
  flex-direction: column;
  gap: 2px;
  min-width: 0;
  padding: 16px 8px;
  overflow-y: auto;
  background: rgb(var(--v-theme-surface));
}
.main-nav__panel--over {
  position: fixed;
  top: var(--v-layout-top, 56px);
  bottom: 0;
  left: 96px;
  z-index: 5;
  width: 280px;
  border-right: 1px solid rgb(var(--v-border-color));
  box-shadow: 8px 0 24px rgba(15, 37, 36, 0.24);
}
.main-nav__title {
  padding: 0 10px 8px;
}
.main-nav__foot {
  display: flex;
  flex-direction: column;
  margin-top: auto;
  padding-top: 8px;
}
.main-nav__foot::before {
  content: '';
  border-top: 1px solid rgb(var(--v-border-color));
}
.main-nav__license {
  align-self: flex-start;
  min-height: 32px;
  padding: 0 10px;
  border: 0;
  background: transparent;
  color: rgb(var(--v-theme-primary));
  font: 400 0.8125rem/1.25rem var(--v-font-body);
  text-decoration: underline;
  cursor: pointer;
}
</style>

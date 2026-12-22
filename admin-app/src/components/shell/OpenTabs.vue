<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Bar of the open records below the header.
import { mdiClose } from '@mdi/js';
import { useI18n } from 'vue-i18n';
import type { OpenTab } from '../../stores/openTabs';

defineProps<{ tabs: readonly OpenTab[]; active: string; dirty: boolean }>();
const emit = defineEmits<{ close: [path: string] }>();
const { t } = useI18n();
</script>

<template>
  <nav :aria-label="t('tabs.title')" class="open-tabs">
    <span class="open-tabs__title" aria-hidden="true">{{ t('tabs.title') }}</span>
    <ul class="open-tabs__list">
      <li v-for="tab in tabs" :key="tab.path" class="open-tabs__tab" :class="{ 'open-tabs__tab--active': tab.path === active }">
        <router-link :to="tab.path" class="open-tabs__link" active-class="" exact-active-class="" :aria-current="tab.path === active ? 'page' : undefined" :title="tab.title">
          <span class="open-tabs__label">{{ tab.title }}</span>
          <span v-if="tab.path === active && dirty" class="open-tabs__dirty">{{ t('tabs.unsaved') }}</span>
        </router-link>
        <button type="button" class="open-tabs__close" :aria-label="t('tabs.close', { label: tab.title })" @click="emit('close', tab.path)"><v-icon :icon="mdiClose" size="16" /></button>
      </li>
    </ul>
  </nav>
</template>

<style scoped>
.open-tabs {
  position: sticky;
  top: var(--v-layout-top, 56px);
  z-index: 4;
  display: flex;
  height: 44px;
  padding: 0 32px;
  border-bottom: 1px solid rgb(var(--v-border-color));
  background: rgb(var(--v-theme-surface-light));
}
.open-tabs__title {
  flex: none;
  align-self: center;
  padding-inline-end: 16px;
  color: rgb(var(--v-theme-muted));
  font-size: 0.75rem;
  line-height: 1rem;
}
.open-tabs__list {
  display: flex;
  gap: 4px;
  min-width: 0;
  margin: 0;
  padding: 0;
  overflow-x: auto;
  list-style: none;
}
.open-tabs__tab {
  display: flex;
  flex: none;
  align-items: center;
}
.open-tabs__tab--active {
  background: rgb(var(--v-theme-surface));
  box-shadow: inset 0 -3px 0 rgb(var(--v-theme-primary));
  font-weight: 600;
}
.open-tabs__link {
  display: flex;
  align-items: center;
  gap: 8px;
  height: 43px;
  padding: 0 4px 0 12px;
  color: rgb(var(--v-theme-on-surface));
  text-decoration: none;
}
.open-tabs__link:focus-visible,
.open-tabs__close:focus-visible {
  outline-offset: -3px;
}
.open-tabs__label {
  max-width: 260px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.open-tabs__dirty {
  color: rgb(var(--v-theme-warning));
  font-size: 0.75rem;
  font-weight: 400;
  line-height: 1rem;
}
.open-tabs__close {
  width: 32px;
  height: 43px;
  border: 0;
  background: transparent;
  color: rgb(var(--v-theme-muted));
  cursor: pointer;
}
</style>

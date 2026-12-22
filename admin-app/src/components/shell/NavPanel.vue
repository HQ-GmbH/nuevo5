<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Entries of one main area with their explanations.
import { useI18n } from 'vue-i18n';
import { entryRoute, type NavSection } from '../../navigation';
import type { PanelLink } from './shellNavigation';

defineProps<{
  sections: ReadonlyArray<Omit<NavSection, 'entries'> & { entries: PanelLink[] }>;
  /** Key of the entry the current page belongs to */
  active: string | null;
  hints: boolean;
}>();
const emit = defineEmits<{ open: [] }>();
const { t } = useI18n();
</script>

<template>
  <template v-for="section in sections" :key="section.key">
    <h3 v-if="section.label" :id="`nav-group-${section.key}`" class="nav-panel__group">{{ section.label }}</h3>
    <ul class="nav-panel__list" :aria-labelledby="section.label ? `nav-group-${section.key}` : undefined">
      <li v-for="entry in section.entries" :key="entry.key">
        <router-link
          :to="entry.to ?? entryRoute(entry)"
          class="nav-panel__link"
          :class="{ 'nav-panel__link--active': entry.key === active }"
          :aria-current="entry.key === active ? 'page' : undefined"
          active-class=""
          exact-active-class=""
          @click="emit('open')"
        >
          <span class="nav-panel__label">{{ entry.label }}</span>
          <template v-if="hints">
            <span v-if="entry.hint" class="nav-panel__hint">{{ entry.hint }}</span>
            <span v-if="entry.was" class="nav-panel__was">{{ t('nav.was', { place: entry.was }) }}</span>
          </template>
        </router-link>
      </li>
    </ul>
  </template>
</template>

<style scoped>
.nav-panel__group {
  padding: 12px 10px 4px;
  font: 600 0.75rem/1rem var(--v-font-body);
  color: rgb(var(--v-theme-muted));
}
.nav-panel__list {
  display: flex;
  flex-direction: column;
  gap: 2px;
  margin: 0;
  padding: 0;
  list-style: none;
}
.nav-panel__link {
  display: block;
  padding: 8px 10px;
  border-radius: 8px;
  color: rgb(var(--v-theme-on-surface));
  text-decoration: none;
}
.nav-panel__link:hover {
  background: rgb(var(--v-theme-surface-light));
}
.nav-panel__link--active,
.nav-panel__link--active:hover {
  background: rgb(var(--v-theme-selection));
}
.nav-panel__link:focus-visible {
  outline-offset: -3px;
}
.nav-panel__label,
.nav-panel__hint,
.nav-panel__was {
  display: block;
}
.nav-panel__label {
  font-weight: 500;
  line-height: 1.25rem;
}
.nav-panel__link--active .nav-panel__label {
  font-weight: 600;
  color: rgb(var(--v-theme-primary));
}
.nav-panel__hint,
.nav-panel__was {
  font-size: 0.75rem;
  line-height: 1rem;
}
.nav-panel__hint {
  color: rgb(var(--v-theme-muted));
}
.nav-panel__was {
  color: rgb(var(--v-theme-primary));
}
</style>

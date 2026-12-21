<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Head of a page of the new backend: title, a short hint, the link to the classic module and the actions of the
// page on the right (slot "actions": one primary action, the rest in a menu).
import { mdiOpenInApp } from '@mdi/js';
import type { RouteLocationRaw } from 'vue-router';
import { useI18n } from 'vue-i18n';

defineProps<{
  title: string;
  /** Short hint below the title, one sentence */
  subtitle?: string;
  /** Marks the page as preview */
  preview?: boolean;
  /** Link to the module of the classic backend, shown only if set */
  classicTo?: RouteLocationRaw | null;
  classicLabel?: string;
}>();

const { t } = useI18n();
</script>

<template>
  <header class="page-header">
    <div class="page-header__text">
      <div class="page-header__title">
        <h1 class="text-h5">{{ title }}</h1>
        <v-chip v-if="preview" size="x-small" color="primary" variant="tonal" label>{{ t('page.preview') }}</v-chip>
      </div>
      <p v-if="subtitle || classicTo" class="page-header__subtitle text-body-2 text-medium-emphasis">
        <span v-if="subtitle">{{ subtitle }}</span>
        <router-link v-if="classicTo" :to="classicTo" class="page-header__classic">
          <v-icon :icon="mdiOpenInApp" size="16" aria-hidden="true" />{{ classicLabel ?? t('page.classic') }}
        </router-link>
      </p>
    </div>
    <div v-if="$slots.actions" class="page-header__actions">
      <slot name="actions" />
    </div>
  </header>
</template>

<style scoped>
.page-header {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  justify-content: space-between;
  gap: 8px 16px;
  margin-bottom: 16px;
}
.page-header__text {
  flex: 1 1 320px;
  min-width: 0;
}
.page-header__title {
  display: flex;
  align-items: center;
  gap: 8px;
}
.page-header__title h1 {
  margin: 0;
  font-weight: 500;
}
.page-header__subtitle {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 12px;
  margin: 2px 0 0;
  max-width: 72ch;
}
.page-header__classic {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  color: rgb(var(--v-theme-primary));
  text-decoration: none;
  white-space: nowrap;
}
.page-header__classic:hover,
.page-header__classic:focus-visible {
  text-decoration: underline;
}
.page-header__actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}
</style>

<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Head of a page of the new backend: title, a short hint, the link to the classic module and the actions of the
// page on the right (slot "actions", beside the title slot "status": one primary action, the rest in a menu). On pages of a single record the head stays
// visible while scrolling and tells about unsaved input; on phones the main action stays at the bottom, the others are
// below the title.
import { mdiOpenInApp } from '@mdi/js';
import { computed } from 'vue';
import { type RouteLocationRaw, useRoute } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { pageIsDirty } from '../dirtyPages';
import { isRecordPage } from '../stores/openTabs';

defineProps<{
  title: string;
  /** Short hint below the title, one sentence */
  subtitle?: string;
  /** Marks the page as preview */
  preview?: boolean;
  /** Other text for this mark, e.g. where the page has a button "preview" */
  previewLabel?: string;
  /** Part of a record this page shows, for the open records and the browser tab: "Settings: Winter" */
  part?: string;
  /** Link to the module of the classic backend, shown only if set */
  classicTo?: RouteLocationRaw | null;
  classicLabel?: string;
}>();

const { t } = useI18n();
const route = useRoute() as ReturnType<typeof useRoute> | undefined;
const record = computed(() => route !== undefined && isRecordPage(route));
</script>

<template>
  <header class="page-header" :class="{ 'page-header--record': record }">
    <div class="page-header__text">
      <div class="page-header__title">
        <h1 :data-part="part">{{ title }}</h1>
        <v-chip v-if="preview" size="x-small" color="primary" variant="tonal" label>{{ previewLabel ?? t('page.preview') }}</v-chip>
        <slot name="status" />
        <span v-if="record && pageIsDirty" class="page-header__dirty" role="status">{{ t('page.unsaved') }}</span>
      </div>
      <p v-if="subtitle || classicTo" class="page-header__subtitle">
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
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 12px;
}
.page-header__title h1 {
  min-width: 0;
  overflow-wrap: anywhere;
}
.page-header__dirty {
  color: rgb(var(--v-theme-warning));
  font-weight: 600;
}
.page-header__subtitle {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 12px;
  margin: 4px 0 0;
  max-width: 80ch;
  color: rgb(var(--v-theme-muted));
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
.page-header--record {
  position: sticky;
  top: calc(var(--v-layout-top, 56px) + var(--shell-tabs, 0px));
  z-index: 3;
  padding: 8px 0;
  background: rgb(var(--v-theme-background));
}
@media (max-width: 759.98px) {
  .page-header--record {
    position: static;
  }
  /* The main action, e.g. saving, stays in view at the bottom over the whole width; all others are below the title.
     Main is the first filled button: the others are "text", "tonal" or "outlined". */
  .page-header--record .page-header__actions > :deep(:is(.v-btn--variant-flat, .v-btn--variant-elevated)) {
    --v-btn-height: 48px;
    position: fixed;
    right: 16px;
    bottom: calc(var(--shell-bottom, 0px) + 8px);
    left: 16px;
    z-index: 5;
  }
  .page-header--record .page-header__actions > :deep(:is(.v-btn--variant-flat, .v-btn--variant-elevated) ~ :is(.v-btn--variant-flat, .v-btn--variant-elevated)) {
    position: relative;
    inset: auto;
    z-index: auto;
  }
  .page-header--record .page-header__actions:has(> :is(.v-btn--variant-flat, .v-btn--variant-elevated))::after {
    content: '';
    position: fixed;
    right: 0;
    bottom: var(--shell-bottom, 0px);
    left: 0;
    z-index: 4;
    height: 65px;
    border-top: 1px solid rgb(var(--v-border-color));
    background: rgb(var(--v-theme-background));
  }
}
</style>

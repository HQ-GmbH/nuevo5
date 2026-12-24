<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Whole page for something that cannot be shown: no right (403), not there (404), failed (500).
import { useI18n } from 'vue-i18n';

defineProps<{
  status: 403 | 404 | 500;
  /** Name of the missing right, only with 403 */
  right?: string | null;
  /** Instead of the general texts */
  title?: string;
  text?: string;
}>();
const { t } = useI18n();

function reload(): void {
  window.location.reload();
}
</script>

<template>
  <section class="error-page">
    <!-- Often replaces a page after its data has been requested: screen readers have to be told -->
    <div class="error-page__message" role="alert">
      <p class="error-page__code">{{ t('errorPage.code', { status }) }}</p>
      <h1>{{ title ?? t(`errorPage.title.${status}`) }}</h1>
      <p>{{ text ?? t(`errorPage.text.${status}`) }}</p>
      <p v-if="right">{{ t('errorPage.right', { right }) }}</p>
    </div>
    <div class="error-page__actions">
      <v-btn v-if="status === 500" color="primary" variant="flat" @click="reload">{{ t('errorPage.reload') }}</v-btn>
      <v-btn :color="status === 500 ? undefined : 'primary'" :variant="status === 500 ? 'outlined' : 'flat'" :active="false" :to="{ name: 'home' }">{{ t('errorPage.home') }}</v-btn>
      <slot />
    </div>
  </section>
</template>

<style scoped>
.error-page,
.error-page__message {
  display: flex;
  flex-direction: column;
  gap: 12px;
}
.error-page {
  max-width: 640px;
  padding: 24px 0;
}
.error-page p {
  margin: 0;
}
.error-page__code {
  color: rgb(var(--v-theme-muted));
}
.error-page__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 8px;
}
</style>

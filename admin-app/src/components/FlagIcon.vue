<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Yes/no value in a list as a small symbol; shape and text for screen readers carry the value, not only the colour.
import { mdiCheckCircle, mdiMinusCircleOutline } from '@mdi/js';
import { useI18n } from 'vue-i18n';

defineProps<{ value: boolean; yes?: string; no?: string }>();
const { t } = useI18n();
</script>

<template>
  <span class="flag-icon" :title="value ? (yes ?? t('list.yes')) : (no ?? t('list.no'))">
    <v-icon :icon="value ? mdiCheckCircle : mdiMinusCircleOutline" :color="value ? 'success' : undefined" size="18" />
    <span class="d-sr-only">{{ value ? (yes ?? t('list.yes')) : (no ?? t('list.no')) }}</span>
  </span>
</template>

<style scoped>
.flag-icon {
  display: inline-flex;
  color: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
}
</style>

<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Pages of one shopping world. Links, so that the question about unsaved input comes as with every other link.
// Texts: i18n/hints.ts.
import { useI18n } from 'vue-i18n';

defineProps<{ id: number; current: 'designer' | 'autofill' | 'settings' }>();
const { t } = useI18n();
const PAGES = [{ key: 'designer', route: 'emotion-designer' }, { key: 'autofill', route: 'emotion-autofill' }, { key: 'settings', route: 'emotion-settings' }] as const;
</script>

<template>
  <nav class="d-flex flex-wrap ga-2 mb-4" :aria-label="t('emotionHints.pages.label')">
    <!-- active: Vuetify would mark the button of the current address itself -->
    <v-btn
      v-for="page in PAGES"
      :key="page.key"
      :to="{ name: page.route, params: { id: String(id) } }"
      :active="false"
      :variant="page.key === current ? 'flat' : 'outlined'"
      :color="page.key === current ? 'primary' : undefined"
      :aria-current="page.key === current ? 'page' : undefined"
    >{{ t(`emotionHints.pages.${page.key}`) }}</v-btn>
  </nav>
</template>

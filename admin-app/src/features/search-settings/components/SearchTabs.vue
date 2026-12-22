<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Switches between the pages of the module.
import { useI18n } from 'vue-i18n';
import { useRoute } from 'vue-router';

const { t } = useI18n();
const route = useRoute();
</script>

<template>
  <v-tabs :model-value="route.name" class="mb-4" color="primary" :aria-label="t('nav.pages.search-settings.label')">
    <v-tab value="search-settings" :to="{ name: 'search-settings' }" exact>{{ t('searchSettings.tabSearch') }}</v-tab>
    <v-tab value="search-facets" :to="{ name: 'search-facets' }">{{ t('searchSettings.tabFacets') }}</v-tab>
    <v-tab value="search-sortings" :to="{ name: 'search-sortings' }">{{ t('searchSettings.tabSortings') }}</v-tab>
  </v-tabs>
</template>

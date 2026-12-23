<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Unknown address; the search finds pages by their name, also by that in the classic backend.
import { useI18n } from 'vue-i18n';
import { useRoute } from 'vue-router';
import ErrorPage from '../components/ErrorPage.vue';
import { extensionComponent } from '../sharedComponent';
import { openSearch } from '../shellSearch';

const ExtensionMissing = extensionComponent(() => import('../extensions/ExtensionMissing.vue'));

const { t } = useI18n();
const route = useRoute();
</script>

<template>
  <ExtensionMissing v-if="route.path.startsWith('/ext/')" :path="route.path" />
  <ErrorPage v-else :status="404"><v-btn variant="outlined" aria-haspopup="dialog" @click="openSearch()">{{ t('errorPage.search') }}</v-btn></ErrorPage>
</template>

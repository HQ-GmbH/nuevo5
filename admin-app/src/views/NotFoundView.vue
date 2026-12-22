<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Unknown address; the search finds pages by their name, also by that in the classic backend.
import { useI18n } from 'vue-i18n';
import ErrorPage from '../components/ErrorPage.vue';
import { openSearch } from '../shellSearch';

const { t } = useI18n();
</script>

<template>
  <ErrorPage :status="404"><v-btn variant="outlined" aria-haspopup="dialog" @click="openSearch()">{{ t('errorPage.search') }}</v-btn></ErrorPage>
</template>

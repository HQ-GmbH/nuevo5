<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
import { inject } from 'vue';
import { useI18n } from 'vue-i18n';
import { legacyBackendUrl, type AdminConfig } from '../config';
import ShellLayout from '../layouts/ShellLayout.vue';

const { t } = useI18n();
const config = inject<AdminConfig>('config')!;
</script>

<template>
  <ShellLayout>
    <h1 class="text-h4 mb-4">{{ t('home.title') }}</h1>
    <p class="mb-4">{{ t('home.intro') }}</p>
    <v-btn :href="legacyBackendUrl(config)" target="_blank" rel="noopener" variant="tonal" color="primary">
      {{ t('home.openClassic') }}
    </v-btn>
  </ShellLayout>
</template>

<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Button with the legal notices, for pages without the layout (sign-in). In the layout the menu opens the dialog.
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AboutDialog from './AboutDialog.vue';

defineProps<{ variant?: 'text' | 'plain' }>();

const { t } = useI18n();
const open = ref(false);
</script>

<template>
  <v-btn :variant="variant ?? 'text'" @click="open = true">{{ t('about.open') }}</v-btn>
  <AboutDialog v-model:open="open" />
</template>

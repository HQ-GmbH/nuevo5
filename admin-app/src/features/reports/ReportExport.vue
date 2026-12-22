<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Button with the formats a report can be downloaded in.
import { mdiDownload } from '@mdi/js';
import { useI18n } from 'vue-i18n';

defineProps<{ loading: boolean; disabled: boolean }>();
const emit = defineEmits<{ choose: [format: 'csv' | 'xlsx'] }>();
const { t } = useI18n();
</script>

<template>
  <v-menu>
    <template #activator="{ props: activator }">
      <v-btn v-bind="activator" variant="outlined" :prepend-icon="mdiDownload" :loading="loading" :disabled="disabled">{{ t('reports.export') }}</v-btn>
    </template>
    <v-list>
      <v-list-item :title="t('reports.exportCsv')" @click="emit('choose', 'csv')" />
      <v-list-item :title="t('reports.exportXlsx')" @click="emit('choose', 'xlsx')" />
    </v-list>
  </v-menu>
</template>

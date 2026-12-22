<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Directories the shop writes to.
import { computed, onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import type { SystemPath } from '../../api/types/system-info';
import LoadState from './LoadState.vue';
import { useLoad } from './useLoad';

const { t } = useI18n();
const { data, error, busy, load } = useLoad<{ data: SystemPath[] }>(() => '/system/paths');
onMounted(load);
const rows = computed(() => [...(data.value?.data ?? [])].sort((a, b) => Number(a.writable) - Number(b.writable)));
const failed = computed(() => rows.value.filter((row) => !row.writable).length);
</script>

<template>
  <p class="mb-3">{{ t('systemInfo.paths.text') }}</p>
  <LoadState :busy="busy" :error="error" @retry="load" />
  <template v-if="data">
    <v-alert :type="failed > 0 ? 'error' : 'success'" variant="tonal" class="mb-4" role="status">
      {{ failed > 0 ? t('systemInfo.paths.failed', { count: failed }, failed) : t('systemInfo.paths.fine') }}
    </v-alert>
    <v-table density="comfortable">
      <caption class="d-sr-only">{{ t('systemInfo.tab.paths') }}</caption>
      <thead>
        <tr>
          <th scope="col">{{ t('systemInfo.paths.name') }}</th>
          <th scope="col">{{ t('systemInfo.column.result') }}</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="row in rows" :key="row.name">
          <td class="break">{{ row.name }}</td>
          <td><v-chip size="small" variant="tonal" :color="row.writable ? 'success' : 'error'">{{ t(row.writable ? 'systemInfo.paths.writable' : row.exists ? 'systemInfo.paths.locked' : 'systemInfo.paths.missing') }}</v-chip></td>
        </tr>
      </tbody>
    </v-table>
  </template>
</template>

<style scoped>
.break {
  overflow-wrap: anywhere;
}
</style>

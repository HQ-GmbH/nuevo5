<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Files of the shop that differ from the release. On demand: it reads every file.
import { useI18n } from 'vue-i18n';
import type { SystemIntegrity } from '../../api/types/system-info';
import { formatNumber } from '../../format';
import LoadState from './LoadState.vue';
import { useLoad } from './useLoad';

const { t } = useI18n();
const { data, error, busy, load } = useLoad<SystemIntegrity>(() => '/system/integrity');
</script>

<template>
  <p class="mb-3">{{ t('systemInfo.files.text') }}</p>
  <v-btn variant="tonal" color="primary" class="mb-4" :loading="busy" @click="load">{{ t('systemInfo.files.start') }}</v-btn>
  <LoadState :busy="busy" :error="error" @retry="load" />
  <div v-if="data && !busy" role="status">
    <v-alert v-if="!data.available" type="info" color="primary" variant="tonal">{{ t('systemInfo.files.unavailable') }}</v-alert>
    <v-alert v-else-if="data.changed + data.missing === 0" type="success" variant="tonal">{{ t('systemInfo.files.fine', { count: formatNumber(data.checked, 0) }) }}</v-alert>
    <template v-else>
      <v-alert type="warning" variant="tonal" class="mb-4" :title="t('systemInfo.files.found', { changed: formatNumber(data.changed, 0), missing: formatNumber(data.missing, 0), count: formatNumber(data.checked, 0) })">{{ t('systemInfo.files.help') }}</v-alert>
      <v-table density="compact">
        <caption class="d-sr-only">{{ t('systemInfo.tab.files') }}</caption>
        <thead>
          <tr>
            <th scope="col">{{ t('systemInfo.files.name') }}</th>
            <th scope="col">{{ t('systemInfo.column.result') }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="item in data.problems" :key="item.name">
            <td class="break">{{ item.name }}</td>
            <td>{{ t(`systemInfo.files.problem.${item.problem}`) }}</td>
          </tr>
        </tbody>
      </v-table>
      <p v-if="data.problems.length < data.changed + data.missing" class="mt-2">{{ t('systemInfo.files.more', { count: formatNumber(data.problems.length, 0) }) }}</p>
    </template>
  </div>
</template>

<style scoped>
.break {
  overflow-wrap: anywhere;
}
</style>

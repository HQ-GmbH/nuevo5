<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Whether visitors can open internal files. Only on demand: the server calls its own shop several times.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { WebserverCheck, WebserverResult } from '../../api/types/system-info';
import { statusColor } from './system';
import { useLoad } from './useLoad';

const { t, te } = useI18n();
const { data, error, busy, load } = useLoad<WebserverCheck>(() => '/system/webserver/check', 'post');
const exposed = computed(() => data.value?.data.some((item) => item.status === 'error') === true);
const complete = computed(() => data.value?.data.every((item) => item.status === 'ok') === true);

function text(item: WebserverResult): string {
  const key = `systemInfo.web.reason.${item.reason ?? 'none'}`;

  return te(key) ? t(key) : t('systemInfo.web.reason.none');
}
</script>

<template>
  <v-card variant="outlined">
    <v-card-title tag="h2" class="text-subtitle-1 text-wrap">{{ t('systemInfo.web.title') }}</v-card-title>
    <v-card-text>
      <p class="mb-3">{{ t('systemInfo.web.text') }}</p>
      <v-btn variant="tonal" color="primary" :loading="busy" @click="load">{{ t('systemInfo.web.start') }}</v-btn>
      <v-alert v-if="error" type="error" variant="tonal" role="alert" class="mt-3">{{ error }}</v-alert>
      <div v-if="data && !busy" class="mt-4" role="status">
        <v-alert v-if="exposed" type="error" variant="tonal" class="mb-3">{{ t('systemInfo.web.exposed') }}</v-alert>
        <v-alert v-else-if="complete" type="success" variant="tonal" class="mb-3">{{ t('systemInfo.web.fine') }}</v-alert>
        <v-alert v-else type="warning" variant="tonal" class="mb-3">{{ t('systemInfo.web.incomplete') }}</v-alert>
        <v-table density="comfortable">
          <caption class="d-sr-only">{{ t('systemInfo.web.title') }}</caption>
          <thead>
            <tr>
              <th scope="col">{{ t('systemInfo.web.path') }}</th>
              <th scope="col">{{ t('systemInfo.column.result') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="item in data.data" :key="item.key">
              <td class="py-2">
                {{ te(`systemInfo.web.key.${item.key}`) ? t(`systemInfo.web.key.${item.key}`) : item.key }}
                <div class="text-body-2 text-medium-emphasis break">{{ item.path }}</div>
              </td>
              <td class="py-2">
                <v-chip size="small" variant="tonal" :color="statusColor(item.status)">{{ t(`systemInfo.web.status.${item.status}`) }}</v-chip>
                <div v-if="item.status !== 'ok'" class="text-body-2 mt-1">{{ text(item) }}</div>
              </td>
            </tr>
          </tbody>
        </v-table>
      </div>
    </v-card-text>
  </v-card>
</template>

<style scoped>
.break {
  overflow-wrap: anywhere;
}
</style>

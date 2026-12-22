<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Requirements of the shop compared with the server: what needs attention with an explanation, the rest on demand.
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { ServerCheck, SystemRequirements } from '../../api/types/system-info';
import { formatNumber } from '../../format';
import { useSessionStore } from '../../stores/session';
import LoadState from './LoadState.vue';
import { checkKey, isSwitch, sortChecks, statusColor } from './system';
import { useLoad } from './useLoad';
import WebserverCard from './WebserverCard.vue';

const { t, te } = useI18n();
const session = useSessionStore();
const { data, error, busy, load } = useLoad<SystemRequirements>(() => '/system/requirements');
onMounted(load);

const showAll = ref(false);
const checks = computed(() => sortChecks(data.value?.checks ?? []));
const attention = computed(() => checks.value.filter((check) => check.status !== 'ok'));
const shown = computed(() => (showAll.value ? checks.value : attention.value));
const worst = computed(() => attention.value[0]?.status ?? 'ok');

function explanation(check: ServerCheck): string {
  const own = `systemInfo.check.${checkKey(check.name)}`;
  if (te(own)) {
    return t(own);
  }

  return t(check.group === 'extension' ? 'systemInfo.checkExtension' : 'systemInfo.checkSetting');
}

function shownValue(check: ServerCheck, value: string): string {
  if (value === '' && check.group === 'extension') {
    return t('systemInfo.missingValue');
  }
  if (isSwitch(check)) {
    return t(value === '1' ? 'systemInfo.on' : 'systemInfo.off');
  }

  return value === '' ? t('systemInfo.missingValue') : value;
}
</script>

<template>
  <LoadState :busy="busy" :error="error" @retry="load" />
  <template v-if="data">
    <v-alert :type="worst === 'ok' ? 'success' : worst" variant="tonal" class="mb-4" role="status">
      <strong>{{ t(`systemInfo.result.${worst}`) }}</strong>
      <p class="mb-0">{{ t('systemInfo.resultCounts', { ok: formatNumber(data.summary.ok, 0), warning: formatNumber(data.summary.warning, 0), error: formatNumber(data.summary.error, 0) }) }}</p>
    </v-alert>
    <v-alert v-if="data.time.differenceMinutes !== 0" type="warning" variant="tonal" class="mb-4" :title="t('systemInfo.time.title')">
      {{ t('systemInfo.time.text', { minutes: formatNumber(Math.abs(data.time.differenceMinutes), 0), php: data.time.phpZone, database: data.time.databaseZone ?? '–' }) }}
    </v-alert>

    <v-card variant="outlined" class="mb-4">
      <v-card-title tag="h2" class="text-subtitle-1 text-wrap">{{ t('systemInfo.serverTitle') }}</v-card-title>
      <v-card-text>
        <v-table v-if="shown.length > 0" density="comfortable">
          <caption class="d-sr-only">{{ t('systemInfo.serverTitle') }}</caption>
          <thead>
            <tr>
              <th scope="col">{{ t('systemInfo.column.check') }}</th>
              <th scope="col">{{ t('systemInfo.column.required') }}</th>
              <th scope="col">{{ t('systemInfo.column.found') }}</th>
              <th scope="col">{{ t('systemInfo.column.result') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="check in shown" :key="check.name">
              <td class="py-2">
                <strong class="break">{{ check.name }}</strong>
                <div v-if="check.status !== 'ok'" class="text-body-2">{{ explanation(check) }}</div>
              </td>
              <td>{{ shownValue(check, check.required) }}<template v-if="check.maxVersion"> – {{ check.maxVersion }}</template></td>
              <td class="break">{{ shownValue(check, check.version) }}</td>
              <td><v-chip size="small" variant="tonal" :color="statusColor(check.status)">{{ t(`systemInfo.status.${check.status}`) }}</v-chip></td>
            </tr>
          </tbody>
        </v-table>
        <p v-else class="mb-2">{{ t('systemInfo.nothingToDo') }}</p>
        <v-btn variant="text" class="mt-2" :aria-expanded="showAll ? 'true' : 'false'" @click="showAll = !showAll">
          {{ showAll ? t('systemInfo.showAttention') : t('systemInfo.showAll', { count: formatNumber(checks.length, 0) }) }}
        </v-btn>
      </v-card-text>
    </v-card>
  </template>
  <WebserverCard v-if="session.can('systeminfo', 'security')" />
</template>

<style scoped>
.break {
  overflow-wrap: anywhere;
}
</style>

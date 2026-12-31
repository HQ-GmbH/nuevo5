<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Start page: only what cannot wait – errors, cron jobs that stand still and a shop that is closed. A new shop
// without cron jobs gets a calm hint with the way to the instructions.
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { CheckSummary } from '../../api/types/system-check';
import { loadModuleMessages } from '../../i18n';
import { useSessionStore } from '../../stores/session';
import { needsCronSetup, urgent } from './checks';
import { useCheckTexts } from './texts';

const { t, te } = useI18n();
const session = useSessionStore();
const summary = ref<CheckSummary | null>(null);
const isUrgent = computed(() => summary.value !== null && (summary.value.status === 'error' || summary.value.cron === 'error' || summary.value.closed));
const { title } = useCheckTexts(() => summary.value?.top ?? []);

onMounted(async () => {
  try {
    const answer = await session.api().get<CheckSummary>('/system-checks/summary');
    if (answer.status === 'error' || answer.cron === 'error' || answer.closed || needsCronSetup(answer)) {
      await loadModuleMessages('system-check');
      summary.value = answer;
    }
  } catch {
    // The start page works without it
    summary.value = null;
  }
});
</script>

<template>
  <v-alert v-if="summary && isUrgent" :type="summary.status === 'error' ? 'error' : 'warning'" variant="tonal" class="mb-4" role="status" :title="t(summary.status === 'error' ? 'systemChecks.hint.error' : 'systemChecks.hint.warning')">
    <ul class="mb-2 ps-5">
      <li v-for="key in urgent(summary)" :key="key">{{ te(`systemChecks.hint.item.${key}`) ? t(`systemChecks.hint.item.${key}`) : title(key) }}</li>
    </ul>
    <router-link :to="{ name: 'system-checks' }" class="text-primary">{{ t('systemChecks.hint.open') }}</router-link>
  </v-alert>
  <v-alert v-if="summary && needsCronSetup(summary)" type="info" variant="tonal" class="mb-4" role="status" :title="t('systemChecks.hint.cronSetup.title')">
    <p class="mb-2">{{ t('systemChecks.hint.cronSetup.text') }}</p>
    <router-link :to="{ name: session.can('config', 'read') ? 'cronjobs' : 'system-checks' }" class="text-primary">{{ t('systemChecks.hint.cronSetup.open') }}</router-link>
  </v-alert>
</template>

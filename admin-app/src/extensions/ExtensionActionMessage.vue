<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Progress and result of an action of a plugin, above the content of the page.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { focusIfLost } from '../focus';
import type { ActionRunner } from './actions';

const props = defineProps<{
  runner: ActionRunner;
  /** Name of a record in the list of failures, e.g. of a row; without it its ID */
  nameOf?: (id: number) => string | null | undefined;
}>();
const { t } = useI18n();

/** Most failures shown one by one */
const SHOWN = 20;
const failed = computed(() => props.runner.outcome?.failed ?? []);
const more = computed(() => Math.max(0, failed.value.length - SHOWN));

function line({ id, reason }: { id: number; reason: string }): string {
  const name = props.nameOf?.(id) || t('extensions.action.entry', { id });
  return reason !== '' ? `${name}: ${reason}` : name;
}

function dismiss(): void {
  props.runner.dismiss();
  void focusIfLost(() => document.getElementById('main'));
}
</script>

<template>
  <v-progress-linear v-if="runner.running" indeterminate class="mb-4" :aria-label="t('extensions.action.running', { action: t(runner.running.label.key, runner.running.label.values) })" />
  <v-alert v-if="runner.outcome" :type="runner.outcome.type" variant="tonal" density="compact" class="mb-4" :role="runner.outcome.type === 'error' ? 'alert' : 'status'" closable :close-label="t('extensions.action.dismiss')" @click:close="dismiss">
    <p>{{ runner.outcome.text }}</p>
    <ul v-if="failed.length > 0" class="ps-4 mt-1">
      <li v-for="(item, index) in failed.slice(0, SHOWN)" :key="index">{{ line(item) }}</li>
      <li v-if="more > 0">{{ t('extensions.action.more', { count: more }) }}</li>
    </ul>
  </v-alert>
</template>

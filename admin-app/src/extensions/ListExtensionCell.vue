<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Value of a column of a plugin in a list: with its own display, else as text. A failed one is only a dash.
import { useI18n } from 'vue-i18n';
import ExtensionBoundary from './ExtensionBoundary.vue';
import type { LoadedCell } from './listColumns';

defineProps<{ cell: LoadedCell | undefined; value: unknown; recordId: number; text: string; failed: boolean }>();
const { t } = useI18n();

/** A link or button of the plugin does not open the row as well */
function keepFromRow(event: MouseEvent): void {
  if ((event.target as Element).closest('a, button, input, select, textarea, label') !== null) {
    event.stopPropagation();
  }
}
</script>

<template>
  <template v-if="failed"><span aria-hidden="true">–</span><span class="d-sr-only">{{ t('extensions.list.unavailable') }}</span></template>
  <span v-else-if="cell" class="extension-cell" @click="keepFromRow">
    <ExtensionBoundary mode="cell" :plugin="cell.plugin"><component :is="cell.component" :value="value" :record-id="recordId" /></ExtensionBoundary>
  </span>
  <template v-else>{{ text }}</template>
</template>

<style scoped>
.extension-cell {
  display: contents;
}
</style>

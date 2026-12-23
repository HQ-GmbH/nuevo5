<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// In the list of plugins: what the shop leaves out of an active plugin, and why.
import { useI18n } from 'vue-i18n';
import type { PluginExtensionNote } from '../../api/types/plugins';

defineProps<{ note: PluginExtensionNote | null }>();
const { t } = useI18n();
</script>

<template>
  <p v-if="note?.message" class="note text-caption mt-1 mb-1">
    {{ note.message }}
    <template v-if="note.servicesLeftOut > 0">{{ t('pluginManage.servicesLeftOut', { n: note.servicesLeftOut }) }}</template>
  </p>
</template>

<style scoped>
.note {
  max-width: 40ch;
  white-space: normal;
}
</style>

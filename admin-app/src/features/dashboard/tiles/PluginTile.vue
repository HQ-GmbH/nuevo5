<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Content of a plugin (TileContent on the server): rows of text only
import { useI18n } from 'vue-i18n';
import type { PluginTileData } from '../../../api/types/dashboard';

defineProps<{ data: PluginTileData }>();
const { t } = useI18n();
</script>

<template>
  <p v-if="!data.rows?.length" class="my-0">{{ data.empty ?? t('dashboard.empty') }}</p>
  <dl v-else class="rows my-0">
    <div v-for="(row, index) in data.rows" :key="index" class="rows__row">
      <dt>{{ row.label }}</dt>
      <dd>{{ row.value }}</dd>
    </div>
  </dl>
</template>

<style scoped>
.rows__row {
  display: flex;
  justify-content: space-between;
  gap: 16px;
  padding: 4px 0;
}
.rows__row dt {
  min-width: 0;
  overflow-wrap: anywhere;
}
.rows__row dd {
  margin: 0;
  white-space: nowrap;
}
</style>

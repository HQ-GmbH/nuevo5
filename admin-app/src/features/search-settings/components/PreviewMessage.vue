<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Progress of a preview, or why there is none.
import { useI18n } from 'vue-i18n';
import type { PreviewState } from '../searchSettings';

defineProps<{ state: PreviewState; loading: boolean }>();
const emit = defineEmits<{ retry: [] }>();
const { t } = useI18n();
</script>

<template>
  <div class="progress"><v-progress-linear v-if="loading" indeterminate height="3" :aria-label="t('list.loading')" /></div>
  <div role="status">
    <p v-if="state === 'incomplete'" class="text-body-medium mt-0 text-medium-emphasis">{{ t('searchSettings.previewIncomplete') }}</p>
    <v-alert v-else-if="state === 'shop'" type="info" variant="tonal" density="compact">{{ t('searchSettings.previewShop') }}</v-alert>
    <v-alert v-else-if="state === 'failed'" type="warning" variant="tonal" density="compact">
      {{ t('searchSettings.previewFailed') }}
      <v-btn size="small" variant="text" @click="emit('retry')">{{ t('searchSettings.retry') }}</v-btn>
    </v-alert>
    <slot v-else />
  </div>
</template>

<style scoped>
/* Keeps its height, so the content does not jump while loading */
.progress {
  height: 3px;
  margin-bottom: 8px;
}
</style>

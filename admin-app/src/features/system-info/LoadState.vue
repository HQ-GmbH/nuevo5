<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Loading bar, or the failure with a button to try again.
import { useI18n } from 'vue-i18n';

defineProps<{ busy: boolean; error: string | null }>();
const emit = defineEmits<{ retry: [] }>();
const { t } = useI18n();
</script>

<template>
  <v-alert v-if="error" type="error" variant="tonal" role="alert" class="mb-4">
    {{ error }}
    <v-btn size="small" variant="text" @click="emit('retry')">{{ t('systemInfo.retry') }}</v-btn>
  </v-alert>
  <v-progress-linear v-else-if="busy" indeterminate class="mb-4" :aria-label="t('systemInfo.loading')" />
</template>

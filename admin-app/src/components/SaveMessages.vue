<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Result of saving (composables/useSave.ts): success, error, or the conflict with another user. Texts: i18n/shared.ts.
import { useI18n } from 'vue-i18n';

defineProps<{
  message: { type: 'success' | 'error' | 'warning'; text: string } | null;
  /** The record was changed in the meantime (409) */
  conflict: boolean;
}>();
const emit = defineEmits<{
  /** Load the current state, the own input is lost */
  reload: [];
  /** Save the own input over the change of the other user */
  force: [];
}>();
const { t } = useI18n();
</script>

<template>
  <v-alert v-if="conflict" type="warning" variant="tonal" class="mb-3" role="alert" :title="t('save.conflictTitle')">
    <p>{{ t('save.conflictText') }}</p>
    <div class="d-flex flex-wrap ga-2 mt-2">
      <v-btn size="small" color="primary" variant="flat" @click="emit('reload')">{{ t('save.reload') }}</v-btn>
      <v-btn size="small" variant="outlined" @click="emit('force')">{{ t('save.force') }}</v-btn>
    </div>
  </v-alert>
  <v-alert v-else-if="message" :type="message.type" variant="tonal" density="compact" class="mb-3" :role="message.type === 'success' ? 'status' : 'alert'">
    {{ message.text }}
  </v-alert>
</template>

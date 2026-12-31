<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Result of saving (composables/useSave.ts): success, error, or the conflict with another user. Texts: i18n/shared.ts.
import { ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { focusIfDisabled } from '../focus';

const props = defineProps<{
  message: { type: 'success' | 'error' | 'warning'; text: string } | null;
  /** The record was changed in the meantime (409) */
  conflict: boolean;
  /** Says more about the conflict than the general heading, e.g. who changed the record */
  conflictTitle?: string;
}>();
const emit = defineEmits<{
  /** Load the current state, the own input is lost */
  reload: [];
  /** Save the own input over the change of the other user */
  force: [];
}>();
const { t } = useI18n();
const alert = ref<{ $el: HTMLElement } | null>(null);
// "Save" is disabled once everything is saved, and would take the keyboard focus with it to the top of the page
watch(() => props.message, (message) => {
  if (message?.type === 'success') {
    void focusIfDisabled(() => alert.value?.$el);
  }
}, { flush: 'post' });
</script>

<template>
  <v-alert v-if="conflict" type="warning" variant="tonal" class="mb-3" role="alert" :title="conflictTitle ?? t('save.conflictTitle')">
    <p>{{ t('save.conflictText') }}</p>
    <div class="d-flex flex-wrap ga-2 mt-2">
      <v-btn size="small" color="primary" variant="flat" @click="emit('reload')">{{ t('save.reload') }}</v-btn>
      <v-btn size="small" variant="outlined" @click="emit('force')">{{ t('save.force') }}</v-btn>
    </div>
  </v-alert>
  <v-alert v-else-if="message" ref="alert" tabindex="-1" :type="message.type" variant="tonal" density="compact" class="mb-3" :role="message.type === 'success' ? 'status' : 'alert'">
    {{ message.text }}
  </v-alert>
</template>

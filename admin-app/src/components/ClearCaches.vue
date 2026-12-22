<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Question before caches are cleared, and the result (clearCaches.ts). Texts: i18n/shared.ts.
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { CacheClearResult, CacheName } from '../api/types/caches';
import { clearErrorMessage, clearQuestion, clearResultMessage, type ClearMessage } from '../clearCaches';
import { useSessionStore } from '../stores/session';
import ConfirmDialog from './ConfirmDialog.vue';

const { t } = useI18n();
const session = useSessionStore();

const open = ref(false);
const busy = ref(false);
const caches = ref<readonly CacheName[]>([]);
const message = ref<ClearMessage | null>(null);
const show = ref(false);
const text = computed(() => (message.value === null ? '' : t(message.value.text, { names: message.value.failed.map((name) => t(`clearCaches.name.${name}`)).join(', ') })));

watch(clearQuestion, (question) => {
  if (question !== null) {
    // the list stays while the dialog closes
    caches.value = question.caches;
    show.value = false;
  }
  open.value = question !== null;
}, { immediate: true });

async function clear(): Promise<void> {
  busy.value = true;
  try {
    message.value = clearResultMessage(await session.api().post<CacheClearResult>('/caches/clear', { caches: caches.value }));
  } catch (error) {
    message.value = clearErrorMessage(error);
  } finally {
    busy.value = false;
  }
  show.value = true;
  clearQuestion.value?.answer(message.value.type !== 'error');
}
</script>

<template>
  <ConfirmDialog v-model:open="open" :title="t('clearCaches.title')" :text="t('clearCaches.text')" :confirm-label="t('clearCaches.confirm')" :busy="busy" @confirm="clear" @cancel="clearQuestion?.answer(false)">
    <p class="mt-3">{{ t('clearCaches.when') }}</p>
    <p class="mt-3 mb-1 font-weight-medium">{{ t('clearCaches.selection') }}</p>
    <ul class="ps-6">
      <li v-for="name in caches" :key="name">{{ t(`clearCaches.name.${name}`) }}</li>
    </ul>
    <p class="mt-3" role="status">{{ busy ? t('clearCaches.running') : '' }}</p>
  </ConfirmDialog>
  <!-- a problem stays until it is closed -->
  <v-snackbar v-model="show" :color="message?.type === 'success' ? undefined : message?.type" :timeout="message?.type === 'success' ? 8000 : -1" location="bottom right">
    <span :role="message?.type === 'success' ? 'status' : 'alert'">{{ text }}</span>
    <template #actions>
      <v-btn variant="text" @click="show = false">{{ t('confirm.close') }}</v-btn>
    </template>
  </v-snackbar>
</template>

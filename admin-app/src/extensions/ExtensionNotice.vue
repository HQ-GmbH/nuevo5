<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Above every page: what the user should know about the plugins of the backend. Never reloads the page by itself.
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { focusIfLost } from '../focus';
import { useSessionStore } from '../stores/session';
import { statusLine } from './problems';
import { extensionProblems, extensions, pluginsChanged, reloadBackend, startAgain, windowStorage } from './state';

/** Checksum of the plugins whose problems the user has put away in this window */
const SEEN = 'nuevo5.extensions.seen';

const { t } = useI18n();
const session = useSessionStore();
const seen = ref(windowStorage.get(SEEN));

const names = (reason: 'slow' | 'error'): string => extensions.failed.filter((item) => item.reason === reason).map((item) => item.label).join(', ');
const main = computed<{ text: string; button: string; run: () => void } | null>(() => {
  switch (extensions.mode) {
    case 'off':
      return { text: t('extensions.off'), button: t('extensions.switchOn'), run: startAgain };
    case 'crashed':
      return { text: t('extensions.crashed', { names: extensions.crashed.join(', ') }), button: t('extensions.startAgain'), run: startAgain };
    case 'failed':
      return { text: t('extensions.listFailed'), button: t('extensions.retry'), run: reloadBackend };
    default:
      return pluginsChanged.value ? { text: t('extensions.changed'), button: t('extensions.reloadPage'), run: reloadBackend } : null;
  }
});
const failed = computed(() => [
  ...(names('error') !== '' ? [t('extensions.notStarted', { names: names('error') })] : []),
  ...(names('slow') !== '' ? [t('extensions.slow', { names: names('slow') })] : []),
]);
/** Only for those who can do something about it */
const problems = computed(() => (session.can('pluginmanager', 'read') && seen.value !== extensions.known ? extensionProblems.value.map(statusLine) : []));

function dismiss(): void {
  seen.value = extensions.known;
  windowStorage.set(SEEN, extensions.known ?? '');
  void focusIfLost(() => document.getElementById('main'));
}
</script>

<template>
  <div v-if="main || failed.length > 0 || problems.length > 0" class="extension-notice">
    <v-alert v-if="main" type="info" variant="tonal" density="compact" role="status">
      <div class="extension-notice__line">
        <span>{{ main.text }}</span>
        <v-btn size="small" variant="outlined" @click="main.run">{{ main.button }}</v-btn>
      </div>
    </v-alert>
    <v-alert v-if="failed.length > 0" type="warning" variant="tonal" density="compact" role="status">
      <div class="extension-notice__line">
        <span>{{ failed.join(' ') }}</span>
        <v-btn size="small" variant="outlined" @click="startAgain">{{ t('extensions.retry') }}</v-btn>
      </div>
    </v-alert>
    <v-alert v-if="problems.length > 0" type="warning" variant="tonal" density="compact" role="status">
      <p>{{ t('extensions.problems') }}</p>
      <p v-for="line in problems" :key="line.plugin">{{ t(`extensions.status.${line.status}`, line.values) }}</p>
      <div class="extension-notice__line mt-2">
        <v-btn size="small" variant="outlined" :to="{ name: 'plugins' }">{{ t('extensions.openPlugins') }}</v-btn>
        <v-btn size="small" variant="text" @click="dismiss">{{ t('extensions.dismiss') }}</v-btn>
      </div>
    </v-alert>
  </div>
</template>

<style scoped>
.extension-notice {
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 16px 32px 0;
}
.extension-notice__line {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 16px;
}
@media (max-width: 759.98px) {
  .extension-notice {
    padding: 16px 16px 0;
  }
}
</style>

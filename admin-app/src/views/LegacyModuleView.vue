<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Compatibility mode (C1c): the module of a menu entry from the classic Ext JS backend, embedded in a frame.
// The frame shares the backend session, so no second sign-in is needed. The embedded backend reports unsaved
// changes, its notifications and the end of the session by postMessage (legacyBridge.ts).
import { mdiOpenInNew } from '@mdi/js';
import { computed, inject, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { onBeforeRouteLeave, onBeforeRouteUpdate, useRoute, useRouter } from 'vue-router';
import { type AdminConfig } from '../config';
import { reportDirty } from '../dirtyPages';
import { embeddedModuleUrl, findMenuItem, recordFromQuery } from '../legacy';
import { isFromFrame, parseLegacyMessage } from '../legacyBridge';
import { useSessionStore } from '../stores/session';

const props = defineProps<{ id: string }>();

const { t } = useI18n();
const config = inject<AdminConfig>('config')!;
const session = useSessionStore();

const menuId = computed(() => Number.parseInt(props.id, 10));
const entry = computed(() => findMenuItem(session.menu, menuId.value));
const title = computed(() => entry.value?.label ?? t('legacy.module'));
const route = useRoute();
// "?record=<id>": opens one record of the module, e.g. an order from the customer page
const src = computed(() => embeddedModuleUrl(config, menuId.value, recordFromQuery(route.query.record)));

const router = useRouter();
const frame = ref<HTMLIFrameElement | null>(null);
const dirty = ref(false);
reportDirty(() => dirty.value);
const toast = ref({ show: false, title: '', text: '' });

function onMessage(event: MessageEvent): void {
  if (!isFromFrame(event, frame.value?.contentWindow, window.location.origin)) {
    return;
  }
  const message = parseLegacyMessage(event.data);
  if (message === null) {
    return;
  }
  switch (message.type) {
    case 'ready':
      dirty.value = false;
      break;
    case 'dirty':
      dirty.value = message.dirty;
      break;
    case 'toast':
      toast.value = { show: true, title: message.title, text: message.text };
      break;
    case 'session-expired':
      dirty.value = false;
      session.expired();
      void router.replace({ name: 'login', query: { redirect: route.fullPath } });
      break;
  }
}

/** Asks before leaving a module with unsaved changes (the frame would be discarded). */
function confirmLeave(): boolean {
  return !dirty.value || window.confirm(t('legacy.leaveDirty'));
}

function onBeforeUnload(event: BeforeUnloadEvent): void {
  if (dirty.value) {
    event.preventDefault();
  }
}

onMounted(() => {
  window.addEventListener('message', onMessage);
  window.addEventListener('beforeunload', onBeforeUnload);
});
onBeforeUnmount(() => {
  window.removeEventListener('message', onMessage);
  window.removeEventListener('beforeunload', onBeforeUnload);
});
onBeforeRouteLeave(() => confirmLeave());
// Another menu entry of the classic backend reuses this view with a new frame.
onBeforeRouteUpdate(() => confirmLeave());
watch(src, () => {
  dirty.value = false;
});
</script>

<template>
  <div class="legacy-module">
    <div class="legacy-module__bar">
      <h1>{{ title }}</h1>
      <v-chip size="small" variant="tonal">{{ t('legacy.badge') }}</v-chip>
      <v-chip v-if="dirty" size="small" color="warning" variant="tonal">{{ t('legacy.unsaved') }}</v-chip>
      <v-spacer />
      <v-btn :href="src" target="_blank" rel="noopener" variant="text" size="small" :append-icon="mdiOpenInNew">
        {{ t('legacy.openInTab') }}
      </v-btn>
    </div>
    <!-- :key: a new frame per menu entry, so each module starts on its own -->
    <iframe :key="src" ref="frame" class="legacy-module__frame" :src="src" :title="title" />
  </div>
  <!-- Notifications of the classic backend, as plain text; role="status" is set by Vuetify -->
  <v-snackbar v-model="toast.show" :timeout="5000" location="bottom right">
    <strong v-if="toast.title">{{ toast.title }}: </strong>{{ toast.text }}
  </v-snackbar>
</template>

<style scoped>
.legacy-module {
  display: flex;
  flex-direction: column;
  height: calc(100dvh - var(--v-layout-top, 56px) - var(--shell-tabs, 0px) - var(--shell-bottom, 0px));
  min-height: 420px;
}
.legacy-module__bar {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 4px 16px;
}
.legacy-module__bar h1 {
  font-size: 1.125rem;
  line-height: 1.5rem;
}
.legacy-module__frame {
  flex: 1;
  width: 100%;
  border: 0;
}
</style>

<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Compatibility mode (C1c): the module of a menu entry from the classic Ext JS backend, embedded in a frame.
// The frame shares the backend session, so no second sign-in is needed.
import { mdiOpenInNew } from '@mdi/js';
import { computed, inject } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute } from 'vue-router';
import { type AdminConfig } from '../config';
import { embeddedModuleUrl, findMenuItem, recordFromQuery } from '../legacy';
import ShellLayout from '../layouts/ShellLayout.vue';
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
</script>

<template>
  <ShellLayout fluid>
    <div class="legacy-module">
      <div class="legacy-module__bar">
        <h1 class="text-h6">{{ title }}</h1>
        <v-chip size="small" variant="tonal">{{ t('legacy.badge') }}</v-chip>
        <v-spacer />
        <v-btn :href="src" target="_blank" rel="noopener" variant="text" size="small" :append-icon="mdiOpenInNew">
          {{ t('legacy.openInTab') }}
        </v-btn>
      </div>
      <!-- :key: a new frame per menu entry, so each module starts on its own -->
      <iframe :key="src" class="legacy-module__frame" :src="src" :title="title" />
    </div>
  </ShellLayout>
</template>

<style scoped>
.legacy-module {
  display: flex;
  flex-direction: column;
  height: calc(100dvh - var(--v-layout-top, 64px) - 16px);
  min-height: 420px;
}
.legacy-module__bar {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 4px 8px;
}
.legacy-module__bar h1 {
  margin: 0;
}
.legacy-module__frame {
  flex: 1;
  width: 100%;
  border: 0;
}
</style>

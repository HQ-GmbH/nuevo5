<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
import { computed, defineAsyncComponent, inject, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { legacyBackendUrl, type AdminConfig } from '../config';
import { type DatevOss, type DatevStatus, ossColor, ossNeedsHint } from '../features/datev/datev';
import { loadModuleMessages } from '../i18n';
import { useSessionStore } from '../stores/session';

// Only for users who may see it, so the start page loads nothing it does not need
const SystemCheckHint = defineAsyncComponent(() => import('../features/system-check/SystemCheckHint.vue'));

const { t } = useI18n();
const config = inject<AdminConfig>('config')!;
const session = useSessionStore();

// OSS threshold of the DATEV export: a hint when the warning level or the threshold is reached, while the DATEV
// export is switched on. Without the privilege datev/read (403) nothing is shown.
const oss = ref<DatevOss | null>(null);
const ossHint = computed(() => (oss.value ? t(`datev.oss.status.${oss.value.status}`, { percent: oss.value.percent }) : null));

onMounted(async () => {
  try {
    const status = await session.api().get<DatevStatus>('/datev/status');
    if (status.active && ossNeedsHint(status.oss.status)) {
      await loadModuleMessages('datev');
      oss.value = status.oss;
    }
  } catch {
    oss.value = null;
  }
});
</script>

<template>
  <h1 class="text-h4 mb-4">{{ t('home.title') }}</h1>
  <p class="mb-4">{{ t('home.intro') }}</p>
  <SystemCheckHint v-if="session.can('systeminfo', 'read')" />
  <v-alert v-if="oss && ossHint" :type="ossColor(oss.status)" variant="tonal" class="mb-4" role="status">
    {{ t('datev.oss.homeHint', { text: ossHint }) }} {{ t('datev.oss.action') }}
    <router-link :to="{ name: 'datev-export' }">{{ t('datev.toExport') }}</router-link>
  </v-alert>
  <v-btn :href="legacyBackendUrl(config)" target="_blank" rel="noopener" variant="tonal" color="primary">
    {{ t('home.openClassic') }}
  </v-btn>
</template>

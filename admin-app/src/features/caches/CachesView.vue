<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Production mode, clearing single caches, their size and the checks of the server (docs/backend/caches.md).
import { mdiAlertCircleOutline, mdiCheckCircleOutline, mdiCloseCircleOutline } from '@mdi/js';
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { CacheInfo, CacheName, ProductionMode, ServerCheck } from '../../api/types/caches';
import { ALL_CACHES, askToClearCaches, CLEAR_RIGHTS, SHOP_CACHES } from '../../clearCaches';
import PageHeader from '../../components/PageHeader.vue';
import { useConfirm } from '../../composables/confirm';
import { problemKey } from '../../composables/useSave';
import { formatFileSize, formatNumber } from '../../format';
import { findMenuItemByModule } from '../../legacy';
import { useSessionStore } from '../../stores/session';

const { t } = useI18n();
const session = useSessionStore();
const ask = useConfirm();

const mode = ref<ProductionMode | null>(null);
const checks = ref<ServerCheck[]>([]);
const loadError = ref<string | null>(null);
const loading = ref(true);
const switching = ref(false);
const modeMessage = ref<{ type: 'success' | 'error'; text: string } | null>(null);
const selection = ref<CacheName[]>([...SHOP_CACHES]);
const overview = ref<CacheInfo[] | null>(null);
const overviewLoading = ref(false);
const overviewError = ref(false);

const canUpdate = computed(() => session.can('performance', 'update'));
const canClear = computed(() => session.canAny(CLEAR_RIGHTS));
const allSelected = computed(() => selection.value.length === ALL_CACHES.length);
const classicTo = computed(() => {
  const entry = findMenuItemByModule(session.menu, 'Performance', 'Index');
  return entry ? { name: 'legacy', params: { id: String(entry.id) } } : null;
});
const CHECK_ICONS = { ok: mdiCheckCircleOutline, warning: mdiAlertCircleOutline, error: mdiCloseCircleOutline } as const;
const CHECK_COLORS = { ok: 'success', warning: 'warning', error: 'error' } as const;

async function load(): Promise<void> {
  loading.value = true;
  loadError.value = null;
  try {
    const [state, result] = await Promise.all([
      session.api().get<ProductionMode>('/performance/mode'),
      session.api().get<{ data: ServerCheck[] }>('/performance/checks'),
    ]);
    mode.value = state;
    checks.value = result.data;
  } catch (error) {
    loadError.value = t(error instanceof ApiError && error.status === 403 ? 'caches.forbidden' : 'caches.loadFailed');
  } finally {
    loading.value = false;
  }
}

async function switchMode(): Promise<void> {
  if (mode.value === null) {
    return;
  }
  const active = !mode.value.active;
  const texts = active ? 'caches.mode.on' : 'caches.mode.off';
  if (!(await ask({ title: t(`${texts}Title`), text: t(`${texts}Text`), confirmLabel: t(`${texts}Confirm`) }))) {
    return;
  }
  switching.value = true;
  modeMessage.value = null;
  try {
    mode.value = await session.api().put<ProductionMode>('/performance/mode', { active });
    modeMessage.value = { type: 'success', text: t(`${texts}Done`) };
  } catch (error) {
    modeMessage.value = { type: 'error', text: t(error instanceof ApiError ? problemKey(error.problem) : 'save.failed') };
  } finally {
    switching.value = false;
  }
}

async function loadOverview(): Promise<void> {
  overviewLoading.value = true;
  overviewError.value = false;
  try {
    overview.value = (await session.api().get<{ data: CacheInfo[] }>('/caches')).data;
  } catch {
    overviewError.value = true;
  } finally {
    overviewLoading.value = false;
  }
}

async function clear(): Promise<void> {
  if (await askToClearCaches(ALL_CACHES.filter((name) => selection.value.includes(name))) && overview.value !== null) {
    await loadOverview();
  }
}

onMounted(load);
</script>

<template>
  <PageHeader :title="t('caches.title')" :subtitle="t('caches.subtitle')" :classic-to="classicTo">
    <template #actions>
      <v-btn variant="text" :to="{ name: 'performance-settings' }">{{ t('caches.toSettings') }}</v-btn>
      <v-btn variant="text" :to="{ name: 'sitemap' }">{{ t('caches.toSitemap') }}</v-btn>
    </template>
  </PageHeader>

  <v-progress-linear v-if="loading" indeterminate class="mb-2" :aria-label="t('caches.loading')" />
  <v-alert v-if="loadError" type="warning" variant="tonal" role="alert" class="mb-4">
    {{ loadError }}
    <v-btn size="small" variant="text" @click="load">{{ t('settings.retry') }}</v-btn>
  </v-alert>

  <div class="page">
    <v-card v-if="mode" tag="section" class="mb-4">
      <v-card-title tag="h2" class="text-wrap">{{ t('caches.mode.title') }}</v-card-title>
      <v-card-text>
        <template v-if="mode.available">
          <p class="d-flex align-center ga-2 mb-2">
            <v-icon :icon="mode.active ? mdiCheckCircleOutline : mdiAlertCircleOutline" :color="mode.active ? 'success' : 'warning'" aria-hidden="true" />
            <strong>{{ t(mode.active ? 'caches.mode.active' : 'caches.mode.inactive') }}</strong>
          </p>
          <p>{{ t(mode.active ? 'caches.mode.activeText' : 'caches.mode.inactiveText') }}</p>
          <v-alert v-if="!mode.serverEnabled" type="warning" variant="tonal" density="compact" class="mt-3">{{ t('caches.mode.serverOff') }}</v-alert>
          <v-btn v-if="canUpdate" :variant="mode.active ? 'tonal' : 'flat'" color="primary" class="mt-3" :loading="switching" @click="switchMode">{{ t(mode.active ? 'caches.mode.switchOff' : 'caches.mode.switchOn') }}</v-btn>
        </template>
        <p v-else>{{ t('caches.noHttpCache') }}</p>
        <v-alert v-if="modeMessage" :type="modeMessage.type" variant="tonal" density="compact" class="mt-3" :role="modeMessage.type === 'success' ? 'status' : 'alert'">{{ modeMessage.text }}</v-alert>
      </v-card-text>
    </v-card>

    <v-card v-if="canClear" tag="section" class="mb-4">
      <v-card-title tag="h2" class="text-wrap">{{ t('caches.clear.title') }}</v-card-title>
      <v-card-text>
        <p class="mb-3">{{ t('caches.clear.text') }}</p>
        <fieldset class="selection">
          <legend class="font-weight-medium mb-1">{{ t('caches.clear.legend') }}</legend>
          <v-checkbox v-for="name in ALL_CACHES" :key="name" v-model="selection" :value="name" :label="t(`clearCaches.name.${name}`)" :hint="t(`caches.clear.info.${name}`)" persistent-hint density="compact" class="mb-2" />
        </fieldset>
        <div class="d-flex flex-wrap ga-2 mt-3">
          <v-btn color="primary" variant="flat" :disabled="selection.length === 0" @click="clear">{{ t('caches.clear.button') }}</v-btn>
          <v-btn variant="text" @click="selection = allSelected ? [...SHOP_CACHES] : [...ALL_CACHES]">{{ t(allSelected ? 'caches.clear.usual' : 'caches.clear.all') }}</v-btn>
        </div>
        <p class="text-body-2 mt-3">{{ t('caches.clear.shortcut') }}</p>
      </v-card-text>
    </v-card>

    <v-card v-if="mode" tag="section" class="mb-4">
      <v-card-title tag="h2" class="text-wrap">{{ t('caches.overview.title') }}</v-card-title>
      <v-card-text>
        <p class="mb-3">{{ t('caches.overview.text') }}</p>
        <v-btn variant="tonal" :loading="overviewLoading" @click="loadOverview">{{ t(overview === null ? 'caches.overview.load' : 'caches.overview.reload') }}</v-btn>
        <p v-if="overviewError" class="text-error mt-3" role="alert">{{ t('caches.loadFailed') }}</p>
        <v-table v-if="overview" density="compact" class="mt-3">
          <caption class="d-sr-only">{{ t('caches.overview.title') }}</caption>
          <thead>
            <tr>
              <th scope="col">{{ t('caches.overview.name') }}</th>
              <th scope="col">{{ t('caches.overview.status') }}</th>
              <th scope="col" class="text-end">{{ t('caches.overview.files') }}</th>
              <th scope="col" class="text-end">{{ t('caches.overview.size') }}</th>
              <th scope="col" class="text-end">{{ t('caches.overview.free') }}</th>
              <th scope="col">{{ t('caches.overview.place') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="cache in overview" :key="cache.name">
              <th scope="row">{{ t(`caches.overview.cache.${cache.name}`) }}</th>
              <td>{{ t(`caches.overview.state.${cache.status}`) }}</td>
              <td class="text-end">{{ formatNumber(cache.files, 0) }}</td>
              <td class="text-end">{{ formatFileSize(cache.size) }}</td>
              <td class="text-end">{{ formatFileSize(cache.freeSpace) }}</td>
              <td class="place">{{ [cache.backend, cache.directory].filter((part) => part !== null).join(' · ') || '–' }}</td>
            </tr>
          </tbody>
        </v-table>
      </v-card-text>
    </v-card>

    <v-card v-if="checks.length > 0" tag="section" class="mb-4">
      <v-card-title tag="h2" class="text-wrap">{{ t('caches.checks.title') }}</v-card-title>
      <v-card-text>
        <ul class="checks">
          <li v-for="check in checks" :key="check.name" class="d-flex ga-3 mb-3">
            <v-icon :icon="CHECK_ICONS[check.status]" :color="CHECK_COLORS[check.status]" aria-hidden="true" />
            <div>
              <strong>{{ t(`caches.checks.${check.name}`) }}{{ check.value ? ` ${check.value}` : '' }}: {{ t(`caches.checks.state.${check.status}`) }}</strong>
              <p>{{ t(`caches.checks.${check.name}Text`) }}</p>
              <p v-if="check.status !== 'ok'">{{ t(`caches.checks.${check.name}Fix`) }}</p>
            </div>
          </li>
        </ul>
      </v-card-text>
    </v-card>

    <v-card v-if="mode" tag="section" variant="tonal">
      <v-card-title tag="h2" class="text-wrap">{{ t('caches.maintenance.title') }}</v-card-title>
      <v-card-text>
        <p>{{ t('caches.maintenance.text') }}</p>
        <v-btn :to="{ name: 'maintenance-runs' }" variant="tonal" size="small" class="mt-2">{{ t('caches.runs.open') }}</v-btn>
      </v-card-text>
    </v-card>
  </div>
</template>

<style scoped>
.page {
  max-width: 960px;
}
.selection {
  padding: 0;
  border: 0;
}
.checks {
  list-style: none;
  padding: 0;
}
.place {
  overflow-wrap: anywhere;
}
</style>

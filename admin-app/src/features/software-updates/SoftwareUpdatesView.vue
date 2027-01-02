<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Updates of nuevo5: switching them on, search, the steps to install one, the way by hand and the updates so far
// (docs/backend/software-updates.md).
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { SoftwareUpdateState } from '../../api/types/software-updates';
import PageHeader from '../../components/PageHeader.vue';
import { problemKey } from '../../composables/useSave';
import { formatDateTime } from '../../format';
import { useSessionStore } from '../../stores/session';
import ManualUpdate from './ManualUpdate.vue';
import SettingsCard from './SettingsCard.vue';
import TurnOnCard from './TurnOnCard.vue';
import { searchProblem } from './updates';
import UpdateSteps from './UpdateSteps.vue';

const { t, te } = useI18n();
const session = useSessionStore();
const state = ref<SoftwareUpdateState | null>(null);
const loading = ref(false);
const searching = ref(false);
const error = ref<string | null>(null);

const canUpdate = computed(() => session.can('swagupdate', 'update'));
const possible = computed(() => state.value !== null && state.value.blockers.length === 0);
const problem = computed(() => searchProblem(state.value?.searchResult ?? null));
const canSeeLog = computed(() => session.can('log', 'read'));

function errorText(e: unknown): string {
  if (!(e instanceof ApiError)) {
    throw e;
  }
  const own = `softwareUpdates.problem.${e.problem.code}`;

  return t(e.problem.code !== undefined && te(own) ? own : problemKey(e.problem));
}

async function load(): Promise<void> {
  loading.value = true;
  error.value = null;
  try {
    state.value = await session.api().get<SoftwareUpdateState>('/software-updates');
  } catch (e) {
    error.value = errorText(e);
  } finally {
    loading.value = false;
  }
}
onMounted(load);

async function search(): Promise<void> {
  searching.value = true;
  error.value = null;
  try {
    state.value = await session.api().post<SoftwareUpdateState>('/software-updates/search', {});
  } catch (e) {
    error.value = errorText(e);
  } finally {
    searching.value = false;
  }
}

/** Whoever switches the updates on wants to know whether there is one. */
function turnedOn(value: SoftwareUpdateState): void {
  state.value = value;
  void search();
}
</script>

<template>
  <div class="page">
    <PageHeader :title="t('softwareUpdates.title')" :subtitle="t('softwareUpdates.subtitle')">
      <template v-if="state?.enabled && possible && canUpdate" #actions>
        <v-btn :color="state.update ? undefined : 'primary'" :variant="state.update ? 'tonal' : 'flat'" :loading="searching" @click="search">{{ t('softwareUpdates.search.start') }}</v-btn>
      </template>
    </PageHeader>

    <v-alert v-if="error" type="error" variant="tonal" role="alert" class="mb-4">
      {{ error }}
      <v-btn v-if="!state" size="small" variant="text" @click="load">{{ t('softwareUpdates.retry') }}</v-btn>
    </v-alert>
    <v-progress-linear v-if="loading && !state" indeterminate :aria-label="t('softwareUpdates.loading')" />

    <template v-if="state">
      <p>{{ state.installedVersion ? t('softwareUpdates.installed', { version: state.installedVersion }) : t('softwareUpdates.development') }}</p>

      <v-alert v-if="state.blockers.length > 0" type="info" variant="tonal" class="mb-4" :title="t('softwareUpdates.blocked.title')">
        <ul class="reasons">
          <li v-for="blocker in state.blockers" :key="blocker">{{ t(`softwareUpdates.blocked.${blocker}`) }}</li>
        </ul>
        <p class="mt-2 mb-0">{{ t('softwareUpdates.blocked.byHand') }}</p>
      </v-alert>
      <TurnOnCard v-else-if="!state.enabled && canUpdate" :state="state" @saved="turnedOn" @reload="load" />
      <v-alert v-else-if="!state.enabled" type="info" variant="tonal" class="mb-4" :title="t('softwareUpdates.off.title')">{{ t('softwareUpdates.off.text') }}</v-alert>
      <template v-else>
        <v-alert v-if="problem" :type="problem === 'invalid' ? 'error' : 'warning'" variant="tonal" role="alert" class="mb-4" :title="t(`softwareUpdates.search.${problem}.title`)">{{ t(`softwareUpdates.search.${problem}.text`) }}</v-alert>
        <v-alert v-else-if="state.searchResult === 'current' && !state.update" type="success" variant="tonal" role="status" class="mb-4">{{ t('softwareUpdates.search.current') }}</v-alert>
        <p class="text-body-2 text-medium-emphasis">{{ state.searchedAt ? t('softwareUpdates.search.last', { time: formatDateTime(state.searchedAt) }) : t('softwareUpdates.search.never') }}</p>
        <UpdateSteps v-if="state.update" :update="state.update" :installed-version="state.installedVersion" @reload="load" />
      </template>

      <ManualUpdate :open="!possible" />
      <SettingsCard v-if="state.enabled" :state="state" @saved="(value) => { state = value; }" @reload="load" />

      <v-card v-if="state.enabled || state.history.length > 0" variant="outlined">
        <v-card-title tag="h2" class="text-wrap">{{ t('softwareUpdates.history.title') }}</v-card-title>
        <v-card-text>
          <p v-if="state.history.length === 0">{{ t('softwareUpdates.history.empty') }}</p>
          <v-table v-else density="comfortable">
            <caption class="d-sr-only">{{ t('softwareUpdates.history.title') }}</caption>
            <thead>
              <tr>
                <th scope="col">{{ t('softwareUpdates.history.started') }}</th>
                <th scope="col">{{ t('softwareUpdates.history.versions') }}</th>
                <th scope="col">{{ t('softwareUpdates.history.user') }}</th>
                <th scope="col">{{ t('softwareUpdates.history.finished') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in state.history" :key="row.id">
                <td>{{ formatDateTime(row.startedAt) }}</td>
                <td>{{ t('softwareUpdates.history.fromTo', { from: row.fromVersion, to: row.toVersion }) }}</td>
                <td>{{ row.userName ?? '–' }}</td>
                <td>{{ row.finishedAt ? formatDateTime(row.finishedAt) : t('softwareUpdates.history.open') }}</td>
              </tr>
            </tbody>
          </v-table>
          <router-link v-if="canSeeLog" :to="{ name: 'logs' }">{{ t('softwareUpdates.history.log') }}</router-link>
        </v-card-text>
      </v-card>
    </template>
  </div>
</template>

<style scoped>
.page {
  max-width: 960px;
}
.reasons {
  padding-inline-start: 1.25rem;
}
</style>

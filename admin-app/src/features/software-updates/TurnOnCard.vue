<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One click for updates from the backend and the daily search. Before it, the shop asks no server.
import { useI18n } from 'vue-i18n';
import type { SoftwareUpdateState } from '../../api/types/software-updates';
import SaveMessages from '../../components/SaveMessages.vue';
import { useSave } from '../../composables/useSave';
import { formatDateTime } from '../../format';

const props = defineProps<{ state: SoftwareUpdateState }>();
const emit = defineEmits<{ saved: [state: SoftwareUpdateState]; reload: [] }>();
const { t } = useI18n();

const { saving, conflict, message, save } = useSave<object, SoftwareUpdateState>({
  path: () => '/software-updates/settings',
  changed: () => props.state.changed,
  done: (answer) => emit('saved', answer),
  problemKey: (problem) => (problem.code === 'blocked' ? 'softwareUpdates.problem.blocked' : null),
});

function turnOn(force = false): void {
  void save({ enabled: true, dailySearch: true, preReleases: props.state.preReleases }, force);
}
</script>

<template>
  <v-card variant="outlined" class="mb-4">
    <v-card-title tag="h2" class="text-wrap">{{ t('softwareUpdates.turnOn.title') }}</v-card-title>
    <v-card-text>
      <p>{{ t('softwareUpdates.turnOn.text') }}</p>
      <p>{{ t('softwareUpdates.turnOn.github', { repository: state.repository }) }}</p>
      <SaveMessages :message="message" :conflict="conflict" @reload="emit('reload')" @force="turnOn(true)" />
      <p v-if="state.enabledAt" class="text-body-2 text-medium-emphasis">{{ t('softwareUpdates.settings.disabledBy', { name: state.enabledBy ?? '–', time: formatDateTime(state.enabledAt) }) }}</p>
      <div class="save-row">
        <v-btn color="primary" variant="flat" :loading="saving" @click="turnOn()">{{ t('softwareUpdates.turnOn.button') }}</v-btn>
      </div>
    </v-card-text>
  </v-card>
</template>

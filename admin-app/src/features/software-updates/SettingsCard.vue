<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Switches for updates from the backend, for the daily search and for pre-releases, all off by default.
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { SoftwareUpdateState } from '../../api/types/software-updates';
import InfoHint from '../../components/InfoHint.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import { useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { formatDateTime } from '../../format';
import { useSessionStore } from '../../stores/session';
import { askedHosts } from './updates';

const props = defineProps<{ state: SoftwareUpdateState }>();
const emit = defineEmits<{ saved: [state: SoftwareUpdateState]; reload: [] }>();
const { t, locale } = useI18n();
const session = useSessionStore();
const canUpdate = computed(() => session.can('swagupdate', 'update'));

const enabled = ref(false);
const dailySearch = ref(false);
const preReleases = ref(false);
function show(): void {
  enabled.value = props.state.enabled;
  dailySearch.value = props.state.dailySearch;
  preReleases.value = props.state.preReleases;
}
watch(() => props.state.changed, show, { immediate: true });
const dirty = computed(() => enabled.value !== props.state.enabled || dailySearch.value !== props.state.dailySearch || preReleases.value !== props.state.preReleases);
useUnsavedChanges(() => dirty.value);
const hosts = computed(() => new Intl.ListFormat(locale.value, { type: 'conjunction' }).format(askedHosts(props.state)));

const { saving, conflict, message, save, clear } = useSave<object, SoftwareUpdateState>({
  path: () => '/software-updates/settings',
  changed: () => props.state.changed,
  done: (answer) => emit('saved', answer),
  problemKey: (problem) => (problem.code === 'blocked' ? 'softwareUpdates.problem.blocked' : null),
});

function store(force = false): void {
  void save({ enabled: enabled.value, dailySearch: dailySearch.value, preReleases: preReleases.value }, force);
}

function reload(): void {
  clear();
  show();
  emit('reload');
}
</script>

<template>
  <v-card variant="outlined" class="mb-4">
    <v-card-title tag="h2" class="text-wrap">{{ t('softwareUpdates.settings.title') }}</v-card-title>
    <v-card-text>
      <p class="mb-3">{{ t('softwareUpdates.settings.text') }}</p>
      <SaveMessages :message="message" :conflict="conflict" @reload="reload" @force="store(true)" />
      <form novalidate @submit.prevent="store()">
        <div class="d-flex align-center">
          <v-switch v-model="enabled" :label="t('softwareUpdates.settings.enabled')" color="primary" hide-details class="flex-grow-0" :disabled="!canUpdate || (state.blockers.length > 0 && !state.enabled)" aria-describedby="software-updates-enabled" />
          <InfoHint id="software-updates-enabled" :label="t('softwareUpdates.settings.enabled')" :text="hosts ? t('softwareUpdates.settings.enabledHint', { host: hosts }) : t('softwareUpdates.settings.enabledHintNoHost')" />
        </div>
        <div class="d-flex align-center mb-2">
          <v-switch v-model="dailySearch" :label="t('softwareUpdates.settings.dailySearch')" color="primary" hide-details class="flex-grow-0" :disabled="!canUpdate || !enabled" aria-describedby="software-updates-daily" />
          <InfoHint id="software-updates-daily" :label="t('softwareUpdates.settings.dailySearch')" :text="t('softwareUpdates.settings.dailySearchHint')" />
        </div>
        <div class="d-flex align-center mb-2">
          <v-switch v-model="preReleases" :label="t('softwareUpdates.settings.preReleases')" color="primary" hide-details class="flex-grow-0" :disabled="!canUpdate || (!state.preReleases && (!enabled || !state.preReleaseHost))" aria-describedby="software-updates-pre-releases" />
          <InfoHint id="software-updates-pre-releases" :label="t('softwareUpdates.settings.preReleases')" :text="state.preReleaseHost ? t('softwareUpdates.settings.preReleasesHint', { host: state.preReleaseHost }) : t('softwareUpdates.settings.preReleasesHintNoHost')" />
        </div>
        <v-alert v-if="preReleases && !state.preReleases" type="warning" variant="tonal" class="mb-3">{{ t('softwareUpdates.settings.preReleasesWarning') }}</v-alert>
        <p v-if="state.usesPreReleases && !state.preReleases" class="text-body-2">{{ t('softwareUpdates.settings.preReleaseInstalled') }}</p>
        <p v-if="state.enabledAt" class="text-body-2 text-medium-emphasis">
          {{ t(state.enabled ? 'softwareUpdates.settings.enabledBy' : 'softwareUpdates.settings.disabledBy', { name: state.enabledBy ?? '–', time: formatDateTime(state.enabledAt) }) }}
        </p>
        <div v-if="canUpdate" class="save-row">
          <v-btn type="submit" color="primary" variant="flat" :loading="saving" :disabled="!dirty">{{ t('softwareUpdates.settings.save') }}</v-btn>
        </div>
      </form>
    </v-card-text>
  </v-card>
</template>

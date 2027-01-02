<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// What the last search has found, and how long the shop waits before it asks again.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { SoftwareUpdateState } from '../../api/types/software-updates';
import { formatDateTime } from '../../format';
import { searchProblem } from './updates';

const props = defineProps<{ state: SoftwareUpdateState }>();
const { t } = useI18n();
const problem = computed(() => searchProblem(props.state.searchResult));
</script>

<template>
  <v-alert v-if="problem" :type="problem === 'invalid' ? 'error' : 'warning'" variant="tonal" role="alert" class="mb-4" :title="t(`softwareUpdates.search.${problem}.title`)">{{ t(`softwareUpdates.search.${problem}.text`) }}</v-alert>
  <v-alert v-else-if="state.searchResult === 'current' && !state.update" type="success" variant="tonal" role="status" class="mb-4">{{ t('softwareUpdates.search.current') }}</v-alert>
  <p class="text-body-2 text-medium-emphasis">
    {{ state.searchedAt ? t('softwareUpdates.search.last', { time: formatDateTime(state.searchedAt) }) : t('softwareUpdates.search.never') }}
    <template v-if="state.searchedAt && state.searchResult">{{ t(`softwareUpdates.search.pause.${state.searchResult}`) }}</template>
  </p>
</template>

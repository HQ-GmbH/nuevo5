<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// On the page of a plugin: why its part in the backend does not run. The list of plugins shows PluginSdkNote.vue instead.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { problemLines } from './problems';
import { startAgain } from './state';

const props = defineProps<{ /** Technical name */ plugin: string }>();
const { t } = useI18n();

const lines = computed(() => problemLines(props.plugin));
const slow = computed(() => lines.value.some((line) => line.status === 'slow'));
</script>

<template>
  <v-alert v-if="lines.length > 0" type="warning" variant="tonal" density="compact" class="mb-4">
    <p v-for="line in lines" :key="`${line.plugin}-${line.status}`" class="mb-1">{{ t(`extensions.status.${line.status}`, line.values) }}</p>
    <v-btn v-if="slow" size="small" variant="outlined" class="mt-2" @click="startAgain">{{ t('extensions.retry') }}</v-btn>
  </v-alert>
</template>

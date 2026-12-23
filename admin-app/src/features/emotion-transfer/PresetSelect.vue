<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Choice of one of the presets this shop can use. Loaded when it is shown.
import { computed, onMounted, ref, shallowRef } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { EmotionPreset } from '../../api/types/emotion-transfer';
import { useSessionStore } from '../../stores/session';
import { loadProblem } from './transfer';

defineProps<{ error?: string }>();
const chosen = defineModel<EmotionPreset | null>({ required: true });
const { t } = useI18n();
const session = useSessionStore();

const presets = shallowRef<EmotionPreset[] | null>(null);
const problem = ref<string | null>(null);
const id = computed({
  get: () => chosen.value?.id ?? null,
  set: (value) => { chosen.value = presets.value?.find((preset) => preset.id === value) ?? null; },
});

onMounted(async () => {
  try {
    presets.value = (await session.api().get<{ data: EmotionPreset[] }>('/emotion-presets?usable=1')).data;
  } catch (failure) {
    if (!(failure instanceof ApiError)) {
      throw failure;
    }
    problem.value = t(...loadProblem(failure.problem));
  }
});
</script>

<template>
  <v-alert v-if="problem" type="error" variant="tonal" density="compact" role="alert">{{ problem }}</v-alert>
  <p v-else-if="presets && presets.length === 0" role="status">{{ t('emotionTransfer.choose.none') }}</p>
  <v-select v-else v-model="id" :items="presets ?? []" item-title="label" item-value="id" :label="t('emotionTransfer.save.choose')" :loading="presets === null" :hint="chosen?.description" persistent-hint :error-messages="error && chosen === null ? [error] : []" />
</template>

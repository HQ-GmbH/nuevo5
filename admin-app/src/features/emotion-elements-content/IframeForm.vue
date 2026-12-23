<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import type { EmotionFormProps } from '../emotion-designer/registry';
import type { ElementValue } from '../emotion-designer/types';
import ContentFields from './ContentFields.vue';

const props = defineProps<EmotionFormProps>();
const emit = defineEmits<{ 'update:modelValue': [value: Record<string, ElementValue>] }>();
const { t } = useI18n();
const LAYOUT = { main: ['iframe_url'] };
</script>

<template>
  <div>
    <ContentFields v-bind="props" :layout="LAYOUT" :formats="{ iframe_url: 'url' }" @update:model-value="emit('update:modelValue', $event)" />
    <p class="text-body-2 text-medium-emphasis mb-4">{{ t('elementForm.iframe') }}</p>
  </div>
</template>

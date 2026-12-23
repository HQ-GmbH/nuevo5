<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
import type { EmotionFormProps } from '../emotion-designer/registry';
import type { ElementValue } from '../emotion-designer/types';
import ContentFields from './ContentFields.vue';

const props = defineProps<EmotionFormProps>();
const emit = defineEmits<{ 'update:modelValue': [value: Record<string, ElementValue>] }>();
const LAYOUT = { main: ['cms_title', 'text', 'needsNoStyling'] };
</script>

<template>
  <ContentFields v-bind="props" :layout="LAYOUT" @update:model-value="emit('update:modelValue', $event)" />
</template>

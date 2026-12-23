<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// The code is only edited here, never run or shown as HTML
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { EmotionFormProps } from '../emotion-designer/registry';
import type { ElementValue } from '../emotion-designer/types';
import ContentFields from './ContentFields.vue';

const props = defineProps<EmotionFormProps>();
const emit = defineEmits<{ 'update:modelValue': [value: Record<string, ElementValue>] }>();
const { t } = useI18n();
const LAYOUT = { main: ['smarty', 'javascript'] };
/** The hint above says the same as the text of both fields */
const fields = computed(() => props.fields.map((field) => ({ ...field, help: null })));
</script>

<template>
  <div>
    <v-alert role="note" type="warning" variant="tonal" density="compact" class="mb-4" :title="t('elementForm.code.title')">{{ t('elementForm.code.text') }}</v-alert>
    <ContentFields v-bind="props" :fields="fields" :layout="LAYOUT" @update:model-value="emit('update:modelValue', $event)" />
  </div>
</template>

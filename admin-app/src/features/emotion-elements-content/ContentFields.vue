<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Fields of a text or media element in the order of its form (contentForms.ts), with hints and texts for wrong entries
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { FieldGroup, FieldValue } from '../../api/types/common';
import ConfigForm from '../../components/ConfigForm.vue';
import { initialMedia } from '../emotion-designer/media';
import type { EmotionFormProps } from '../emotion-designer/registry';
import type { ElementValue } from '../emotion-designer/types';
import { arrange, type FormLayout } from './contentForms';

const props = defineProps<EmotionFormProps & {
  layout: FormLayout;
  /** Groups closed at first */
  collapsed?: readonly string[];
  /** Field => key of the text for an entry in the wrong format */
  formats?: Readonly<Record<string, string>>;
  /** Keys of hints about settings that do not fit together */
  hints?: readonly string[];
}>();
const emit = defineEmits<{ 'update:modelValue': [value: Record<string, ElementValue>] }>();
const { t } = useI18n();

const configFields = computed(() => arrange(props.fields, props.layout));
const groups = computed(() => Object.keys(props.layout.groups ?? {}).map((name): FieldGroup => ({ name, label: t(`elementForm.group.${name}`), help: null, collapsed: props.collapsed?.includes(name) ?? false })));
const texts = computed(() => Object.fromEntries(Object.entries(props.errors).map(([name, code]) => {
  const key = code === 'format' ? props.formats?.[name] : undefined;
  return [name, key === undefined ? code : t(`elementForm.format.${key}`)];
})));
const knownMedia = computed(() => initialMedia(props.fields, props.modelValue, props.media));
const NO_RESET = new Set<string>();
</script>

<template>
  <div>
    <!-- always there, so screen readers hear a hint that appears -->
    <div aria-live="polite">
      <v-alert v-for="hint in hints ?? []" :key="hint" role="note" type="info" color="primary" variant="tonal" density="compact" class="mb-3">{{ t(`elementForm.hint.${hint}`) }}</v-alert>
    </div>
    <ConfigForm
      :model-value="(modelValue as Record<string, FieldValue>)"
      :fields="configFields"
      :groups="groups"
      :errors="texts"
      :reset="NO_RESET"
      :resettable="false"
      hide-inherited
      :initial-media="knownMedia"
      @update:model-value="emit('update:modelValue', $event)"
    >
      <template #field-extra="extra"><slot name="field-extra" v-bind="extra" /></template>
    </ConfigForm>
  </div>
</template>

<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { EmotionFormProps } from '../emotion-designer/registry';
import type { ElementValue } from '../emotion-designer/types';
import { hasFormat } from '../emotion-designer/values';
import ContentFields from './ContentFields.vue';
import { videoHints } from './contentForms';

const props = defineProps<EmotionFormProps>();
const emit = defineEmits<{ 'update:modelValue': [value: Record<string, ElementValue>] }>();
const { t } = useI18n();
const LAYOUT = {
  main: ['h264_video', 'webm_video', 'ogg_video', 'fallback_picture', 'videoMode'],
  groups: {
    playback: ['autoplay', 'controls', 'muted', 'autobuffer', 'loop'],
    overlay: ['html_text', 'overlay'],
    zoom: ['scale', 'originLeft', 'originTop'],
  },
};
const hints = computed(() => videoHints(props.modelValue));
const isColor = (value: unknown): value is string => typeof value === 'string' && value !== '' && hasFormat('css-color', value);
</script>

<template>
  <ContentFields v-bind="props" :layout="LAYOUT" :collapsed="['zoom']" :formats="{ overlay: 'color' }" :hints="hints" @update:model-value="emit('update:modelValue', $event)">
    <template #field-extra="{ field, value }">
      <div v-if="field.name === 'overlay' && isColor(value)" class="d-flex align-center ga-2 mt-1 text-body-2">
        <span class="overlay-color" aria-hidden="true"><span :style="{ background: value }" /></span>{{ t('elementForm.color') }}
      </div>
    </template>
  </ContentFields>
</template>

<style scoped>
/* half light, half dark: shows how transparent the colour is */
.overlay-color {
  display: inline-block;
  width: 64px;
  height: 24px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 4px;
  background: linear-gradient(90deg, #fff 50%, #888 50%);
  overflow: hidden;
}
.overlay-color > span {
  display: block;
  height: 100%;
}
</style>

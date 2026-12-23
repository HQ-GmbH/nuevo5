<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
import { computed, nextTick } from 'vue';
import type { EmotionFormProps } from '../emotion-designer/registry';
import type { ElementValue } from '../emotion-designer/types';
import ContentFields from './ContentFields.vue';
import { videoIdOf, youtubeHints } from './contentForms';

const props = defineProps<EmotionFormProps>();
const emit = defineEmits<{ 'update:modelValue': [value: Record<string, ElementValue>] }>();
const LAYOUT = {
  main: ['video_id', 'load_video_on_confirmation', 'preview_image'],
  groups: { playback: ['video_hd', 'video_autoplay', 'video_related', 'video_controls', 'video_info', 'video_branding', 'video_loop', 'video_start', 'video_end'] },
};
const hints = computed(() => youtubeHints(props.modelValue));

/** A pasted address becomes the ID. A stored one stays until somebody changes it. */
async function update(next: Record<string, ElementValue>): Promise<void> {
  if (typeof next.video_id !== 'string' || next.video_id === props.modelValue.video_id) {
    emit('update:modelValue', next);
    return;
  }
  const id = videoIdOf(next.video_id);
  if (id === props.modelValue.video_id) {
    // The address of the same video: without a change in between the input would go on showing the address
    emit('update:modelValue', next);
    await nextTick();
  }
  emit('update:modelValue', { ...next, video_id: id });
}
</script>

<template>
  <ContentFields v-bind="props" :layout="LAYOUT" :formats="{ video_id: 'youtubeId' }" :hints="hints" @update:model-value="update" />
</template>

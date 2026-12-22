<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Small picture of a file of the media manager, or an icon if it cannot be shown (other host, no picture).
import { mdiFileOutline, mdiImageOffOutline, mdiVideoOutline } from '@mdi/js';
import { computed, inject, ref, watch } from 'vue';
import type { Medium } from '../api/types/common';
import type { AdminConfig } from '../config';
import { mediaSrc, previewSrc } from '../media';

const props = withDefaults(defineProps<{
  medium: Pick<Medium, 'type' | 'path' | 'previewPath'>;
  /** Side in pixels */
  size?: number;
}>(), { size: 56 });
const config = inject<AdminConfig>('config')!;

/** Addresses that could not be loaded, e.g. a thumbnail that was never created */
const failed = ref<string[]>([]);
watch(() => props.medium, () => {
  failed.value = [];
});
const src = computed(() => [previewSrc(config.baseUrl, props.medium), props.medium.type === 'IMAGE' ? mediaSrc(config.baseUrl, props.medium.path) : null]
  .find((address) => address !== null && !failed.value.includes(address)) ?? null);
const icon = computed(() => (props.medium.type === 'IMAGE' ? mdiImageOffOutline : props.medium.type === 'VIDEO' ? mdiVideoOutline : mdiFileOutline));
</script>

<template>
  <!-- the name stands next to it, so the picture has an empty alternative text -->
  <span class="media-preview" :style="{ width: `${size}px`, height: `${size}px` }">
    <img v-if="src" :src="src" alt="" loading="lazy" @error="failed = [...failed, src]" />
    <v-icon v-else :icon="icon" :size="Math.round(size / 2)" class="text-medium-emphasis" aria-hidden="true" />
  </span>
</template>

<style scoped>
.media-preview {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex: none;
  max-width: 100%;
}
.media-preview img {
  max-width: 100%;
  max-height: 100%;
  object-fit: contain;
}
</style>

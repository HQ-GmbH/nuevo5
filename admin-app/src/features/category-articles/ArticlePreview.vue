<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Small picture of an article, or a symbol. Without a text of its own: the name stands beside it.
import { mdiImageOffOutline } from '@mdi/js';
import { computed, inject, ref, watch } from 'vue';
import type { AdminConfig } from '../../config';
import { mediaSrc } from '../../media';

const props = defineProps<{ path: string | null; size?: number }>();
const config = inject<AdminConfig>('config')!;
const failed = ref(false);
watch(() => props.path, () => {
  failed.value = false;
});
const src = computed(() => (failed.value ? null : mediaSrc(config.baseUrl, props.path)));
</script>

<template>
  <span class="article-preview" :style="{ width: `${size ?? 40}px`, height: `${size ?? 40}px` }" aria-hidden="true">
    <img v-if="src" :src="src" alt="" loading="lazy" draggable="false" @error="failed = true">
    <v-icon v-else :icon="mdiImageOffOutline" size="20" class="text-medium-emphasis" />
  </span>
</template>

<style scoped>
.article-preview {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex: 0 0 auto;
}
.article-preview img {
  max-width: 100%;
  max-height: 100%;
  object-fit: contain;
}
</style>

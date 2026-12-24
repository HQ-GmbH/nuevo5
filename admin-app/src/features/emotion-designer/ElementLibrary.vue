<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Kinds of elements: a click adds one at the first free place, dragging puts it to a place of the grid.
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { EmotionComponent } from '../../api/types/emotions';
import { type LibraryItem } from './library';

defineProps<{ items: readonly LibraryItem[]; disabled: boolean; draggable: boolean }>();
const emit = defineEmits<{ add: [component: EmotionComponent]; grab: [event: PointerEvent, component: EmotionComponent] }>();
const { t } = useI18n();
const list = ref<HTMLElement | null>(null);

defineExpose({ focus: () => list.value?.querySelector<HTMLElement>('button:not(:disabled)')?.focus() });
</script>

<template>
  <ul ref="list" class="library">
    <li v-for="{ component, name, icon, problem } in items" :key="component.id">
      <button
        type="button"
        class="library__item"
        :disabled="disabled || problem !== null"
        :aria-label="t('designer.library.add', { name })"
        :aria-describedby="problem === null ? undefined : `library-${component.id}`"
        @click="emit('add', component)"
        @pointerdown="draggable && emit('grab', $event, component)"
      >
        <v-icon v-if="icon !== null" :icon="icon" size="small" aria-hidden="true" />
        {{ name }}
      </button>
      <span v-if="problem !== null" :id="`library-${component.id}`" class="text-caption text-medium-emphasis">{{ t(`designer.library.${problem}`) }}</span>
    </li>
  </ul>
  <p class="text-body-2 text-medium-emphasis mt-3">{{ t(draggable ? 'designer.library.hint' : 'designer.library.hintClick') }}</p>
</template>

<style scoped>
.library {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(104px, 1fr));
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}
.library__item {
  width: 100%;
  min-height: 44px;
  padding: 6px 10px;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.55);
  border-radius: 4px;
  background: rgb(var(--v-theme-surface));
  color: inherit;
  font: inherit;
  font-size: 0.875rem;
  text-align: start;
  hyphens: auto;
  overflow-wrap: break-word;
  user-select: none;
  cursor: pointer;
}
.library__item:hover:enabled {
  border-color: rgb(var(--v-theme-primary));
}
.library__item:focus-visible {
  outline: 3px solid rgb(var(--v-theme-primary));
  outline-offset: 2px;
}
.library__item:disabled {
  color: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
  cursor: default;
}
</style>

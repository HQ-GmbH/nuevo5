<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Info symbol with an explanation, for every field of a form. Reachable with the keyboard (Tab, Enter or Space
// opens and closes, Escape closes), works by touch (tap) and shows on hover. The text always stays in the page
// (visually hidden while closed), so the field can point to it with aria-describedby="<id>" and screen readers read
// it with the field. Usage: <v-text-field :aria-describedby="hintId('x')" /> <InfoHint :id="hintId('x')" … />.
// Open it lies above everything (popover), so neither the frame of a card nor the edge of the window cuts it off.
import { mdiInformationOutline } from '@mdi/js';
import { nextTick, onBeforeUnmount, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { hintPlace } from '../hintPlace';

const props = defineProps<{
  /** Id of the text, for aria-describedby of the field. */
  id: string;
  /** Name of the field, for the label of the button. */
  label: string;
  /** Explanation in plain language. */
  text: string;
}>();

const { t } = useI18n();
const open = ref(false);
const pinned = ref(false);
const root = ref<HTMLElement | null>(null);
const note = ref<HTMLElement | null>(null);
const place = ref<{ left: string; top: string }>({ left: '0px', top: '0px' });

function follow(): void {
  if (root.value && note.value) {
    const { left, top } = hintPlace(root.value.getBoundingClientRect(), note.value.getBoundingClientRect(), { width: document.documentElement.clientWidth, height: window.innerHeight });
    place.value = { left: `${left}px`, top: `${top}px` };
  }
}

async function show(value: boolean): Promise<void> {
  if (open.value === value) {
    return;
  }
  open.value = value;
  // the page or a table scrolls below the text
  window[value ? 'addEventListener' : 'removeEventListener']('scroll', follow, { capture: true });
  if (value) {
    await nextTick();
    if (open.value) {
      note.value?.showPopover?.();
      follow();
    }
  } else {
    note.value?.hidePopover?.();
  }
}

function toggle(): void {
  pinned.value = !pinned.value;
  void show(pinned.value);
}

function close(): void {
  pinned.value = false;
  void show(false);
}

function hover(value: boolean): void {
  if (!pinned.value) {
    void show(value);
  }
}
onBeforeUnmount(() => window.removeEventListener('scroll', follow, { capture: true }));
</script>

<template>
  <span ref="root" class="info-hint" @mouseenter="hover(true)" @mouseleave="hover(false)" @keydown.esc.stop="close">
    <v-btn
      :icon="mdiInformationOutline"
      size="small"
      variant="text"
      density="comfortable"
      :aria-label="t('infoHint.label', { field: props.label })"
      :aria-expanded="open ? 'true' : 'false'"
      :aria-controls="props.id"
      class="info-hint__button"
      @click="toggle"
      @blur="pinned ? undefined : close()"
    />
    <span :id="props.id" ref="note" role="note" popover="manual" :class="open ? 'info-hint__text elevation-4' : 'info-hint__closed d-sr-only'" :style="open ? place : undefined">{{ props.text }}</span>
  </span>
</template>

<style scoped>
.info-hint {
  position: relative;
  display: inline-flex;
  align-items: flex-start;
}
/* instead of the "display: none" of a closed popover: screen readers still find the text */
.info-hint__closed {
  display: block;
}
/* its size is measured as soon as it is open: no transition, not even the short one of "reduced motion" */
.info-hint > [role='note'] {
  transition-property: none;
}
.info-hint__text {
  position: fixed;
  inset: auto;
  z-index: 20;
  margin: 0;
  width: min(360px, calc(100vw - 16px));
  padding: 8px 12px;
  border-radius: 4px;
  background: rgb(var(--v-theme-surface));
  color: rgb(var(--v-theme-on-surface));
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  font-size: 0.875rem;
  font-weight: 400;
  line-height: 1.4;
  text-align: start;
  white-space: normal;
}
</style>

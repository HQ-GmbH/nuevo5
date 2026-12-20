<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Info symbol with an explanation, for every field of a form. Reachable with the keyboard (Tab, Enter or Space
// opens and closes, Escape closes), works by touch (tap) and shows on hover. The text always stays in the page
// (visually hidden while closed), so the field can point to it with aria-describedby="<id>" and screen readers read
// it with the field. Usage: <v-text-field :aria-describedby="hintId('x')" /> <InfoHint :id="hintId('x')" … />.
import { mdiInformationOutline } from '@mdi/js';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';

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

function toggle(): void {
  pinned.value = !pinned.value;
  open.value = pinned.value;
}

function close(): void {
  pinned.value = false;
  open.value = false;
}

function hover(value: boolean): void {
  if (!pinned.value) {
    open.value = value;
  }
}
</script>

<template>
  <span class="info-hint" @mouseenter="hover(true)" @mouseleave="hover(false)" @keydown.esc.stop="close">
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
    <span :id="props.id" role="note" :class="open ? 'info-hint__text elevation-4' : 'd-sr-only'">{{ props.text }}</span>
  </span>
</template>

<style scoped>
.info-hint {
  position: relative;
  display: inline-flex;
  align-items: flex-start;
}
.info-hint__text {
  position: absolute;
  top: 100%;
  right: 0;
  z-index: 20;
  width: min(360px, 80vw);
  padding: 8px 12px;
  border-radius: 4px;
  background: rgb(var(--v-theme-surface));
  color: rgb(var(--v-theme-on-surface));
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  font-size: 0.875rem;
  line-height: 1.4;
  white-space: normal;
}
</style>

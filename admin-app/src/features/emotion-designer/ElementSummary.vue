<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Kind, short text, picture and warnings of an element. Everything is shown as text, never as HTML.
import { mdiAlertOutline } from '@mdi/js';
import MediaPreview from '../../components/MediaPreview.vue';
import type { ElementText } from './useElementTexts';

defineProps<{ element: ElementText; warnings: string[]; selected?: boolean; selectedText?: string }>();
</script>

<template>
  <span class="summary">
    <MediaPreview v-if="element.medium" :medium="element.medium" :size="40" />
    <span class="summary__text">
      <!-- the space is not visible, but keeps both apart for those who read or control the page by voice -->
      <strong>{{ element.kind }}</strong>{{ ' ' }}
      <span v-if="element.text" class="summary__line">{{ element.text }}</span>
      <!-- told by the name and the state of the element as well -->
      <template v-if="selected">
        {{ ' ' }}<span class="text-caption" aria-hidden="true">{{ selectedText }}</span>
      </template>
      <template v-for="warning in warnings" :key="warning">
        {{ ' ' }}<span class="summary__warning text-caption text-warning">
          <v-icon :icon="mdiAlertOutline" size="16" aria-hidden="true" />{{ warning }}
        </span>
      </template>
    </span>
  </span>
</template>

<style scoped>
.summary {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  min-width: 0;
}
.summary__text {
  display: flex;
  flex-direction: column;
  min-width: 0;
  hyphens: auto;
  overflow-wrap: break-word;
}
.summary__line {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.summary__warning {
  display: flex;
  align-items: center;
  gap: 4px;
}
</style>

<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Grid of the settings page, for looking only: fixed elements and the articles between them. The list is in the order of
// the places, with the place as text for screen readers.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import MediaPreview from '../../components/MediaPreview.vue';
import { sizeOf } from '../emotion-designer/layout';
import type { Alias, Layout, Rect } from '../emotion-designer/types';
import { type AutofillTile, lastRow } from './autofill';

const props = defineProps<{ layout: Layout; view: Alias; overlays: readonly AutofillTile[]; label: (key: string) => string }>();
const { t } = useI18n();

interface Place {
  key: string;
  text: string;
  /** Shown instead of the text: the dashed border says the rest */
  name?: string;
  rect: Rect;
  previewPath?: string | null;
}
const places = computed(() => [
  ...props.layout.elements.filter(({ views }) => views[props.view].visible).map(({ key, views }): Place => ({ key, text: props.label(key), rect: views[props.view] })),
  ...props.overlays.filter(({ view }) => view === props.view).map(({ label, name, rect, previewPath }, index): Place => ({ key: `auto${index}`, text: label, name, rect, previewPath })),
].sort((a, b) => a.rect.startRow - b.rect.startRow || a.rect.startCol - b.rect.startCol));
const rows = computed(() => lastRow(props.overlays, props.layout, props.view));

function placeText(rect: Rect): string {
  const { rows: height, cols } = sizeOf(rect);
  return t('designer.place', { row: rect.startRow, col: rect.startCol, height: t('designer.rowsHigh', height), width: t('designer.colsWide', cols) });
}
/** Old shopping worlds have elements beyond the last column */
function area({ startRow, startCol, endRow, endCol }: Rect): Record<string, string> {
  const { cols } = props.layout;
  const from = Math.min(Math.max(startCol, 1), cols);
  return { gridRow: `${startRow} / ${endRow + 1}`, gridColumn: `${from} / ${Math.max(from, Math.min(endCol, cols)) + 1}` };
}
</script>

<template>
  <p v-if="places.length === 0">{{ t('autofill.preview.empty') }}</p>
  <div v-else class="autofill-grid" tabindex="0" role="region" :aria-label="t('autofill.preview.label', { view: t(`designer.view.${view}`) })">
    <ul :style="{ gridTemplateColumns: `repeat(${layout.cols}, minmax(64px, 1fr))`, gridTemplateRows: `repeat(${rows}, minmax(56px, auto))` }">
      <li v-for="place in places" :key="place.key" :class="{ 'autofill-grid__auto': place.previewPath !== undefined }" :style="area(place.rect)">
        <MediaPreview v-if="place.previewPath !== undefined" :medium="{ type: 'IMAGE', path: null, previewPath: place.previewPath }" :size="32" />
        <span v-if="place.name !== undefined" aria-hidden="true">{{ place.name }}</span>
        <span :class="{ 'd-sr-only': place.name !== undefined }">{{ place.text }}</span>
        <span class="d-sr-only">{{ placeText(place.rect) }}</span>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.autofill-grid {
  position: relative;
  max-height: 70vh;
  overflow: auto;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 4px;
}
.autofill-grid:focus-visible {
  outline: 3px solid rgb(var(--v-theme-primary));
  outline-offset: 2px;
}
.autofill-grid ul {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 12px;
  list-style: none;
}
.autofill-grid li {
  display: flex;
  flex-direction: column;
  gap: 4px;
  min-width: 0;
  padding: 6px 8px;
  overflow: hidden;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.55);
  border-radius: 4px;
  background: rgb(var(--v-theme-surface));
  hyphens: auto;
  font-size: 0.8125rem;
  line-height: 1.3;
  overflow-wrap: anywhere;
}
.autofill-grid .autofill-grid__auto {
  border: 2px dashed rgb(var(--v-theme-primary));
}
</style>

<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Form for filling the free areas. Switched off, the input stays as it is.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { EmotionFormOptions } from '../../api/types/emotions';
import { type Alias, DEVICES, VIEWS } from '../emotion-designer/types';
import { type AutofillEdit, type AutofillGrid, MAX_ROWS, MAX_TILE_ROWS, randomSource } from './autofill';
import AutofillSources from './AutofillSources.vue';
import type { SourceNames } from './useSourceNames';

const props = defineProps<{
  grid: AutofillGrid;
  /** Numbers of the devices the shopping world is shown on */
  devices: readonly number[];
  hasCategories: boolean;
  sortings: EmotionFormOptions['sortings'];
  names: SourceNames;
  readonly: boolean;
  /** Texts for a field, e.g. "rows" or "tiles.xl.cols" */
  errors: (field: string) => string[];
}>();
const edit = defineModel<AutofillEdit>({ required: true });
const { t } = useI18n();

function set(change: Partial<AutofillEdit>): void {
  edit.value = { ...edit.value, ...change };
}
function resize(view: Alias, size: { cols?: number; rows?: number }): void {
  set({ tiles: { ...edit.value.tiles, [view]: { ...edit.value.tiles[view], ...size } } });
}

const masonry = computed(() => props.grid.mode === 'masonry');
const views = [...VIEWS].reverse();
const widths = computed(() => Array.from({ length: Math.max(1, props.grid.cols) }, (_entry, index) => ({ value: index + 1, title: index + 1 === props.grid.cols ? t('autofill.tiles.full') : t('designer.colsWide', index + 1) })));
const heights = computed(() => Array.from({ length: props.grid.mode === 'rows' ? 1 : MAX_TILE_ROWS }, (_entry, index) => ({ value: index + 1, title: t('designer.rowsHigh', index + 1) })));
const loadMoreErrors = computed(() => (edit.value.loadMore && randomSource(edit.value, props.sortings) ? [t('autofill.error.loadMore_invalid')] : props.errors('loadMore')));
const sourceErrors = (index: number): string[] => ['type', 'streamId', 'categoryId', 'sortingId'].flatMap((name) => props.errors(`sources.${index}.${name}`));
</script>

<template>
  <div class="autofill-form">
    <v-alert v-if="masonry" type="info" variant="tonal" density="compact">{{ t('autofill.blocked.masonry') }}</v-alert>
    <v-switch :model-value="edit.active" color="primary" :label="t('autofill.active')" :hint="t('autofill.activeHint')" persistent-hint :readonly="readonly" :disabled="masonry && !edit.active" :error-messages="errors('active')" @update:model-value="(value: unknown) => set({ active: value === true })" />

    <v-card tag="section">
      <v-card-title tag="h2">{{ t('autofill.sources.title') }}</v-card-title>
      <v-card-text>
        <AutofillSources :model-value="edit.sources" :sortings="sortings" :names="names" :has-categories="hasCategories" :readonly="readonly" :errors="sourceErrors" :list-errors="errors('sources')" @update:model-value="(sources) => set({ sources })" />
      </v-card-text>
    </v-card>

    <v-card tag="section">
      <v-card-title tag="h2">{{ t('autofill.tiles.title') }}</v-card-title>
      <v-card-text>
        <v-text-field :model-value="edit.rows" type="number" min="1" :max="MAX_ROWS" step="1" :label="t('autofill.tiles.rows')" :hint="t('autofill.tiles.rowsHint', { max: MAX_ROWS })" persistent-hint :readonly="readonly" class="autofill-form__rows mt-2 mb-4" :error-messages="errors('rows')" @update:model-value="(rows: number | string | null) => set({ rows })" />
        <h3 class="mb-1">{{ t('autofill.tiles.size') }}</h3>
        <p class="mb-3">{{ t(grid.mode === 'rows' ? 'autofill.tiles.sizeRowsHint' : 'autofill.tiles.sizeHint') }}</p>
        <fieldset v-for="view in views" :key="view" class="autofill-form__size">
          <legend>{{ t(`designer.view.${view}`) }}<span v-if="!devices.includes(DEVICES[view])" class="text-medium-emphasis">, {{ t('autofill.tiles.unused') }}</span></legend>
          <v-select :model-value="edit.tiles[view].cols" :items="widths" :label="t('autofill.tiles.width')" density="compact" :readonly="readonly" :hide-details="errors(`tiles.${view}.cols`).length === 0" :error-messages="errors(`tiles.${view}.cols`)" @update:model-value="(cols: number) => resize(view, { cols })" />
          <v-select v-if="grid.mode !== 'rows'" :model-value="edit.tiles[view].rows" :items="heights" :label="t('autofill.tiles.height')" density="compact" :readonly="readonly" :hide-details="errors(`tiles.${view}.rows`).length === 0" :error-messages="errors(`tiles.${view}.rows`)" @update:model-value="(rows: number) => resize(view, { rows })" />
        </fieldset>
        <v-checkbox :model-value="edit.onlyAvailable" :label="t('autofill.onlyAvailable')" :hint="t('autofill.onlyAvailableHint')" persistent-hint :readonly="readonly" class="mt-2" @update:model-value="(value: unknown) => set({ onlyAvailable: value === true })" />
        <v-checkbox :model-value="edit.imageOnly" :label="t('autofill.imageOnly')" hide-details :readonly="readonly" @update:model-value="(value: unknown) => set({ imageOnly: value === true })" />
        <v-checkbox :model-value="edit.noBorder" :label="t('autofill.noBorder')" hide-details :readonly="readonly" @update:model-value="(value: unknown) => set({ noBorder: value === true })" />
        <v-checkbox :model-value="edit.loadMore" :label="t('autofill.loadMore')" :hint="t('autofill.loadMoreHint')" persistent-hint :readonly="readonly" :error-messages="loadMoreErrors" @update:model-value="(value: unknown) => set({ loadMore: value === true })" />
      </v-card-text>
    </v-card>
  </div>
</template>

<style scoped>
.autofill-form {
  display: grid;
  gap: 16px;
}
.autofill-form__rows {
  max-width: 320px;
}
.autofill-form__size {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 12px;
  min-width: 0;
  margin-bottom: 16px;
  padding: 0;
  border: 0;
}
.autofill-form__size legend {
  margin-bottom: 6px;
  font-weight: 500;
}
.autofill-form__size > .v-input {
  flex: 1 1 160px;
  max-width: 260px;
}
</style>

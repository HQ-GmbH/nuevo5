<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Mode, columns, spacing and row height. They change the places of the elements, so they belong to the designer and its
// undo steps and not to the settings page.
import { computed, nextTick, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { MAX_COLUMNS } from './layout';
import { emotionRegistry } from './registry';
import type { Designer } from './useDesigner';

const props = defineProps<{ designer: Designer }>();
const { t, te } = useI18n();
const { layout, state, canArrange, canEdit } = props.designer;

const known = computed(() => emotionRegistry.rules(layout.value.mode) !== null);
const modes = computed(() => [
  ...['fluid', 'resize', 'rows'].map((mode) => ({ value: mode, title: t(`designer.mode.${mode}`) })),
  ...emotionRegistry.modes().map(({ mode, label }) => ({ value: mode, title: label })),
  ...(known.value ? [] : [{ value: layout.value.mode, title: te(`designer.mode.${layout.value.mode}`) ? t(`designer.mode.${layout.value.mode}`) : layout.value.mode, props: { disabled: true } }]),
]);
const columns = computed(() => Array.from({ length: Math.max(MAX_COLUMNS, layout.value.cols) }, (_entry, index) => index + 1));
/** Drawn anew after a refused question: the fields would keep the new choice */
const round = ref(0);
const root = ref<HTMLElement | null>(null);

async function change(name: 'mode' | 'cols', result: Promise<boolean>): Promise<void> {
  if (!await result) {
    round.value += 1;
    await nextTick();
    root.value?.querySelector<HTMLElement>(`[data-setting="${name}"] input`)?.focus();
  }
}

/** Typed text; it stays while it is no whole number in the range */
const cells = ref({ cellSpacing: '', cellHeight: '' });
watch(state, ({ cellSpacing, cellHeight }) => {
  cells.value = { cellSpacing: String(cellSpacing), cellHeight: String(cellHeight) };
}, { immediate: true });
const LIMITS = { cellSpacing: [0, 1000], cellHeight: [10, 10000] } as const;

function valid(name: keyof typeof LIMITS): boolean {
  const value = Number(cells.value[name]);
  return cells.value[name].trim() !== '' && Number.isInteger(value) && value >= LIMITS[name][0] && value <= LIMITS[name][1];
}

function type(name: keyof typeof LIMITS, value: unknown): void {
  cells.value = { ...cells.value, [name]: String(value ?? '') };
  if (valid(name)) {
    props.designer.changeCells({ [name]: Number(cells.value[name]) });
  }
}
</script>

<template>
  <div ref="root" class="grid-settings">
    <v-select
      :key="`mode${round}`"
      data-setting="mode"
      :model-value="layout.mode"
      :items="modes"
      :label="t('designer.mode.label')"
      :hint="te(`designer.mode.${layout.mode}Hint`) ? t(`designer.mode.${layout.mode}Hint`) : ''"
      :disabled="!canEdit"
      persistent-hint
      @update:model-value="(value: string) => change('mode', designer.changeMode(value))"
    />
    <v-select
      :key="`cols${round}`"
      data-setting="cols"
      :model-value="layout.cols"
      :items="columns"
      :label="t('designer.columns.label')"
      :hint="layout.mode === 'rows' && layout.cols > 9 ? t('designer.columns.rowsHint') : t('designer.columns.hint')"
      :disabled="!canArrange"
      persistent-hint
      @update:model-value="(value: number) => change('cols', designer.changeColumns(value))"
    />
    <v-text-field
      v-for="name in (['cellSpacing', 'cellHeight'] as const)"
      :key="name"
      :model-value="cells[name]"
      type="number"
      step="1"
      :min="LIMITS[name][0]"
      :max="LIMITS[name][1]"
      :label="t(`designer.cells.${name}`)"
      :error-messages="valid(name) || cells[name] === String(state[name]) ? [] : [t('designer.cells.invalid', { min: LIMITS[name][0], max: LIMITS[name][1] })]"
      :hint="t(`designer.cells.${name}Hint`)"
      :disabled="!canArrange"
      persistent-hint
      @update:model-value="type(name, $event)"
    />
  </div>
</template>

<style scoped>
.grid-settings {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
  gap: 12px 16px;
}
</style>

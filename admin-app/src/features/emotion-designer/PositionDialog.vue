<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Place and size of an element as four numbers. A taken place is said here, before anything changes.
import { computed, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { returnFocus } from '../../focus';
import { elementOf, firstFreeSpot, hide, MAX_ROWS, place, sizeOf } from './layout';
import type { Rect } from './types';
import type { Designer } from './useDesigner';

const props = defineProps<{ designer: Designer; elementKey: string | null; label: (key: string) => string }>();
const open = defineModel<boolean>('open', { required: true });
const { t } = useI18n();
const { layout, view, views } = props.designer;
returnFocus(open);
const id = useId();

type Field = 'row' | 'col' | 'height' | 'width';
const input = ref<Record<Field, string | number>>({ row: 1, col: 1, height: 1, width: 1 });
/** Reason why the place is refused */
const problem = ref('');

const element = computed(() => (props.elementKey === null ? null : layout.value.elements.find((entry) => entry.key === props.elementKey) ?? null));
const highest = computed(() => Math.min(element.value?.limits.maxRows ?? MAX_ROWS, layout.value.rules.maxElementRows ?? MAX_ROWS));
const widest = computed(() => Math.min(element.value?.limits.maxCols ?? layout.value.cols, layout.value.cols));
const others = computed(() => views.value.filter((entry) => entry !== view.value));

const fields = computed(() => [
  { name: 'row' as const, max: MAX_ROWS, hint: '' },
  { name: 'col' as const, max: layout.value.cols, hint: t('designer.position.colHint', { max: layout.value.cols }) },
  { name: 'height' as const, max: highest.value, hint: highest.value < MAX_ROWS ? t('designer.position.heightHintMax', { max: highest.value }) : t('designer.position.heightHint') },
  { name: 'width' as const, max: widest.value, hint: t('designer.position.widthHint', { max: widest.value }) },
]);

function fill(rect: Rect): void {
  const { rows, cols } = sizeOf(rect);
  input.value = { row: rect.startRow, col: rect.startCol, height: rows, width: cols };
}

watch(open, (value) => {
  if (value && element.value !== null) {
    problem.value = '';
    fill(element.value.views[view.value]);
  }
}, { immediate: true });

const wrong = (name: Field, max: number): boolean => {
  const value = Number(input.value[name]);
  return input.value[name] === '' || !Number.isInteger(value) || value < 1 || value > max;
};

function rect(): Rect {
  const [row, col, height, width] = [input.value.row, input.value.col, input.value.height, input.value.width].map(Number) as [number, number, number, number];
  return { startRow: row, startCol: col, endRow: row + height - 1, endCol: col + width - 1 };
}

const focusFirst = (): void => document.getElementById(`${id}-row`)?.focus();

async function submit(): Promise<void> {
  if (element.value === null) {
    return;
  }
  const bad = fields.value.find(({ name, max }) => wrong(name, max));
  if (bad !== undefined) {
    problem.value = t('designer.position.invalid');
    document.getElementById(`${id}-${bad.name}`)?.focus();
    return;
  }
  const result = place(layout.value, element.value.key, views.value, rect());
  if (!result.ok) {
    problem.value = result.problem === 'overlap'
      ? t('designer.taken.text', { names: props.designer.names(result.with), views: props.designer.viewNames(result.views) })
      : t(`designer.problem.${result.problem}`, { views: props.designer.viewNames(result.views) });
    return;
  }
  open.value = false;
  await props.designer.placeElement(element.value.key, rect());
}

/** Only fills in the numbers, so the user sees the place before taking it. */
function takeFree(): void {
  if (element.value === null) {
    return;
  }
  const rest = hide(layout.value, element.value.key, views.value);
  const size = { rows: Math.max(1, Math.trunc(Number(input.value.height)) || 1), cols: Math.max(1, Math.trunc(Number(input.value.width)) || 1) };
  const spot = rest.ok ? firstFreeSpot(rest.layout, views.value, size) : null;
  if (spot === null) {
    problem.value = t('designer.problem.full');
  } else {
    fill(spot);
    problem.value = '';
  }
}
</script>

<template>
  <v-dialog content-class="designer-dialog" v-model="open" max-width="560" scrollable :aria-labelledby="`${id}-title`" @after-enter="focusFirst">
    <v-card v-if="element" tag="form" novalidate @submit.prevent="submit">
      <v-card-title :id="`${id}-title`" tag="h2" class="text-wrap">{{ t('designer.position.title') }}</v-card-title>
      <v-card-text>
        <p class="mb-4">{{ t('designer.position.subject', { name: label(element.key), view: t(`designer.view.${view}`) }) }}</p>
        <div class="position-fields">
          <v-text-field
            v-for="field in fields"
            :id="`${id}-${field.name}`"
            :key="field.name"
            v-model="input[field.name]"
            type="number"
            min="1"
            :max="field.max"
            step="1"
            :label="t(`designer.position.${field.name}`)"
            :hint="field.hint"
            persistent-hint
            :error="problem !== '' && wrong(field.name, field.max)"
            :aria-describedby="problem === '' ? undefined : `${id}-problem`"
          />
        </div>
        <p v-if="others.length > 0" class="mt-4">{{ t('designer.position.alsoFor', { views: designer.viewNames(others) }) }}</p>
        <v-alert v-if="problem" :id="`${id}-problem`" type="warning" variant="tonal" density="compact" class="mt-4" role="alert">{{ problem }}</v-alert>
      </v-card-text>
      <v-card-actions class="flex-wrap">
        <v-btn @click="takeFree">{{ t('designer.taken.free') }}</v-btn>
        <v-spacer />
        <v-btn @click="open = false">{{ t('confirm.cancel') }}</v-btn>
        <v-btn type="submit" color="primary" variant="flat">{{ t('designer.apply') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.position-fields {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
  gap: 12px 16px;
}
</style>

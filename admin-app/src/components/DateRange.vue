<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Range of days, both included, with quick choices. A range in the wrong order is shown as error and not passed on, so
// lists and reports never ask the API with it. Texts: i18n/shared.ts.
import { computed, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { DATE_PRESETS, type DatePreset, matchingPreset, presetRange, rangeProblem } from '../dates';
import type { DateRangeValue } from '../lists';

const props = withDefaults(defineProps<{
  label?: string;
  hint?: string;
  errorMessages?: string[];
  disabled?: boolean;
  readonly?: boolean;
  /** Quick choices; an empty list hides them */
  presets?: DatePreset[];
  /** Last day that can be chosen, "YYYY-MM-DD" */
  max?: string;
  clearable?: boolean;
  /** Lower inputs in one row, for toolbars; the quick choice then has the name of the range */
  compact?: boolean;
}>(), { presets: () => [...DATE_PRESETS], clearable: true });
const value = defineModel<DateRangeValue>({ required: true });
const { t } = useI18n();
const id = useId();

/** What the user typed; differs from the value while it is not valid. */
const input = ref<DateRangeValue>({ ...value.value });
watch(value, (next) => {
  input.value = { ...next };
}, { deep: true });

const problem = computed(() => rangeProblem(input.value, props.max ?? null));
const errors = computed(() => [...(props.errorMessages ?? []), ...(problem.value ? [t(`dateRange.${problem.value}`)] : [])]);
const preset = computed(() => matchingPreset(input.value, props.presets));
const presetItems = computed(() => props.presets.map((name) => ({ value: name, title: t(`dateRange.preset.${name}`) })));
/** A name above the fields would push them out of the row of a toolbar */
const labelInside = computed(() => props.compact && props.presets.length > 0);
const isEmpty = computed(() => input.value.from === null && input.value.to === null);

function set(next: DateRangeValue): void {
  input.value = next;
  if (rangeProblem(next, props.max ?? null) === null) {
    value.value = next;
  }
}

function setDay(part: 'from' | 'to', day: string | null): void {
  set({ ...input.value, [part]: day === '' || day === null ? null : day });
}

function choose(name: DatePreset | null): void {
  if (name !== null) {
    set(presetRange(name));
  }
}
</script>

<template>
  <div class="date-range" :class="{ 'date-range--compact': labelInside }" role="group" :aria-labelledby="label && !labelInside ? `${id}-label` : undefined" :aria-label="labelInside ? label : undefined" :aria-describedby="`${id}-messages`">
    <span v-if="label && !labelInside" :id="`${id}-label`" class="date-range__label text-body-2 text-medium-emphasis">{{ label }}</span>
    <div class="date-range__inputs">
      <v-select
        v-if="presets.length > 0"
        :model-value="preset"
        :items="presetItems"
        :label="labelInside && label ? label : t('dateRange.presets')"
        :placeholder="isEmpty ? undefined : t('dateRange.own')"
        :disabled="disabled"
        :readonly="readonly"
        :density="compact ? 'compact' : 'default'"
        :variant="compact ? 'outlined' : undefined"
        persistent-placeholder
        hide-details
        class="date-range__preset"
        @update:model-value="choose"
      />
      <v-text-field
        :model-value="input.from ?? ''"
        type="date"
        :label="t('dateRange.from')"
        :max="input.to ?? max"
        :error="errors.length > 0"
        :disabled="disabled"
        :readonly="readonly"
        :density="compact ? 'compact' : 'default'"
        :variant="compact ? 'outlined' : undefined"
        persistent-placeholder
        hide-details
        class="date-range__day"
        @update:model-value="setDay('from', $event)"
      />
      <v-text-field
        :model-value="input.to ?? ''"
        type="date"
        :label="t('dateRange.to')"
        :min="input.from ?? undefined"
        :max="max"
        :error="errors.length > 0"
        :disabled="disabled"
        :readonly="readonly"
        :density="compact ? 'compact' : 'default'"
        :variant="compact ? 'outlined' : undefined"
        persistent-placeholder
        hide-details
        class="date-range__day"
        @update:model-value="setDay('to', $event)"
      />
      <v-btn v-if="clearable && !isEmpty && !readonly" variant="text" size="small" :disabled="disabled" @click="set({ from: null, to: null })">{{ t('dateRange.clear') }}</v-btn>
    </div>
    <div :id="`${id}-messages`" class="text-caption" :class="errors.length > 0 ? 'text-error' : 'text-medium-emphasis'" :role="errors.length > 0 ? 'alert' : undefined">
      {{ errors.length > 0 ? errors.join(' ') : hint }}
    </div>
  </div>
</template>

<style scoped>
.date-range__label {
  display: block;
  margin-bottom: 12px;
}
.date-range__inputs {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}
@media (min-width: 760px) {
  .date-range--compact .date-range__inputs:not(:has(> .v-btn)) {
    flex-wrap: nowrap;
  }
  .date-range--compact .date-range__day {
    min-width: 145px;
  }
}
.date-range__inputs + .text-caption:not(:empty) {
  margin-top: 4px;
}
.date-range__preset {
  flex: 1 1 170px;
  max-width: 220px;
}
.date-range__day {
  flex: 1 1 150px;
  max-width: 200px;
}
@media (max-width: 759.98px) {
  /* the names on the frames need room between the rows */
  .date-range__inputs {
    row-gap: 16px;
  }
  .date-range__preset {
    flex-basis: 100%;
    max-width: none;
  }
  .date-range__day {
    max-width: none;
  }
}
</style>

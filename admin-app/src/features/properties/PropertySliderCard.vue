<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Slider of a property in the filter of the shop: switch, unit, decimals, step size, and which values have a number.
import { computed, onMounted, ref, shallowRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { VNumberInput } from 'vuetify/components';
import type { PropertyValueNumbers } from '../../api/types/properties';
import TranslationButton from '../../components/TranslationButton.vue';
import { formatNumber } from '../../format';
import { useSessionStore } from '../../stores/session';
import { MAX_SLIDER_DIGITS, type SliderInput, stepProblem } from './properties';
import ValueNumbersDialog from './ValueNumbersDialog.vue';

const props = defineProps<{
  /** null: a new property */
  groupId: number | null;
  groupName: string;
  filterable: boolean;
  /** Stored state of the property and its values; a new one loads the numbers again */
  version: string;
  readonly: boolean;
  fieldErrors: (field: string) => string[];
}>();
const emit = defineEmits<{ saved: [] }>();
const slider = defineModel<SliderInput>({ required: true });
const { t } = useI18n();
const session = useSessionStore();

const numbers = shallowRef<PropertyValueNumbers | null>(null);
const failed = ref(false);
const dialog = ref(false);
let loads = 0;

async function load(): Promise<void> {
  if (props.groupId === null || !slider.value.on) {
    return;
  }
  loads += 1;
  const current = loads;
  try {
    const answer = await session.api().get<PropertyValueNumbers>(`/property-groups/${props.groupId}/values/numbers`);
    if (current === loads) {
      numbers.value = answer;
      failed.value = false;
    }
  } catch {
    failed.value = current === loads;
  }
}
onMounted(load);
watch(() => [props.version, slider.value.on], load);

const problem = computed(() => stepProblem(slider.value.step, slider.value.digits));
const stepErrors = computed(() => (problem.value !== null ? [t(`properties.slider.step${problem.value === 'invalid' ? 'Invalid' : 'Decimals'}`)] : props.fieldErrors('sliderStep')));
const range = computed(() => {
  const ends = numbers.value?.range;
  const unit = slider.value.unit.trim();
  const show = (value: number): string => `${formatNumber(value, slider.value.digits ?? 0)}${unit === '' ? '' : ` ${unit}`}`;

  return ends ? t('properties.slider.range', { min: show(ends.min), max: show(ends.max), step: show(ends.step) }) : null;
});

function saved(): void {
  void load();
  emit('saved');
}
</script>

<template>
  <v-card class="mb-4">
    <v-card-title tag="h2">{{ t('properties.slider.title') }}</v-card-title>
    <v-card-text>
      <v-switch v-model="slider.on" color="primary" :label="t('properties.slider.label')" :hint="t('properties.slider.hint')" persistent-hint :readonly="readonly" :error-messages="fieldErrors('slider')" />
      <template v-if="slider.on">
        <v-alert v-if="!filterable" type="warning" variant="tonal" density="compact" class="mt-3">{{ t('properties.slider.notFilterable') }}</v-alert>
        <div class="fields mt-4">
          <div class="field">
            <v-text-field v-model="slider.unit" :label="t('properties.slider.unit')" maxlength="30" :hint="t('properties.slider.unitHint')" persistent-hint :readonly="readonly" :error-messages="fieldErrors('sliderUnit')" />
            <TranslationButton type="property-group" :record-id="groupId" field="sliderUnit" :label="t('properties.slider.unit')" />
          </div>
          <v-number-input v-model="slider.digits" :label="t('properties.slider.digits')" :hint="t('properties.slider.digitsHint')" persistent-hint :min="0" :max="MAX_SLIDER_DIGITS" :readonly="readonly" :error-messages="fieldErrors('sliderDigits')" class="field" />
          <v-text-field v-model="slider.step" :label="t('properties.slider.step')" inputmode="decimal" :hint="t('properties.slider.stepHint')" persistent-hint :placeholder="t('properties.slider.stepAuto')" :readonly="readonly" :error-messages="stepErrors" class="field" />
        </div>

        <p v-if="groupId === null" class="text-body-2 mt-4 mb-0">{{ t('properties.slider.saveFirst') }}</p>
        <v-alert v-else-if="failed" type="warning" variant="tonal" density="compact" class="mt-4" role="alert">{{ t('properties.loadFailed') }} <v-btn size="small" variant="text" @click="load">{{ t('properties.retry') }}</v-btn></v-alert>
        <div v-else-if="numbers !== null" class="mt-4" aria-live="polite">
          <p class="text-body-2 mb-2">{{ range ?? t('properties.slider.noRange') }}</p>
          <v-alert v-if="numbers.withoutNumber > 0" type="warning" variant="tonal" density="compact">
            {{ t('properties.slider.without', numbers.withoutNumber) }}
            <v-btn size="small" variant="text" @click="dialog = true">{{ t(readonly ? 'properties.slider.show' : 'properties.slider.enter') }}</v-btn>
          </v-alert>
          <p v-else-if="numbers.withNumber > 0" class="text-body-2 mb-0">{{ t('properties.slider.complete') }}</p>
        </div>
      </template>
    </v-card-text>
  </v-card>
  <ValueNumbersDialog v-if="groupId !== null" v-model:open="dialog" :group-id="groupId" :group-name="groupName" :readonly="readonly" @saved="saved" />
</template>

<style scoped>
.fields {
  display: flex;
  flex-wrap: wrap;
  gap: 16px;
}
.field {
  display: flex;
  flex: 1 1 220px;
  align-items: flex-start;
  gap: 8px;
}
</style>

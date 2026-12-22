<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Setting the last number given. While typing, the server says which number comes next and whether higher numbers have
// been given already. The API client asks for the password when saving.
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { BaseDataProblem, NumberCheck, NumberRange } from '../../api/types/countries-currencies';
import { problemKey } from '../../composables/useSave';
import { returnFocus } from '../../focus';
import { useSessionStore } from '../../stores/session';
import { checkText, errorKey, moduleProblemKey, toNumber } from './helpers';

const props = defineProps<{ range: NumberRange }>();
const open = defineModel<boolean>({ required: true });
const emit = defineEmits<{ saved: [range: NumberRange] }>();
returnFocus(open);
const { t, te } = useI18n();
const session = useSessionStore();

const input = ref<number | string | null>(null);
/** Value the change is based on; the shop may give numbers meanwhile */
const expected = ref(0);
const check = ref<NumberCheck | null>(null);
const checking = ref(false);
const agreed = ref(false);
const saving = ref(false);
const error = ref('');
const fieldError = ref('');
let timer: ReturnType<typeof setTimeout> | undefined;
let latest = 0;

const number = computed(() => {
  const value = toNumber(input.value);

  return value !== null && Number.isInteger(value) && value >= 0 ? value : null;
});
const result = computed(() => (check.value === null ? null : checkText(check.value, expected.value)));
const gap = computed(() => check.value !== null && props.range.accounting && check.value.highest !== null && check.value.number > check.value.highest && check.value.number > expected.value);
const canSave = computed(() => check.value !== null && !checking.value && result.value !== 'unchanged' && check.value.decision !== 'refused' && (check.value.decision !== 'confirm' || agreed.value));

async function load(): Promise<void> {
  const run = ++latest;
  if (number.value === null) {
    checking.value = false;
    return;
  }
  try {
    const answer = await session.api().get<NumberCheck>(`/number-ranges/${props.range.id}/check?number=${number.value}`);
    if (run === latest) {
      check.value = answer;
      fieldError.value = '';
    }
  } catch (failure) {
    if (!(failure instanceof ApiError)) {
      throw failure;
    }
    if (run === latest) {
      const code = failure.problem.errors?.[0]?.code;
      fieldError.value = t(code !== undefined ? errorKey(code, te) : 'numberRanges.checkFailed');
    }
  } finally {
    if (run === latest) {
      checking.value = false;
    }
  }
}

function changed(delay: number): void {
  clearTimeout(timer);
  latest++;
  check.value = null;
  agreed.value = false;
  fieldError.value = input.value !== null && input.value !== '' && number.value === null ? t('form.error.invalid') : '';
  checking.value = number.value !== null;
  timer = setTimeout(() => void load(), delay);
}
watch(input, () => {
  if (open.value) {
    changed(300);
  }
});
watch(open, (value) => {
  clearTimeout(timer);
  if (value) {
    error.value = '';
    expected.value = props.range.number;
    input.value = props.range.number;
    changed(0);
  }
});

async function save(): Promise<void> {
  if (!canSave.value || saving.value) {
    return;
  }
  saving.value = true;
  error.value = '';
  try {
    emit('saved', await session.api().put<NumberRange>(`/number-ranges/${props.range.id}/number`, {
      number: number.value,
      expected: expected.value,
      ...(agreed.value ? { confirmed: true } : {}),
    }));
  } catch (failure) {
    if (!(failure instanceof ApiError)) {
      throw failure;
    }
    const problem = failure.problem as BaseDataProblem;
    error.value = t(moduleProblemKey(problem) ?? problemKey(problem));
    if (problem.code === 'number_changed' && problem.number !== undefined) {
      expected.value = problem.number;
    }
    if (problem.status === 409) {
      // Decided on what is true now
      changed(0);
    }
  } finally {
    saving.value = false;
  }
}
</script>

<template>
  <v-dialog v-model="open" max-width="560" scrollable aria-labelledby="number-dialog-title">
    <v-card>
      <v-card-title id="number-dialog-title" tag="h2" class="text-wrap">{{ t('numberRanges.setTitle', { name: range.description || range.name }) }}</v-card-title>
      <v-card-text>
        <v-alert v-if="error" type="error" variant="tonal" density="compact" role="alert" class="mb-3">{{ error }}</v-alert>
        <p>{{ t('numberRanges.setText') }}</p>
        <form id="number-dialog-form" @submit.prevent="save">
          <v-text-field v-model="input" type="number" min="0" step="1" :label="`${t('numberRanges.newNumber')} *`" :hint="`${t('numberRanges.last')}: ${expected}`" persistent-hint :loading="checking" :error-messages="fieldError ? [fieldError] : []" />
          <div role="status" class="mt-3">
            <template v-if="check && result">
              <p class="mb-1"><strong>{{ t('numberRanges.nextWillBe', { next: check.nextLabel }) }}</strong></p>
              <v-alert v-if="result === 'refused' || result === 'confirm' || result === 'unverified'" :type="result === 'refused' ? 'error' : 'warning'" variant="tonal" density="compact">{{ t(`numberRanges.result.${result}`, { highest: check.highest }, check.issuedAbove) }}</v-alert>
              <p v-else class="mb-0">{{ t(`numberRanges.result.${result}`) }}</p>
              <p v-if="gap" class="mt-2 mb-0">{{ t('numberRanges.gap') }}</p>
            </template>
          </div>
          <v-checkbox v-if="check?.decision === 'confirm'" v-model="agreed" :label="t('numberRanges.confirmLower')" hide-details />
        </form>
        <p class="mt-3 mb-0">{{ t('numberRanges.logged') }}</p>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="open = false">{{ t('confirm.cancel') }}</v-btn>
        <v-btn type="submit" form="number-dialog-form" color="primary" variant="flat" :loading="saving" :disabled="!canSave">{{ t('baseData.save') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

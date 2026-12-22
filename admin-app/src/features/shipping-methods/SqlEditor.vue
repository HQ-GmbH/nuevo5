<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Own SQL of a shipping method with a trial that saves nothing (POST /v1/shipping-methods/test-sql).
import { mdiPlay } from '@mdi/js';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { ShippingSqlProblem, ShippingSqlTrial } from '../../api/types/shipping-methods';
import CodeField from '../../components/CodeField.vue';
import { problemKey } from '../../composables/useSave';
import { formatNumber } from '../../format';
import { useSessionStore } from '../../stores/session';

const props = defineProps<{
  kind: 'condition' | 'calculation';
  label: string;
  hint: string;
  /** null for a new shipping method */
  id: number | null;
  readonly: boolean;
  errorMessages: string[];
}>();
const sql = defineModel<string>({ required: true });
const { t, te, locale } = useI18n();
const session = useSessionStore();

const EXAMPLES = { condition: 'us.zipcode LIKE \'27%\' AND b.weight < 30', calculation: 'SUM(b.quantity * d.weight)' } as const;

const busy = ref(false);
const trial = ref<ShippingSqlTrial | null>(null);
const failure = ref<string | null>(null);
// The result belongs to the text that was tried
watch(sql, () => {
  trial.value = null;
  failure.value = null;
});

const names = computed(() => (props.kind === 'condition'
  ? (['b', 'u', 'ub', 'd'] as const).map((name) => t(`shippingMethod.sql.namesCondition.${name}`))
  : (['b', 'a', 'u', 'sum'] as const).map((name) => t(`shippingMethod.sql.namesCalculation.${name}`))));

function problemText(problem: ShippingSqlProblem): string {
  const key = `shippingMethod.sql.problem.${problem.code}`;

  return t(te(key) ? key : 'shippingMethod.sql.problem.other', { term: problem.term ?? '?' });
}

function sampleText(sample: ShippingSqlTrial['samples'][number]): string {
  if (props.kind === 'condition') {
    return t(sample.applies ? 'shippingMethod.sql.applies' : 'shippingMethod.sql.appliesNot');
  }

  return sample.value === null || sample.value === undefined ? t('shippingMethod.sql.noValue') : formatNumber(sample.value, undefined, locale.value);
}

async function run(): Promise<void> {
  const tried = sql.value;
  busy.value = true;
  failure.value = null;
  trial.value = null;
  try {
    const answer = await session.api().post<ShippingSqlTrial>('/shipping-methods/test-sql', { kind: props.kind, sql: tried, ...(props.id === null ? {} : { id: props.id }) });
    if (tried === sql.value) {
      trial.value = answer;
    }
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    failure.value = t(problemKey(error.problem));
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <CodeField v-model="sql" :rows="5" :maxlength="65535" :label="label" :hint="hint" :readonly="readonly" :error-messages="errorMessages" />
  <p class="text-body-2 my-2">{{ t('shippingMethod.sql.example', { code: EXAMPLES[kind] }) }}</p>
  <v-btn variant="tonal" size="small" :prepend-icon="mdiPlay" :loading="busy" :disabled="sql.trim() === ''" @click="run">{{ t(kind === 'condition' ? 'shippingMethod.sql.testCondition' : 'shippingMethod.sql.testCalculation') }}</v-btn>
  <div aria-live="polite" class="mt-3">
    <v-alert v-if="failure" type="error" variant="tonal" density="compact">{{ failure }}</v-alert>
    <v-alert v-if="trial?.problem" type="error" variant="tonal" density="compact">{{ problemText(trial.problem) }}</v-alert>
    <v-alert v-else-if="trial" type="success" variant="tonal" density="compact">
      <p>{{ t('shippingMethod.sql.works') }}</p>
      <ul class="pl-5">
        <li v-for="sample in trial.samples" :key="String(sample.customer)">{{ t(sample.customer ? 'shippingMethod.sql.customer' : 'shippingMethod.sql.guest') }}: <strong>{{ sampleText(sample) }}</strong></li>
      </ul>
    </v-alert>
    <v-alert v-if="trial?.exportProblem" type="warning" variant="tonal" density="compact" class="mt-2">{{ t('shippingMethod.sql.export') }} {{ problemText(trial.exportProblem) }}</v-alert>
  </div>
  <details class="mt-3 mb-4">
    <summary>{{ t('shippingMethod.sql.names') }}</summary>
    <ul class="pl-5 mt-2 text-body-2">
      <li v-for="line in names" :key="line">{{ line }}</li>
    </ul>
    <p class="text-body-2 mt-2">{{ t('shippingMethod.sql.guestNote') }}</p>
  </details>
</template>

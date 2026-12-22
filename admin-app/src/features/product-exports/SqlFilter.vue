<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Own filter as SQL with a trial that saves nothing (POST /v1/product-exports/test-sql). Only for users with the
// privilege "sqli"; the server tries the text again before it saves it.
import { mdiPlay } from '@mdi/js';
import { ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { ProductExportSqlTrial } from '../../api/types/product-exports';
import CodeField from '../../components/CodeField.vue';
import { problemKey } from '../../composables/useSave';
import { useSessionStore } from '../../stores/session';
import { LIMITS } from './productExports';

const props = defineProps<{ id: number | null; readonly: boolean; errorMessages: string[] }>();
const sql = defineModel<string>({ required: true });
const { t, te } = useI18n();
const session = useSessionStore();

const EXAMPLE = 'd.weight < 30 AND s.name <> \'Muster GmbH\'';
const NAMES = ['a', 'd', 'at', 's', 'p', 't'] as const;

const busy = ref(false);
const trial = ref<ProductExportSqlTrial | null>(null);
const failure = ref<string | null>(null);
// The result belongs to the text that was tried
watch(sql, () => {
  trial.value = null;
  failure.value = null;
});

function problemText({ code, term }: NonNullable<ProductExportSqlTrial['problem']>): string {
  const key = `productExports.sql.problem.${code}`;

  return t(te(key) ? key : 'productExports.sql.problem.other', { term: term ?? '?' });
}

async function run(): Promise<void> {
  const tried = sql.value;
  busy.value = true;
  failure.value = null;
  trial.value = null;
  try {
    const answer = await session.api().post<ProductExportSqlTrial>('/product-exports/test-sql', { sql: tried, ...(props.id === null ? {} : { id: props.id }) });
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
  <CodeField v-model="sql" :rows="5" :maxlength="LIMITS.sql" :label="t('productExports.field.ownFilter')" :hint="t('productExports.sql.hint')" :readonly="readonly" :error-messages="errorMessages" />
  <p class="text-body-2 my-2">{{ t('productExports.sql.example', { code: EXAMPLE }) }}</p>
  <v-btn variant="tonal" size="small" :prepend-icon="mdiPlay" :loading="busy" :disabled="sql.trim() === ''" @click="run">{{ t('productExports.sql.test') }}</v-btn>
  <div aria-live="polite" class="mt-3">
    <v-alert v-if="failure" type="error" variant="tonal" density="compact">{{ failure }}</v-alert>
    <v-alert v-if="trial?.problem" type="error" variant="tonal" density="compact">{{ problemText(trial.problem) }}</v-alert>
    <v-alert v-else-if="trial" :type="trial.matches ? 'success' : 'warning'" variant="tonal" density="compact">{{ t(trial.matches ? 'productExports.sql.works' : 'productExports.sql.nothing') }}</v-alert>
  </div>
  <details class="mt-3">
    <summary>{{ t('productExports.sql.names') }}</summary>
    <ul class="pl-5 mt-2 text-body-2">
      <li v-for="name in NAMES" :key="name"><code>{{ name }}</code>: {{ t(`productExports.sql.name.${name}`) }}</li>
    </ul>
  </details>
</template>

<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Why a file cannot be generated, in plain words, with the way to the place in the template or the own filter.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { TemplateError } from '../../api/client';
import type { ProductExportSqlProblem } from '../../api/types/product-exports';

const props = defineProps<{
  reason: string;
  templateError?: TemplateError | null;
  sqlProblem?: ProductExportSqlProblem | null;
}>();
defineEmits<{ show: [error: TemplateError] }>();
const { t, te } = useI18n();

const text = computed(() => {
  const key = `productExports.reason.${props.reason}`;

  return t(te(key) ? key : 'productExports.reason.error');
});
const place = computed(() => {
  const error = props.templateError;
  if (!error || error.field === '') {
    return '';
  }
  const field = t(`productExports.field.${error.field}`);

  return error.line === null ? field : t('productExports.templateError.line', { field, line: error.line });
});
const sql = computed(() => {
  const key = `productExports.sql.problem.${props.sqlProblem?.code}`;

  return props.sqlProblem ? t(te(key) ? key : 'productExports.sql.problem.other', { term: props.sqlProblem.term ?? '?' }) : '';
});
</script>

<template>
  <v-alert type="warning" variant="tonal" role="alert" class="my-3">
    <p>{{ text }}</p>
    <template v-if="templateError">
      <p><strong v-if="place">{{ place }}: </strong>{{ t(`productExports.templateError.${templateError.code}`) }}</p>
      <p class="text-body-2 message">{{ t('productExports.templateError.details', { message: templateError.message }) }}</p>
      <v-btn v-if="place" size="small" variant="tonal" class="mt-2" @click="$emit('show', templateError)">{{ t('productExports.templateError.show') }}</v-btn>
    </template>
    <p v-if="sql">{{ sql }}</p>
  </v-alert>
</template>

<style scoped>
.message {
  overflow-wrap: anywhere;
}
</style>

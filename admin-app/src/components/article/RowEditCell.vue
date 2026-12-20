<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One input of the row editing of the article list (C3c13). Enter saves the row, Escape discards the changes; clicks
// do not reach the row (which would open the article page). The label is the column title, for screen readers.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { RowField } from '../../articleRowEdit';

const props = defineProps<{
  field: RowField;
  /** Column title, e.g. "Lagerbestand" */
  label: string;
  /** id of the input, so that the page can focus it */
  inputId: string;
  error: string | null;
  disabled?: boolean;
}>();
const emit = defineEmits<{ save: []; cancel: [] }>();
const value = defineModel<string | boolean>({ required: true });
const { t, te } = useI18n();

const errorMessages = computed(() => {
  if (props.error === null) {
    return [];
  }
  const key = `rowEdit.error.${props.error}`;
  return [te(key) ? t(key) : t('rowEdit.error.invalid')];
});
const inputMode = computed(() => (props.field.type === 'integer' ? 'numeric' : props.field.type === 'number' ? 'decimal' : undefined));
const inputType = computed(() => (props.field.type === 'date' ? 'date' : props.field.type === 'datetime' ? 'datetime-local' : 'text'));
const selectItems = computed(() => [{ value: '', title: t('rowEdit.none') }, ...(props.field.options ?? []).map((option) => ({ value: option.value, title: option.label }))]);

function onKeydown(event: KeyboardEvent): void {
  if (event.key === 'Escape') {
    event.preventDefault();
    event.stopPropagation();
    emit('cancel');
  } else if (event.key === 'Enter' && !event.isComposing && props.field.type !== 'select') {
    event.preventDefault();
    emit('save');
  }
}
</script>

<template>
  <div class="row-edit-cell" @click.stop @keydown="onKeydown">
    <v-checkbox
      v-if="field.type === 'boolean'"
      :id="inputId"
      v-model="value"
      :aria-label="label"
      :disabled="disabled"
      :error-messages="errorMessages"
      density="compact"
      hide-details="auto"
    />
    <v-select
      v-else-if="field.type === 'select'"
      :id="inputId"
      v-model="value"
      :items="selectItems"
      :aria-label="label"
      :disabled="disabled"
      :error-messages="errorMessages"
      density="compact"
      variant="outlined"
      hide-details="auto"
    />
    <v-text-field
      v-else
      :id="inputId"
      v-model="value"
      :type="inputType"
      :inputmode="inputMode"
      :maxlength="field.maxLength"
      :aria-label="label"
      :aria-required="field.required ? 'true' : undefined"
      :disabled="disabled"
      :error-messages="errorMessages"
      density="compact"
      variant="outlined"
      hide-details="auto"
    />
  </div>
</template>

<style scoped>
.row-edit-cell {
  min-width: 110px;
  padding: 4px 0;
}
</style>

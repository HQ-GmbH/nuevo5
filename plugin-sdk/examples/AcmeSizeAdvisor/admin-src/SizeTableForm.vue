<!-- SPDX-License-Identifier: MIT-0 -->
<script setup lang="ts">
// Form of the element in the designer: the generic one plus a look at the sizes of the chosen table.
import type { ElementValue, EmotionFormProps, FieldValue, FormField } from '@nuevo5/admin-sdk';
import { computed, ref, watch } from 'vue';
import { useSdk } from './sdk';
import type { SizeTable } from './types';

const props = defineProps<EmotionFormProps>();
const emit = defineEmits<{ 'update:modelValue': [values: Record<string, ElementValue>] }>();
const sdk = useSdk();
const { ConfigForm } = sdk.ui;
const sizes = ref('');
const fields = computed(() => props.fields.map((field): FormField => ({ ...field, readOnly: props.readonly || field.readOnly })));

watch(() => props.modelValue.table_id, async (id) => {
  sizes.value = '';
  try {
    if (id) {
      const { rows } = await sdk.api.get<SizeTable>(`${sdk.apiBase}/tables/${String(id)}`);
      if (id === props.modelValue.table_id) {
        sizes.value = rows.map(({ size }) => size).join(', ');
      }
    }
  } catch {
    // only a preview; the server names a table that is gone when saving
  }
}, { immediate: true });
</script>

<template>
  <div>
    <ConfigForm :fields="fields" :model-value="(modelValue as Record<string, FieldValue>)" :errors="errors" @update:model-value="emit('update:modelValue', { ...modelValue, ...$event })" />
    <p v-if="sizes" role="status">{{ sdk.t('rows') }}: {{ sizes }}</p>
  </div>
</template>

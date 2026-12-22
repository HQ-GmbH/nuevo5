<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Free text fields of a table (GET /v1/attributes/{table}) as a part of a form. The values come and go with the record
// of the page; choices of records (single and multi selection) and files are fields of the types "entity" and "media".
// Texts: i18n/shared.ts.
import { computed, ref, shallowRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../api/client';
import type { AttributeField, AttributeFields, FieldValue } from '../api/types/common';
import { attributeFields } from '../forms';
import { useSessionStore } from '../stores/session';
import ConfigForm from './ConfigForm.vue';

const props = defineProps<{
  /** Attribute table, e.g. "s_categories_attributes" */
  table: string;
  /** Error codes by field name (without "attributes.") */
  errors?: Record<string, string>;
  /** Offers the translation of translatable fields */
  translation?: { type: string; recordId: number };
  /** Names of fields the page shows itself, e.g. in a card of their own */
  exclude?: readonly string[];
  /** The user may not save */
  readonly?: boolean;
}>();
const values = defineModel<Record<string, FieldValue>>({ required: true });
/** The fields, e.g. for the defaults of a new record */
const emit = defineEmits<{ loaded: [fields: AttributeField[]] }>();
const { t } = useI18n();
const session = useSessionStore();

const answer = shallowRef<AttributeFields | null>(null);
const error = ref<string | null>(null);
const NO_RESET = new Set<string>();

async function load(): Promise<void> {
  const { table } = props;
  error.value = null;
  answer.value = null;
  try {
    const result = await session.api().get<AttributeFields>(`/attributes/${table}`);
    if (table === props.table) {
      answer.value = result;
      emit('loaded', result.fields);
    }
  } catch (e) {
    if (table === props.table) {
      error.value = t(e instanceof ApiError && e.status === 403 ? 'attributes.forbidden' : 'attributes.loadFailed');
    }
  }
}
watch(() => props.table, () => void load(), { immediate: true });

const fields = computed(() => attributeFields((answer.value?.fields ?? []).filter((field) => !props.exclude?.includes(field.name)), {}).map((field) => (props.readonly ? { ...field, readOnly: true } : field)));
</script>

<template>
  <v-progress-linear v-if="answer === null && error === null" indeterminate :aria-label="t('attributes.loading')" />
  <v-alert v-if="error" type="warning" variant="tonal" density="compact" role="alert">
    {{ error }}
    <v-btn size="small" variant="text" @click="load">{{ t('attributes.retry') }}</v-btn>
  </v-alert>
  <template v-if="answer">
    <p v-if="fields.length === 0 && answer.unsupported.length === 0" class="text-body-2">{{ t('attributes.none') }}</p>
    <ConfigForm v-model="values" :fields="fields" :errors="errors ?? {}" :reset="NO_RESET" :resettable="false" :translation="translation" />
    <v-alert v-if="answer.unsupported.length > 0" type="info" variant="tonal" density="compact">
      {{ t('attributes.unsupported', { fields: answer.unsupported.map((field) => field.label).join(', ') }) }}
    </v-alert>
  </template>
</template>

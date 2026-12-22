<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Why a mail cannot be created: in plain words, with the way to the place in the source code.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { TemplateError } from '../../api/client';
import { TEXT_FIELDS } from './mailTemplates';

const props = defineProps<{
  error: TemplateError;
  /** The text comes from the translation of the shop, not from the form */
  translated: boolean;
}>();
defineEmits<{ show: [error: TemplateError] }>();
const { t } = useI18n();

const known = computed(() => (TEXT_FIELDS as readonly string[]).includes(props.error.field));
const field = computed(() => (known.value ? t(`mailTemplates.field.${props.error.field}`) : t('mailTemplates.error.unknownField')));
const reason = computed(() => [
  t(`mailTemplates.error.${props.error.code}`, { field: field.value }),
  ...(props.error.line === null ? [] : [`${t('mailTemplates.error.line', { line: props.error.line })}.`]),
].join(' '));
</script>

<template>
  <v-alert type="warning" variant="tonal" role="alert" :title="t('mailTemplates.error.title')">
    <p>{{ reason }}</p>
    <p class="text-body-2 message">{{ t('mailTemplates.error.details', { message: error.message }) }}</p>
    <p v-if="translated">{{ t('mailTemplates.error.translated') }}</p>
    <v-btn v-else-if="known" size="small" variant="tonal" class="mt-2" @click="$emit('show', error)">{{ t('mailTemplates.error.show') }}</v-btn>
  </v-alert>
</template>

<style scoped>
.message {
  overflow-wrap: anywhere;
}
</style>

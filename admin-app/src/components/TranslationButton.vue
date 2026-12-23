<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Opens the translation of a record, at a field if one is given. A new record has no translation yet: the button says
// "save first". Texts: i18n/shared.ts.
import { mdiEarth } from '@mdi/js';
import { computed, defineAsyncComponent, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { TranslationSource } from '../translations';

const TranslationDialog = defineAsyncComponent(() => import('./TranslationDialog.vue'));

const props = defineProps<{
  /** Type of GET /v1/translations, e.g. "manufacturer" */
  type: string;
  /** null or 0: not saved yet */
  recordId: number | null;
  /** Field that gets the focus */
  field?: string;
  /** Label of the field, for screen readers; with it only the icon is shown */
  label?: string;
  /** For records with endpoints of their own */
  source?: TranslationSource;
}>();
const emit = defineEmits<{ saved: [result: { shopId: number; translated: boolean }] }>();
const { t } = useI18n();

const open = ref(false);
const used = ref(false);
const isNew = computed(() => !props.recordId);
const text = computed(() => (isNew.value ? t('translation.saveFirst') : props.label ? t('translation.openField', { field: props.label }) : t('translation.open')));

function show(): void {
  if (!isNew.value) {
    used.value = true;
    open.value = true;
  }
}
</script>

<template>
  <!-- aria-disabled: a disabled button could not be reached, and nobody would learn why -->
  <v-btn :icon="label ? mdiEarth : undefined" :prepend-icon="label ? undefined : mdiEarth" variant="text" size="small" :aria-label="label || isNew ? text : undefined" :title="text" :aria-disabled="isNew || undefined" :class="{ 'translation-button--off': isNew }" @click="show">
    <template v-if="!label" #default>{{ t('translation.open') }}</template>
  </v-btn>
  <TranslationDialog v-if="used && recordId" v-model:open="open" :type="type" :record-id="recordId" :field="field" :source="source" @saved="emit('saved', $event)" />
</template>

<style scoped>
.translation-button--off {
  opacity: 0.5;
}
</style>

<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Text and layout of one element: the visual editor, or in the additional view HTML and CSS. With $originals it edits the
// translation of a shop: null means "as in the default shop", which is then shown but not editable.
import { computed, defineAsyncComponent, nextTick, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { CodeVariable } from '../../code';
import CodeField from '../../components/CodeField.vue';
import { type ElementEdit, LIMITS } from './documentTypes';
import LogoField from './LogoField.vue';

const HtmlEditor = defineAsyncComponent(() => import('../../components/HtmlEditor.vue'));

const props = defineProps<{
  /** Name for people */
  label: string;
  /** layout: the page templates of the shop print no text here */
  kind: 'text' | 'logo' | 'layout';
  /** Additional view with HTML and CSS */
  advanced: boolean;
  readonly: boolean;
  variables: CodeVariable[];
  valueErrors: string[];
  styleErrors: string[];
  /** Texts of the default shop, only for a translation */
  originals?: ElementEdit;
}>();
const value = defineModel<string | null>('value', { required: true });
const css = defineModel<string | null>('css', { required: true });
const { t } = useI18n();

const text = computed({ get: () => value.value ?? props.originals?.value ?? '', set: (next) => { value.value = next; } });
const style = computed({ get: () => css.value ?? props.originals?.style ?? '', set: (next) => { css.value = next; } });
const locked = computed(() => ({
  value: props.readonly || (props.originals !== undefined && value.value === null),
  style: props.readonly || (props.originals !== undefined && css.value === null),
}));

const html = ref<InstanceType<typeof CodeField> | null>(null);
async function goToLine(line: number): Promise<void> {
  await nextTick();
  html.value?.goToLine(line);
}
defineExpose({ goToLine });
</script>

<template>
  <div class="mb-4">
    <template v-if="advanced || kind !== 'layout'">
      <v-switch v-if="originals" :model-value="value !== null" color="primary" density="compact" hide-details :readonly="readonly" :label="t('documentTypes.shop.own')" class="mb-1" @update:model-value="value = $event ? originals.value : null" />
      <CodeField v-if="advanced" ref="html" v-model="text" :label="t('documentTypes.advanced.html', { name: label })" :hint="t(kind === 'layout' ? 'documentTypes.advanced.htmlUnused' : 'documentTypes.advanced.htmlHint')" :readonly="locked.value" :rows="kind === 'layout' ? 3 : 10" :maxlength="LIMITS.text" :variables="variables" :error-messages="valueErrors" />
      <LogoField v-else-if="kind === 'logo'" v-model="text" :label="label" :disabled="locked.value" :error-messages="valueErrors" />
      <HtmlEditor v-else v-model="text" :label="t('documentTypes.text')" :disabled="locked.value" :maxlength="LIMITS.text" :error-messages="valueErrors" />
    </template>
    <template v-if="advanced">
      <v-switch v-if="originals" :model-value="css !== null" color="primary" density="compact" hide-details :readonly="readonly" :label="t('documentTypes.shop.ownStyle')" class="mt-3 mb-1" @update:model-value="css = $event ? originals.style : null" />
      <CodeField v-model="style" class="mt-3" :label="t('documentTypes.advanced.css', { name: label })" :hint="t('documentTypes.advanced.cssHint')" :readonly="locked.style" :rows="3" :maxlength="LIMITS.text" :error-messages="styleErrors" />
    </template>
    <v-alert v-else-if="styleErrors.length > 0" type="error" variant="tonal" density="compact" class="mt-2" role="alert">{{ t('documentTypes.advanced.css', { name: label }) }}: {{ styleErrors[0] }}</v-alert>
  </div>
</template>

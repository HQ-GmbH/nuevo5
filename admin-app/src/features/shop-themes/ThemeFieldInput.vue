<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One setting of a theme with the field that fits its type, its explanation and the way back to the default.
import { mdiRestore } from '@mdi/js';
import { computed, defineAsyncComponent } from 'vue';
import { useI18n } from 'vue-i18n';
import type { ThemeContrast, ThemeField } from '../../api/types/shop-themes';
import MediaField from '../../components/MediaField.vue';
import ThemeColorField from './ThemeColorField.vue';
import { defaultText } from './themes';

const HtmlEditor = defineAsyncComponent(() => import('../../components/HtmlEditor.vue'));

const props = defineProps<{
  field: ThemeField;
  errorMessages: string[];
  readonly?: boolean;
  color?: string;
  contrast: ThemeContrast[];
  fields: ThemeField[];
}>();
/** null: the default applies */
const value = defineModel<unknown>({ required: true });
const { t } = useI18n();

const label = computed(() => props.field.label || props.field.name);
const text = computed<string>({
  get: () => String(value.value ?? props.field.default ?? ''),
  set: (next) => { value.value = next ?? ''; },
});
const checked = computed<boolean>({
  get: () => Boolean(value.value ?? props.field.default),
  set: (next) => { value.value = next; },
});
const choice = computed<unknown>({
  get: () => value.value ?? props.field.default,
  set: (next) => { value.value = next; },
});
const options = computed(() => props.field.options.map((option) => ({ value: option.value, title: option.text })));

/** Files of the theme itself are not in the media manager */
const ownFile = computed(() => props.field.type === 'media' && text.value !== '' && !/^(media\/|https?:\/\/)/.test(text.value));
const medium = computed<string | null>({
  get: () => (ownFile.value || text.value === '' ? null : text.value),
  // removing the own picture brings back the one of the theme
  set: (next) => { value.value = next; },
});

const standard = computed(() => defaultText(props.field, t('themes.config.on'), t('themes.config.off')));
const hint = computed(() => [
  props.field.support,
  props.field.help,
  props.field.type === 'text' && typeof props.field.default === 'number' ? t('themes.config.plainNumber', { value: String(props.field.default) }) : null,
  props.field.type === 'length' ? t('themes.config.lengthHint', { unit: props.field.unit ?? 'px' }) : null,
].filter(Boolean).join(' ') || undefined);
</script>

<template>
  <div class="setting">
    <ThemeColorField v-if="field.type === 'color'" v-model="text" :name="field.name" :label="label" :hint="hint" :readonly="readonly" :error-messages="errorMessages" :color="color" :contrast="contrast" :fields="fields" />
    <v-switch v-else-if="field.type === 'checkbox'" v-model="checked" color="primary" :label="label" :hint="hint" :persistent-hint="hint !== undefined" :readonly="readonly" :error-messages="errorMessages" />
    <v-select v-else-if="field.type === 'select'" v-model="choice" :items="options" :label="label" :hint="hint" :persistent-hint="hint !== undefined" :readonly="readonly" :error-messages="errorMessages" />
    <template v-else-if="field.type === 'media'">
      <MediaField v-model="medium" store="path" :label="label" :hint="hint" :readonly="readonly" :error-messages="errorMessages" />
      <p v-if="ownFile" class="text-body-2 mb-0">{{ t('themes.config.ownFile', { file: text }) }}</p>
    </template>
    <HtmlEditor v-else-if="field.type === 'html'" v-model="text" :label="label" :hint="hint" :disabled="readonly" :error-messages="errorMessages" />
    <v-textarea v-else-if="field.type === 'textarea'" v-model="text" rows="3" max-rows="16" auto-grow class="code" autocomplete="off" spellcheck="false" :label="label" :hint="hint" :persistent-hint="hint !== undefined" :readonly="readonly" :error-messages="errorMessages" />
    <v-text-field
      v-else
      v-model="text"
      :type="field.type === 'date' ? 'date' : field.type === 'number' ? 'number' : 'text'"
      :step="field.type === 'number' ? 'any' : undefined"
      :min="field.min ?? undefined"
      :max="field.max ?? undefined"
      :maxlength="field.maxLength ?? undefined"
      :required="field.required"
      :label="label"
      :hint="hint"
      :persistent-hint="hint !== undefined"
      autocomplete="off"
      :spellcheck="field.type === 'length' ? 'false' : undefined"
      :readonly="readonly"
      :error-messages="errorMessages"
    />
    <div v-if="value !== null && value !== undefined" class="d-flex flex-wrap align-center ga-2 mt-1">
      <span class="text-body-2">{{ standard === null ? t('themes.config.changed') : t('themes.config.changedDefault', { value: standard }) }}</span>
      <v-btn v-if="!readonly" size="small" variant="text" :prepend-icon="mdiRestore" :aria-label="t('themes.config.resetField', { field: label })" @click="value = null">{{ t('themes.config.reset') }}</v-btn>
    </div>
  </div>
</template>

<style scoped>
.setting {
  min-width: 0;
}
.code :deep(textarea) {
  font-family: monospace;
}
</style>

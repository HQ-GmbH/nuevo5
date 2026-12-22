<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Texts of the field for backend users with another language. Empty: the text of the field applies.
import { useI18n } from 'vue-i18n';
import type { FreeTextOption, FreeTextOptions, FreeTextTranslation } from '../../api/types/attributes';

defineProps<{
  locales: FreeTextOptions['locales'];
  /** Texts of the field, shown as placeholder */
  base: { label: string; helpText: string; supportText: string; options: FreeTextOption[] };
  errors: (field: string) => string[];
  readonly?: boolean;
}>();
/** One entry per language, in the order of the languages */
const translations = defineModel<FreeTextTranslation[]>({ required: true });
const { t } = useI18n();

function change(index: number, part: Partial<FreeTextTranslation>): void {
  translations.value = translations.value.map((entry, position) => (position === index ? { ...entry, ...part } : entry));
}

function optionText(entry: FreeTextTranslation, value: string): string {
  return entry.options.find((option) => option.value === value)?.label ?? '';
}

function setOption(index: number, value: string, label: string): void {
  const options = (translations.value[index]?.options ?? []).filter((option) => option.value !== value);
  change(index, { options: label === '' ? options : [...options, { value, label }] });
}

function filled(entry: FreeTextTranslation): boolean {
  return [entry.label, entry.helpText, entry.supportText].some((text) => text) || entry.options.length > 0;
}
</script>

<template>
  <v-card class="mb-4">
    <v-card-title tag="h2" class="text-h6 text-wrap">{{ t('freeTextFields.translations.title') }}</v-card-title>
    <v-card-text>
      <p class="text-body-2 text-medium-emphasis">{{ t('freeTextFields.translations.text') }}</p>
      <details v-for="(locale, index) in locales" :key="locale.id" class="language">
        <summary>{{ locale.label }}<span v-if="translations[index] && filled(translations[index])" class="ms-2 text-medium-emphasis">({{ t('freeTextFields.translations.filled') }})</span></summary>
        <div v-if="translations[index]" class="pt-4">
          <v-text-field :model-value="translations[index].label ?? ''" :label="t('freeTextFields.form.label')" :placeholder="base.label" persistent-placeholder maxlength="255" :readonly="readonly" :error-messages="errors(`translations.${index}.label`)" @update:model-value="change(index, { label: $event })" />
          <v-text-field :model-value="translations[index].supportText ?? ''" :label="t('freeTextFields.form.supportText')" :placeholder="base.supportText" persistent-placeholder maxlength="500" :readonly="readonly" :error-messages="errors(`translations.${index}.supportText`)" @update:model-value="change(index, { supportText: $event })" />
          <v-textarea :model-value="translations[index].helpText ?? ''" :label="t('freeTextFields.form.helpText')" :placeholder="base.helpText" persistent-placeholder rows="2" auto-grow :readonly="readonly" :error-messages="errors(`translations.${index}.helpText`)" @update:model-value="change(index, { helpText: $event })" />
          <v-text-field v-for="option in base.options" :key="option.value" :model-value="optionText(translations[index], option.value)" :label="t('freeTextFields.translations.option', { name: option.label })" density="compact" maxlength="1000" :readonly="readonly" :error-messages="errors(`translations.${index}.options.${option.value}`)" @update:model-value="setOption(index, option.value, $event)" />
        </div>
      </details>
    </v-card-text>
  </v-card>
</template>

<style scoped>
.language + .language {
  border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}
.language summary {
  padding: 10px 0;
  cursor: pointer;
}
</style>

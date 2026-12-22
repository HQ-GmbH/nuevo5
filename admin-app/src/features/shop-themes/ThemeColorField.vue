<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Colour of a theme: text field for all values the style sheet knows (#0B6E69, @brand-primary, darken(@x, 10%)), colour
// picker of the browser, the resulting colour and pairs that are hard to read (WCAG 2.2 AA).
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { ThemeContrast, ThemeField } from '../../api/types/shop-themes';
import { formatNumber } from '../../format';
import { colorLabel, contrastsOf } from './themes';

const props = defineProps<{
  label: string;
  hint?: string;
  errorMessages?: string[];
  readonly?: boolean;
  name: string;
  /** Resulting colour, also of a calculated value; undefined: unknown */
  color?: string;
  contrast: ThemeContrast[];
  fields: ThemeField[];
}>();
const value = defineModel<string>({ required: true });
const { t, locale } = useI18n();

const calculated = computed(() => value.value.trim() !== '' && !/^#[0-9a-f]{3,8}$/i.test(value.value.trim()));
const warnings = computed(() => contrastsOf(props.name, props.contrast).map((entry) => t('themes.contrast.warning', {
  other: entry.other === '#FFFFFF' ? t('themes.contrast.white') : colorLabel(entry.other, props.fields),
  ratio: formatNumber(entry.ratio, 2, locale.value),
  minimum: formatNumber(entry.minimum, 1, locale.value),
})));
</script>

<template>
  <div>
    <div class="color">
      <input
        type="color"
        class="picker"
        :value="(color ?? '#000000').toLowerCase()"
        :disabled="readonly"
        :aria-label="t('themes.color.pick', { field: label })"
        :title="t('themes.color.pick', { field: label })"
        @input="value = ($event.target as HTMLInputElement).value.toUpperCase()"
      >
      <v-text-field v-model="value" :label="label" :hint="hint" :persistent-hint="hint !== undefined" maxlength="255" autocomplete="off" spellcheck="false" :readonly="readonly" :error-messages="errorMessages" />
    </div>
    <p v-if="calculated && color" class="text-body-2 mt-1 mb-0">{{ t('themes.color.result', { color }) }}</p>
    <v-alert v-if="warnings.length > 0" type="warning" variant="tonal" density="compact" class="mt-2" role="status">
      <p v-for="text in warnings" :key="text" class="mb-0">{{ text }}</p>
    </v-alert>
  </div>
</template>

<style scoped>
.color {
  display: grid;
  grid-template-columns: 56px 1fr;
  gap: 8px;
}
.picker {
  width: 56px;
  height: 56px;
  padding: 4px;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.6);
  border-radius: 4px;
  background: rgb(var(--v-theme-surface));
  cursor: pointer;
}
.picker:disabled {
  cursor: default;
}
</style>

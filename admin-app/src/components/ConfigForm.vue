<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Generic form (C2a): renders fields from their description in the Admin API. Labels, help texts and
// options are shown as text, never as HTML.
import { computed, defineAsyncComponent } from 'vue';
import { useI18n } from 'vue-i18n';
import type { ConfigField, FieldValue } from '../api/types/common';
import { fromDateTimeInput, fromTimeInput, INTERVAL_PRESETS, intervalParts, toDateTimeInput } from '../forms';

// loaded on demand: the editor (Tiptap/ProseMirror) is only needed for HTML fields
const HtmlEditor = defineAsyncComponent(() => import('./HtmlEditor.vue'));

const props = defineProps<{
  fields: ConfigField[];
  errors: Record<string, string>;
  reset: Set<string>;
  /** false for fields of a record (free text fields): there is no inherited value to go back to */
  resettable?: boolean;
}>();
const values = defineModel<Record<string, FieldValue>>({ required: true });
const emit = defineEmits<{ toggleReset: [name: string] }>();
const { t, te } = useI18n();

/** Choices of interval fields; other values can be typed in seconds. */
const intervalItems = computed(() =>
  INTERVAL_PRESETS.map((seconds) => {
    const { count, unit } = intervalParts(seconds);
    return { value: seconds, title: seconds === 0 ? t('form.interval.none') : `${t(`form.interval.${unit}`, count)} (${seconds} ${t('form.interval.short')})` };
  }),
);

function errorText(field: ConfigField): string[] {
  const code = props.errors[field.name];
  return code ? [te(`form.error.${code}`) ? t(`form.error.${code}`) : t('form.error.invalid')] : [];
}

function hint(field: ConfigField): string | undefined {
  const parts: string[] = [];
  if (field.help) {
    parts.push(field.help);
  }
  if (field.readOnly) {
    parts.push(field.scope === 'global' ? t('form.globalOnly') : t('form.readOnly'));
  } else if (field.inherited && !props.reset.has(field.name)) {
    parts.push(t('form.inherited'));
  }
  if (props.reset.has(field.name)) {
    parts.push(t('form.willReset'));
  }
  return parts.length > 0 ? parts.join(' · ') : undefined;
}

function label(field: ConfigField): string {
  return field.required ? `${field.label} *` : field.label;
}

function update(name: string, value: FieldValue): void {
  values.value = { ...values.value, [name]: value };
}
</script>

<template>
  <div v-for="field in fields" :key="field.name" class="config-field mb-2">
    <div class="d-flex align-start ga-2">
      <div class="flex-grow-1">
        <v-checkbox
          v-if="field.type === 'boolean'"
          :model-value="values[field.name] === true"
          :label="label(field)"
          :disabled="field.readOnly || reset.has(field.name)"
          :hint="hint(field)"
          :error-messages="errorText(field)"
          persistent-hint
          @update:model-value="update(field.name, $event === true)"
        />
        <v-select
          v-else-if="field.type === 'select'"
          :model-value="values[field.name]"
          :items="field.options ?? []"
          item-title="label"
          item-value="value"
          :multiple="field.multiple"
          :chips="field.multiple"
          :label="label(field)"
          :disabled="field.readOnly || reset.has(field.name)"
          :hint="hint(field)"
          :error-messages="errorText(field)"
          persistent-hint
          @update:model-value="update(field.name, $event)"
        />
        <HtmlEditor
          v-else-if="field.type === 'html'"
          :key="`${field.name}:${reset.has(field.name)}`"
          :model-value="String(values[field.name] ?? '')"
          :label="label(field)"
          :maxlength="field.maxLength"
          :disabled="field.readOnly || reset.has(field.name)"
          :hint="hint(field)"
          :error-messages="errorText(field)"
          @update:model-value="update(field.name, $event)"
        />
        <v-textarea
          v-else-if="field.type === 'textarea'"
          :model-value="values[field.name] ?? ''"
          :label="label(field)"
          :maxlength="field.maxLength"
          :disabled="field.readOnly || reset.has(field.name)"
          :hint="hint(field)"
          :error-messages="errorText(field)"
          auto-grow
          rows="3"
          persistent-hint
          @update:model-value="update(field.name, $event)"
        />
        <v-text-field
          v-else-if="field.type === 'date' || field.type === 'datetime'"
          :model-value="field.type === 'datetime' ? toDateTimeInput(values[field.name] ?? null) : (values[field.name] ?? '')"
          :type="field.type === 'datetime' ? 'datetime-local' : 'date'"
          :step="field.type === 'datetime' ? 1 : undefined"
          :label="label(field)"
          :disabled="field.readOnly || reset.has(field.name)"
          :hint="hint(field)"
          :error-messages="errorText(field)"
          persistent-hint
          persistent-placeholder
          @update:model-value="update(field.name, field.type === 'datetime' ? fromDateTimeInput(String($event)) : $event === '' ? null : $event)"
        />
        <v-text-field
          v-else-if="field.type === 'time'"
          :model-value="values[field.name] ?? ''"
          type="time"
          step="1"
          :label="label(field)"
          :disabled="field.readOnly || reset.has(field.name)"
          :hint="hint(field)"
          :error-messages="errorText(field)"
          persistent-hint
          persistent-placeholder
          @update:model-value="update(field.name, fromTimeInput(String($event ?? '')))"
        />
        <v-combobox
          v-else-if="field.type === 'interval'"
          :model-value="values[field.name]"
          :items="intervalItems"
          item-title="title"
          item-value="value"
          :return-object="false"
          :label="label(field)"
          :disabled="field.readOnly || reset.has(field.name)"
          :hint="[t('form.intervalHint'), hint(field)].filter(Boolean).join(' · ')"
          :error-messages="errorText(field)"
          persistent-hint
          @update:model-value="update(field.name, $event)"
        />
        <v-text-field
          v-else
          :model-value="values[field.name] ?? ''"
          :type="field.type === 'password' ? 'password' : field.type === 'integer' || field.type === 'float' ? 'number' : field.type === 'color' ? 'color' : 'text'"
          :step="field.type === 'integer' ? 1 : field.type === 'float' ? 'any' : undefined"
          :min="field.min"
          :max="field.max"
          :maxlength="field.maxLength"
          :label="label(field)"
          :placeholder="field.type === 'password' && field.isSet ? t('form.passwordSet') : undefined"
          :autocomplete="field.type === 'password' ? 'new-password' : 'off'"
          :disabled="field.readOnly || reset.has(field.name)"
          :hint="hint(field)"
          :error-messages="errorText(field)"
          persistent-hint
          persistent-placeholder
          @update:model-value="update(field.name, $event)"
        />
      </div>
      <v-btn
        v-if="props.resettable !== false && !field.readOnly && !field.inherited"
        variant="text"
        size="small"
        class="mt-2"
        :aria-pressed="reset.has(field.name)"
        @click="emit('toggleReset', field.name)"
      >
        {{ reset.has(field.name) ? t('form.keep') : t('form.reset') }}
      </v-btn>
    </div>
  </div>
</template>


<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Generic form (C2a): renders fields from their description in the Admin API. Labels, help texts and
// options are shown as text, never as HTML. Fields can depend on others (visibleWhen, requiredWhen) and be grouped;
// changedValues() of forms.ts leaves out hidden fields.
import { mdiChevronDown, mdiChevronRight } from '@mdi/js';
import { computed, defineAsyncComponent, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { ConfigField, EntityItem, FieldGroup, FieldValue, Medium } from '../api/types/common';
import { fieldSections, fromDateTimeInput, fromTimeInput, INTERVAL_PRESETS, intervalParts, isRequired, toDateTimeInput, visibleFields } from '../forms';
import { sharedComponent } from '../sharedComponent';

// loaded on demand: the editor (Tiptap/ProseMirror) is only needed for HTML fields
const HtmlEditor = defineAsyncComponent(() => import('./HtmlEditor.vue'));
// with their texts: pages with a form without such fields load neither
const EntityField = sharedComponent(() => import('./EntityField.vue'));
const MediaField = sharedComponent(() => import('./MediaField.vue'));
const CodeField = sharedComponent(() => import('./CodeField.vue'));
const TranslationButton = sharedComponent(() => import('./TranslationButton.vue'));

const props = defineProps<{
  fields: ConfigField[];
  errors: Record<string, string>;
  reset: Set<string>;
  /** false for fields of a record (free text fields): there is no inherited value to go back to */
  resettable?: boolean;
  /** For the default shop: a value that is not its own is the default, "inherited" would only confuse */
  hideInherited?: boolean;
  /** Groups of the fields; without them the form is one list */
  groups?: FieldGroup[];
  /** Records of "entity" fields the page knows already, by field name */
  initialEntities?: Record<string, EntityItem[]>;
  /** Stored names of records of "entity" fields by field name and value, shown if a record does not exist any more */
  entityNames?: Record<string, Readonly<Record<number | string, string>>>;
  /** Files of "media" fields the page knows already, by field name */
  initialMedia?: Record<string, Medium[]>;
  /** Offers the translation of translatable fields; recordId 0: not saved yet */
  translation?: { type: string; recordId: number };
}>();
const values = defineModel<Record<string, FieldValue>>({ required: true });
const emit = defineEmits<{ toggleReset: [name: string]; /** Records of an "entity" field after its value changed */ picked: [name: string, items: EntityItem[]] }>();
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
  if (!code) {
    return [];
  }
  // codes have no spaces: this is a finished text, e.g. of a plugin
  return [/\s/.test(code) ? code : te(`form.error.${code}`) ? t(`form.error.${code}`) : t('form.error.invalid')];
}

function hint(field: ConfigField): string | undefined {
  const parts: string[] = [];
  if (field.help) {
    parts.push(field.help);
  }
  if (field.forbidden) {
    parts.push(t('form.credentialsForbidden'));
  } else if (field.readOnly) {
    parts.push(field.scope === 'global' ? t('form.globalOnly') : t('form.readOnly'));
  } else if (field.inherited && !props.hideInherited && !props.reset.has(field.name)) {
    parts.push(t('form.inherited'));
  }
  if (props.reset.has(field.name)) {
    parts.push(t('form.willReset'));
  }
  return parts.length > 0 ? parts.join(' · ') : undefined;
}

const sections = computed(() => fieldSections(visibleFields(props.fields, values.value), props.groups));

const id = useId();
/** Groups the user opened or closed; the others follow "collapsed" */
const toggled = ref<Record<string, boolean>>({});

function isOpen(group: FieldGroup): boolean {
  return toggled.value[group.name] ?? !group.collapsed;
}

// an error must not be hidden in a closed group
watch(() => props.errors, (errors) => {
  const withError = props.fields.filter((field) => field.group !== undefined && errors[field.name]).map((field) => [field.group, true]);
  if (withError.length > 0) {
    toggled.value = { ...toggled.value, ...Object.fromEntries(withError) };
  }
}, { immediate: true });

type StoredValue = number | string | Array<number | string> | null;

function label(field: ConfigField): string {
  return isRequired(field, props.fields, values.value) ? `${field.label} *` : field.label;
}

function update(name: string, value: FieldValue): void {
  values.value = { ...values.value, [name]: value };
}
</script>

<template>
  <component :is="section.group ? 'section' : 'div'" v-for="section in sections" :key="section.group?.name ?? ''" :class="section.group ? 'config-group mb-4' : 'config-fields'">
    <template v-if="section.group">
      <h3>
        <button type="button" class="config-group__toggle" :aria-expanded="isOpen(section.group)" :aria-controls="`${id}-${section.group.name}`" @click="toggled = { ...toggled, [section.group.name]: !isOpen(section.group) }">
          <v-icon :icon="isOpen(section.group) ? mdiChevronDown : mdiChevronRight" size="20" aria-hidden="true" />{{ section.group.label }}
        </button>
      </h3>
    </template>
    <!-- without groups the wrappers have no box (display: contents), so a page can lay out the fields itself -->
    <div :class="section.group ? 'config-group__fields' : 'config-fields'" :id="section.group ? `${id}-${section.group.name}` : undefined" v-show="!section.group || isOpen(section.group)">
      <p v-if="section.group?.help" class="text-body-2 text-medium-emphasis mb-2">{{ section.group.help }}</p>
      <div v-for="field in section.fields" :key="field.name" class="config-field mb-2" :data-field="field.name">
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
            <CodeField
              v-else-if="field.type === 'textarea' && field.code"
              :model-value="String(values[field.name] ?? '')"
              :label="label(field)"
              :maxlength="field.maxLength"
              :disabled="field.readOnly || reset.has(field.name)"
              :hint="hint(field)"
              :error-messages="errorText(field)"
              :rows="10"
              @update:model-value="update(field.name, $event)"
            />
            <v-textarea
              v-else-if="field.type === 'textarea' || (field.type === 'password' && field.multiline)"
              :model-value="values[field.name] ?? ''"
              :label="label(field)"
              :maxlength="field.maxLength"
              :disabled="field.readOnly || reset.has(field.name)"
              :hint="hint(field)"
              :error-messages="errorText(field)"
              :placeholder="field.type === 'password' && field.isSet ? t('form.passwordSet') : undefined"
              :autocomplete="field.type === 'password' ? 'off' : undefined"
              auto-grow
              rows="3"
              persistent-hint
              persistent-placeholder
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
            <EntityField
              v-else-if="field.type === 'entity' && field.entity"
              :model-value="(values[field.name] ?? null) as StoredValue"
              :type="field.entity.type"
              :value-key="field.entity.key"
              :sortable="field.entity.sortable"
              :filter="field.entity.filter"
              :multiple="field.multiple"
              :max-items="field.maxItems"
              :initial="initialEntities?.[field.name]"
              :names="entityNames?.[field.name]"
              :label="label(field)"
              :disabled="field.readOnly || reset.has(field.name)"
              :hint="hint(field)"
              :error-messages="errorText(field)"
              @update:model-value="update(field.name, $event)"
              @picked="(items: EntityItem[]) => emit('picked', field.name, items)"
            />
            <MediaField
              v-else-if="field.type === 'media' && field.media"
              :model-value="(values[field.name] ?? null) as StoredValue"
              :accept="field.media.accept"
              :album-id="field.media.albumId"
              :store="field.media.store"
              :allow-external="field.media.allowExternal"
              :multiple="field.multiple"
              :max-items="field.maxItems"
              :initial="initialMedia?.[field.name]"
              :label="label(field)"
              :disabled="field.readOnly || reset.has(field.name)"
              :hint="hint(field)"
              :error-messages="errorText(field)"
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
          <TranslationButton v-if="translation && field.translatable" :type="translation.type" :record-id="translation.recordId" :field="field.name" :label="field.label" class="mt-2" />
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
        <!-- e.g. a preview of the value -->
        <slot name="field-extra" :field="field" :value="values[field.name] ?? null" />
      </div>
    </div>
  </component>
</template>

<style scoped>
.config-fields {
  display: contents;
}
.config-group {
  border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  padding-top: 8px;
}
/* the name of an outlined field stands on its upper frame and would touch the heading of the group */
.config-group__fields:has(> .config-field:first-child .v-field--variant-outlined) {
  padding-top: 12px;
}
.config-group__toggle {
  display: flex;
  align-items: center;
  gap: 4px;
  width: 100%;
  padding: 6px 0;
  border: 0;
  background: none;
  color: inherit;
  font: inherit;
  font-weight: 500;
  text-align: start;
  cursor: pointer;
}
.config-group__toggle:focus-visible {
  outline: 2px solid rgb(var(--v-theme-primary));
  outline-offset: 2px;
}
</style>

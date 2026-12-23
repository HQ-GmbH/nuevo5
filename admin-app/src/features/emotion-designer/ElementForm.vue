<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Content of an element: its own form (registry.ts) or the generic one with ConfigForm. Input is taken over at once, so
// undo and the grid know it; "cancel" goes back to the state the form was opened with. A value nobody touched never
// changes. What a form cannot show stays as it is and is shown as text. If a form fails, the page and all input stay:
// ExtensionBoundary puts the generic one in its place.
import { computed, nextTick, ref, shallowRef, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { RouteLocationRaw } from 'vue-router';
import type { ConfigField, FieldValue } from '../../api/types/common';
import type { EmotionFieldForm } from '../../api/types/emotions';
import ConfigForm from '../../components/ConfigForm.vue';
import ExtensionBoundary from '../../extensions/ExtensionBoundary.vue';
import { dataOf, type DesignerField, entityOf, formValues, hasOrphans, missingFields, rawOf, rawText, shownFields } from './document';
import { initialMedia } from './media';
import { emotionRegistry } from './registry';
import type { ElementField, ElementValue } from './types';
import type { Designer } from './useDesigner';
import { sameValue } from './values';
import ElementTranslations from '../emotion-elements-content/ElementTranslations.vue';

const props = defineProps<{ designer: Designer; elementKey: string; label: string; readonly: boolean; classicTo: RouteLocationRaw | null }>();
const emit = defineEmits<{ close: [] }>();
const { t, te } = useI18n();
const { state, saved, saving, problems, emotion } = props.designer;
const id = useId();
const root = ref<HTMLElement | null>(null);

const element = computed(() => dataOf(state.value, props.elementKey));
const fields = computed(() => props.designer.fields(props.elementKey));
const current = computed(() => formValues(fields.value, element.value.values));
const shown = computed(() => shownFields(fields.value, element.value.values));
const visible = computed(() => fields.value.filter((field) => shown.value.has(field.name)));

/** The values of an element whose plugin is inactive can be seen, not changed: the server would refuse to save them */
const locked = computed(() => props.readonly || props.designer.componentOf(props.elementKey)?.plugin?.active === false);

// Own form

const ownForm = computed(() => emotionRegistry.type(element.value.xType)?.form);
/** "component": the own form, "slot": the generic one, "none": neither works */
const stage = ref<'loading' | 'component' | 'slot' | 'none'>('loading');
const ready = computed(() => stage.value !== 'loading');

const entityFor = (form: EmotionFieldForm): EmotionFieldForm['entity'] | null => entityOf(form, fields.value, current.value.values);

const describe = (field: DesignerField, form: EmotionFieldForm): EmotionFieldForm => {
  const entity = entityFor(form);
  return { ...form, readOnly: form.readOnly || locked.value, ...(entity === null ? {} : { entity }), requiredWhen: undefined, required: required.value.has(field.name) };
};

/** Required now: the empty ones and those that would be missing without their value. */
const required = computed(() => new Set(visible.value.filter((field) => field.form !== null && missingFields(fields.value, Object.fromEntries(Object.entries(element.value.values).filter(([fieldId]) => !field.ids.includes(Number(fieldId))))).includes(field.name)).map((field) => field.name)));

/** Field that only shows a text, e.g. an explanation of the plugin */
const isDisplay = (field: DesignerField): boolean => field.xType === 'displayfield';
const isGeneric = (field: DesignerField): boolean => field.form !== null && !isDisplay(field) && field.form.type !== 'json' && field.name in current.value.values && (field.form.type !== 'entity' || entityFor(field.form) !== null);
const configFields = computed((): ConfigField[] => visible.value.flatMap((field) => (field.form !== null && isGeneric(field)
  // the page decides what is visible, so the form needs no conditions
  ? [{ ...describe(field, field.form), visibleWhen: undefined, value: null, inherited: false } as unknown as ConfigField]
  : [])));
/**
 * An own form gets no field whose value cannot be read: its control would look empty and overwrite the value. Entries of
 * a list whose type is not known yet have no "entity".
 */
const ownFields = computed((): ElementField[] => fields.value.flatMap((field) => (field.form !== null && field.form.hidden !== true && !isDisplay(field) && field.name in current.value.values
  ? [{ ...field.form, readOnly: field.form.readOnly || locked.value, entity: entityFor(field.form) ?? undefined } as unknown as ElementField]
  : [])));

const isOrphaned = (field: DesignerField): boolean => hasOrphans(field, fields.value, current.value.values);
/** Whether the form shows the field. An own form gets all values that can be read, the generic one has no lists. */
const isShown = (field: DesignerField): boolean => field.form !== null && !isDisplay(field) && field.name in current.value.values && (stage.value === 'component' || field.form.type !== 'json') && !isOrphaned(field);
/** Fields shown as text only, with the reason */
const others = computed(() => visible.value.filter((field) => !isShown(field)).map((field) => {
  const value = current.value.values[field.name];
  const list = field.form?.type === 'json' && Array.isArray(value);
  return {
    field,
    label: field.form?.label ?? field.label,
    text: list ? '' : (rawText(rawOf(field, element.value.values)) || (isDisplay(field) ? field.defaultValue : '')).slice(0, 500),
    note: isDisplay(field) ? '' : list ? t('designer.form.list', value.length) : t(field.form === null ? 'designer.form.unknownField' : isOrphaned(field) ? 'designer.form.unknownType' : 'designer.form.unreadable'),
    replaceable: !isDisplay(field) && !list && field.form !== null && !locked.value && !field.form.readOnly,
  };
}));
const hidden = computed(() => fields.value.filter((field) => field.form?.hidden === true && rawOf(field, element.value.values) !== null).map((field) => ({ name: field.form?.label ?? field.label, text: rawText(rawOf(field, element.value.values)).slice(0, 500) })));
const stored = computed(() => emotion.value?.elements.find((entry) => entry.id === element.value.id));
const unknownValues = computed(() => stored.value?.unknownValues ?? 0);

// Values: what a control shows stays as it was typed ("1.0"), as long as it means the stored value

const typed = shallowRef<Record<string, { raw: unknown; value: ElementValue }>>({});
const values = computed(() => Object.fromEntries(Object.entries(current.value.values).map(([name, value]) => {
  const field = fields.value.find((entry) => entry.name === name);
  const own = typed.value[name];
  return [name, field !== undefined && own !== undefined && sameValue(own.raw, rawOf(field, element.value.values)) ? own.value : value];
})) as Record<string, ElementValue>);

function update(next: Record<string, ElementValue>): void {
  const changes = fields.value.filter((field) => field.name in next && !sameValue(next[field.name], values.value[field.name])).map((field): [DesignerField, ElementValue] => [field, next[field.name] ?? null]);
  if (changes.length === 0 || locked.value) {
    return;
  }
  const names = changes.map(([field]) => field.name);
  // Records of the former type mean nothing in the new one
  const dependent = fields.value.filter((field) => field.form?.entityTypeFrom !== undefined && names.includes(field.form.entityTypeFrom) && !names.includes(field.name));
  props.designer.setValues(props.elementKey, [...changes, ...dependent.map((field): [DesignerField, ElementValue] => [field, field.form?.multiple ? [] : null])]);
  typed.value = { ...typed.value, ...Object.fromEntries(changes.map(([field, value]) => [field.name, { raw: rawOf(field, element.value.values), value }])) };
}

function replace(field: DesignerField): void {
  props.designer.setValues(props.elementKey, [[field, field.form?.default ?? null]]);
  void focusField(field.name);
}

/** Files of the generic form; own forms get all of them (media) */
const knownMedia = computed(() => initialMedia(configFields.value, current.value.values, emotion.value?.media ?? {}));

// Errors

const errors = computed(() => Object.fromEntries(problems.value.filter((problem) => problem.key === props.elementKey && problem.field !== null).map((problem) => [problem.field ?? '', problem.code])));
function errorText(name: string): string {
  const code = errors.value[name];
  return code === undefined ? '' : /\s/.test(code) ? code : te(`form.error.${code}`) ? t(`form.error.${code}`) : t('form.error.invalid');
}
const cssError = computed(() => (errors.value.cssClass === undefined ? [] : [t('designer.form.cssClassInvalid')]));

// Closing

let opened = element.value;
watch(() => props.elementKey, () => {
  opened = element.value;
  typed.value = {};
}, { flush: 'sync' });
// after saving there is nothing to go back to
watch(saved, () => { opened = element.value; });

function cancel(): void {
  props.designer.restoreElement(props.elementKey, opened);
  typed.value = {};
  emit('close');
}

async function apply(): Promise<void> {
  const found = props.designer.checkElement(props.elementKey);
  if (found.length > 0) {
    await focusField(found[0]?.field ?? null);
    return;
  }
  // the next "cancel" keeps what was applied
  opened = element.value;
  emit('close');
}

// inputs first: the buttons of a text editor come before its text
const INPUTS = 'input:not(:disabled):not([type="hidden"]), textarea:not(:disabled), [contenteditable="true"]';

/** Field that gets the focus as soon as the form is there; undefined: none */
let waiting: string | null | undefined;
watch(ready, (value) => {
  if (value && waiting !== undefined) {
    void focusField(waiting);
  }
});

/** Focus in a field, without a name in the first one. Never on a button that removes something: Enter would press it. */
async function focusField(name: string | null): Promise<void> {
  waiting = ready.value ? undefined : name;
  if (!ready.value) {
    return;
  }
  await nextTick();
  const place = root.value?.querySelector(name === null ? '[data-field]' : `[data-field="${CSS.escape(name)}"]`) ?? root.value;
  // editors and pickers are loaded on demand
  for (let tries = 0; tries < 10 && place?.querySelector(INPUTS) === null && place.querySelector('button, a[href]') === null; tries += 1) {
    await new Promise((resolve) => setTimeout(resolve, 100));
  }
  const target = place?.querySelector<HTMLElement>(INPUTS) ?? place?.querySelector<HTMLElement>('button:not(:disabled):not([data-action="remove"]), a[href]') ?? root.value?.querySelector<HTMLElement>(INPUTS);
  target?.focus();
}

defineExpose({ focusField });
</script>

<template>
  <form ref="root" novalidate @submit.prevent="apply">
    <ExtensionBoundary
      :key="elementKey"
      :component="ownForm"
      :plugin="designer.componentOf(elementKey)?.plugin?.label"
      :note="t(ownForm && stage === 'slot' ? 'designer.form.general' : 'designer.form.inputStays')"
      :fields="ownFields"
      :model-value="values"
      :errors="errors"
      :element-id="element.id"
      :readonly="locked"
      :media="emotion?.media ?? {}"
      @stage="(value) => { stage = value; }"
      @update:model-value="update"
    >
      <ConfigForm
        :model-value="(values as Record<string, FieldValue>)"
        :fields="configFields"
        :errors="errors"
        :reset="new Set()"
        :resettable="false"
        hide-inherited
        :initial-media="knownMedia"
        @update:model-value="update"
      />
    </ExtensionBoundary>
    <template v-if="ready">
      <div v-for="{ field, label, text, note, replaceable } in others" :key="field.name" class="mb-4" :data-field="field.name">
        <strong class="text-body-2 font-weight-medium">{{ label }}</strong>
        <pre v-if="text" class="raw-value">{{ text }}</pre>
        <p v-if="note" class="text-body-2 text-medium-emphasis">
          {{ note }}
          <router-link v-if="classicTo && !replaceable" :to="classicTo">{{ t('designer.form.classic') }}</router-link>
        </p>
        <p v-if="errorText(field.name)" class="text-body-2 text-error" role="alert">{{ errorText(field.name) }}</p>
        <v-btn v-if="replaceable" size="small" variant="tonal" class="mt-1" @click="replace(field)">{{ t('designer.form.replace') }}</v-btn>
      </div>
      <p v-if="fields.length === 0" class="mb-4">{{ t('designer.form.noFields') }}</p>
      <details v-if="hidden.length > 0 || unknownValues > 0" class="mb-4">
        <summary>{{ t('designer.form.more') }}</summary>
        <div v-for="entry in hidden" :key="entry.name" class="mt-2">
          <strong class="text-body-2">{{ entry.name }}</strong>
          <pre class="raw-value">{{ entry.text }}</pre>
        </div>
        <p v-if="unknownValues > 0" class="text-body-2 mt-2">{{ t('designer.form.unknownValues', unknownValues) }}</p>
      </details>
    </template>
    <ElementTranslations
      v-if="emotion"
      :key="`${elementKey}-translations`"
      :emotion-id="emotion.id"
      :element-id="element.id"
      :label="label"
      :fields="fields"
      :translated-shop-ids="stored?.translatedShopIds ?? []"
      :can-save="!locked"
      @translated="({ elementId, shopId, translated }) => designer.setTranslated(elementId, shopId, translated)"
    />
    <div data-field="cssClass">
      <v-text-field
        :model-value="element.cssClass ?? ''"
        :label="t('designer.form.cssClass')"
        :hint="t('designer.form.cssClassHint')"
        :error-messages="cssError"
        :disabled="readonly"
        maxlength="255"
        autocomplete="off"
        persistent-hint
        @update:model-value="(value: string) => designer.setCssClass(elementKey, value)"
      />
    </div>
    <template v-if="!readonly">
      <div class="d-flex flex-wrap ga-2 mt-4">
        <v-btn variant="outlined" :disabled="saving" @click="cancel">{{ t('confirm.cancel') }}</v-btn>
        <v-btn type="submit" color="primary" variant="flat">{{ t('designer.apply') }}</v-btn>
      </div>
      <p :id="`${id}-note`" class="text-body-2 text-medium-emphasis mt-2">{{ t('designer.form.savedLater') }}</p>
    </template>
  </form>
</template>

<style scoped>
.raw-value {
  max-height: 160px;
  margin: 4px 0;
  padding: 8px;
  overflow: auto;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 4px;
  font-size: 0.8125rem;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
summary {
  min-height: 32px;
  cursor: pointer;
}
</style>

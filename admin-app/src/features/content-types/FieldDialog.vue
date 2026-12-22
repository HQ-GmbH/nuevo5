<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One field of a content type: label and kind of input first, then what the kind needs, then help and behaviour. Works on a
// copy, so "cancel" changes nothing; the page saves all fields together.
import { computed, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { ContentTypeOptions } from '../../api/types/content-types';
import { returnFocus } from '../../focus';
import FieldOptions from '../attributes/FieldOptions.vue';
import { type EditField, FIELD_NAME_LENGTH, freeName, isLink, kindOf, nameError } from './contentTypes';
import { useContentTypeTexts } from './useContentTypeTexts';

const props = defineProps<{
  /** Field to edit */
  field: EditField;
  creating: boolean;
  options: ContentTypeOptions;
  /** Names and labels of the other fields */
  others: ReadonlyArray<{ name: string; label: string }>;
  /** Codes of the server for this field, by setting, e.g. "options.0.value" */
  errors: Record<string, string>;
}>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ apply: [field: EditField] }>();
const { t } = useI18n();
const { kindItems, kindText, errorText } = useContentTypeTexts(() => props.options);
returnFocus(open);
const id = useId();

const form = ref<EditField>({ ...props.field });
const nameTyped = ref(false);
const min = ref('');
const max = ref('');
const checked = ref(false);

watch(() => [open.value, props.field], () => {
  if (open.value) {
    form.value = { ...props.field, options: props.field.options.map((option) => ({ ...option })) };
    min.value = props.field.min === null ? '' : String(props.field.min);
    max.value = props.field.max === null ? '' : String(props.field.max);
    nameTyped.value = !props.creating;
    checked.value = false;
  }
}, { immediate: true });

const kind = computed(() => kindOf(form.value.type, props.options));
const usedNames = computed(() => props.others.map((field) => field.name));

function setLabel(label: string): void {
  form.value.label = label;
  if (!nameTyped.value) {
    form.value.name = freeName(label, FIELD_NAME_LENGTH, props.options.reservedFieldNames, usedNames.value);
  }
}

function setType(type: string): void {
  form.value.type = type;
  if (kind.value?.kind === 'choice' && form.value.options.length === 0) {
    form.value.options = [1, 2].map((key) => ({ key, value: '', label: '', stored: null }));
  }
}

const whole = (value: string): number | null | undefined => (value.trim() === '' ? null : /^-?\d{1,10}$/.test(value.trim()) ? Number(value) : undefined);

/** What is still missing; the server checks the same */
const problems = computed((): Record<string, string> => {
  const found: Record<string, string> = {};
  const { label, name, stored } = form.value;
  if (label.trim() === '') {
    found.label = 'required';
  } else if (props.others.some((field) => field.label.trim().toLowerCase() === label.trim().toLowerCase())) {
    found.label = 'duplicate';
  }
  const code = stored ? null : nameError(name.trim(), FIELD_NAME_LENGTH, props.options.reservedFieldNames, usedNames.value);
  if (code !== null) {
    found.name = code;
  }
  if (kind.value?.kind === 'integer') {
    const [from, to] = [whole(min.value), whole(max.value)];
    if (from === undefined) {
      found.min = 'type';
    }
    if (to === undefined) {
      found.max = 'type';
    }
    if (typeof from === 'number' && typeof to === 'number' && from > to) {
      found.max = 'order';
    }
  }
  if (kind.value?.kind === 'choice') {
    const values = form.value.options.map((option) => option.value.trim());
    if (values.every((value) => value === '')) {
      found.options = 'required';
    }
    form.value.options.forEach((option, index) => {
      if (option.label.trim() === '' && option.value.trim() !== '') {
        found[`options.${index}.label`] = 'required';
      }
      if (option.value.trim() === '' && option.label.trim() !== '') {
        found[`options.${index}.value`] = 'required';
      }
      if (option.value.trim() !== '' && values.indexOf(option.value.trim()) !== index) {
        found[`options.${index}.value`] = 'duplicate';
      }
    });
  }
  return found;
});

function messages(setting: string): string[] {
  // A taken or reserved name shows while typing, the rest after the first attempt
  const own = checked.value || (setting === 'name' && form.value.name !== '') ? problems.value[setting] : undefined;
  const code = own ?? props.errors[setting];
  return code === undefined ? [] : [errorText(setting, code)];
}

function apply(): void {
  checked.value = true;
  // Empty rows are no choices
  form.value.options = form.value.options.filter((option) => option.label.trim() !== '' || option.value.trim() !== '');
  if (Object.keys(problems.value).length > 0) {
    return;
  }
  emit('apply', { ...form.value, min: whole(min.value) ?? null, max: whole(max.value) ?? null });
  open.value = false;
}
</script>

<template>
  <v-dialog v-model="open" max-width="720" scrollable :aria-labelledby="`${id}-title`">
    <v-card>
      <v-card-title :id="`${id}-title`" tag="h2" class="text-wrap">{{ creating ? t('contentTypes.field.new') : t('contentTypes.field.edit', { name: field.label || field.name }) }}</v-card-title>
      <v-card-text>
        <form :id="`${id}-form`" class="fields" novalidate @submit.prevent="apply">
          <v-text-field :model-value="form.label" autofocus :label="`${t('contentTypes.field.label')} *`" maxlength="255" :hint="t('contentTypes.field.labelHint')" persistent-hint :error-messages="messages('label')" @update:model-value="setLabel" />
          <v-select :model-value="form.type" :items="kindItems" :label="`${t('contentTypes.field.type')} *`" :hint="kindText(form.type)" persistent-hint :error-messages="messages('type')" @update:model-value="setType" />
          <v-text-field
            v-model="form.name" :label="`${t('contentTypes.field.name')} *`" :maxlength="FIELD_NAME_LENGTH" spellcheck="false" autocapitalize="off" :readonly="form.stored"
            :hint="t(form.stored ? 'contentTypes.field.nameFixed' : 'contentTypes.field.nameHint')" persistent-hint :error-messages="messages('name')" @update:model-value="nameTyped = $event !== ''"
          />

          <div v-if="kind?.kind === 'integer'" class="pair">
            <v-text-field v-model="min" inputmode="numeric" :label="t('contentTypes.field.min')" :hint="t('contentTypes.field.limitHint')" persistent-hint :error-messages="messages('min')" />
            <v-text-field v-model="max" inputmode="numeric" :label="t('contentTypes.field.max')" :hint="t('contentTypes.field.limitHint')" persistent-hint :error-messages="messages('max')" />
          </div>
          <FieldOptions v-if="kind?.kind === 'choice'" v-model:rows="form.options" :errors="messages" :counts="null" />

          <h3 class="text-subtitle-1">{{ t('contentTypes.field.help') }}</h3>
          <v-text-field v-model="form.supportText" :label="t('contentTypes.field.supportText')" maxlength="500" :hint="t('contentTypes.field.supportTextHint')" persistent-hint :error-messages="messages('supportText')" />
          <v-textarea v-model="form.helpText" rows="2" auto-grow :label="t('contentTypes.field.helpText')" maxlength="5000" :hint="t('contentTypes.field.helpTextHint')" persistent-hint :error-messages="messages('helpText')" />

          <h3 class="text-subtitle-1">{{ t('contentTypes.field.behaviour') }}</h3>
          <v-switch v-model="form.required" color="primary" :label="t('contentTypes.field.required')" :hint="t('contentTypes.field.requiredHint')" persistent-hint :error-messages="messages('required')" />
          <v-switch v-model="form.translatable" color="primary" :label="t('contentTypes.field.translatable')" :hint="t('contentTypes.field.translatableHint')" persistent-hint />
          <template v-if="!isLink(kind)">
            <v-switch v-model="form.showListing" color="primary" :label="t('contentTypes.field.showListing')" :hint="t('contentTypes.field.showListingHint')" persistent-hint />
            <v-switch v-model="form.searchable" color="primary" :label="t('contentTypes.field.searchable')" :hint="t('contentTypes.field.searchableHint')" persistent-hint />
          </template>
          <p v-else class="text-body-2 text-medium-emphasis mb-0">{{ t('contentTypes.field.linkHint') }}</p>
        </form>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn @click="open = false">{{ t('confirm.cancel') }}</v-btn>
        <v-btn color="primary" variant="flat" type="submit" :form="`${id}-form`">{{ t(creating ? 'contentTypes.field.add' : 'contentTypes.field.apply') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.fields {
  display: flex;
  flex-direction: column;
  gap: 14px;
}
.pair {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(200px, 100%), 1fr));
  gap: 12px;
}
</style>

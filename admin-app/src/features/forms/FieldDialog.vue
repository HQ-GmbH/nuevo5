<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One field of a form. The technical name follows the label until someone changes it; a changed name takes its placeholder
// in the mail along. Opened with v-if, so the state is always the one of the given field.
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { ShopForm, ShopFormField } from '../../api/types/forms';
import SaveMessages from '../../components/SaveMessages.vue';
import { useConfirm } from '../../composables/confirm';
import { useSave } from '../../composables/useSave';
import {
  changedNames, changeType, FIELD_TYPES, type FieldBody, fieldBody, fieldState, FILLED_BY_SHOP, hasChoices, hasPreset, inputNames, LIMITS, looksLikeEmail, proposedName, usesField,
} from './forms';

const props = defineProps<{
  formId: number;
  /** null: a new field */
  field: ShopFormField | null;
  /** All fields of the form */
  fields: readonly ShopFormField[];
  /** Subject and text of the mail as they are in the form */
  mail: readonly string[];
  /** Without the right to change the form: only shows the values */
  readonly: boolean;
}>();
const emit = defineEmits<{
  /** $names: names of inputs that were changed in the mail as well */
  saved: [answer: ShopForm, names: Record<string, string>];
  reload: [];
  close: [];
}>();
const { t, te } = useI18n();
const ask = useConfirm();

const edit = ref(fieldState(props.field));
const known = (value: string): boolean => (FIELD_TYPES as readonly string[]).includes(value);
const types = computed(() => [
  ...FIELD_TYPES.map((value) => ({ value: value as string, title: t(`forms.type.${value}`) })),
  ...(props.field && !known(props.field.type) ? [{ value: props.field.type, title: t('forms.type.unknown', { type: props.field.type }) }] : []),
]);
const typeHint = computed(() => (known(edit.value.type) ? t(`forms.typeHint.${edit.value.type}`) : t('forms.typeHint.unknown')));
const pair = computed(() => edit.value.type === 'text2');

const others = computed(() => props.fields.filter((field) => field.id !== props.field?.id).flatMap(inputNames));
/** The user has chosen the name; a stored name never changes on its own */
const ownName = ref(props.field !== null);
function labelChanged(): void {
  if (ownName.value) {
    return;
  }
  const first = proposedName(edit.value.labels[0] ?? '', others.value);
  edit.value.names = (edit.value.labels[0] ?? '') === '' ? ['', ''] : [first, pair.value ? proposedName(edit.value.labels[1] ?? '', [...others.value, first]) : ''];
}
function setType(type: string): void {
  edit.value = changeType(edit.value, type);
  // Two inputs need two names
  if (type === 'text2' && ownName.value && edit.value.names[1] === '') {
    edit.value.names[1] = proposedName(edit.value.labels[1] || `${edit.value.names[0]}_2`, [...others.value, edit.value.names[0]]);
  }
  labelChanged();
}

const body = computed<FieldBody>(() => fieldBody(props.field, edit.value));
const dirty = computed(() => (props.field === null ? JSON.stringify(edit.value) !== JSON.stringify(fieldState(null)) : Object.keys(body.value).length > 0));
const names = computed(() => (props.field === null ? {} : changedNames(props.field, { type: edit.value.type, name: edit.value.names.slice(0, pair.value ? 2 : 1).join(';') })));
const updatePlaceholders = ref(true);
const askPlaceholders = computed(() => props.field !== null && Object.keys(names.value).length > 0 && usesField(props.mail, props.field));

const { saving, conflict, errors, message, save, fieldErrors } = useSave<object, ShopForm>({
  method: props.field === null ? 'post' : 'put',
  path: () => `/forms/${props.formId}/fields${props.field === null ? '' : `/${props.field.id}`}`,
  changed: () => props.field?.changed ?? null,
  done: (answer) => emit('saved', answer, askPlaceholders.value && updatePlaceholders.value ? names.value : {}),
  problemKey: (problem) => (problem.code === 'too_many_fields' ? 'forms.error.tooManyFields' : null),
});
const showExpert = ref(false);
const expert = computed(() => showExpert.value || errors.value.some((error) => error.field === 'name' || error.field === 'class') || (props.field !== null && !known(props.field.type)));

function fieldTexts(field: string): string[] {
  const code = errors.value.find((error) => error.field === field)?.code ?? '';
  const key = `forms.error.${field}_${code}`;

  return te(key) ? [t(key)] : fieldErrors(field);
}

async function submit(force = false): Promise<void> {
  await save({ ...body.value, ...(askPlaceholders.value ? { updatePlaceholders: updatePlaceholders.value } : {}) }, force);
}

async function close(): Promise<void> {
  if (!dirty.value || await ask({ title: t('forms.dialog.discardTitle'), text: t('forms.dialog.discardText'), confirmLabel: t('forms.dialog.discard'), danger: true })) {
    emit('close');
  }
}
</script>

<template>
  <v-dialog :model-value="true" persistent scrollable max-width="720" aria-labelledby="form-field-title" @keydown.esc="close">
    <v-card>
      <v-card-title id="form-field-title" tag="h2">{{ t(readonly ? 'forms.dialog.view' : field === null ? 'forms.dialog.new' : 'forms.dialog.edit') }}</v-card-title>
      <v-card-text>
        <SaveMessages :message="message?.type === 'success' ? null : message" :conflict="conflict" @reload="emit('reload')" @force="submit(true)" />
        <v-form :readonly="readonly" @submit.prevent="readonly || submit()">
          <v-select :model-value="edit.type" :items="types" :label="t('forms.fieldEdit.type')" :hint="typeHint" persistent-hint class="mb-4" :error-messages="fieldTexts('type')" @update:model-value="setType" />
          <div class="pair mb-3">
            <v-text-field v-model="edit.labels[0]" :label="t(pair ? 'forms.fieldEdit.labelFirst' : 'forms.fieldEdit.label')" :hint="t('forms.fieldEdit.labelHint')" persistent-hint required aria-required="true" :maxlength="LIMITS.field" :error-messages="fieldTexts('label')" @update:model-value="labelChanged" />
            <v-text-field v-if="pair" v-model="edit.labels[1]" :label="t('forms.fieldEdit.labelSecond')" required aria-required="true" :maxlength="LIMITS.field" @update:model-value="labelChanged" />
          </div>
          <v-alert v-if="!readonly && looksLikeEmail(edit)" type="info" variant="tonal" density="compact" class="mb-3" role="status">
            {{ t('forms.fieldEdit.emailAdvice') }}
            <v-btn size="small" variant="tonal" class="ms-2" @click="setType('email')">{{ t('forms.fieldEdit.useEmail') }}</v-btn>
          </v-alert>
          <v-textarea v-if="hasChoices(edit.type)" v-model="edit.choices" :label="t('forms.fieldEdit.choices')" :hint="t('forms.fieldEdit.choicesHint')" persistent-hint required aria-required="true" rows="4" auto-grow class="mb-3" :error-messages="fieldTexts('value')" />
          <v-text-field v-else-if="hasPreset(edit.type)" v-model="edit.value" :type="edit.type === 'date' ? 'date' : 'text'" :label="t(edit.type === 'checkbox' ? 'forms.fieldEdit.checkedValue' : 'forms.fieldEdit.value')" :hint="t(edit.type === 'checkbox' ? 'forms.fieldEdit.checkedValueHint' : edit.type === 'hidden' ? 'forms.fieldEdit.valueHiddenHint' : 'forms.fieldEdit.valueHint')" persistent-hint :maxlength="LIMITS.field" class="mb-3" :error-messages="fieldTexts('value')" />
          <v-switch v-if="edit.type !== 'hidden' || edit.required" v-model="edit.required" color="primary" :label="t('forms.fieldEdit.required')" :hint="t('forms.fieldEdit.requiredHint')" persistent-hint class="mb-3" :error-messages="fieldTexts('required')" />
          <v-text-field v-if="edit.required || edit.errorMessage" v-model="edit.errorMessage" :label="t('forms.fieldEdit.errorMessage')" :hint="t('forms.fieldEdit.errorMessageHint')" persistent-hint :maxlength="LIMITS.field" class="mb-3" :error-messages="fieldTexts('errorMessage')" />
          <v-text-field v-model="edit.note" :label="t('forms.fieldEdit.note')" :hint="t('forms.fieldEdit.noteHint')" persistent-hint :maxlength="LIMITS.field" class="mb-3" :error-messages="fieldTexts('note')" />

          <v-btn variant="text" size="small" :aria-expanded="expert" class="mb-2" @click="showExpert = !expert">{{ t(expert ? 'forms.expert.hide' : 'forms.expert.show') }}</v-btn>
          <div v-if="expert">
            <div class="pair mb-3">
              <v-text-field v-model="edit.names[0]" :label="t(pair ? 'forms.fieldEdit.nameFirst' : 'forms.fieldEdit.name')" :hint="t('forms.fieldEdit.nameHint')" persistent-hint required aria-required="true" autocapitalize="off" spellcheck="false" :maxlength="LIMITS.field" :error-messages="fieldTexts('name')" @update:model-value="ownName = true" />
              <v-text-field v-if="pair" v-model="edit.names[1]" :label="t('forms.fieldEdit.nameSecond')" required aria-required="true" autocapitalize="off" spellcheck="false" :maxlength="LIMITS.field" @update:model-value="ownName = true" />
            </div>
            <p class="text-body-2 text-medium-emphasis mb-3">{{ t('forms.fieldEdit.filledByShop', { names: FILLED_BY_SHOP.join(', ') }) }}</p>
            <div class="pair mb-2">
              <v-text-field v-model="edit.classes[0]" :label="t(pair ? 'forms.fieldEdit.classFirst' : 'forms.fieldEdit.class')" :hint="t(pair ? 'forms.fieldEdit.classPairHint' : 'forms.fieldEdit.classHint')" persistent-hint spellcheck="false" :maxlength="LIMITS.field" :error-messages="fieldTexts('class')" />
              <v-text-field v-if="pair" v-model="edit.classes[1]" :label="t('forms.fieldEdit.classSecond')" spellcheck="false" :maxlength="LIMITS.field" />
            </div>
          </div>
          <v-checkbox v-if="askPlaceholders" v-model="updatePlaceholders" :label="t('forms.fieldEdit.updatePlaceholders')" :hint="t('forms.fieldEdit.updatePlaceholdersHint')" persistent-hint />
          <!-- Enter saves although the button stands outside the form -->
          <button type="submit" class="d-none" tabindex="-1" aria-hidden="true" />
        </v-form>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="close">{{ t(readonly ? 'forms.dialog.close' : 'forms.dialog.cancel') }}</v-btn>
        <v-btn v-if="!readonly" color="primary" variant="flat" :loading="saving" :disabled="!dirty" @click="submit()">{{ t(field === null ? 'forms.dialog.add' : 'forms.save') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.pair {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
}
.pair > * {
  flex: 1 1 240px;
}
</style>

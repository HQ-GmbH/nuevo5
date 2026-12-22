<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Edits a value: text, image, free text fields, translation.
import { computed, ref, shallowRef, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { AttributeField, FieldValue } from '../../api/types/common';
import type { PropertyValueDetail } from '../../api/types/properties';
import AttributeForm from '../../components/AttributeForm.vue';
import MediaField from '../../components/MediaField.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import TranslationButton from '../../components/TranslationButton.vue';
import { useConfirm } from '../../composables/confirm';
import { useSave } from '../../composables/useSave';
import { leaveGuard } from '../../composables/useUnsavedChanges';
import { returnFocus } from '../../focus';
import { attributeFields, changedValues } from '../../forms';
import { useSessionStore } from '../../stores/session';
import { decimalNumber, numberInput, reasonKey } from './properties';

const props = defineProps<{ valueId: number }>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ saved: [] }>();
const { t, locale } = useI18n();
const session = useSessionStore();
const ask = useConfirm();
const id = useId();
returnFocus(open);

const record = shallowRef<PropertyValueDetail | null>(null);
const loadError = ref<string | null>(null);
const value = ref('');
const mediaId = ref<number | null>(null);
const number = ref('');
/** The number was typed here, so a new text keeps it */
const numberTyped = ref(false);
const attributes = ref<Record<string, FieldValue>>({});
const fields = shallowRef<AttributeField[]>([]);

function take(next: PropertyValueDetail): void {
  record.value = next;
  numberTyped.value = false;
  value.value = next.value;
  mediaId.value = next.mediaId;
  number.value = numberInput(next.manualNumber, locale.value);
  attributes.value = { ...next.attributes };
}

const { save, saving, message, conflict, fieldErrors, errors, clear } = useSave<object, PropertyValueDetail>({
  path: () => `/property-values/${props.valueId}`,
  changed: () => record.value?.changed ?? null,
  done: take,
});

async function load(): Promise<void> {
  const { valueId } = props;
  record.value = null;
  loadError.value = null;
  clear();
  try {
    const answer = await session.api().get<PropertyValueDetail>(`/property-values/${valueId}`);
    if (valueId === props.valueId) {
      take(answer);
    }
  } catch (error) {
    loadError.value = t(error instanceof ApiError && error.status === 404 ? 'save.notFound' : 'properties.loadFailed');
  }
}
watch([open, () => props.valueId], ([isOpen]) => {
  if (isOpen) {
    void load();
  }
}, { immediate: true });

const attributeChanges = computed(() => changedValues(attributeFields(fields.value, record.value?.attributes ?? {}), attributes.value));
// The stored number belongs to the stored text: a new text would be found at a wrong place
watch(value, (text) => {
  if (record.value !== null && !numberTyped.value) {
    number.value = text.trim() === record.value.value ? numberInput(record.value.manualNumber, locale.value) : '';
  }
});
const manualNumber = computed(() => decimalNumber(number.value));
/** Follows the stored text, so it is left out while the text is being changed */
const numberHint = computed(() => {
  const stored = record.value;
  if (stored !== null && stored.manualNumber !== null && !numberTyped.value && value.value.trim() !== stored.value) {
    return t('properties.slider.numberDropped', { number: numberInput(stored.manualNumber, locale.value) });
  }
  if (stored === null || value.value.trim() !== stored.value || stored.manualNumber !== null) {
    return t('properties.slider.numberHint');
  }

  return stored.number !== null
    ? t('properties.slider.numberRead', { number: numberInput(stored.number, locale.value) })
    : `${t(`properties.slider.reason.${reasonKey(stored.numberReason)}`)} ${t('properties.slider.numberHint')}`;
});
const dirty = computed(() => record.value !== null
  && (value.value.trim() !== record.value.value || mediaId.value !== record.value.mediaId || manualNumber.value !== record.value.manualNumber || Object.keys(attributeChanges.value).length > 0));
const attributeErrors = computed(() => Object.fromEntries(errors.value.filter((error) => error.field.startsWith('attributes.')).map((error) => [error.field.slice('attributes.'.length), error.code])));

async function submit(force = false): Promise<void> {
  if (manualNumber.value === undefined) {
    return;
  }
  if (await save({ value: value.value.trim(), mediaId: mediaId.value, manualNumber: manualNumber.value, attributes: attributeChanges.value }, force)) {
    emit('saved');
    open.value = false;
  }
}

const confirmLeave = leaveGuard(() => dirty.value, () => ask({ title: t('unsaved.title'), text: t('unsaved.text'), confirmLabel: t('unsaved.discard'), danger: true }));
async function close(): Promise<void> {
  if (!saving.value && await confirmLeave()) {
    open.value = false;
  }
}
</script>

<template>
  <v-dialog :model-value="open" max-width="640" scrollable persistent :aria-labelledby="`${id}-title`" @update:model-value="(next: boolean) => { if (!next) close(); }" @keydown.esc="close">
    <v-card>
      <v-card-title :id="`${id}-title`" tag="h2" class="text-wrap">{{ t('properties.values.edit', { name: record?.value ?? '' }) }}</v-card-title>
      <v-card-text>
        <v-alert v-if="loadError" type="warning" variant="tonal" role="alert">{{ loadError }} <v-btn size="small" variant="text" @click="load">{{ t('properties.retry') }}</v-btn></v-alert>
        <v-progress-linear v-else-if="record === null" indeterminate :aria-label="t('properties.loading')" />
        <form v-else :id="`${id}-form`" @submit.prevent="submit()">
          <SaveMessages :message="message" :conflict="conflict" @reload="load" @force="submit(true)" />
          <v-alert v-if="record.articleCount > 0" type="info" variant="tonal" density="compact" class="mb-3">{{ t('properties.values.usedBy', record.articleCount) }}</v-alert>
          <div class="field">
            <v-text-field v-model="value" :label="`${t('properties.values.value')} *`" maxlength="255" autofocus :error-messages="fieldErrors('value')" />
            <TranslationButton type="property-value" :record-id="record.id" field="value" :label="t('properties.values.value')" />
          </div>
          <v-text-field v-model="number" :label="t('properties.slider.number')" :hint="numberHint" persistent-hint inputmode="decimal" :error-messages="manualNumber === undefined ? [t('properties.slider.numberInvalid')] : fieldErrors('manualNumber')" class="mb-3" @update:model-value="numberTyped = true" />
          <MediaField :model-value="mediaId" :label="t('properties.values.image')" :hint="t('properties.values.imageHint')" accept="image" :error-messages="fieldErrors('mediaId')" class="mb-3" @update:model-value="mediaId = typeof $event === 'number' ? $event : null" />
          <h3 class="text-subtitle-1 mt-4 mb-2">{{ t('properties.attributes') }}</h3>
          <AttributeForm v-model="attributes" table="s_filter_values_attributes" :errors="attributeErrors" :translation="{ type: 'property-value', recordId: record.id }" @loaded="fields = $event" />
        </form>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" :disabled="saving" @click="close">{{ t('properties.cancel') }}</v-btn>
        <v-btn color="primary" type="submit" :form="`${id}-form`" :loading="saving" :disabled="!dirty || manualNumber === undefined">{{ t('properties.save') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.field {
  display: flex;
  align-items: flex-start;
  gap: 8px;
}
</style>

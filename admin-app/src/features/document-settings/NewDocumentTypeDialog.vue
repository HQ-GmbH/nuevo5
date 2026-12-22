<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// A new document type: name, technical name (final), number range, page template and the type whose layout it takes.
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { DocumentType, DocumentTypeListItem, DocumentTypeOptions } from '../../api/types/document-settings';
import SaveMessages from '../../components/SaveMessages.vue';
import { useSave } from '../../composables/useSave';
import { returnFocus } from '../../focus';
import { useSessionStore } from '../../stores/session';
import { foreignRange, LIMITS, sharedWith, suggestedKey } from './documentTypes';
import { useFieldErrors } from './useFieldErrors';

const props = defineProps<{ types: DocumentTypeListItem[]; options: DocumentTypeOptions }>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ created: [id: number] }>();
const { t } = useI18n();
const session = useSessionStore();
returnFocus(open);

const empty = () => ({ name: '', key: '', numbers: null as string | null, template: (props.types[0]?.template ?? null) as string | null, copyFrom: props.types[0]?.id ?? null });
const edit = ref(empty());
/** The technical name follows the name until it is changed by hand */
const ownKey = ref(false);

const { saving, message, errors, save, fieldErrors, clear } = useSave<object, DocumentType>({
  method: 'post',
  path: () => '/document-types',
  changed: () => null,
  done: (answer) => {
    open.value = false;
    emit('created', answer.id);
  },
});
const errorsOf = useFieldErrors(errors, fieldErrors);

watch(open, (now) => {
  if (now) {
    edit.value = empty();
    ownKey.value = false;
    clear();
  }
});
watch(() => edit.value.name, (name) => {
  if (!ownKey.value) {
    edit.value.key = suggestedKey(name);
  }
});
// The structure belongs to the layout, so it follows until another one is chosen
watch(() => edit.value.copyFrom, (id) => {
  edit.value.template = props.types.find((type) => type.id === id)?.template ?? edit.value.template;
});

const ranges = computed(() => props.options.numberRanges.map((range) => ({ value: range.name, title: range.description || range.name, props: { subtitle: t('documentTypes.field.numbersHint', { next: range.next }) } })));
const shared = computed(() => (edit.value.numbers === null ? [] : sharedWith(props.options.numberRanges, edit.value.numbers, null)));
const foreign = computed(() => foreignRange(props.options.numberRanges, edit.value.numbers));
const complete = computed(() => edit.value.name.trim() !== '' && edit.value.key !== '' && edit.value.numbers !== null && edit.value.template !== null);

/** Escape in an open list only closes the list. */
function escape(event: KeyboardEvent): void {
  if (!saving.value && !(event.target instanceof Element && event.target.closest('[aria-expanded="true"]'))) {
    open.value = false;
  }
}
</script>

<template>
  <v-dialog v-model="open" max-width="640" scrollable persistent aria-labelledby="new-document-type" @keydown.esc="escape">
    <v-card>
      <v-card-title id="new-document-type" tag="h2" class="text-wrap">{{ t('documentTypes.newDialog.title') }}</v-card-title>
      <v-card-text>
        <p class="mb-4">{{ t('documentTypes.newDialog.text') }}</p>
        <SaveMessages :message="message" :conflict="false" />
        <form id="new-document-type-form" @submit.prevent="complete && save(edit)">
          <v-text-field v-model="edit.name" autofocus required aria-required="true" :label="t('documentTypes.field.name')" :hint="t('documentTypes.field.nameHint')" persistent-hint :maxlength="LIMITS.name" class="mb-3" :error-messages="errorsOf('name')" />
          <v-text-field v-model="edit.key" required aria-required="true" autocapitalize="none" :label="t('documentTypes.field.key')" :hint="t('documentTypes.field.keyHint')" persistent-hint :maxlength="LIMITS.key" class="mb-3" :error-messages="errorsOf('key')" @input="ownKey = true" />
          <v-select v-model="edit.copyFrom" :items="types.map((type) => ({ value: type.id, title: type.label }))" :label="t('documentTypes.newDialog.copyFrom')" :hint="t('documentTypes.newDialog.copyFromHint')" persistent-hint class="mb-3" :error-messages="errorsOf('copyFrom')" />
          <v-select v-model="edit.template" required aria-required="true" :items="options.templates.map(({ file }) => file)" :label="t('documentTypes.field.template')" :hint="t('documentTypes.field.templateHint')" persistent-hint class="mb-3" :error-messages="errorsOf('template')" />
          <v-select v-model="edit.numbers" required aria-required="true" :items="ranges" :label="t('documentTypes.field.numbers')" :hint="t('documentTypes.newDialog.numbersHint')" persistent-hint :error-messages="errorsOf('numbers')" />
          <v-alert v-if="shared.length > 0" type="warning" variant="tonal" density="compact" class="mt-3" role="status">{{ t('documentTypes.field.numbersShared', { names: shared.join(', ') }) }}</v-alert>
          <v-alert v-if="foreign !== null" type="warning" variant="tonal" density="compact" class="mt-3" role="status">{{ t(`documentTypes.field.numbersForeign.${foreign}`) }}</v-alert>
          <p v-if="session.can('config', 'create')" class="mt-2 mb-0"><router-link :to="{ name: 'number-ranges' }">{{ t('documentTypes.field.numbersLink') }}</router-link></p>
        </form>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" :disabled="saving" @click="open = false">{{ t('documentTypes.newDialog.cancel') }}</v-btn>
        <v-btn type="submit" form="new-document-type-form" color="primary" variant="flat" :loading="saving" :disabled="!complete">{{ t('documentTypes.newDialog.submit') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

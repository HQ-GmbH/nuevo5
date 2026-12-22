<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Fields of a form in the order of the shop: adding, changing, sorting and deleting. Every step is saved at once.
import { mdiDeleteOutline, mdiEyeOutline, mdiPencilOutline, mdiPlus } from '@mdi/js';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { ShopForm, ShopFormField } from '../../api/types/forms';
import SortableList from '../../components/SortableList.vue';
import TranslationButton from '../../components/TranslationButton.vue';
import { useConfirm } from '../../composables/confirm';
import { problemKey } from '../../composables/useSave';
import { focusAfterRemoval, returnFocus } from '../../focus';
import { useSessionStore } from '../../stores/session';
import FieldDialog from './FieldDialog.vue';
import { FIELD_TYPES, fieldTitle, inputNames, placeholder, usesField } from './forms';

const props = defineProps<{
  form: ShopForm;
  /** Subject and text of the mail as they are in the form */
  mail: readonly string[];
  readonly: boolean;
}>();
const emit = defineEmits<{
  /** New state of the form; $names: names that were changed in the mail as well */
  changed: [answer: ShopForm, names: Record<string, string>];
  /** The fields were changed by someone else */
  reload: [];
  translated: [];
}>();
const { t } = useI18n();
const session = useSessionStore();
const ask = useConfirm();

const fields = ref<ShopFormField[]>([...props.form.fields]);
watch(() => props.form.fields, (value) => { fields.value = [...value]; });
/** undefined: no dialog, null: a new field */
const opened = ref<ShopFormField | null | undefined>(undefined);
returnFocus(computed(() => opened.value !== undefined));
const card = ref<{ $el: HTMLElement } | null>(null);
const busy = ref(false);
const problem = ref<string | null>(null);

const hasEmail = computed(() => fields.value.some((field) => field.type === 'email'));
const typeTitle = (type: string): string => ((FIELD_TYPES as readonly string[]).includes(type) ? t(`forms.type.${type}`) : t('forms.type.unknown', { type }));

async function run(step: () => Promise<void>): Promise<void> {
  busy.value = true;
  problem.value = null;
  try {
    await step();
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    fields.value = [...props.form.fields];
    if (error.problem.code === 'fields_changed') {
      emit('reload');
    }
    problem.value = t(error.problem.code === 'fields_changed' ? 'forms.error.fieldsChanged' : problemKey(error.problem));
  } finally {
    busy.value = false;
  }
}

/** Newest order that is not sent yet */
let nextOrder: number[] | null = null;
let sorting = false;
/** The list stays usable while saving, or the arrow would lose the focus after every step. */
async function sort(keys: Array<number | string>): Promise<void> {
  nextOrder = keys.map(Number);
  if (sorting) {
    return;
  }
  sorting = true;
  await run(async () => {
    while (nextOrder !== null) {
      const ids: number[] = nextOrder;
      nextOrder = null;
      const answer = await session.api().put<ShopForm>(`/forms/${props.form.id}/fields/order`, { ids });
      // An older answer would undo the steps made meanwhile
      if (nextOrder === null) {
        emit('changed', answer, {});
      }
    }
  }).finally(() => {
    sorting = false;
    nextOrder = null;
  });
}

async function remove(field: ShopFormField): Promise<void> {
  const used = usesField(props.mail, field);
  const lastEmail = field.type === 'email' && fields.value.filter((item) => item.type === 'email').length === 1;
  if (!(await ask({
    title: t('forms.removeField.title', { name: fieldTitle(field) }),
    text: [
      t('forms.removeField.text'),
      ...(used ? [t('forms.removeField.used', { placeholders: inputNames(field).map(placeholder).join(' ') })] : []),
      ...(lastEmail ? [t('forms.removeField.email')] : []),
    ].join(' '),
    confirmLabel: t('forms.delete.action'),
    danger: true,
  }))) {
    return;
  }
  const index = fields.value.findIndex((item) => item.id === field.id);
  let removed = false;
  await run(async () => {
    await session.api().delete(`/forms/${props.form.id}/fields/${field.id}`);
    removed = true;
    emit('changed', await session.api().get<ShopForm>(`/forms/${props.form.id}`), {});
  });
  // Not before run() is done: until then the buttons are disabled
  if (removed) {
    await focusAfterRemoval(() => card.value?.$el ?? null, index);
  }
}

function saved(answer: ShopForm, names: Record<string, string>): void {
  opened.value = undefined;
  problem.value = null;
  emit('changed', answer, names);
}
function reload(): void {
  opened.value = undefined;
  emit('reload');
}
</script>

<template>
  <v-card ref="card" tag="section" class="mb-4">
    <v-card-title tag="h2" class="d-flex flex-wrap align-center ga-2">
      <span class="flex-grow-1">{{ t('forms.section.fields') }}</span>
      <v-btn v-if="!readonly" size="small" color="primary" variant="tonal" :prepend-icon="mdiPlus" @click="opened = null">{{ t('forms.addField') }}</v-btn>
    </v-card-title>
    <v-card-text>
      <p class="mb-3">{{ t(readonly ? 'forms.fieldsReadOnly' : 'forms.fieldsIntro') }}</p>
      <v-alert v-if="problem" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ problem }}</v-alert>
      <p v-if="fields.length === 0" class="mb-0">{{ t('forms.noFields') }}</p>
      <v-alert v-else-if="!hasEmail" type="warning" variant="tonal" density="compact" class="mb-3">{{ t('forms.noEmailField') }}</v-alert>
      <SortableList v-model:items="fields" item-key="id" :item-label="fieldTitle" :label="t('forms.section.fields')" :disabled="readonly" @reorder="sort">
        <template #item="{ item }">
          <strong>{{ fieldTitle(item) }}</strong>
          <v-chip v-if="item.required" size="x-small" class="ms-2">{{ t('forms.fieldEdit.required') }}</v-chip>
          <div class="text-body-2 text-medium-emphasis">{{ typeTitle(item.type) }} · <code>{{ inputNames(item).map(placeholder).join(' ') }}</code></div>
        </template>
        <template #actions="{ item }">
          <TranslationButton type="form-field" :record-id="item.id" :label="fieldTitle(item)" @saved="emit('translated')" />
          <v-btn v-if="readonly" :icon="mdiEyeOutline" size="x-small" variant="text" :aria-label="t('forms.viewField', { name: fieldTitle(item) })" :title="t('forms.viewField', { name: fieldTitle(item) })" @click="opened = item" />
          <template v-else>
            <v-btn :icon="mdiPencilOutline" size="x-small" variant="text" :aria-label="t('forms.editField', { name: fieldTitle(item) })" :title="t('forms.editField', { name: fieldTitle(item) })" @click="opened = item" />
            <v-btn data-action="remove" :icon="mdiDeleteOutline" size="x-small" variant="text" :disabled="busy" :aria-label="t('forms.deleteField', { name: fieldTitle(item) })" :title="t('forms.deleteField', { name: fieldTitle(item) })" @click="remove(item)" />
          </template>
        </template>
      </SortableList>
    </v-card-text>
    <FieldDialog v-if="opened !== undefined" :form-id="form.id" :field="opened" :fields="fields" :mail="mail" :readonly="readonly" @saved="saved" @reload="reload" @close="opened = undefined" />
  </v-card>
</template>

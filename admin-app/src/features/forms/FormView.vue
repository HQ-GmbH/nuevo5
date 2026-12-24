<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One form of the shop (docs/backend/forms.md). Fields are saved at once in their dialog, everything else with "save";
// input that is not saved yet stays when a field changes.
import { mdiContentCopy, mdiDeleteOutline, mdiOpenInNew } from '@mdi/js';
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { Usage, UsagePreview } from '../../api/types/common';
import type { ShopForm, ShopFormMailProblem, ShopFormPreview } from '../../api/types/forms';
import AttributeForm from '../../components/AttributeForm.vue';
import PageHeader from '../../components/PageHeader.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import ShopSelect from '../../components/ShopSelect.vue';
import TranslationButton from '../../components/TranslationButton.vue';
import { useConfirm } from '../../composables/confirm';
import { useDelete } from '../../composables/useDelete';
import { problemKey, useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';
import { realUsages } from '../../usages';
import FormFields from './FormFields.vue';
import FormMail from './FormMail.vue';
import FormPreview from './FormPreview.vue';
import { copyName, type FormBody, formBody, type FormEdit, formLink, formState, LIMITS, mergeEdit, previewValues, renamedMail } from './forms';

const HtmlEditor = defineAsyncComponent(() => import('../../components/HtmlEditor.vue'));
const TABLE = 's_cms_support_attributes';

const props = defineProps<{ id: string }>();
const { t, te } = useI18n();
const router = useRouter();
const session = useSessionStore();
const noteMissing = useMissingRecord();
const ask = useConfirm();

const data = ref<ShopForm | null>(null);
const edit = ref<FormEdit>(formState(null));
const stored = ref<FormEdit>(formState(null));
const usages = ref<Usage[]>([]);
const loading = ref(false);
const loadError = ref<string | null>(null);
const removed = ref(false);
const copying = ref(false);
/** Counts what the preview has to show anew */
const version = ref(0);

const readonly = computed(() => !session.can('form', 'createupdate'));
const body = computed(() => formBody(stored.value, edit.value));
const dirty = computed(() => Object.keys(body.value).length > 0);
useUnsavedChanges(() => dirty.value && !removed.value);
const translation = computed(() => ({ type: 'form', recordId: data.value?.id ?? 0 }));
const mail = computed(() => [edit.value.emailSubject ?? '', edit.value.emailTemplate ?? '']);

const problems = ref<ShopFormMailProblem[]>([]);
/** The preview checks the unsaved mail too; mistakes in the translation of another shop do not belong to this form. */
function rendered(preview: ShopFormPreview): void {
  if (!preview.translated.some((name) => ['emailSubject', 'emailTemplate', 'fields'].includes(name))) {
    problems.value = preview.mail.problems;
  }
}

function apply(answer: ShopForm): void {
  data.value = answer;
  edit.value = formState(answer);
  stored.value = formState(answer);
  problems.value = answer.mailProblems;
  version.value++;
}

const { saving, conflict, errors, message, save, fieldErrors, clear } = useSave<FormBody, ShopForm>({
  path: () => `/forms/${props.id}`,
  changed: () => data.value?.changed ?? null,
  done: apply,
});
const attributeErrors = computed(() => Object.fromEntries(errors.value.filter((error) => error.field.startsWith('attributes.')).map((error) => [error.field.slice('attributes.'.length), error.code])));

function fieldTexts(field: string): string[] {
  const code = errors.value.find((error) => error.field === field)?.code ?? '';
  const key = `forms.error.${field}_${code}`;

  return te(key) ? [t(key)] : fieldErrors(field);
}

/** Answer to a change of the fields */
function fieldsChanged(answer: ShopForm, names: Record<string, string>): void {
  const next = formState(answer);
  const expected = renamedMail(stored.value, names);
  // Someone else changed the form while there is unsaved input: "save" asks then, because "changed" stays the old one
  const foreign = dirty.value && Object.keys(formBody(expected, next)).length > 0;
  if (foreign) {
    edit.value = mergeEdit(stored.value, edit.value, expected, names);
    stored.value = expected;
    data.value = { ...answer, changed: data.value?.changed ?? '' };
  } else {
    edit.value = mergeEdit(stored.value, edit.value, next, names);
    stored.value = next;
    data.value = answer;
  }
  version.value++;
}

/** Someone else changed the fields: shows them without losing the own input. */
async function refresh(): Promise<void> {
  try {
    fieldsChanged(await session.api().get<ShopForm>(`/forms/${props.id}`), {});
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    loadError.value = t(problemKey(error.problem));
  }
}

/** Links to an inactive form lead nowhere. */
async function submit(force = false): Promise<void> {
  if (body.value.active === false && usages.value.length > 0 && !(await ask({
    title: t('forms.deactivate.title', { name: stored.value.name }),
    text: t('forms.deactivate.text'),
    confirmLabel: t('forms.deactivate.confirm'),
    usages: usages.value,
  }))) {
    return;
  }
  await save(body.value, force);
}

async function copy(): Promise<void> {
  if (data.value === null) {
    return;
  }
  copying.value = true;
  loadError.value = null;
  try {
    const created = await session.api().post<ShopForm>(`/forms/${data.value.id}/duplicate`, { name: copyName(t('forms.copyOf', { name: data.value.name })) });
    await router.push({ name: 'form', params: { id: String(created.id) } });
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    loadError.value = t(problemKey(error.problem));
  } finally {
    copying.value = false;
  }
}

const copied = ref(false);
async function copyLink(): Promise<void> {
  await navigator.clipboard.writeText(formLink(Number(props.id))).then(() => { copied.value = true; }, () => undefined);
}

async function loadUsages(id: number): Promise<void> {
  try {
    const answer = await session.api().get<UsagePreview>(`/usages/form?${new URLSearchParams({ 'ids[]': String(id) })}`);
    if (data.value?.id === id) {
      usages.value = realUsages(answer.data.find((item) => item.id === id)?.usages ?? []);
    }
  } catch {
    // only a hint: deleting checks again on the server
  }
}

async function load(): Promise<void> {
  const { id } = props;
  loadError.value = null;
  clear();
  usages.value = [];
  copied.value = false;
  loading.value = true;
  try {
    const answer = await session.api().get<ShopForm>(`/forms/${id}`);
    if (id !== props.id) {
      return;
    }
    apply(answer);
    void loadUsages(answer.id);
  } catch (error) {
    noteMissing(error);
    if (!(error instanceof ApiError)) {
      throw error;
    }
    data.value = null;
    loadError.value = t(problemKey(error.problem));
  } finally {
    loading.value = false;
  }
}
watch(() => props.id, () => {
  data.value = null;
  void load();
}, { immediate: true });

const { remove, busy, error: deleteError } = useDelete({
  type: 'form',
  path: (id) => `/forms/${id}`,
  text: () => t('forms.delete.text'),
  done: () => {
    removed.value = true;
    void router.push({ name: 'forms' });
  },
});
</script>

<template>
  <PageHeader :title="data?.name ?? t('forms.title')">
    <template #actions>
      <v-btn variant="text" :to="{ name: 'forms' }">{{ t('forms.back') }}</v-btn>
      <TranslationButton type="form" :record-id="data?.id ?? null" @saved="version++" />
      <v-btn v-if="data && !readonly" variant="text" :prepend-icon="mdiContentCopy" :loading="copying" @click="copy">{{ t('forms.copy') }}</v-btn>
      <v-btn v-if="data && session.can('form', 'delete')" variant="text" color="error" :prepend-icon="mdiDeleteOutline" :loading="busy" @click="remove(data.id, data.name)">{{ t('forms.delete.action') }}</v-btn>
      <v-btn v-if="!readonly" color="primary" variant="flat" :loading="saving" :disabled="!dirty || loading || data === null" @click="submit()">{{ t('forms.save') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-if="loadError" type="warning" variant="tonal" class="mb-4" role="alert">{{ loadError }}</v-alert>
  <v-alert v-if="deleteError" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ deleteError }}</v-alert>
  <SaveMessages :message="message" :conflict="conflict" @reload="load" @force="submit(true)" />
  <v-progress-linear v-if="loading" indeterminate :aria-label="t('forms.title')" />

  <v-form v-if="data" :readonly="readonly" @submit.prevent>
    <v-alert v-if="readonly" type="info" variant="tonal" density="compact" class="mb-4">{{ t('forms.readOnly') }}</v-alert>
    <v-alert v-if="!data.active" type="info" variant="tonal" class="mb-4">{{ t('forms.inactiveHint') }}</v-alert>
    <v-alert v-if="usages.length > 0" type="info" variant="tonal" class="mb-4">
      <p class="mb-1">{{ t('forms.used') }}</p>
      <ul class="plain-list">
        <li v-for="usage in usages" :key="usage.type">
          {{ t('usage.count', { type: usage.label ?? (te(`usage.type.${usage.type}`) ? t(`usage.type.${usage.type}`) : usage.type), count: usage.count }) }}<template v-if="usage.examples.length > 0"> ({{ usage.examples.map((example) => example.label).join(', ') }})</template>
        </li>
      </ul>
    </v-alert>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('forms.section.general') }}</v-card-title>
      <v-card-text>
        <v-text-field v-model="edit.name" :label="t('forms.field.name')" :hint="t('forms.field.nameHint')" persistent-hint required aria-required="true" :maxlength="LIMITS.name" class="mb-3" :error-messages="fieldTexts('name')" />
        <v-switch v-model="edit.active" color="primary" :label="t('forms.field.active')" :hint="t('forms.field.activeHint')" persistent-hint class="mb-4" :error-messages="fieldTexts('active')" />
        <ShopSelect v-model="edit.shopIds" multiple :label="t('forms.field.shops')" :hint="t(edit.shopIds.length === 0 ? 'forms.field.shopsHintAll' : 'forms.field.shopsHint')" :readonly="readonly" :error-messages="fieldTexts('shopIds')" />
        <h3 class="mt-4 mb-1">{{ t('forms.link.title') }}</h3>
        <ul v-if="data.addresses.length > 0" class="plain-list mb-2">
          <li v-for="address in data.addresses" :key="address.shopId">
            <a :href="address.url" target="_blank" rel="noopener noreferrer">{{ t('forms.link.open', { shop: address.shop }) }}<v-icon :icon="mdiOpenInNew" size="14" class="ms-1" aria-hidden="true" /><span class="d-sr-only">{{ t('forms.link.newWindow') }}</span></a>
          </li>
        </ul>
        <p class="mb-2">{{ t('forms.link.text') }}</p>
        <div class="d-flex flex-wrap align-center ga-2">
          <code class="form-link">{{ formLink(data.id) }}</code>
          <v-btn size="small" variant="tonal" :prepend-icon="mdiContentCopy" @click="copyLink">{{ t(copied ? 'forms.link.copied' : 'forms.link.copy') }}</v-btn>
        </div>
      </v-card-text>
    </v-card>

    <FormFields :form="data" :mail="mail" :readonly="readonly" @changed="fieldsChanged" @reload="refresh" @translated="version++" />

    <FormMail v-model:edit="edit" :fields="data.fields" :problems="problems" :readonly="readonly" :field-texts="fieldTexts" />

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('forms.section.texts') }}</v-card-title>
      <v-card-text>
        <HtmlEditor v-model="edit.text" :label="t('forms.field.text')" :hint="t('forms.field.textHint')" :disabled="readonly" :error-messages="fieldTexts('text')" class="mb-4" />
        <HtmlEditor v-model="edit.text2" :label="t('forms.field.text2')" :hint="t('forms.field.text2Hint')" :disabled="readonly" :error-messages="fieldTexts('text2')" />
      </v-card-text>
    </v-card>
  </v-form>

  <!-- not part of a form: without the right to change it, the shop of the preview can still be chosen -->
  <FormPreview v-if="data" :form-id="data.id" :values="previewValues(edit)" :version="version" @rendered="rendered" />

  <v-form v-if="data" :readonly="readonly" @submit.prevent>
    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('forms.section.seo') }}</v-card-title>
      <v-card-text>
        <v-text-field v-model="edit.metaTitle" :label="t('forms.field.metaTitle')" :hint="t('forms.field.metaTitleHint')" persistent-hint counter :maxlength="LIMITS.metaTitle" class="mb-3" :error-messages="fieldTexts('metaTitle')" />
        <v-textarea v-model="edit.metaDescription" :label="t('forms.field.metaDescription')" :hint="t('forms.field.metaDescriptionHint')" persistent-hint counter rows="3" auto-grow :maxlength="LIMITS.metaDescription" class="mb-3" :error-messages="fieldTexts('metaDescription')" />
        <v-textarea v-model="edit.metaKeywords" :label="t('forms.field.metaKeywords')" :hint="t('forms.field.metaKeywordsHint')" persistent-hint rows="2" auto-grow :maxlength="LIMITS.metaKeywords" :error-messages="fieldTexts('metaKeywords')" />
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('forms.section.attributes') }}</v-card-title>
      <v-card-text>
        <AttributeForm v-model="edit.attributes" :table="TABLE" :errors="attributeErrors" :translation="translation" :readonly="readonly" />
      </v-card-text>
    </v-card>
  </v-form>
</template>

<style scoped>
.plain-list {
  padding-inline-start: 1.25rem;
}
.form-link {
  overflow-wrap: anywhere;
}
</style>

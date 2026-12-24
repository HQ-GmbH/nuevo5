<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One mail template: sender and subject, the preview first and the source code as second tab, attachments, free text
// fields, translation, test mail (docs/backend/mail-templates.md).
import { mdiContentCopy, mdiDeleteOutline, mdiEmailFastOutline } from '@mdi/js';
import { computed, nextTick, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError, type TemplateError } from '../../api/client';
import type { MailTemplate, MailTemplatePreview as Preview, MailTemplateVariable } from '../../api/types/mail-templates';
import type { CodeVariable } from '../../code';
import AttributeForm from '../../components/AttributeForm.vue';
import CodeField from '../../components/CodeField.vue';
import PageHeader from '../../components/PageHeader.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import TranslationButton from '../../components/TranslationButton.vue';
import { useConfirm } from '../../composables/confirm';
import { useDelete } from '../../composables/useDelete';
import { problemKey, useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';
import MailTemplateAttachments from './MailTemplateAttachments.vue';
import MailTemplatePreview from './MailTemplatePreview.vue';
import { codeVariables, hasVariables, LIMITS, type MailTemplateBody, type MailTemplateEdit, previewValues, templateBody, templateState } from './mailTemplates';
import TestMailDialog from './TestMailDialog.vue';
import { useTemplateNames } from './useTemplateNames';

const TABS = ['preview', 'source'] as const;

const props = defineProps<{ id: string }>();
const { t } = useI18n();
const router = useRouter();
const session = useSessionStore();
const noteMissing = useMissingRecord();
const ask = useConfirm();
const names = useTemplateNames();

const data = ref<MailTemplate | null>(null);
const edit = ref<MailTemplateEdit>(templateState(null));
const stored = ref<MailTemplateEdit>(templateState(null));
const loading = ref(false);
const loadError = ref<string | null>(null);
const actionError = ref<string | null>(null);
const variables = ref<MailTemplateVariable[]>([]);
const preview = ref<Preview | null>(null);
/** Counts what changes the preview besides the form: saving and translations */
const version = ref(0);
const shopId = ref<number | null>(null);
const tab = ref<(typeof TABS)[number]>('preview');
const source = ref<'contentHtml' | 'content'>('contentHtml');
const testing = ref(false);

const templateId = computed(() => Number(props.id));
const readonly = computed(() => !session.can('mail', 'update'));
const body = computed<MailTemplateBody>(() => templateBody(stored.value, edit.value));
const dirty = computed(() => Object.keys(body.value).length > 0);
const values = computed(() => previewValues(body.value));
const title = computed(() => (data.value ? names(data.value) : null));
const classicModule = computed(() => findMenuItemByController(session.menu, 'Mail'));
const translation = computed(() => ({ type: 'mail-template', recordId: data.value?.id ?? 0 }));
const insertable = computed<CodeVariable[]>(() => codeVariables(
  variables.value,
  (group) => (group === 'shop' ? t('mailTemplates.variables.shop') : group),
  (path) => t('mailTemplates.variables.list', { path: path.replace(/\[\]/g, '') }),
));

function apply(answer: MailTemplate): void {
  data.value = answer;
  edit.value = templateState(answer);
  stored.value = templateState(answer);
  version.value += 1;
}

const templateErrors = ref<TemplateError[]>([]);
const { saving, conflict, errors, message, save, fieldErrors, clear } = useSave<MailTemplateBody, MailTemplate>({
  path: () => `/mail-templates/${props.id}`,
  changed: () => data.value?.changed ?? null,
  done: apply,
  problemKey: (problem) => {
    if (problem.code !== 'template_error') {
      return null;
    }
    templateErrors.value = problem.templateErrors ?? [];

    return 'mailTemplates.error.notSaved';
  },
});

async function store(force = false): Promise<void> {
  templateErrors.value = [];
  if (await save(body.value, force) || templateErrors.value.length === 0) {
    return;
  }
  const [first] = templateErrors.value;
  const place = first && first.field !== '' ? `${t(`mailTemplates.field.${first.field}`)}${first.line !== null ? `, ${t('mailTemplates.error.line', { line: first.line })}` : ''}: ${first.message}` : '';
  if (await ask({ title: t('mailTemplates.error.saveTitle'), text: `${t('mailTemplates.error.saveText')} ${place}`.trim(), confirmLabel: t('mailTemplates.error.saveAnyway'), danger: true })) {
    await save({ ...body.value, ignoreTemplateErrors: true }, force);
  }
}

const removed = ref(false);
useUnsavedChanges(() => dirty.value && !removed.value);

const attributeErrors = computed(() => Object.fromEntries(errors.value.filter((error) => error.field.startsWith('attributes.')).map((error) => [error.field.slice('attributes.'.length), error.code])));

function errorsOf(field: string): string[] {
  const code = errors.value.find((error) => error.field === field)?.code;
  if (code === 'taken' || code === 'characters') {
    return [t(`mailTemplates.field.${code}`)];
  }
  if (code === 'invalid') {
    return [t(field === 'fromMail' ? 'mailTemplates.field.address' : 'mailTemplates.field.lineBreak')];
  }

  return fieldErrors(field);
}

/** With variables the field looks cryptic, so the hint says what recipients see. */
function hintOf(field: 'subject' | 'fromMail' | 'fromName', fallback = ''): string {
  const value = preview.value?.[field] ?? '';

  return value !== '' && hasVariables(edit.value[field]) ? t('mailTemplates.field.resolved', { value }) : fallback;
}

async function load(): Promise<void> {
  const { id } = props;
  loadError.value = null;
  actionError.value = null;
  clear();
  loading.value = true;
  try {
    const [answer, list] = await Promise.all([
      session.api().get<MailTemplate>(`/mail-templates/${id}`),
      session.api().get<{ data: MailTemplateVariable[] }>(`/mail-templates/${id}/variables`),
    ]);
    if (id === props.id) {
      apply(answer);
      variables.value = list.data;
      source.value = answer.isHtml ? 'contentHtml' : 'content';
    }
  } catch (error) {
    noteMissing(error);
    if (!(error instanceof ApiError)) {
      throw error;
    }
    loadError.value = t(problemKey(error.problem));
  } finally {
    loading.value = false;
  }
}
watch(() => props.id, () => {
  data.value = null;
  preview.value = null;
  tab.value = 'preview';
  void load();
}, { immediate: true });

const code = { contentHtml: ref<InstanceType<typeof CodeField> | null>(null), content: ref<InstanceType<typeof CodeField> | null>(null) };
const { contentHtml: htmlField, content: textField } = code;
const subjectField = ref<{ focus: () => void } | null>(null);
const fromMailField = ref<{ focus: () => void } | null>(null);
const fromNameField = ref<{ focus: () => void } | null>(null);

/** Goes to the place of a mistake. */
async function show(error: TemplateError): Promise<void> {
  if (error.field === 'content' || error.field === 'contentHtml') {
    tab.value = 'source';
    source.value = error.field;
    await nextTick();
    code[error.field].value?.goToLine(error.line ?? 1);
  } else {
    ({ subject: subjectField, fromMail: fromMailField, fromName: fromNameField })[error.field]?.value?.focus();
  }
}

/** Texts of a translation are not checked when they are saved; the preview of the shop shows mistakes. */
function showTranslation(shop: number): void {
  shopId.value = shop;
  version.value += 1;
}

async function discard(): Promise<void> {
  if (await ask({ title: t('mailTemplates.discard.title'), text: t('mailTemplates.discard.text'), confirmLabel: t('mailTemplates.discard.confirm'), danger: true })) {
    edit.value = templateState(data.value);
    clear();
  }
}

const duplicating = ref(false);
async function duplicate(): Promise<void> {
  duplicating.value = true;
  actionError.value = null;
  try {
    const copy = await session.api().post<MailTemplate>(`/mail-templates/${props.id}/duplicate`, {});
    await router.push({ name: 'mail-template', params: { id: String(copy.id) } });
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    actionError.value = t(problemKey(error.problem));
  } finally {
    duplicating.value = false;
  }
}

const { remove, busy, error: deleteError } = useDelete({
  type: 'mail-template',
  path: (id) => `/mail-templates/${id}`,
  text: () => t('mailTemplates.deleteConfirm.text'),
  done: () => {
    removed.value = true;
    void router.push({ name: 'mail-templates' });
  },
});
</script>

<template>
  <PageHeader
    :title="title?.title ?? t('mailTemplates.title')"
    :subtitle="title?.text || undefined"
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
  >
    <template #actions>
      <v-btn variant="text" :to="{ name: 'mail-templates' }">{{ t('mailTemplates.backToList') }}</v-btn>
      <template v-if="data">
        <TranslationButton type="mail-template" :record-id="data.id" @saved="showTranslation($event.shopId)" />
        <v-btn v-if="session.can('mail', 'create')" variant="text" :prepend-icon="mdiContentCopy" :loading="duplicating" :disabled="dirty" :title="t('mailTemplates.duplicateHint')" @click="duplicate">{{ t('mailTemplates.duplicate') }}</v-btn>
        <v-btn v-if="data.deletable && session.can('mail', 'delete')" variant="text" color="error" :prepend-icon="mdiDeleteOutline" :loading="busy" @click="remove(data.id, data.name)">{{ t('mailTemplates.delete') }}</v-btn>
        <v-btn v-if="!readonly" variant="tonal" :prepend-icon="mdiEmailFastOutline" @click="testing = true">{{ t('mailTemplates.testMail.open') }}</v-btn>
        <v-btn v-if="!readonly" variant="text" :disabled="!dirty || saving" @click="discard">{{ t('mailTemplates.discard.open') }}</v-btn>
        <v-btn v-if="!readonly" color="primary" variant="flat" :loading="saving" :disabled="!dirty" @click="store()">{{ t('mailTemplates.save') }}</v-btn>
      </template>
    </template>
  </PageHeader>

  <v-alert v-if="loadError" type="warning" variant="tonal" class="mb-4" role="alert">{{ loadError }}</v-alert>
  <v-alert v-if="actionError || deleteError" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ actionError ?? deleteError }}</v-alert>
  <SaveMessages :message="message" :conflict="conflict" @reload="load" @force="store(true)" />
  <v-progress-linear v-if="loading" indeterminate :aria-label="t('mailTemplates.title')" />

  <v-form v-if="data" :readonly="readonly" @submit.prevent>
    <v-alert v-if="readonly" type="info" variant="tonal" density="compact" class="mb-4">{{ t('mailTemplates.readOnly') }}</v-alert>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('mailTemplates.section.head') }}</v-card-title>
      <v-card-text>
        <v-text-field v-if="data.nameEditable" v-model="edit.name" required aria-required="true" :label="t('mailTemplates.field.name')" :hint="t('mailTemplates.field.nameHint')" persistent-hint :maxlength="LIMITS.short" class="mb-3" :error-messages="errorsOf('name')" />
        <v-text-field ref="subjectField" v-model="edit.subject" required aria-required="true" :label="t('mailTemplates.field.subject')" :hint="hintOf('subject')" persistent-hint :maxlength="LIMITS.short" class="mb-3" :error-messages="errorsOf('subject')" />
        <v-row>
          <v-col cols="12" md="6">
            <v-text-field ref="fromNameField" v-model="edit.fromName" :label="t('mailTemplates.field.fromName')" :hint="hintOf('fromName', t('mailTemplates.field.fromNameHint'))" persistent-hint :maxlength="LIMITS.short" :error-messages="errorsOf('fromName')" />
          </v-col>
          <v-col cols="12" md="6">
            <v-text-field ref="fromMailField" v-model="edit.fromMail" :label="t('mailTemplates.field.fromMail')" :hint="hintOf('fromMail', t('mailTemplates.field.fromMailHint'))" persistent-hint :maxlength="LIMITS.short" :error-messages="errorsOf('fromMail')" />
          </v-col>
        </v-row>
        <v-switch v-model="edit.isHtml" color="primary" :label="t('mailTemplates.field.isHtml')" :hint="t('mailTemplates.field.isHtmlHint')" persistent-hint class="mt-2" />
        <p v-if="!data.nameEditable" class="text-body-2 text-medium-emphasis mt-3">{{ t('mailTemplates.technicalName', { name: data.name }) }}</p>
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('mailTemplates.section.text') }}</v-card-title>
      <v-card-text>
        <v-tabs v-model="tab" class="mb-4" :aria-label="t('mailTemplates.section.text')">
          <v-tab v-for="name in TABS" :id="`mail-tab-${name}`" :key="name" :value="name" :aria-controls="`mail-panel-${name}`">{{ t(`mailTemplates.tab.${name}`) }}</v-tab>
        </v-tabs>
        <!-- Both stay in the page: the preview follows the input, and the source keeps its position -->
        <div v-show="tab === 'preview'" id="mail-panel-preview" role="tabpanel" aria-labelledby="mail-tab-preview">
          <MailTemplatePreview v-model:shop-id="shopId" :template-id="data.id" :values="values" :version="version" @show="show" @rendered="preview = $event" />
        </div>
        <div v-show="tab === 'source'" id="mail-panel-source" role="tabpanel" aria-labelledby="mail-tab-source">
          <v-btn-toggle v-model="source" mandatory density="compact" variant="outlined" class="mb-3" :aria-label="t('mailTemplates.version.label')">
            <v-btn value="contentHtml">{{ t('mailTemplates.version.html') }}</v-btn>
            <v-btn value="content">{{ t('mailTemplates.version.text') }}</v-btn>
          </v-btn-toggle>
          <CodeField v-show="source === 'contentHtml'" ref="htmlField" v-model="edit.contentHtml" :label="t('mailTemplates.field.contentHtml')" :hint="t('mailTemplates.field.contentHtmlHint')" :readonly="readonly" :rows="26" :maxlength="LIMITS.text" :variables="insertable" :error-messages="errorsOf('contentHtml')" />
          <CodeField v-show="source === 'content'" ref="textField" v-model="edit.content" :label="t('mailTemplates.field.content')" :hint="t('mailTemplates.field.contentHint')" :readonly="readonly" :rows="26" :maxlength="LIMITS.text" :variables="insertable" :error-messages="errorsOf('content')" />
        </div>
        <v-alert v-if="tab === 'preview' && [...errorsOf('contentHtml'), ...errorsOf('content')].length > 0" type="error" variant="tonal" density="compact" class="mt-3" role="alert">
          {{ errorsOf('contentHtml').length > 0 ? `${t('mailTemplates.field.contentHtml')}: ${errorsOf('contentHtml')[0]}` : `${t('mailTemplates.field.content')}: ${errorsOf('content')[0]}` }}
        </v-alert>
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('mailTemplates.section.attachments') }}</v-card-title>
      <v-card-text>
        <MailTemplateAttachments :template-id="data.id" :readonly="readonly" />
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('mailTemplates.section.attributes') }}</v-card-title>
      <v-card-text>
        <AttributeForm v-model="edit.attributes" table="s_core_config_mails_attributes" :errors="attributeErrors" :translation="translation" :readonly="readonly" />
      </v-card-text>
    </v-card>
  </v-form>

  <TestMailDialog v-if="data && !readonly" v-model:open="testing" :template-id="templateId" :shop-id="shopId" :values="values" />
</template>

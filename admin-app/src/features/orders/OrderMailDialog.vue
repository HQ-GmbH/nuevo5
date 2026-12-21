<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Mail for an order (C3b3): the mail window of the Ext JS order module, opened after a status change with the
// draft of the status mail, or from the order page with a template of choice. Recipient and sender come from
// the template; subject, text and HTML can be changed, documents of the order are attached by choice. From the
// document list (C3b6) it opens with the document attached and the template of its document type.
import { mdiClose, mdiCodeTags } from '@mdi/js';
import { computed, ref, watch } from 'vue';
import { useDisplay } from 'vuetify';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { OrderDocument, OrderMailDraft } from '../../api/types/orders';
import { errorsByField } from '../../forms';
import { mailBody, mailPreviewDocument } from './orders';
import { useSessionStore } from '../../stores/session';

const props = defineProps<{
  orderId: number;
  /** Draft from PUT /orders/{id}/status; without it the first template of the list is loaded. */
  draft?: OrderMailDraft | null;
  /** Shown above the form, e.g. that the status was saved. */
  notice?: string;
  /** Documents attached from the start, e.g. when a document is sent from the document list (C3b6). */
  attach?: number[];
  /** Template to start with instead of the first of the list, if the shop has it. */
  template?: string | null;
}>();
const open = defineModel<boolean>({ required: true });
const emit = defineEmits<{ sent: [] }>();
const { t, te, locale } = useI18n();
const session = useSessionStore();
const { smAndDown } = useDisplay();

const templates = ref<Array<{ name: string; label: string }>>([]);
const documents = ref<OrderDocument[]>([]);
const mail = ref<OrderMailDraft | null>(null);
const attachments = ref<number[]>([]);
const tab = ref<'html' | 'text'>('html');
// The HTML version opens as rendered preview; the source only for those who switch to editing it
const editSource = ref(false);
const loading = ref(false);
const sending = ref(false);
const errors = ref<Record<string, string>>({});
const message = ref<string | null>(null);

// Shown in a sandbox without any permission (no scripts, no forms, own origin), see mailPreviewDocument
const previewDocument = computed(() => mailPreviewDocument(mail.value?.bodyHtml ?? ''));

/** Whether the template has an HTML version; only then the format can be chosen. */
const hasHtml = ref(false);
const templateItems = computed(() => {
  const items = [...templates.value];
  if (mail.value && !items.some((item) => item.name === mail.value?.template)) {
    items.unshift({ name: mail.value.template, label: mail.value.template });
  }
  return items;
});

function errorText(code: string | undefined): string[] {
  if (!code) {
    return [];
  }
  return [te(`orderMail.error.${code}`) ? t(`orderMail.error.${code}`) : t('form.error.invalid')];
}

function problemText(error: unknown): string {
  if (error instanceof ApiError && error.problem.status === 403) {
    return t('order.forbidden');
  }
  if (error instanceof ApiError && error.problem.status === 404) {
    return t('orderMail.noTemplate');
  }
  return error instanceof ApiError && error.problem.detail ? error.problem.detail : t('error.generic');
}

function use(draft: OrderMailDraft): void {
  mail.value = { ...draft };
  hasHtml.value = draft.bodyHtml !== '';
  tab.value = draft.isHtml ? 'html' : 'text';
  editSource.value = false;
  errors.value = {};
}

async function loadTemplate(name: string): Promise<void> {
  loading.value = true;
  message.value = null;
  try {
    use(await session.api().get<OrderMailDraft>(`/orders/${props.orderId}/mail?template=${encodeURIComponent(name)}`));
  } catch (error) {
    message.value = problemText(error);
  } finally {
    loading.value = false;
  }
}

async function start(): Promise<void> {
  mail.value = null;
  attachments.value = [...(props.attach ?? [])];
  message.value = null;
  errors.value = {};
  loading.value = true;
  const [list, docs] = await Promise.all([
    session.api().get<{ items: Array<{ name: string; label: string }> }>('/orders/mail-templates').catch(() => ({ items: [] })),
    session.api().get<{ items: OrderDocument[] }>(`/orders/${props.orderId}/documents`).catch(() => ({ items: [] })),
  ]);
  templates.value = list.items;
  documents.value = docs.items;
  loading.value = false;
  const first = (props.template ? list.items.find((item) => item.name === props.template) : undefined) ?? list.items[0];
  if (props.draft) {
    use(props.draft);
  } else if (first) {
    await loadTemplate(first.name);
  } else {
    message.value = t('orderMail.noTemplate');
  }
}

watch(open, (value) => {
  if (value) {
    void start();
  }
}, { immediate: true });

async function send(): Promise<void> {
  if (!mail.value) {
    return;
  }
  sending.value = true;
  message.value = null;
  errors.value = {};
  try {
    await session.api().post(`/orders/${props.orderId}/mail`, mailBody(mail.value, attachments.value));
    open.value = false;
    emit('sent');
  } catch (error) {
    if (error instanceof ApiError && error.problem.status === 422 && error.problem.errors) {
      errors.value = errorsByField(error.problem.errors);
      message.value = t('order.invalid');
    } else {
      message.value = problemText(error);
    }
  } finally {
    sending.value = false;
  }
}

function formatDate(value: string): string {
  const date = new Date(value.replace(' ', 'T'));
  return Number.isNaN(date.getTime()) ? value : new Intl.DateTimeFormat(locale.value, { dateStyle: 'medium' }).format(date);
}
</script>

<template>
  <v-dialog v-model="open" max-width="960" :fullscreen="smAndDown" scrollable>
    <v-card>
      <div class="mail-head">
        <div class="d-flex align-center ga-2">
          <h2 class="text-h6 flex-grow-1">{{ t('orderMail.title') }}</h2>
          <v-btn :icon="mdiClose" variant="text" size="small" :aria-label="t('orderMail.close')" :disabled="sending" @click="open = false" />
        </div>
        <v-alert v-if="notice" type="success" variant="tonal" density="compact" class="mt-2" role="status">{{ notice }}</v-alert>
        <v-alert v-if="message" type="warning" variant="tonal" density="compact" class="mt-2" role="alert">{{ message }}</v-alert>
      </div>
      <v-divider />
      <v-card-text class="pt-4">
        <v-progress-linear v-if="loading" indeterminate class="mb-4" />
        <template v-if="mail">
          <v-select
            :model-value="mail.template"
            :items="templateItems"
            item-title="label"
            item-value="name"
            :label="t('orderMail.template')"
            :hint="t('orderMail.templateHint')"
            persistent-hint
            :disabled="loading || sending"
            :error-messages="errorText(errors.template)"
            class="mb-2"
            @update:model-value="(name: string) => loadTemplate(name)"
          />
          <dl class="facts my-2">
            <dt>{{ t('orderMail.to') }}</dt>
            <dd class="break">{{ mail.to || '–' }}</dd>
            <dt>{{ t('orderMail.from') }}</dt>
            <dd class="break">{{ mail.from || '–' }}</dd>
          </dl>
          <v-text-field v-model="mail.subject" :label="t('orderMail.subject')" maxlength="255" :error-messages="errorText(errors.subject)" />
          <div v-if="hasHtml" class="d-flex flex-wrap align-center ga-2 mb-2">
            <v-tabs v-model="tab" density="compact" class="flex-grow-1">
              <v-tab value="html">{{ t('orderMail.html') }}</v-tab>
              <v-tab value="text">{{ t('orderMail.text') }}</v-tab>
            </v-tabs>
            <v-switch v-model="mail.isHtml" :label="t('orderMail.asHtml')" color="primary" density="compact" hide-details class="flex-grow-0" />
          </div>
          <template v-if="hasHtml && tab === 'html'">
            <iframe v-if="!editSource" sandbox="" :srcdoc="previewDocument" :title="t('orderMail.preview')" class="preview" />
            <v-textarea v-else v-model="mail.bodyHtml" :label="t('orderMail.htmlSource')" rows="14" class="source" :error-messages="errorText(errors.bodyHtml)" />
            <div class="d-flex flex-wrap align-center ga-2 mt-1">
              <p class="text-caption text-medium-emphasis flex-grow-1 ma-0">{{ editSource ? t('orderMail.sourceNote') : t('orderMail.previewNote') }}</p>
              <v-btn
                variant="text"
                size="small"
                :prepend-icon="mdiCodeTags"
                :aria-pressed="editSource"
                @click="editSource = !editSource"
              >
                {{ editSource ? t('orderMail.showPreview') : t('orderMail.editSource') }}
              </v-btn>
            </div>
            <p v-if="errors.bodyHtml && !editSource" class="text-error text-caption">{{ errorText(errors.bodyHtml)[0] }}</p>
          </template>
          <v-textarea
            v-else
            v-model="mail.bodyText"
            :label="hasHtml ? t('orderMail.text') : t('orderMail.body')"
            :hint="hasHtml ? t('orderMail.textHint') : undefined"
            :persistent-hint="hasHtml"
            rows="14"
            :error-messages="errorText(errors.bodyText)"
          />
          <fieldset class="mt-4">
            <legend class="text-subtitle-2">{{ t('orderMail.attachments') }}</legend>
            <p v-if="documents.length === 0" class="text-medium-emphasis">{{ t('orderMail.noDocuments') }}</p>
            <v-checkbox
              v-for="document in documents"
              :key="document.id"
              v-model="attachments"
              :value="document.id"
              :label="t('orderMail.document', { type: document.type.name, number: document.number, date: formatDate(document.date) })"
              density="compact"
              hide-details
            />
            <p v-if="errors.attachments" class="text-error text-caption">{{ errorText(errors.attachments)[0] }}</p>
          </fieldset>
        </template>
      </v-card-text>
      <v-divider />
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" :disabled="sending" @click="open = false">{{ t('orderMail.skip') }}</v-btn>
        <v-btn color="primary" variant="flat" :loading="sending" :disabled="!mail || loading" @click="send()">{{ t('orderMail.send') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.mail-head {
  padding: 12px 12px 12px 24px;
}
.mail-head h2 {
  margin: 0;
}
.facts {
  display: grid;
  gap: 4px 16px;
  grid-template-columns: max-content 1fr;
}
.facts dt {
  font-weight: 500;
}
.break {
  overflow-wrap: anywhere;
}
.preview {
  width: 100%;
  height: min(420px, 55vh);
  display: block;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 4px;
  background: #fff;
}
.source :deep(textarea) {
  font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
  font-size: 13px;
}
fieldset {
  border: 0;
  padding: 0;
}
</style>

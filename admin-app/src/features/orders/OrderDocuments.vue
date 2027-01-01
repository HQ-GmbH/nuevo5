<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Documents of an order on the order page (C3b6): the tab "Documents" of the order window of the Ext JS backend. List
// with open, download, send by mail and delete; form to create a document with the options there and a preview.
// Accounting documents (all but delivery notes) are kept: the API neither deletes them nor creates them again (GoBD).
import { mdiCashRefund, mdiDeleteOutline, mdiDownload, mdiEmailOutline, mdiFileEyeOutline, mdiOpenInNew } from '@mdi/js';
import { computed, inject, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { OrderDocument, OrderDocumentOptions } from '../../api/types/orders';
import { apiUrl, type AdminConfig } from '../../config';
import { formatDate, formatMoney } from '../customers/customers';
import { errorsByField } from '../../forms';
import {
  documentBody, documentCreateError, documentMailTemplate, documentPreviewQuery, emptyDocumentForm, localDate, refersToInvoice, type DocumentForm, type DocumentNumbers,
} from './orders';
import { useSessionStore } from '../../stores/session';
import OrderCorrectionDialog from './OrderCorrectionDialog.vue';
import OrderDocumentHistory from './OrderDocumentHistory.vue';
import OrderMailDialog from './OrderMailDialog.vue';

const props = defineProps<{ orderId: number; currency: string }>();
const emit = defineEmits<{ changed: [] }>();
const { t, te, locale } = useI18n();
const session = useSessionStore();
const config = inject<AdminConfig>('config')!;

const documents = ref<OrderDocument[]>([]);
const options = ref<OrderDocumentOptions | null>(null);
const templates = ref<Array<{ name: string }>>([]);
const form = ref<DocumentForm>(emptyDocumentForm(localDate()));
const errors = ref<Record<string, string>>({});
const loading = ref(false);
const creating = ref(false);
const message = ref<{ type: 'success' | 'warning' | 'info'; text: string } | null>(null);
const overwriteText = ref<string | null>(null);
const deleting = ref<OrderDocument | null>(null);
const deleteBusy = ref(false);
const mailOpen = ref(false);
const history = ref<InstanceType<typeof OrderDocumentHistory> | null>(null);
const mailDocument = ref<OrderDocument | null>(null);
const correcting = ref(false);
const canCorrect = computed(() => session.can('order', 'update') && documents.value.some((document) => document.type.key === 'invoice'));
/** The order has a cancellation or credit note: this form would create one over the whole invoice again. */
const corrected = computed(() => showsReference.value && documents.value.some((document) => refersToInvoice(document.type.key)));

const selectedType = computed(() => options.value?.types.find((type) => type.id === form.value.typeId) ?? null);
const vouchers = computed(() => (options.value?.vouchers ?? []).map((voucher) => ({
  ...voucher,
  title: `${voucher.description} (${voucher.code})`,
})));
const previewUrl = computed(() => (form.value.typeId === null ? '' : apiUrl(config, `/orders/${props.orderId}/documents/preview?${documentPreviewQuery(form.value, selectedType.value?.key ?? null)}`)));
// The own number of a document always comes from its number range when it is created (s_order_number), shown here
// only read. Credit notes and cancellations refer to an invoice of the order, chosen from a list.
const numbers = ref<DocumentNumbers | null>(null);
const showsReference = computed(() => refersToInvoice(selectedType.value?.key));
const invoiceChoices = computed(() => (numbers.value?.invoices ?? []).map((invoice) => ({
  value: invoice.number,
  title: `${invoice.number} · ${formatDate(invoice.date, locale.value)}`,
})));
const ownNumber = computed(() => numbers.value?.types.find((type) => type.id === form.value.typeId) ?? null);
const numberText = computed(() => {
  if (ownNumber.value === null) {
    return '';
  }
  return ownNumber.value.nextNumber ?? t('orderDocument.noNumber');
});
const numberHint = computed(() => {
  if (ownNumber.value === null) {
    return t('orderDocument.numberAuto');
  }
  if (ownNumber.value.kept) {
    return t('orderDocument.numberKept');
  }
  return ownNumber.value.nextNumber === null ? t('orderDocument.numberRangeMissing') : t('orderDocument.numberNext');
});
// Reference: the newest invoice of the order when a credit note or cancellation is chosen, nothing for other types
watch([showsReference, () => numbers.value?.invoices], ([shows]) => {
  const invoices = numbers.value?.invoices ?? [];
  if (!shows) {
    form.value.invoiceNumber = '';
  } else if (!invoices.some((invoice) => invoice.number === form.value.invoiceNumber)) {
    form.value.invoiceNumber = invoices[0]?.number ?? '';
  }
}, { immediate: true });

const headers = computed(() => [
  { key: 'date', title: t('orderList.documentDate'), sortable: false },
  { key: 'type', title: t('orderList.documentType'), sortable: false },
  { key: 'number', title: t('orderList.documentNumber'), sortable: false },
  { key: 'amount', title: t('orders.amount'), sortable: false, align: 'end' as const },
  { key: 'actions', title: t('orderDocument.actions'), sortable: false, align: 'end' as const },
]);

function fileUrl(document: OrderDocument, download = false): string {
  return apiUrl(config, `/orders/${props.orderId}/documents/${document.id}/file${download ? '?download=1' : ''}`);
}

function errorText(code: string | undefined): string[] {
  if (!code) {
    return [];
  }
  return [te(`orderDocument.error.${code}`) ? t(`orderDocument.error.${code}`) : t('form.error.invalid')];
}

/** Numbers of the form, only read; again after creating, as the next numbers change. */
async function loadNumbers(): Promise<void> {
  numbers.value = await session.api().get<DocumentNumbers>(`/orders/${props.orderId}/documents/numbers`).catch(() => null);
}

async function load(): Promise<void> {
  loading.value = true;
  void loadNumbers();
  try {
    documents.value = (await session.api().get<{ items: OrderDocument[] }>(`/orders/${props.orderId}/documents`)).items;
  } catch {
    message.value = { type: 'warning', text: t('orderList.detailFailed') };
  } finally {
    loading.value = false;
  }
}

onMounted(async () => {
  const [documentOptions, mailTemplates] = await Promise.all([
    session.api().get<OrderDocumentOptions>('/orders/document-options').catch(() => null),
    session.api().get<{ items: Array<{ name: string }> }>('/orders/mail-templates').catch(() => ({ items: [] })),
  ]);
  options.value = documentOptions;
  templates.value = mailTemplates.items;
  if (documentOptions && form.value.typeId === null) {
    form.value.typeId = documentOptions.types[0]?.id ?? null;
  }
});
watch(() => props.orderId, () => void load(), { immediate: true });

async function create(overwrite = false): Promise<void> {
  creating.value = true;
  message.value = null;
  errors.value = {};
  overwriteText.value = null;
  try {
    const result = await session.api().post<{ document: OrderDocument | null; items: OrderDocument[] }>(`/orders/${props.orderId}/documents`, documentBody(form.value, overwrite, selectedType.value?.key ?? null));
    documents.value = result.items;
    void loadNumbers();
    void history.value?.refresh();
    message.value = { type: 'success', text: t('orderDocument.created', { type: result.document?.type.name ?? '', number: result.document?.number ?? '' }) };
    emit('changed');
  } catch (error) {
    const problem = error instanceof ApiError ? error.problem : null;
    const failure = documentCreateError(problem, selectedType.value?.key ?? null);
    if (problem?.status === 422 && problem.errors) {
      errors.value = errorsByField(problem.errors);
    }
    if (failure.kind === 'confirm') {
      overwriteText.value = t(failure.key, failure.params);
    } else {
      message.value = { type: 'warning', text: t(failure.key, failure.params) };
    }
  } finally {
    creating.value = false;
  }
}

async function remove(): Promise<void> {
  const document = deleting.value;
  if (!document) {
    return;
  }
  deleteBusy.value = true;
  try {
    await session.api().delete(`/orders/${props.orderId}/documents/${document.id}`);
    message.value = { type: 'success', text: t('orderDocument.deleted', { number: document.number }) };
    await load();
    void history.value?.refresh();
    emit('changed');
  } catch (error) {
    const problem = error instanceof ApiError ? error.problem : null;
    const key = problem?.code === 'accounting_document' ? 'orderDocument.kept' : problem?.status === 403 ? 'order.forbidden' : 'orderDocument.deleteFailed';
    message.value = { type: 'warning', text: t(key) };
  } finally {
    deleteBusy.value = false;
    deleting.value = null;
  }
}

function correctionCreated(document: OrderDocument | null, items: OrderDocument[]): void {
  documents.value = items;
  void loadNumbers();
  void history.value?.refresh();
  message.value = { type: 'success', text: t('orderDocument.created', { type: document?.type.name ?? '', number: document?.number ?? '' }) };
  emit('changed');
}

/** What is left of an invoice, once a part of it was cancelled or credited. */
function openText(document: OrderDocument): string | null {
  if (document.openAmount === null || document.openAmount === document.amount) {
    return null;
  }

  return document.openAmount === 0 ? t('orderDocument.nothingOpen') : t('orderDocument.openAmount', { amount: formatMoney(document.openAmount, props.currency, locale.value) });
}

function sendByMail(document: OrderDocument): void {
  mailDocument.value = document;
  mailOpen.value = true;
}

function mailSent(): void {
  message.value = { type: 'success', text: t('orderMail.sent') };
  void history.value?.refresh();
}

defineExpose({ reload: load });
</script>

<template>
  <div :aria-busy="loading">
    <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="mb-2" role="status" closable @click:close="message = null">{{ message.text }}</v-alert>
    <v-data-table
      :headers="headers"
      :items="documents"
      :loading="loading"
      :no-data-text="t('orderList.noDocuments')"
      :items-per-page="-1"
      density="compact"
      hide-default-footer
      class="mb-4"
    >
      <template #[`item.date`]="{ item }">{{ formatDate(item.date, locale) }}</template>
      <template #[`item.type`]="{ item }">
        {{ item.type.name }}
        <v-chip v-if="item.accounting" size="x-small" variant="outlined" class="ml-1">{{ t('orderDocument.accounting') }}</v-chip>
        <div v-if="item.referenceNumber" class="text-caption text-medium-emphasis">{{ t('orderDocument.reference', { number: item.referenceNumber }) }}</div>
        <div v-if="openText(item)" class="text-caption text-medium-emphasis">{{ openText(item) }}</div>
      </template>
      <template #[`item.amount`]="{ item }">{{ formatMoney(item.amount, currency, locale) }}</template>
      <template #[`item.actions`]="{ item }">
        <div class="d-flex justify-end">
          <v-btn :icon="mdiOpenInNew" size="small" variant="text" :href="fileUrl(item)" target="_blank" rel="noopener" :aria-label="t('orderDocument.open', { number: item.number })" />
          <v-btn :icon="mdiDownload" size="small" variant="text" :href="fileUrl(item, true)" :aria-label="t('orderDocument.download', { number: item.number })" />
          <v-btn :icon="mdiEmailOutline" size="small" variant="text" :aria-label="t('orderDocument.mail', { number: item.number })" @click="sendByMail(item)" />
          <v-btn
            v-if="!item.accounting"
            :icon="mdiDeleteOutline"
            size="small"
            variant="text"
            color="error"
            :aria-label="t('orderDocument.delete', { number: item.number })"
            @click="deleting = item"
          />
        </div>
      </template>
    </v-data-table>
    <p class="text-caption text-medium-emphasis mt-n3 mb-4">{{ t('orderDocument.keptNote') }}</p>
    <v-btn v-if="canCorrect" :prepend-icon="mdiCashRefund" variant="tonal" class="mb-4" @click="correcting = true">{{ t('orderCorrection.title') }}</v-btn>
    <OrderDocumentHistory ref="history" :order-id="orderId" :documents="documents" class="mb-6" />

    <h3 class="mb-2">{{ t('orderDocument.createTitle') }}</h3>
    <v-alert v-if="!options" type="info" variant="tonal" density="compact" class="mb-2">{{ t('orderDocument.noOptions') }}</v-alert>
    <template v-else>
      <div class="form-grid">
        <v-select
          v-model="form.typeId"
          :items="options.types"
          item-title="name"
          item-value="id"
          :label="t('orderDocument.type')"
          hide-details="auto"
          :error-messages="errorText(errors.typeId)"
        />
        <v-text-field
          :model-value="numberText"
          :label="t('orderDocument.number')"
          :placeholder="t('orderDocument.numberPending')"
          persistent-placeholder
          readonly
          variant="filled"
          :hint="numberHint"
          persistent-hint
        />
        <v-select
          v-if="showsReference"
          v-model="form.invoiceNumber"
          :items="invoiceChoices"
          :label="t('orderDocument.invoiceNumber')"
          :clearable="selectedType?.key === 'credit'"
          :disabled="invoiceChoices.length === 0"
          :hint="invoiceChoices.length === 0
            ? t(selectedType?.key === 'cancellation' ? 'orderDocument.noInvoiceCancellation' : 'orderDocument.noInvoice')
            : t(selectedType?.key === 'cancellation' ? 'orderDocument.invoiceNumberCancellation' : 'orderDocument.invoiceNumberHint')"
          persistent-hint
          :error-messages="errorText(errors.invoiceNumber)"
          @update:model-value="form.invoiceNumber = $event ?? ''"
        />
        <v-text-field v-model="form.displayDate" type="date" :label="t('orderDocument.displayDate')" hide-details="auto" :error-messages="errorText(errors.displayDate)" />
        <v-text-field v-model="form.deliveryDate" type="date" :label="t('orderDocument.deliveryDate')" clearable hide-details="auto" :error-messages="errorText(errors.deliveryDate)" />
        <v-autocomplete
          v-model="form.voucherId"
          :items="vouchers"
          item-title="title"
          item-value="id"
          :label="t('orderDocument.voucher')"
          :hint="vouchers.length === 0 ? t('orderDocument.noVouchers') : t('orderDocument.voucherHint')"
          persistent-hint
          clearable
          :disabled="vouchers.length === 0"
          :error-messages="errorText(errors.voucherId)"
        />
        <v-checkbox v-model="form.taxFree" :label="t('orderDocument.taxFree')" hide-details class="form-grid__check" />
      </div>
      <v-textarea
        v-model="form.comment"
        :label="t('orderDocument.comment')"
        :hint="t('orderDocument.commentHint')"
        persistent-hint
        rows="2"
        auto-grow
        maxlength="5000"
        class="mt-4"
        :error-messages="errorText(errors.comment)"
      />
      <v-alert v-if="corrected" type="info" variant="tonal" density="compact" class="mt-2">{{ t('orderDocument.correctedHint') }}</v-alert>
      <v-alert v-else-if="selectedType?.accounting" type="info" variant="tonal" density="compact" class="mt-2">{{ t('orderDocument.accountingHint') }}</v-alert>
      <div class="d-flex flex-wrap ga-2 mt-4">
        <v-btn :prepend-icon="mdiFileEyeOutline" variant="tonal" :disabled="form.typeId === null" :href="previewUrl || undefined" target="_blank" rel="noopener">{{ t('orderDocument.preview') }}</v-btn>
        <v-btn color="primary" :loading="creating" :disabled="form.typeId === null || corrected" @click="create()">{{ t('orderDocument.create') }}</v-btn>
      </div>
    </template>

    <v-dialog :model-value="overwriteText !== null" max-width="520" @update:model-value="overwriteText = null">
      <v-card>
        <v-card-title tag="h2">{{ t('orderDocument.overwriteTitle') }}</v-card-title>
        <v-card-text>{{ overwriteText }}</v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn :disabled="creating" @click="overwriteText = null">{{ t('customers.cancel') }}</v-btn>
          <v-btn color="primary" :loading="creating" @click="create(true)">{{ t('orderDocument.overwrite') }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <v-dialog :model-value="deleting !== null" max-width="520" @update:model-value="deleting = null">
      <v-card>
        <v-card-title tag="h2">{{ t('orderDocument.deleteTitle') }}</v-card-title>
        <v-card-text>{{ t('orderDocument.deleteText', { number: deleting?.number ?? '' }) }}</v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn :disabled="deleteBusy" @click="deleting = null">{{ t('customers.cancel') }}</v-btn>
          <v-btn color="error" :loading="deleteBusy" @click="remove()">{{ t('customers.delete') }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <OrderCorrectionDialog v-model="correcting" :order-id="orderId" :currency="currency" @created="correctionCreated" />
    <OrderMailDialog
      v-model="mailOpen"
      :order-id="orderId"
      :attach="mailDocument ? [mailDocument.id] : []"
      :template="documentMailTemplate(mailDocument?.type.key ?? null, templates)"
      @sent="mailSent"
    />
  </div>
</template>

<style scoped>
.form-grid {
  display: grid;
  gap: 12px 16px;
  grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
  align-items: start;
}
/* Same height as the input of the text fields next to it */
.form-grid__check :deep(.v-selection-control) {
  min-height: 56px;
}
</style>

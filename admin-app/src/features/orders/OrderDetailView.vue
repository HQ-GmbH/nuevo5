<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Order page (C3b2, preview): the tab "Overview" of the order window of the Ext JS backend with details, addresses,
// paid on, tracking code, shipping costs, comments and free text fields; positions, documents and status history.
// Status with status mail and other mails since C3b3; shop, payment and dispatch method and both addresses with their
// free text fields since C3b4 (tab "Details"); positions since C3b5; documents since C3b6 (tab "Documents").
import { mdiEmailOutline, mdiOpenInApp, mdiSwapHorizontal } from '@mdi/js';
import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { AttributeFields, FieldValue } from '../../api/types/common';
import type { OrderDetail, OrderFilterOptions, OrderFormOptions, OrderHistoryEntry, OrderPositionsResult, OrderStatusResult } from '../../api/types/orders';
import AddressFields from '../customers/AddressFields.vue';
import ConfigForm from '../../components/ConfigForm.vue';
import PageHeader from '../../components/PageHeader.vue';
import { provideDirtyParts } from '../../composables/useDirtyParts';
import { useRecordChanges } from '../../composables/useRecordChanges';
import { useExtensionActions } from '../../extensions/actions';
import ExtensionActionMessage from '../../extensions/ExtensionActionMessage.vue';
import ExtensionActions from '../../extensions/ExtensionActions.vue';
import ExtensionCards from '../../extensions/ExtensionCards.vue';
import ExtensionTabs from '../../extensions/ExtensionTabs.vue';
import { type RecordOfPage, useRecordRefresh } from '../../extensions/recordParts';
import OrderDocuments from './OrderDocuments.vue';
import OrderItems from './OrderItems.vue';
import OrderMailDialog from './OrderMailDialog.vue';
import OrderStatusDialog from './OrderStatusDialog.vue';
import OrderWithdrawals from './OrderWithdrawals.vue';
import { attributeFormFields, formatMoney } from '../customers/customers';
import { changedValues, errorsByField, initialValues } from '../../forms';
import { findMenuItemByController } from '../../legacy';
import type { AddressEdit } from '../customers/customers';
import {
  addressChanged, addressErrors, decimalSeparator, orderAddressBody, orderAddressState, orderChanges, orderEditState, withNewShipping, type OrderEdit,
} from './orders';
import { formatDateTime } from '../../format';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';

const props = defineProps<{ id: string }>();
const { t, te, locale } = useI18n();
const session = useSessionStore();
const noteMissing = useMissingRecord();

const order = ref<OrderDetail | null>(null);
const attributeDescription = ref<AttributeFields | null>(null);
const history = ref<OrderHistoryEntry[]>([]);
const edit = ref<OrderEdit | null>(null);
const original = ref<OrderEdit | null>(null);
const attributeValues = ref<Record<string, FieldValue>>({});
const errors = ref<Record<string, string>>({});
const loading = ref(false);
const saving = ref(false);
const conflict = ref(false);
const message = ref<{ type: 'success' | 'warning' | 'error'; text: string } | null>(null);
const states = ref<OrderFilterOptions>({ orderStates: [], paymentStates: [], payments: [], dispatches: [], shops: [], countries: [], customerGroups: [], suppliers: [], partners: [] });
const formOptions = ref<OrderFormOptions | null>(null);

// tab "Details" (C3b4): shop, payment, dispatch and both addresses
type Details = { shopId: number | null; paymentId: number | null; dispatchId: number | null };
type AddressName = 'billingAddress' | 'shippingAddress';
const details = ref<Details>({ shopId: null, paymentId: null, dispatchId: null });
const originalDetails = ref<Details>({ shopId: null, paymentId: null, dispatchId: null });
const addresses = ref<Record<AddressName, AddressEdit | null>>({ billingAddress: null, shippingAddress: null });
const originalAddresses = ref<Record<AddressName, AddressEdit | null>>({ billingAddress: null, shippingAddress: null });
const addressAttributes = ref<Record<AddressName, Record<string, FieldValue>>>({ billingAddress: {}, shippingAddress: {} });
const ADDRESS_NAMES: AddressName[] = ['billingAddress', 'shippingAddress'];
const statusOpen = ref(false);
const mailOpen = ref(false);

const classicModule = computed(() => findMenuItemByController(session.menu, 'Order'));
/** Inactive shops, payment and dispatch methods stay selectable, as old orders use them, but are marked. */
const marked = <T extends { name: string; active: boolean }>(items: T[]) => items.map((item) => ({ ...item, title: item.active ? item.name : t('orderList.inactive', { name: item.name }) }));
const payments = computed(() => marked(states.value.payments));
const dispatches = computed(() => marked(states.value.dispatches));
const addressAttributeFields = computed(() => Object.fromEntries(ADDRESS_NAMES.map((name) => [
  name,
  attributeFormFields(formOptions.value?.attributes[name].fields ?? [], order.value?.[name]?.attributes ?? {}),
])) as Record<AddressName, ReturnType<typeof attributeFormFields>>);
const addressAttributeChanges = computed(() => Object.fromEntries(ADDRESS_NAMES.map((name) => [
  name,
  changedValues(addressAttributeFields.value[name], addressAttributes.value[name]),
])) as Record<AddressName, Record<string, FieldValue>>);
const detailChanges = computed(() => {
  const body: Record<string, unknown> = {};
  for (const name of ['shopId', 'paymentId', 'dispatchId'] as const) {
    if (details.value[name] !== null && details.value[name] !== originalDetails.value[name]) {
      body[name] = details.value[name];
    }
  }
  for (const name of ADDRESS_NAMES) {
    const address = addresses.value[name];
    const before = originalAddresses.value[name];
    const attributes = addressAttributeChanges.value[name];
    if (address && before && (addressChanged(address, before) || Object.keys(attributes).length > 0)) {
      body[name] = orderAddressBody(address, attributes, name === 'shippingAddress');
    }
  }
  return body;
});
const addressErrorsOf = computed(() => Object.fromEntries(ADDRESS_NAMES.map((name) => [name, addressErrors(errors.value, name)])) as Record<AddressName, ReturnType<typeof addressErrors>>);
const attributeFields = computed(() => attributeFormFields(attributeDescription.value?.fields ?? [], order.value?.attributes ?? {}));
const attributeChanges = computed(() => changedValues(attributeFields.value, attributeValues.value));
const attributeErrors = computed(() => Object.fromEntries(Object.entries(errors.value).filter(([key]) => key.startsWith('attributes.')).map(([key, code]) => [key.slice(11), code])));
const changes = computed(() => (edit.value && original.value ? orderChanges(original.value, edit.value) : {}));
const dirty = computed(() => Object.keys(changes.value).length > 0 || Object.keys(attributeChanges.value).length > 0 || Object.keys(detailChanges.value).length > 0);
// parts of plugins save on their own; one question covers the whole page
const dirtyParts = provideDirtyParts();
useRecordChanges({ dirty: computed(() => dirty.value || dirtyParts.value > 0), saving });

function errorText(code: string | undefined): string[] {
  if (!code) {
    return [];
  }
  return [te(`order.error.${code}`) ? t(`order.error.${code}`) : t('form.error.invalid')];
}

function problemText(error: unknown): string {
  if (error instanceof ApiError && error.problem.status === 403) {
    return t('order.forbidden');
  }
  if (error instanceof ApiError && error.problem.status === 404) {
    return t('orderList.gone');
  }
  return error instanceof ApiError && error.problem.detail ? error.problem.detail : t('error.generic');
}

function apply(data: OrderDetail): void {
  order.value = data;
  const decimal = decimalSeparator(locale.value);
  edit.value = orderEditState(data, decimal);
  original.value = orderEditState(data, decimal);
  attributeValues.value = initialValues(attributeFormFields(attributeDescription.value?.fields ?? [], data.attributes));
  details.value = { shopId: data.shop?.id ?? null, paymentId: data.payment?.id ?? null, dispatchId: data.dispatch?.id ?? null };
  originalDetails.value = { ...details.value };
  for (const name of ADDRESS_NAMES) {
    addresses.value[name] = data[name] ? orderAddressState(data[name]) : null;
    originalAddresses.value[name] = data[name] ? orderAddressState(data[name]) : null;
    addressAttributes.value[name] = initialValues(attributeFormFields(formOptions.value?.attributes[name].fields ?? [], data[name]?.attributes ?? {}));
  }
  errors.value = {};
}

async function loadHistory(): Promise<void> {
  try {
    history.value = (await session.api().get<{ items: OrderHistoryEntry[] }>(`/orders/${props.id}/history`)).items;
  } catch {
    history.value = [];
  }
}

async function load(): Promise<void> {
  loading.value = true;
  conflict.value = false;
  message.value = null;
  try {
    // Together, so that nothing waits for the answer before
    const api = session.api();
    const [description, options, form, data] = await Promise.all([
      attributeDescription.value ?? api.get<AttributeFields>('/attributes/s_order_attributes').catch(() => null),
      states.value.orderStates.length === 0 ? api.get<OrderFilterOptions>('/orders/filter-options').catch(() => states.value) : states.value,
      formOptions.value ?? api.get<OrderFormOptions>('/orders/form-options').catch(() => null),
      api.get<OrderDetail>(`/orders/${props.id}`),
    ]);
    attributeDescription.value = description;
    states.value = options;
    formOptions.value = form;
    apply(data);
    void loadHistory();
  } catch (error) {
    noteMissing(error);
    order.value = null;
    message.value = { type: 'warning', text: problemText(error) };
  } finally {
    loading.value = false;
  }
}

async function save(force = false): Promise<void> {
  if (!order.value) {
    return;
  }
  conflict.value = false;
  message.value = null;
  const body: Record<string, unknown> = { ...changes.value, ...detailChanges.value, changed: order.value.changed };
  if (Object.keys(attributeChanges.value).length > 0) {
    body.attributes = attributeChanges.value;
  }
  if (force) {
    body.force = true;
  }
  saving.value = true;
  try {
    apply(await session.api().put<OrderDetail>(`/orders/${props.id}`, body));
    message.value = { type: 'success', text: t('order.saved') };
  } catch (error) {
    if (error instanceof ApiError && error.problem.status === 409) {
      conflict.value = true;
    } else if (error instanceof ApiError && error.problem.status === 422 && error.problem.errors) {
      errors.value = errorsByField(error.problem.errors);
      message.value = { type: 'error', text: t('order.invalid') };
      extensionTabs.value?.showOverview();
    } else {
      message.value = { type: 'error', text: problemText(error) };
    }
  } finally {
    saving.value = false;
  }
}

/** A status change keeps the unsaved edits of the page; only status and the "changed" mark are taken over. */
function statusUpdated(result: OrderStatusResult): void {
  if (order.value) {
    order.value = { ...order.value, changed: result.changed, orderStatus: result.orderStatus, paymentStatus: result.paymentStatus };
  }
  message.value = { type: 'success', text: t('orderStatus.saved') };
  void loadHistory();
}

/** Divided by tax rate: net amount and tax rate follow from the gross amount and the positions. */
const shippingDivided = computed(() => (order.value?.shippingTaxes.length ?? 0) > 1);

/** A change of the positions keeps the unsaved edits of the page; only totals, shipping costs and the "changed" mark are taken over. */
function positionsUpdated(result: OrderPositionsResult['order']): void {
  if (order.value) {
    order.value = { ...order.value, ...result };
    if (original.value && edit.value) {
      [original.value, edit.value] = withNewShipping(original.value, edit.value, orderEditState(order.value, decimalSeparator(locale.value)));
    }
  }
  conflict.value = false;
}

function mailSent(): void {
  message.value = { type: 'success', text: t('orderMail.sent') };
}

// Tabs, cards and actions of plugins (docs/backend/plugin-sdk-ui.md)
const extensionTabs = ref<{ showOverview: () => void } | null>(null);
const extensionRecord = computed(() => ({ kind: 'order', recordId: order.value?.id ?? null, changed: order.value?.changed ?? null, readonly: !session.can('order', 'update') }) satisfies RecordOfPage);
const refreshRecord = useRecordRefresh({
  record: order,
  path: (id) => `/orders/${id}`,
  dirty: () => dirty.value,
  saving: () => saving.value,
  show: (fresh: OrderDetail) => {
    apply(fresh);
    void loadHistory();
  },
  setChanged: (changed) => { order.value = order.value && { ...order.value, changed }; },
});
const extensionActions = useExtensionActions({ reload: refreshRecord, scope: () => order.value?.id });

watch(() => props.id, () => void load());
onMounted(() => void load());

function formatTime(value: string | null): string {
  return formatDateTime(value, locale.value);
}

function statusChange(previous: { name: string } | null, next: { name: string } | null): string {
  if (next === null) {
    return '';
  }
  return previous === null || previous.name === next.name ? next.name : `${previous.name} → ${next.name}`;
}
</script>

<template>
  <PageHeader :title="order ? t('orderList.detailHeading', { number: order.number }) : t('order.title')" preview>
    <template v-if="order" #status>
      <v-chip size="small" variant="outlined">{{ t('order.orderStatusChip', { status: order.orderStatus.name }) }}</v-chip>
      <v-chip size="small" variant="outlined">{{ t('order.paymentStatusChip', { status: order.paymentStatus.name }) }}</v-chip>
    </template>
    <template #actions>
      <v-btn variant="text" :to="{ name: 'orders' }">{{ t('order.back') }}</v-btn>
      <template v-if="order">
        <v-btn :prepend-icon="mdiSwapHorizontal" variant="tonal" :disabled="states.orderStates.length === 0" @click="statusOpen = true">{{ t('orderStatus.change') }}</v-btn>
        <v-btn :prepend-icon="mdiEmailOutline" variant="tonal" @click="mailOpen = true">{{ t('orderMail.open') }}</v-btn>
      </template>
      <v-btn
        v-if="classicModule && order"
        :prepend-icon="mdiOpenInApp"
        variant="tonal"
        :to="{ name: 'legacy', params: { id: String(classicModule.id) }, query: { record: String(order.id) } }"
      >
        {{ t('order.openClassic') }}
      </v-btn>
      <ExtensionActions kind="order" :record-id="extensionRecord.recordId" :runner="extensionActions" />
      <v-btn color="primary" :loading="saving" :disabled="!dirty || loading" @click="save()">{{ t('order.save') }}</v-btn>
    </template>
  </PageHeader>

  <ExtensionActionMessage :runner="extensionActions" />
  <v-alert v-if="message" :type="message.type" variant="tonal" class="mb-4" role="status" closable @click:close="message = null">{{ message.text }}</v-alert>
  <v-alert v-if="conflict" type="warning" variant="tonal" class="mb-4" role="alert">
    {{ t('order.conflict') }}
    <template #append>
      <v-btn variant="text" @click="load()">{{ t('order.reload') }}</v-btn>
      <v-btn variant="text" color="warning" @click="save(true)">{{ t('order.overwrite') }}</v-btn>
    </template>
  </v-alert>
  <v-progress-linear v-if="loading" indeterminate class="mb-4" />

  <ExtensionTabs ref="extensionTabs" v-bind="extensionRecord" @refresh="refreshRecord">
  <v-row v-if="order && edit">
    <v-col cols="12" lg="8">
      <v-card class="mb-4">
        <v-card-title tag="h2">{{ t('order.edit') }}</v-card-title>
        <v-card-text>
          <div class="form-grid">
            <v-text-field v-model="edit.clearedDate" type="date" :label="t('order.clearedDate')" clearable :error-messages="errorText(errors.clearedDate)" />
            <v-text-field v-model="edit.trackingCode" :label="t('order.trackingCode')" maxlength="255" :error-messages="errorText(errors.trackingCode)" />
            <v-text-field v-model="edit.invoiceShipping" :label="t('order.shipping', { currency: order.currency })" inputmode="decimal" :error-messages="errorText(errors.invoiceShipping)" />
            <v-text-field
              v-model="edit.invoiceShippingNet"
              :label="t('order.shippingNet', { currency: order.currency })"
              inputmode="decimal"
              :disabled="shippingDivided"
              :hint="shippingDivided ? t('order.shippingNetHint') : undefined"
              :persistent-hint="shippingDivided"
              :error-messages="errorText(errors.invoiceShippingNet)"
            />
            <v-text-field
              v-model="edit.invoiceShippingTaxRate"
              :label="t('order.shippingTaxRate')"
              inputmode="decimal"
              :disabled="order.proportionalTaxCalculation"
              :hint="order.proportionalTaxCalculation ? t('order.proportionalHint') : undefined"
              :persistent-hint="order.proportionalTaxCalculation"
              :error-messages="errorText(errors.invoiceShippingTaxRate)"
            />
          </div>
          <v-table v-if="shippingDivided" density="compact" class="mt-2">
            <caption class="text-caption text-left">{{ t('order.shippingTaxes') }}</caption>
            <thead>
              <tr>
                <th scope="col">{{ t('order.shippingTaxesRate') }}</th>
                <th scope="col" class="text-right">{{ t('order.shippingTaxesGross') }}</th>
                <th scope="col" class="text-right">{{ t('order.shippingTaxesNet') }}</th>
                <th scope="col" class="text-right">{{ t('order.shippingTaxesTax') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="line in order.shippingTaxes" :key="line.taxRate">
                <td>{{ line.taxRate.toLocaleString(locale) }} %</td>
                <td class="text-right">{{ formatMoney(line.gross, order.currency, locale) }}</td>
                <td class="text-right">{{ formatMoney(line.net, order.currency, locale) }}</td>
                <td class="text-right">{{ formatMoney(line.tax, order.currency, locale) }}</td>
              </tr>
            </tbody>
          </v-table>
          <p class="text-caption text-medium-emphasis mt-2">{{ t(order.shippingTaxes.length > 0 ? 'order.shippingNote' : 'order.shippingNoteOld') }}</p>
        </v-card-text>
      </v-card>

      <v-card class="mb-4">
        <v-card-title tag="h2">{{ t('order.detailsTitle') }}</v-card-title>
        <v-card-text>
          <div class="form-grid">
            <v-select v-model="details.shopId" :items="states.shops" item-title="name" item-value="id" :label="t('orderList.shop')" :error-messages="errorText(errors.shopId)" />
            <v-select v-model="details.paymentId" :items="payments" item-title="title" item-value="id" :label="t('orders.payment')" :error-messages="errorText(errors.paymentId)" />
            <v-select v-model="details.dispatchId" :items="dispatches" item-title="title" item-value="id" :label="t('orders.dispatch')" :error-messages="errorText(errors.dispatchId)" />
          </div>
          <p class="text-caption text-medium-emphasis mt-2">{{ t('order.detailsNote') }}</p>
        </v-card-text>
      </v-card>

      <template v-for="name in ADDRESS_NAMES" :key="name">
        <v-card class="mb-4">
          <v-card-title tag="h2">{{ t(name === 'billingAddress' ? 'order.billingAddress' : 'order.shippingAddress') }}</v-card-title>
          <v-card-text>
            <template v-if="addresses[name] && formOptions">
              <v-alert v-if="errors[name]" type="warning" variant="tonal" density="compact" class="mb-2">{{ errorText(errors[name])[0] }}</v-alert>
              <AddressFields v-model="addresses[name]!" :options="formOptions" :errors="addressErrorsOf[name].address" :with-vat-id="name === 'billingAddress'" />
              <ConfigForm
                v-if="addressAttributeFields[name].length > 0"
                v-model="addressAttributes[name]"
                :fields="addressAttributeFields[name]"
                :errors="addressErrorsOf[name].attributes"
                :reset="new Set()"
                :resettable="false"
              />
            </template>
            <p v-else-if="!addresses[name]">{{ t('order.noAddress') }}</p>
            <p v-if="name === 'shippingAddress'" class="text-caption text-medium-emphasis mt-2">{{ t('order.addressNote') }}</p>
          </v-card-text>
        </v-card>
      </template>

      <v-card class="mb-4">
        <v-card-title tag="h2">{{ t('order.comments') }}</v-card-title>
        <v-card-text>
          <v-textarea v-model="edit.customerComment" :label="t('orderList.customerComment')" auto-grow rows="2" :error-messages="errorText(errors.customerComment)" />
          <v-textarea v-model="edit.comment" :label="t('order.externalComment')" :hint="t('order.externalHint')" persistent-hint auto-grow rows="2" class="mb-2" :error-messages="errorText(errors.comment)" />
          <v-textarea v-model="edit.internalComment" :label="t('orderList.internalComment')" :hint="t('order.internalHint')" persistent-hint auto-grow rows="2" :error-messages="errorText(errors.internalComment)" />
        </v-card-text>
      </v-card>

      <v-card v-if="attributeFields.length > 0 || (attributeDescription?.unsupported.length ?? 0) > 0" class="mb-4">
        <v-card-title tag="h2">{{ t('order.attributes') }}</v-card-title>
        <v-card-text>
          <ConfigForm v-model="attributeValues" :fields="attributeFields" :errors="attributeErrors" :reset="new Set()" :resettable="false" />
          <v-alert v-if="(attributeDescription?.unsupported.length ?? 0) > 0" type="info" variant="tonal" density="compact" class="mt-2">
            {{ t('customer.unsupportedAttributes', { fields: attributeDescription?.unsupported.map((field) => field.label).join(', ') }) }}
          </v-alert>
        </v-card-text>
      </v-card>

      <v-card class="mb-4">
        <v-card-title tag="h2">{{ t('order.items') }}</v-card-title>
        <v-card-text>
          <OrderItems :order-id="order.id" :currency="order.currency" editable :changed="order.changed" :show-documents="false" @updated="positionsUpdated" />
        </v-card-text>
      </v-card>

      <v-card class="mb-4">
        <v-card-title tag="h2">{{ t('orderDocument.title') }}</v-card-title>
        <v-card-text>
          <OrderDocuments :order-id="order.id" :currency="order.currency" />
        </v-card-text>
      </v-card>

      <v-card class="mb-4">
        <v-card-title tag="h2">{{ t('order.history') }}</v-card-title>
        <v-card-text>
          <v-table v-if="history.length > 0" density="compact">
            <thead>
              <tr>
                <th scope="col">{{ t('order.historyDate') }}</th>
                <th scope="col">{{ t('order.historyUser') }}</th>
                <th scope="col">{{ t('orders.orderStatus') }}</th>
                <th scope="col">{{ t('orders.paymentStatus') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="entry in history" :key="entry.id">
                <td>{{ formatTime(entry.date) }}</td>
                <td>{{ entry.user ?? t('order.historySystem') }}</td>
                <td>{{ statusChange(entry.previousOrderStatus, entry.orderStatus) }}</td>
                <td>{{ statusChange(entry.previousPaymentStatus, entry.paymentStatus) }}</td>
              </tr>
            </tbody>
          </v-table>
          <p v-else class="text-medium-emphasis">{{ t('order.noHistory') }}</p>
        </v-card-text>
      </v-card>
      <ExtensionCards v-bind="extensionRecord" kind="order" position="main" @refresh="refreshRecord" />
    </v-col>

    <v-col cols="12" lg="4">
      <v-card class="mb-4">
        <v-card-title tag="h2">{{ t('order.details') }}</v-card-title>
        <v-card-text>
          <dl class="facts">
            <dt>{{ t('orders.orderTime') }}</dt>
            <dd>{{ formatTime(order.orderTime) }}</dd>
            <dt>{{ t('orders.amount') }}</dt>
            <dd>
              {{ formatMoney(order.invoiceAmount, order.currency, locale) }}
              <span class="d-block text-caption">{{ t('order.net', { amount: formatMoney(order.invoiceAmountNet, order.currency, locale) }) }}</span>
              <span v-if="order.taxFree" class="d-block text-caption">{{ t('order.taxFree') }}</span>
            </dd>
            <dt>{{ t('orderList.shop') }}</dt>
            <dd>{{ order.shop?.name ?? '–' }}<template v-if="order.languageShop && order.languageShop.id !== order.shop?.id"> ({{ order.languageShop.name }})</template></dd>
            <dt>{{ t('orders.payment') }}</dt>
            <dd>{{ order.payment?.name ?? '–' }}</dd>
            <dt>{{ t('orders.dispatch') }}</dt>
            <dd>{{ order.dispatch?.name ?? '–' }}</dd>
            <template v-if="order.transactionId">
              <dt>{{ t('orderList.transactionId') }}</dt>
              <dd class="break">{{ order.transactionId }}</dd>
            </template>
            <template v-if="order.partnerId">
              <dt>{{ t('orderList.partner') }}</dt>
              <dd>{{ order.partnerId }}</dd>
            </template>
            <template v-if="order.referer">
              <dt>{{ t('order.referer') }}</dt>
              <dd class="break">{{ order.referer }}</dd>
            </template>
            <template v-if="order.remoteAddress">
              <dt>{{ t('order.remoteAddress') }}</dt>
              <dd>{{ order.remoteAddress }}</dd>
            </template>
            <template v-if="order.deviceType">
              <dt>{{ t('order.deviceType') }}</dt>
              <dd>{{ te(`order.devices.${order.deviceType}`) ? t(`order.devices.${order.deviceType}`) : order.deviceType }}</dd>
            </template>
            <dt>{{ t('order.changed') }}</dt>
            <dd>{{ formatTime(order.changed) }}</dd>
          </dl>
        </v-card-text>
      </v-card>

      <v-card class="mb-4">
        <v-card-title tag="h2">{{ t('orderList.customer') }}</v-card-title>
        <v-card-text>
          <p v-if="order.customer.deleted">{{ t('orderList.customerDeleted') }}</p>
          <p v-else>
            <router-link :to="{ name: 'customer', params: { id: String(order.customer.id) } }">{{ t('order.openCustomer') }}</router-link>
            <template v-if="order.customer.number"> · {{ order.customer.number }}</template>
          </p>
          <p v-if="order.customer.email"><a :href="`mailto:${order.customer.email}`">{{ order.customer.email }}</a></p>
          <p v-if="order.customer.customerGroup">{{ order.customer.customerGroup.name }}</p>
        </v-card-text>
      </v-card>

      <OrderWithdrawals :order-id="order.id" :status-id="order.orderStatus.id" :payment-status-id="order.paymentStatus.id" :can-update="session.can('order', 'update')" />
      <ExtensionCards v-bind="extensionRecord" kind="order" position="side" @refresh="refreshRecord" />
    </v-col>
  </v-row>
  </ExtensionTabs>
  <template v-if="order">
    <OrderStatusDialog
      v-model="statusOpen"
      :order="order"
      :order-states="states.orderStates"
      :payment-states="states.paymentStates"
      @updated="statusUpdated"
      @mail-sent="mailSent"
    />
    <OrderMailDialog v-model="mailOpen" :order-id="order.id" @sent="mailSent" />
  </template>
</template>

<style scoped>
.form-grid {
  display: grid;
  gap: 8px 16px;
  grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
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
</style>

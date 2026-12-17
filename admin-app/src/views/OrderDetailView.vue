<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Order page (C3b2, preview): the tab "Overview" of the order window of the Ext JS backend with details, addresses,
// paid on, tracking code, shipping costs, comments and free text fields; positions, documents and status history.
// Status with status mail and other mails since C3b3; addresses, payment, positions and documents are changed in the
// classic module until C3b4 to C3b6.
import { mdiEmailOutline, mdiOpenInApp, mdiSwapHorizontal } from '@mdi/js';
import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../api/client';
import type { AttributeFields, FieldValue, OrderDetail, OrderFilterOptions, OrderHistoryEntry, OrderStatusResult } from '../api/types';
import ConfigForm from '../components/ConfigForm.vue';
import OrderItems from '../components/OrderItems.vue';
import OrderMailDialog from '../components/OrderMailDialog.vue';
import OrderStatusDialog from '../components/OrderStatusDialog.vue';
import { attributeFormFields, formatMoney } from '../customers';
import { changedValues, errorsByField, initialValues } from '../forms';
import ShellLayout from '../layouts/ShellLayout.vue';
import { findMenuItemByController } from '../legacy';
import { addressLines, decimalSeparator, orderChanges, orderEditState, type OrderEdit } from '../orders';
import { useSessionStore } from '../stores/session';

const props = defineProps<{ id: string }>();
const { t, te, locale } = useI18n();
const session = useSessionStore();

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
const states = ref<Pick<OrderFilterOptions, 'orderStates' | 'paymentStates'>>({ orderStates: [], paymentStates: [] });
const statusOpen = ref(false);
const mailOpen = ref(false);

const classicModule = computed(() => findMenuItemByController(session.menu, 'Order'));
const attributeFields = computed(() => attributeFormFields(attributeDescription.value?.fields ?? [], order.value?.attributes ?? {}));
const attributeChanges = computed(() => changedValues(attributeFields.value, attributeValues.value));
const attributeErrors = computed(() => Object.fromEntries(Object.entries(errors.value).filter(([key]) => key.startsWith('attributes.')).map(([key, code]) => [key.slice(11), code])));
const changes = computed(() => (edit.value && original.value ? orderChanges(original.value, edit.value) : {}));
const dirty = computed(() => Object.keys(changes.value).length > 0 || Object.keys(attributeChanges.value).length > 0);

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
    attributeDescription.value ??= await session.api().get<AttributeFields>('/attributes/s_order_attributes').catch(() => null);
    if (states.value.orderStates.length === 0) {
      states.value = await session.api().get<OrderFilterOptions>('/orders/filter-options').catch(() => states.value);
    }
    apply(await session.api().get<OrderDetail>(`/orders/${props.id}`));
    void loadHistory();
  } catch (error) {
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
  const body: Record<string, unknown> = { ...changes.value, changed: order.value.changed };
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

function mailSent(): void {
  message.value = { type: 'success', text: t('orderMail.sent') };
}

watch(() => props.id, () => void load());
onMounted(() => void load());

function formatTime(value: string | null): string {
  if (value === null) {
    return '–';
  }
  const date = new Date(value.replace(' ', 'T'));
  return Number.isNaN(date.getTime()) ? value : new Intl.DateTimeFormat(locale.value, { dateStyle: 'medium', timeStyle: 'short' }).format(date);
}

function statusChange(previous: { name: string } | null, next: { name: string } | null): string {
  if (next === null) {
    return '';
  }
  return previous === null || previous.name === next.name ? next.name : `${previous.name} → ${next.name}`;
}
</script>

<template>
  <ShellLayout>
    <div class="d-flex flex-wrap align-center ga-2 mb-4">
      <h1 class="text-h4">{{ order ? t('orderList.detailHeading', { number: order.number }) : t('order.title') }}</h1>
      <v-chip size="small" color="primary" variant="tonal">{{ t('customers.preview') }}</v-chip>
      <template v-if="order">
        <v-chip size="small" variant="outlined">{{ t('order.orderStatusChip', { status: order.orderStatus.name }) }}</v-chip>
        <v-chip size="small" variant="outlined">{{ t('order.paymentStatusChip', { status: order.paymentStatus.name }) }}</v-chip>
      </template>
      <v-spacer />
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
      <v-btn color="primary" :loading="saving" :disabled="!dirty || loading" @click="save()">{{ t('order.save') }}</v-btn>
    </div>

    <v-alert v-if="message" :type="message.type" variant="tonal" class="mb-4" role="status" closable @click:close="message = null">{{ message.text }}</v-alert>
    <v-alert v-if="conflict" type="warning" variant="tonal" class="mb-4" role="alert">
      {{ t('order.conflict') }}
      <template #append>
        <v-btn variant="text" @click="load()">{{ t('order.reload') }}</v-btn>
        <v-btn variant="text" color="warning" @click="save(true)">{{ t('order.overwrite') }}</v-btn>
      </template>
    </v-alert>
    <v-progress-linear v-if="loading" indeterminate class="mb-4" />

    <v-row v-if="order && edit">
      <v-col cols="12" lg="8">
        <v-card :title="t('order.edit')" class="mb-4">
          <v-card-text>
            <div class="form-grid">
              <v-text-field v-model="edit.clearedDate" type="date" :label="t('order.clearedDate')" clearable :error-messages="errorText(errors.clearedDate)" />
              <v-text-field v-model="edit.trackingCode" :label="t('order.trackingCode')" maxlength="255" :error-messages="errorText(errors.trackingCode)" />
              <v-text-field v-model="edit.invoiceShipping" :label="t('order.shipping', { currency: order.currency })" inputmode="decimal" :error-messages="errorText(errors.invoiceShipping)" />
              <v-text-field v-model="edit.invoiceShippingNet" :label="t('order.shippingNet', { currency: order.currency })" inputmode="decimal" :error-messages="errorText(errors.invoiceShippingNet)" />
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
            <p class="text-caption text-medium-emphasis mt-2">{{ t('order.shippingNote') }}</p>
          </v-card-text>
        </v-card>

        <v-card :title="t('order.comments')" class="mb-4">
          <v-card-text>
            <v-textarea v-model="edit.customerComment" :label="t('orderList.customerComment')" auto-grow rows="2" :error-messages="errorText(errors.customerComment)" />
            <v-textarea v-model="edit.comment" :label="t('order.externalComment')" :hint="t('order.externalHint')" persistent-hint auto-grow rows="2" class="mb-2" :error-messages="errorText(errors.comment)" />
            <v-textarea v-model="edit.internalComment" :label="t('orderList.internalComment')" :hint="t('order.internalHint')" persistent-hint auto-grow rows="2" :error-messages="errorText(errors.internalComment)" />
          </v-card-text>
        </v-card>

        <v-card v-if="attributeFields.length > 0 || (attributeDescription?.unsupported.length ?? 0) > 0" :title="t('order.attributes')" class="mb-4">
          <v-card-text>
            <ConfigForm v-model="attributeValues" :fields="attributeFields" :errors="attributeErrors" :reset="new Set()" :resettable="false" />
            <v-alert v-if="(attributeDescription?.unsupported.length ?? 0) > 0" type="info" variant="tonal" density="compact" class="mt-2">
              {{ t('customer.unsupportedAttributes', { fields: attributeDescription?.unsupported.map((field) => field.label).join(', ') }) }}
            </v-alert>
          </v-card-text>
        </v-card>

        <v-card :title="t('order.items')" class="mb-4">
          <v-card-text>
            <OrderItems :order-id="order.id" :currency="order.currency" />
          </v-card-text>
        </v-card>

        <v-card :title="t('order.history')" class="mb-4">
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
      </v-col>

      <v-col cols="12" lg="4">
        <v-card :title="t('order.details')" class="mb-4">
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

        <v-card :title="t('orderList.customer')" class="mb-4">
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

        <v-card :title="t('order.billingAddress')" class="mb-4">
          <v-card-text>
            <address v-if="order.billingAddress">
              <span v-for="(line, index) in addressLines(order.billingAddress)" :key="index" class="d-block">{{ line }}</span>
              <span v-if="order.billingAddress.phone" class="d-block mt-1">{{ t('order.phone', { phone: order.billingAddress.phone }) }}</span>
              <span v-if="order.billingAddress.vatId" class="d-block">{{ t('order.vatId', { vatId: order.billingAddress.vatId }) }}</span>
            </address>
            <p v-else>–</p>
          </v-card-text>
        </v-card>

        <v-card :title="t('order.shippingAddress')" class="mb-4">
          <v-card-text>
            <address v-if="order.shippingAddress">
              <span v-for="(line, index) in addressLines(order.shippingAddress)" :key="index" class="d-block">{{ line }}</span>
              <span v-if="order.shippingAddress.phone" class="d-block mt-1">{{ t('order.phone', { phone: order.shippingAddress.phone }) }}</span>
            </address>
            <p v-else>–</p>
            <p class="text-caption text-medium-emphasis mt-2">{{ t('order.addressNote') }}</p>
          </v-card-text>
        </v-card>
      </v-col>
    </v-row>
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
  </ShellLayout>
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
address {
  font-style: normal;
}
</style>

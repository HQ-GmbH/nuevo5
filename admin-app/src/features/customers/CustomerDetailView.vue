<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Customer detail (C3a2, preview): master data, personal data, comment, free text fields, key figures and default
// addresses, payment method and bank data (C3a7); creating a customer with the first address. Saves through
// PUT/POST /v1/customers. "Log in as customer" (C3a8) opens the shop signed in as the customer in a new tab.
import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { FieldValue } from '../../api/types/common';
import type { CustomerAddress, CustomerDetail, CustomerFormOptions, CustomerLoginLink } from '../../api/types/customers';
import AddressFields from './AddressFields.vue';
import ConfigForm from '../../components/ConfigForm.vue';
import PageHeader from '../../components/PageHeader.vue';
import { provideDirtyParts } from '../../composables/useDirtyParts';
import { useRecordChanges } from '../../composables/useRecordChanges';
import { useDiscardQuestion } from '../../composables/useUnsavedChanges';
import { focusFirstError, focusIfDisabled } from '../../focus';
import { useExtensionActions } from '../../extensions/actions';
import ExtensionActionMessage from '../../extensions/ExtensionActionMessage.vue';
import ExtensionActions from '../../extensions/ExtensionActions.vue';
import ExtensionCards from '../../extensions/ExtensionCards.vue';
import ExtensionTabs from '../../extensions/ExtensionTabs.vue';
import { type RecordOfPage, useRecordRefresh } from '../../extensions/recordParts';
import CustomerAddresses from './CustomerAddresses.vue';
import CustomerOrders from './CustomerOrders.vue';
import { addressBody, addressState, attributeFormFields, bankDataState, changedFields, editState, formatAmount, formatDate, generatePassword, openShopAsCustomer, paymentChanges, splitErrors, type AddressEdit, type BankDataEdit, type CustomerEdit } from './customers';
import { changedValues, initialValues } from '../../forms';
import { formatDateTime } from '../../format';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';

const props = defineProps<{ id?: string }>();
const { t, te, locale } = useI18n();
const router = useRouter();
const session = useSessionStore();
const noteMissing = useMissingRecord();

const options = ref<CustomerFormOptions | null>(null);
const customer = ref<CustomerDetail | null>(null);
const edit = ref<CustomerEdit>(editState(null));
const original = ref<CustomerEdit | null>(null);
const password = ref('');
const passwordRepeat = ref('');
const attributeValues = ref<Record<string, FieldValue>>({});
const address = ref<AddressEdit>(addressState(null));
const paymentId = ref<number | null>(null);
const bankData = ref<BankDataEdit>(bankDataState(null, null));
const errors = ref<{ customer: Record<string, string>; attributes: Record<string, string>; address: Record<string, string> }>({ customer: {}, attributes: {}, address: {} });
const loading = ref(false);
const saving = ref(false);
const conflict = ref(false);
const acting = ref(false);
const confirmConvert = ref(false);
const message = ref<{ type: 'success' | 'warning' | 'error'; text: string } | null>(null);
const messageBox = ref<{ $el: HTMLElement } | null>(null);
const form = ref<{ $el: HTMLElement } | null>(null);

const creating = computed(() => props.id === undefined);
const attributeFields = computed(() => (options.value ? attributeFormFields(options.value.attributes.fields, customer.value?.attributes ?? {}) : []));
const attributeChanges = computed(() => changedValues(attributeFields.value, attributeValues.value));
const changes = computed(() => changedFields(creating.value ? null : original.value, edit.value));
const paymentKind = computed(() => options.value?.payments.find((payment) => payment.id === paymentId.value)?.kind ?? null);
const payment = computed(() => paymentChanges(creating.value ? null : customer.value, paymentId.value, paymentKind.value, bankData.value));
const dirty = computed(
  () => creating.value || (customer.value !== null && (Object.keys(changes.value).length > 0 || Object.keys(attributeChanges.value).length > 0 || Object.keys(payment.value).length > 0 || password.value !== '')),
);
// parts of plugins save on their own; one question covers the whole page
const dirtyParts = provideDirtyParts();
useRecordChanges({ dirty: computed(() => dirty.value || dirtyParts.value > 0), saving, creating });
const confirmDiscard = useDiscardQuestion(() => dirtyParts.value > 0);
const settings = computed(() => options.value?.settings);
const groupItems = computed(() => (options.value?.customerGroups ?? []).map((group) => ({ title: group.name, value: group.key })));
const shopItems = computed(() => (options.value?.shops ?? []).map((shop) => ({ title: shop.active ? shop.name : `${shop.name} (${t('customer.inactive')})`, value: shop.id, props: { disabled: !shop.active } })));
const paymentItems = computed(() =>
  (options.value?.payments ?? []).map((item) => ({
    title: item.active ? item.name : `${item.name} (${t('customer.inactive')})`,
    value: item.id,
    // an inactive method stays selectable only for the customer who has it (as in the Ext JS backend's list)
    props: { disabled: !item.active && item.id !== customer.value?.paymentId },
  })),
);
const salutationItems = computed(() => (options.value?.salutations ?? []).map((item) => ({ title: item.label, value: item.value })));
const heading = computed(() => (customer.value ? t('customer.heading', { name: `${customer.value.firstname} ${customer.value.lastname}`.trim(), number: customer.value.number }) : t(creating.value ? 'customer.newHeading' : 'customer.one')));

function errorText(code: string | undefined): string[] {
  if (!code) {
    return [];
  }
  return [te(`customer.error.${code}`) ? t(`customer.error.${code}`, { min: settings.value?.minPasswordLength ?? 8 }) : t('form.error.invalid')];
}

function problemText(error: unknown): string {
  if (error instanceof ApiError && error.problem.status === 403) {
    return t('customer.forbidden');
  }
  if (error instanceof ApiError && error.problem.status === 404) {
    return t('customer.notFound');
  }
  return error instanceof ApiError && error.problem.detail ? error.problem.detail : t('error.generic');
}

function apply(data: CustomerDetail): void {
  customer.value = data;
  edit.value = editState(data);
  original.value = editState(data);
  attributeValues.value = initialValues(attributeFormFields(options.value?.attributes.fields ?? [], data.attributes));
  paymentId.value = data.paymentId;
  bankData.value = bankDataState(data, data.paymentId);
  password.value = '';
  passwordRepeat.value = '';
  errors.value = { customer: {}, attributes: {}, address: {} };
}

async function load(): Promise<void> {
  loading.value = true;
  message.value = null;
  customer.value = null;
  try {
    // Together; if both fail, the message is that of the choices
    const record = creating.value ? null : session.api().get<CustomerDetail>(`/customers/${props.id}`);
    record?.catch(() => undefined);
    options.value ??= await session.api().get<CustomerFormOptions>('/customers/form-options');
    if (record === null) {
      edit.value = editState(null);
      edit.value.customerGroupKey = options.value.customerGroups[0]?.key ?? null;
      edit.value.languageShopId = options.value.shops.find((shop) => shop.active)?.id ?? null;
      original.value = null;
      attributeValues.value = initialValues(attributeFormFields(options.value.attributes.fields, {}));
      address.value = addressState(null, options.value.countries[0]?.id ?? null);
      paymentId.value = null;
      bankData.value = bankDataState(null, null);
    } else {
      apply(await record);
    }
  } catch (error) {
    noteMissing(error);
    message.value = { type: 'warning', text: problemText(error) };
  } finally {
    loading.value = false;
  }
}

/** The button in the message of a conflict throws away the input of the form; asks if parts of plugins have some, too. */
async function reload(): Promise<void> {
  if (await confirmDiscard()) {
    await load();
  }
}

async function save(force = false): Promise<void> {
  conflict.value = false;
  message.value = null;
  if (password.value !== passwordRepeat.value) {
    errors.value = { ...errors.value, customer: { ...errors.value.customer, passwordRepeat: 'mismatch' } };
    extensionTabs.value?.showOverview();
    void focusFirstError(() => form.value?.$el ?? null);
    return;
  }
  const body: Record<string, unknown> = { ...changes.value, ...payment.value };
  if (Object.keys(attributeChanges.value).length > 0) {
    body.attributes = attributeChanges.value;
  }
  if (password.value !== '') {
    body.newPassword = password.value;
  }
  saving.value = true;
  try {
    if (creating.value) {
      body.billingAddress = addressBody(address.value, edit.value);
      const created = await session.api().post<CustomerDetail>('/customers', body);
      message.value = { type: 'success', text: t('customer.created', { number: created.number }) };
      await router.replace({ name: 'customer', params: { id: String(created.id) } });
      apply(created);
    } else {
      body.changed = customer.value?.changed ?? null;
      if (force) {
        body.force = true;
      }
      apply(await session.api().put<CustomerDetail>(`/customers/${props.id}`, body));
      message.value = { type: 'success', text: t('customer.saved') };
    }
    // "Save" is disabled now and would take the keyboard focus with it to the top of the page
    void focusIfDisabled(() => messageBox.value?.$el);
  } catch (error) {
    if (error instanceof ApiError && error.problem.status === 409) {
      conflict.value = true;
    } else if (error instanceof ApiError && error.problem.status === 422 && error.problem.errors) {
      errors.value = splitErrors(error.problem.errors);
      message.value = { type: 'error', text: t('customer.invalid') };
      extensionTabs.value?.showOverview();
      void focusFirstError(() => form.value?.$el ?? null);
    } else {
      message.value = { type: 'error', text: problemText(error) };
    }
  } finally {
    saving.value = false;
  }
}

/** After a change of the addresses: show the new default addresses, keep the edits of the form. */
async function reloadAddresses(): Promise<void> {
  if (!customer.value) {
    return;
  }
  try {
    const fresh = await session.api().get<CustomerDetail>(`/customers/${customer.value.id}`);
    // Changing the default address saves the customer too; its new "changed" belongs to this user's own change
    customer.value = { ...customer.value, defaultBillingAddress: fresh.defaultBillingAddress, defaultShippingAddress: fresh.defaultShippingAddress, changed: fresh.changed };
  } catch (error) {
    message.value = { type: 'warning', text: problemText(error) };
  }
}

/** Unlocks an account locked after failed logins (C3a5). */
async function unlock(): Promise<void> {
  if (!customer.value) {
    return;
  }
  acting.value = true;
  try {
    await session.api().post(`/customers/${customer.value.id}/unlock`, {});
    customer.value = { ...customer.value, lockedUntil: null };
    message.value = { type: 'success', text: t('customer.unlocked') };
  } catch (error) {
    message.value = { type: 'error', text: problemText(error) };
  } finally {
    acting.value = false;
  }
}

/** Turns the guest into a customer account (C3a5); only without unsaved changes, because the form is reloaded. */
async function convertGuest(): Promise<void> {
  confirmConvert.value = false;
  if (!customer.value) {
    return;
  }
  acting.value = true;
  try {
    apply(await session.api().post<CustomerDetail>(`/customers/${customer.value.id}/convert-guest`, {}));
    message.value = { type: 'success', text: t('customer.converted', { number: customer.value.number }) };
  } catch (error) {
    const code = error instanceof ApiError ? error.problem.code : undefined;
    message.value = { type: 'error', text: code === 'email_taken' ? t('customer.convertEmailTaken') : code === 'not_guest' ? t('customer.notGuest') : problemText(error) };
  } finally {
    acting.value = false;
  }
}

/** Opens the shop signed in as the customer in a new tab (C3a8), like "Perform order" in the Ext JS backend. */
async function loginAsCustomer(): Promise<void> {
  if (!customer.value) {
    return;
  }
  const id = customer.value.id;
  message.value = null;
  acting.value = true;
  try {
    const opened = await openShopAsCustomer(
      () => session.api().post<CustomerLoginLink>(`/customers/${id}/login-as`, {}),
      (url, target) => window.open(url, target),
    );
    message.value = opened ? { type: 'success', text: t('customer.loginAsOpened') } : { type: 'warning', text: t('customer.loginAsBlocked') };
  } catch (error) {
    const code = error instanceof ApiError ? error.problem.code : undefined;
    message.value = { type: 'error', text: code && te(`customer.loginAsError.${code}`) ? t(`customer.loginAsError.${code}`) : problemText(error) };
  } finally {
    acting.value = false;
  }
}

/** Another payment method: show the bank data stored for it (the Ext JS backend keeps one set per method). */
function selectPayment(id: number | null): void {
  paymentId.value = id;
  bankData.value = bankDataState(creating.value ? null : customer.value, id);
}

function paymentError(field: string): string[] {
  return errorText(errors.value.customer[`paymentData.${field}`]);
}

function newPassword(): void {
  password.value = generatePassword(settings.value?.minPasswordLength ?? 12);
  passwordRepeat.value = password.value;
}

function addressLines(item: CustomerAddress): string[] {
  return [
    [item.company, item.department].filter(Boolean).join(', '),
    [item.title, item.firstname, item.lastname].filter(Boolean).join(' '),
    item.street ?? '',
    item.additionalAddressLine1 ?? '',
    item.additionalAddressLine2 ?? '',
    [item.zipcode, item.city].filter(Boolean).join(' '),
    [item.state, item.country].filter(Boolean).join(', '),
  ].filter((line) => line !== '');
}

function dateTime(value: string | null): string {
  return formatDateTime(value, locale.value);
}

// Tabs, cards and actions of plugins (docs/backend/plugin-sdk-ui.md)
const extensionTabs = ref<{ showOverview: () => void } | null>(null);
const extensionRecord = computed(() => ({ kind: 'customer', recordId: customer.value?.id ?? null, changed: customer.value?.changed ?? null, readonly: !session.can('customer', 'update') }) satisfies RecordOfPage);
const refreshRecord = useRecordRefresh({
  record: customer,
  path: (id) => `/customers/${id}`,
  dirty: () => dirty.value,
  saving: () => saving.value,
  show: apply,
  setChanged: (changed) => { customer.value = customer.value && { ...customer.value, changed }; },
});
const extensionActions = useExtensionActions({ reload: refreshRecord, scope: () => customer.value?.id });

watch(() => props.id, (id, previous) => {
  // after creating, the route changes to the new id while the data is already there
  if (id !== undefined && customer.value?.id === Number(id) && previous === undefined) {
    return;
  }
  void load();
});
onMounted(load);
</script>

<template>
  <PageHeader :title="heading" preview>
    <template #actions>
    <v-btn variant="text" :to="{ name: 'customers' }">{{ t('customer.back') }}</v-btn>
    <ExtensionActions kind="customer" :record-id="extensionRecord.recordId" :runner="extensionActions" />
    <v-btn color="primary" :loading="saving" :disabled="!dirty || loading || !options" @click="save()">{{ creating ? t('customer.create') : t('customer.save') }}</v-btn>
    </template>
  </PageHeader>

  <ExtensionActionMessage :runner="extensionActions" />
  <v-alert v-if="message" ref="messageBox" tabindex="-1" :role="message.type === 'success' ? 'status' : 'alert'" :type="message.type" variant="tonal" class="mb-4" closable @click:close="message = null">{{ message.text }}</v-alert>
  <v-alert v-if="conflict" type="warning" variant="tonal" class="mb-4">
    {{ t('customer.conflict') }}
    <template #append>
      <v-btn variant="text" @click="reload()">{{ t('customer.reload') }}</v-btn>
      <v-btn variant="text" color="warning" @click="save(true)">{{ t('customer.overwrite') }}</v-btn>
    </template>
  </v-alert>
  <v-progress-linear v-if="loading" indeterminate class="mb-4" />

  <ExtensionTabs ref="extensionTabs" v-bind="extensionRecord" @refresh="refreshRecord">
  <v-row v-if="options && (customer || creating)" ref="form">
    <v-col cols="12" lg="8">
      <v-card class="mb-4">
        <v-card-title tag="h2">{{ t('customer.masterData') }}</v-card-title>
        <v-card-text>
          <v-row density="compact">
            <v-col cols="12" md="6">
              <v-text-field v-model="edit.email" :label="t('customers.email')" type="email" autocomplete="off" :error-messages="errorText(errors.customer.email)" />
            </v-col>
            <v-col cols="12" md="6">
              <v-text-field
                v-model="edit.number"
                :label="t('customers.number')"
                :readonly="settings?.managedNumbers"
                :hint="settings?.managedNumbers ? t('customer.numberManaged') : undefined"
                persistent-hint
                :error-messages="errorText(errors.customer.number)"
              />
            </v-col>
            <v-col cols="12" md="6">
              <v-select v-model="edit.customerGroupKey" :items="groupItems" :label="t('customers.customerGroup')" :error-messages="errorText(errors.customer.customerGroupKey)" />
            </v-col>
            <v-col cols="12" md="6">
              <v-select v-model="edit.languageShopId" :items="shopItems" :label="t('customers.shop')" :error-messages="errorText(errors.customer.languageShopId)" />
            </v-col>
            <v-col cols="12" md="6">
              <v-text-field
                v-model="password"
                :label="creating ? t('customer.password') : t('customer.newPassword')"
                type="password"
                autocomplete="new-password"
                :hint="creating ? undefined : t('customer.passwordKeep')"
                persistent-hint
                :error-messages="errorText(errors.customer.newPassword)"
              />
            </v-col>
            <v-col cols="12" md="6">
              <v-text-field v-model="passwordRepeat" :label="t('customer.passwordRepeat')" type="password" autocomplete="new-password" :error-messages="errorText(errors.customer.passwordRepeat)" />
            </v-col>
            <v-col cols="12" class="d-flex flex-wrap align-center ga-4">
              <v-btn variant="tonal" @click="newPassword">{{ t('customer.generate') }}</v-btn>
              <code v-if="password !== '' && password === passwordRepeat" class="text-body-2">{{ password }}</code>
              <v-spacer />
              <v-switch v-model="edit.active" :label="t('customers.active')" color="primary" hide-details />
            </v-col>
            <v-col v-if="customer?.lockedUntil" cols="12">
              <v-alert type="info" variant="tonal" density="compact">
                {{ t('customer.locked', { until: dateTime(customer.lockedUntil) }) }}
                <template #append>
                  <v-btn variant="tonal" size="small" :loading="acting" @click="unlock">{{ t('customer.unlock') }}</v-btn>
                </template>
              </v-alert>
            </v-col>
          </v-row>
        </v-card-text>
      </v-card>

      <v-card class="mb-4">
        <v-card-title tag="h2">{{ t('customer.personalData') }}</v-card-title>
        <v-card-text>
          <v-row density="compact">
            <v-col cols="12" md="4">
              <v-select v-model="edit.salutation" :items="salutationItems" :label="t('customers.salutation')" :clearable="!settings?.salutationRequired" :error-messages="errorText(errors.customer.salutation)" />
            </v-col>
            <v-col cols="12" md="8">
              <v-text-field v-model="edit.title" :label="t('customers.title')" :error-messages="errorText(errors.customer.title)" />
            </v-col>
            <v-col cols="12" md="6">
              <v-text-field v-model="edit.firstname" :label="t('customers.firstname')" :error-messages="errorText(errors.customer.firstname)" />
            </v-col>
            <v-col cols="12" md="6">
              <v-text-field v-model="edit.lastname" :label="t('customers.lastname')" :error-messages="errorText(errors.customer.lastname)" />
            </v-col>
            <v-col cols="12" md="6">
              <v-text-field v-model="edit.birthday" :label="t('customers.birthday')" type="date" :error-messages="errorText(errors.customer.birthday)" />
            </v-col>
          </v-row>
        </v-card-text>
      </v-card>

      <v-card v-if="creating" class="mb-4">
        <v-card-title tag="h2">{{ t('customer.address') }}</v-card-title>
        <v-card-text>
          <AddressFields v-model="address" :options="options" :errors="errors.address" />
        </v-card-text>
      </v-card>

      <v-card class="mb-4">
        <v-card-title tag="h2">{{ t('customer.payment') }}</v-card-title>
        <v-card-text>
          <v-row density="compact">
            <v-col cols="12" md="6">
              <v-select
                :model-value="paymentId"
                :items="paymentItems"
                :label="t('customer.paymentMethod')"
                :placeholder="creating ? t('customer.paymentDefault') : undefined"
                :persistent-placeholder="creating"
                :clearable="creating"
                :hint="t('customer.paymentHint')"
                persistent-hint
                :error-messages="errorText(errors.customer.paymentId)"
                @update:model-value="selectPayment"
              />
            </v-col>
            <template v-if="paymentKind === 'sepa'">
              <v-col cols="12" md="6">
                <v-text-field v-model="bankData.iban" :label="t('customer.iban')" autocomplete="off" :error-messages="paymentError('iban')" />
              </v-col>
              <v-col v-if="options.paymentSettings.showBic || options.paymentSettings.bicRequired" cols="12" md="6">
                <v-text-field v-model="bankData.bic" :label="options.paymentSettings.bicRequired ? t('customer.bic') : t('customer.bicOptional')" autocomplete="off" :error-messages="paymentError('bic')" />
              </v-col>
              <v-col cols="12" md="6">
                <v-text-field v-model="bankData.bankName" :label="t('customer.bankName')" autocomplete="off" :error-messages="paymentError('bankName')" />
              </v-col>
              <v-col cols="12">
                <v-checkbox v-model="bankData.useBillingData" :label="t('customer.useBillingData')" hide-details />
              </v-col>
            </template>
            <template v-else-if="paymentKind === 'debit'">
              <v-col cols="12" md="6">
                <v-text-field v-model="bankData.accountHolder" :label="t('customer.accountHolder')" autocomplete="off" :error-messages="paymentError('accountHolder')" />
              </v-col>
              <v-col cols="12" md="6">
                <v-text-field v-model="bankData.accountNumber" :label="t('customer.accountNumber')" autocomplete="off" :error-messages="paymentError('accountNumber')" />
              </v-col>
              <v-col cols="12" md="6">
                <v-text-field v-model="bankData.bankCode" :label="t('customer.bankCode')" autocomplete="off" :error-messages="paymentError('bankCode')" />
              </v-col>
              <v-col cols="12" md="6">
                <v-text-field v-model="bankData.bankName" :label="t('customer.bankName')" autocomplete="off" :error-messages="paymentError('bankName')" />
              </v-col>
            </template>
          </v-row>
        </v-card-text>
      </v-card>

      <CustomerAddresses v-if="customer" :customer-id="customer.id" :options="options" class="mb-4" @changed="reloadAddresses" />
      <CustomerOrders v-if="customer" :customer-id="customer.id" class="mb-4" />

      <v-card class="mb-4">
        <v-card-title tag="h2">{{ t('customer.comment') }}</v-card-title>
        <v-card-text>
          <v-textarea v-model="edit.internalComment" :aria-label="t('customer.comment')" :hint="t('customer.commentHint')" persistent-hint auto-grow rows="2" :error-messages="errorText(errors.customer.internalComment)" />
        </v-card-text>
      </v-card>

      <v-card v-if="attributeFields.length > 0 || options.attributes.unsupported.length > 0" class="mb-4">
        <v-card-title tag="h2">{{ t('customer.attributes') }}</v-card-title>
        <v-card-text>
          <ConfigForm v-model="attributeValues" :fields="attributeFields" :errors="errors.attributes" :reset="new Set()" :resettable="false" />
          <v-alert v-if="options.attributes.unsupported.length > 0" type="info" variant="tonal" density="compact" class="mt-2">
            {{ t('customer.unsupportedAttributes', { fields: options.attributes.unsupported.map((field) => field.label).join(', ') }) }}
          </v-alert>
        </v-card-text>
      </v-card>
      <ExtensionCards v-bind="extensionRecord" kind="customer" position="main" @refresh="refreshRecord" />
    </v-col>

    <v-col v-if="customer" cols="12" lg="4">
      <v-card class="mb-4">
        <v-card-title tag="h2">{{ t('customer.info') }}</v-card-title>
        <v-card-text>
          <v-alert v-if="customer.guest" type="info" variant="tonal" density="compact" class="mb-2">
            {{ t('customer.guestHint') }}
            <div class="mt-2">
              <v-btn variant="tonal" size="small" :disabled="dirty" :loading="acting" @click="confirmConvert = true">{{ t('customer.convert') }}</v-btn>
              <div v-if="dirty" class="text-caption mt-1">{{ t('customer.convertSaveFirst') }}</div>
            </div>
          </v-alert>
          <v-dialog v-model="confirmConvert" max-width="480">
            <v-card>
              <v-card-title tag="h2">{{ t('customer.convert') }}</v-card-title>
              <v-card-text>{{ t('customer.convertConfirm') }}</v-card-text>
              <v-card-actions>
                <v-spacer />
                <v-btn @click="confirmConvert = false">{{ t('customers.cancel') }}</v-btn>
                <v-btn color="primary" variant="flat" @click="convertGuest">{{ t('customer.convert') }}</v-btn>
              </v-card-actions>
            </v-card>
          </v-dialog>
          <div v-if="customer.canLoginAs" class="mb-3">
            <v-btn variant="tonal" size="small" :loading="acting" @click="loginAsCustomer">{{ t('customer.loginAs') }}</v-btn>
            <div class="text-caption mt-1">{{ t('customer.loginAsHint') }}</div>
          </div>
          <dl class="info-list">
            <dt>{{ t('customer.registered') }}</dt><dd>{{ dateTime(customer.firstLogin) }}</dd>
            <dt>{{ t('customers.lastLogin') }}</dt><dd>{{ dateTime(customer.lastLogin) }}</dd>
            <dt>{{ t('customer.language') }}</dt><dd>{{ customer.languageShop ?? '–' }}</dd>
            <dt>{{ t('customers.shop') }}</dt><dd>{{ customer.shop ?? '–' }}</dd>
            <dt>{{ t('customer.orders') }}</dt><dd>{{ customer.stats.orderCount }}</dd>
            <dt>{{ t('customer.amount') }}</dt><dd>{{ formatAmount(customer.stats.amount, locale) }}</dd>
            <dt>{{ t('customer.paymentFailures') }}</dt><dd>{{ formatAmount(customer.stats.paymentFailureAmount, locale) }}</dd>
            <dt>{{ t('customers.birthday') }}</dt><dd>{{ formatDate(customer.birthday, locale) }}</dd>
            <dt>{{ t('customers.newsletter') }}</dt><dd>{{ customer.newsletter ? t('customers.yes') : t('customers.no') }}</dd>
          </dl>
        </v-card-text>
      </v-card>

      <v-card class="mb-4">
        <v-card-title tag="h2">{{ t('customer.streams') }}</v-card-title>
        <v-card-text>
          <div v-if="customer.streams.length > 0" class="d-flex flex-wrap ga-2">
            <v-chip v-for="stream in customer.streams" :key="stream.id" size="small" :to="{ name: 'customer-stream', params: { id: String(stream.id) } }">{{ stream.name }}</v-chip>
          </div>
          <span v-else>{{ t('customer.noStreams') }}</span>
        </v-card-text>
      </v-card>

      <v-card v-for="kind in (['defaultBillingAddress', 'defaultShippingAddress'] as const)" :key="kind" class="mb-4">
        <v-card-title tag="h2">{{ t(`customer.${kind}`) }}</v-card-title>
        <v-card-text>
          <template v-if="customer[kind]">
            <div v-for="(line, index) in addressLines(customer[kind]!)" :key="index">{{ line }}</div>
            <div v-if="customer[kind]!.phone" class="mt-1">{{ customer[kind]!.phone }}</div>
          </template>
          <span v-else>–</span>
        </v-card-text>
      </v-card>
      <ExtensionCards v-bind="extensionRecord" kind="customer" position="side" @refresh="refreshRecord" />
    </v-col>
  </v-row>
  </ExtensionTabs>
</template>

<style scoped>
:deep(.v-card-title) {
  white-space: normal;
}
.info-list {
  display: grid;
  grid-template-columns: max-content 1fr;
  gap: 4px 16px;
}
.info-list dt {
  color: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
}
.info-list dd {
  margin: 0;
}
</style>

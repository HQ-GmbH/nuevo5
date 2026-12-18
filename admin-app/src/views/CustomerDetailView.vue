<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Customer detail (C3a2, preview): master data, personal data, comment, free text fields, key figures and default
// addresses; creating a customer with the first address. Saves through PUT/POST /v1/customers.
import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../api/client';
import type { CustomerAddress, CustomerDetail, CustomerFormOptions, FieldValue } from '../api/types';
import ConfigForm from '../components/ConfigForm.vue';
import { attributeFormFields, changedFields, editState, formatAmount, formatDate, generatePassword, splitErrors, type CustomerEdit } from '../customers';
import { changedValues, initialValues } from '../forms';
import ShellLayout from '../layouts/ShellLayout.vue';
import { useSessionStore } from '../stores/session';

const props = defineProps<{ id?: string }>();
const { t, te, locale } = useI18n();
const router = useRouter();
const session = useSessionStore();

const options = ref<CustomerFormOptions | null>(null);
const customer = ref<CustomerDetail | null>(null);
const edit = ref<CustomerEdit>(editState(null));
const original = ref<CustomerEdit | null>(null);
const password = ref('');
const passwordRepeat = ref('');
const attributeValues = ref<Record<string, FieldValue>>({});
const address = ref<Record<string, string | number | null>>({ countryId: null, stateId: null });
const errors = ref<{ customer: Record<string, string>; attributes: Record<string, string>; address: Record<string, string> }>({ customer: {}, attributes: {}, address: {} });
const loading = ref(false);
const saving = ref(false);
const conflict = ref(false);
const message = ref<{ type: 'success' | 'warning' | 'error'; text: string } | null>(null);

const creating = computed(() => props.id === undefined);
const attributeFields = computed(() => (options.value ? attributeFormFields(options.value.attributes.fields, customer.value?.attributes ?? {}) : []));
const attributeChanges = computed(() => changedValues(attributeFields.value, attributeValues.value));
const changes = computed(() => changedFields(creating.value ? null : original.value, edit.value));
const dirty = computed(() => creating.value || Object.keys(changes.value).length > 0 || Object.keys(attributeChanges.value).length > 0 || password.value !== '');
const settings = computed(() => options.value?.settings);
const groupItems = computed(() => (options.value?.customerGroups ?? []).map((group) => ({ title: group.name, value: group.key })));
const shopItems = computed(() => (options.value?.shops ?? []).map((shop) => ({ title: shop.active ? shop.name : `${shop.name} (${t('customer.inactive')})`, value: shop.id, props: { disabled: !shop.active } })));
const salutationItems = computed(() => (options.value?.salutations ?? []).map((item) => ({ title: item.label, value: item.value })));
const countryItems = computed(() => (options.value?.countries ?? []).map((country) => ({ title: country.active ? country.name : `${country.name} (${t('customer.inactive')})`, value: country.id })));
const country = computed(() => options.value?.countries.find((item) => item.id === address.value.countryId) ?? null);
const stateItems = computed(() => (country.value?.states ?? []).map((state) => ({ title: state.name, value: state.id })));
const heading = computed(() => (customer.value ? t('customer.heading', { name: `${customer.value.firstname} ${customer.value.lastname}`.trim(), number: customer.value.number }) : t('customer.newHeading')));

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
  password.value = '';
  passwordRepeat.value = '';
  errors.value = { customer: {}, attributes: {}, address: {} };
}

async function load(): Promise<void> {
  loading.value = true;
  message.value = null;
  customer.value = null;
  try {
    options.value ??= await session.api().get<CustomerFormOptions>('/customers/form-options');
    if (creating.value) {
      edit.value = editState(null);
      edit.value.customerGroupKey = options.value.customerGroups[0]?.key ?? null;
      edit.value.languageShopId = options.value.shops.find((shop) => shop.active)?.id ?? null;
      original.value = null;
      attributeValues.value = initialValues(attributeFormFields(options.value.attributes.fields, {}));
      address.value = { countryId: options.value.countries[0]?.id ?? null, stateId: null };
    } else {
      apply(await session.api().get<CustomerDetail>(`/customers/${props.id}`));
    }
  } catch (error) {
    message.value = { type: 'warning', text: problemText(error) };
  } finally {
    loading.value = false;
  }
}

/** Address of a new customer; salutation, title and name default to the personal data. */
function addressBody(): Record<string, string | number | null> {
  const body: Record<string, string | number | null> = {
    salutation: edit.value.salutation || null,
    title: edit.value.title || null,
    firstname: edit.value.firstname || null,
    lastname: edit.value.lastname || null,
  };
  for (const name of Object.keys(body)) {
    if (body[name] === null) {
      delete body[name];
    }
  }
  for (const [name, value] of Object.entries(address.value)) {
    if (value !== null && value !== '') {
      body[name] = value;
    }
  }
  return body;
}

async function save(force = false): Promise<void> {
  conflict.value = false;
  message.value = null;
  if (password.value !== passwordRepeat.value) {
    errors.value = { ...errors.value, customer: { ...errors.value.customer, passwordRepeat: 'mismatch' } };
    return;
  }
  const body: Record<string, unknown> = { ...changes.value };
  if (Object.keys(attributeChanges.value).length > 0) {
    body.attributes = attributeChanges.value;
  }
  if (password.value !== '') {
    body.newPassword = password.value;
  }
  saving.value = true;
  try {
    if (creating.value) {
      body.billingAddress = addressBody();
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
  } catch (error) {
    if (error instanceof ApiError && error.problem.status === 409) {
      conflict.value = true;
    } else if (error instanceof ApiError && error.problem.status === 422 && error.problem.errors) {
      errors.value = splitErrors(error.problem.errors);
      message.value = { type: 'error', text: t('customer.invalid') };
    } else {
      message.value = { type: 'error', text: problemText(error) };
    }
  } finally {
    saving.value = false;
  }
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
  return value ? new Intl.DateTimeFormat(locale.value, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value)) : '–';
}

watch(() => address.value.countryId, () => {
  address.value.stateId = null;
});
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
  <ShellLayout>
    <div class="d-flex align-center flex-wrap ga-2 mb-2">
      <h1 class="text-h4">{{ heading }}</h1>
      <v-chip size="small" color="primary" variant="tonal">{{ t('customers.preview') }}</v-chip>
      <v-spacer />
      <v-btn variant="text" :to="{ name: 'customers' }">{{ t('customer.back') }}</v-btn>
      <v-btn color="primary" :loading="saving" :disabled="!dirty || loading || !options" @click="save()">{{ creating ? t('customer.create') : t('customer.save') }}</v-btn>
    </div>

    <v-alert v-if="message" :type="message.type" variant="tonal" class="mb-4" closable @click:close="message = null">{{ message.text }}</v-alert>
    <v-alert v-if="conflict" type="warning" variant="tonal" class="mb-4">
      {{ t('customer.conflict') }}
      <template #append>
        <v-btn variant="text" @click="load()">{{ t('customer.reload') }}</v-btn>
        <v-btn variant="text" color="warning" @click="save(true)">{{ t('customer.overwrite') }}</v-btn>
      </template>
    </v-alert>
    <v-progress-linear v-if="loading" indeterminate class="mb-4" />

    <v-row v-if="options && (customer || creating)">
      <v-col cols="12" lg="8">
        <v-card :title="t('customer.masterData')" class="mb-4">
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
                <v-alert type="info" variant="tonal" density="compact">{{ t('customer.locked', { until: dateTime(customer.lockedUntil) }) }}</v-alert>
              </v-col>
            </v-row>
          </v-card-text>
        </v-card>

        <v-card :title="t('customer.personalData')" class="mb-4">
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

        <v-card v-if="creating" :title="t('customer.address')" class="mb-4">
          <v-card-text>
            <v-row density="compact">
              <v-col cols="12" md="4"><v-text-field v-model="address.company" :label="t('customers.company')" :error-messages="errorText(errors.address.company)" /></v-col>
              <v-col cols="12" md="4"><v-text-field v-model="address.department" :label="t('customer.department')" :error-messages="errorText(errors.address.department)" /></v-col>
              <v-col cols="12" md="4"><v-text-field v-model="address.vatId" :label="t('customer.vatId')" :error-messages="errorText(errors.address.vatId)" /></v-col>
              <v-col cols="12" md="4"><v-select v-model="address.salutation" :items="salutationItems" :label="t('customers.salutation')" :error-messages="errorText(errors.address.salutation)" /></v-col>
              <v-col cols="12" md="8"><v-text-field v-model="address.title" :label="t('customers.title')" :error-messages="errorText(errors.address.title)" /></v-col>
              <v-col cols="12" md="6"><v-text-field v-model="address.firstname" :label="t('customers.firstname')" :error-messages="errorText(errors.address.firstname)" /></v-col>
              <v-col cols="12" md="6"><v-text-field v-model="address.lastname" :label="t('customers.lastname')" :error-messages="errorText(errors.address.lastname)" /></v-col>
              <v-col cols="12"><v-text-field v-model="address.street" :label="t('customer.street')" :error-messages="errorText(errors.address.street)" /></v-col>
              <v-col v-if="settings?.showAdditionalAddressLine1" cols="12" md="6"><v-text-field v-model="address.additionalAddressLine1" :label="t('customer.additionalAddressLine1')" :error-messages="errorText(errors.address.additionalAddressLine1)" /></v-col>
              <v-col v-if="settings?.showAdditionalAddressLine2" cols="12" md="6"><v-text-field v-model="address.additionalAddressLine2" :label="t('customer.additionalAddressLine2')" :error-messages="errorText(errors.address.additionalAddressLine2)" /></v-col>
              <v-col cols="12" md="4"><v-text-field v-model="address.zipcode" :label="t('customers.zipcode')" :error-messages="errorText(errors.address.zipcode)" /></v-col>
              <v-col cols="12" md="8"><v-text-field v-model="address.city" :label="t('customers.city')" :error-messages="errorText(errors.address.city)" /></v-col>
              <v-col cols="12" md="6"><v-autocomplete v-model="address.countryId" :items="countryItems" :label="t('customers.country')" :error-messages="errorText(errors.address.countryId)" /></v-col>
              <v-col v-if="stateItems.length > 0" cols="12" md="6"><v-select v-model="address.stateId" :items="stateItems" :label="t('customer.state')" :clearable="!country?.stateRequired" :error-messages="errorText(errors.address.stateId)" /></v-col>
              <v-col v-if="settings?.showPhone" cols="12" md="6"><v-text-field v-model="address.phone" :label="t('customer.phone')" :error-messages="errorText(errors.address.phone)" /></v-col>
            </v-row>
          </v-card-text>
        </v-card>

        <v-card :title="t('customer.comment')" class="mb-4">
          <v-card-text>
            <v-textarea v-model="edit.internalComment" :hint="t('customer.commentHint')" persistent-hint auto-grow rows="2" :error-messages="errorText(errors.customer.internalComment)" />
          </v-card-text>
        </v-card>

        <v-card v-if="attributeFields.length > 0 || options.attributes.unsupported.length > 0" :title="t('customer.attributes')" class="mb-4">
          <v-card-text>
            <ConfigForm v-model="attributeValues" :fields="attributeFields" :errors="errors.attributes" :reset="new Set()" :resettable="false" />
            <v-alert v-if="options.attributes.unsupported.length > 0" type="info" variant="tonal" density="compact" class="mt-2">
              {{ t('customer.unsupportedAttributes', { fields: options.attributes.unsupported.map((field) => field.label).join(', ') }) }}
            </v-alert>
          </v-card-text>
        </v-card>
      </v-col>

      <v-col v-if="customer" cols="12" lg="4">
        <v-card :title="t('customer.info')" class="mb-4">
          <v-card-text>
            <v-alert v-if="customer.guest" type="info" variant="tonal" density="compact" class="mb-2">{{ t('customer.guestHint') }}</v-alert>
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

        <v-card :title="t('customer.streams')" class="mb-4">
          <v-card-text>
            <div v-if="customer.streams.length > 0" class="d-flex flex-wrap ga-2">
              <v-chip v-for="stream in customer.streams" :key="stream.id" size="small">{{ stream.name }}</v-chip>
            </div>
            <span v-else>{{ t('customer.noStreams') }}</span>
          </v-card-text>
        </v-card>

        <v-card v-for="kind in (['defaultBillingAddress', 'defaultShippingAddress'] as const)" :key="kind" :title="t(`customer.${kind}`)" class="mb-4">
          <v-card-text>
            <template v-if="customer[kind]">
              <div v-for="(line, index) in addressLines(customer[kind]!)" :key="index">{{ line }}</div>
              <div v-if="customer[kind]!.phone" class="mt-1">{{ customer[kind]!.phone }}</div>
            </template>
            <span v-else>–</span>
          </v-card-text>
        </v-card>
      </v-col>
    </v-row>
  </ShellLayout>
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

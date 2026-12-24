<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Addresses of a customer (C3a3), as the tab "Addresses" of the customer window of the Ext JS backend: list,
// create, change, delete, default billing and shipping address, free text fields.
import { mdiDelete, mdiPencil } from '@mdi/js';
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { FieldValue } from '../../api/types/common';
import type { CustomerAddressItem, CustomerAddressList, CustomerFormOptions } from '../../api/types/customers';
import { addressBody, addressState, attributeFormFields, splitErrors, type AddressEdit } from './customers';
import { changedValues, initialValues } from '../../forms';
import { useSessionStore } from '../../stores/session';
import AddressFields from './AddressFields.vue';
import ConfigForm from '../../components/ConfigForm.vue';

const props = defineProps<{ customerId: number; options: CustomerFormOptions }>();
const emit = defineEmits<{ changed: [] }>();
const { t } = useI18n();
const session = useSessionStore();

const list = ref<CustomerAddressList | null>(null);
const loading = ref(false);
const message = ref<{ type: 'success' | 'warning' | 'error'; text: string } | null>(null);

// dialog
const dialog = ref(false);
const editing = ref<CustomerAddressItem | null>(null);
const address = ref<AddressEdit>(addressState(null));
const defaultBilling = ref(false);
const defaultShipping = ref(false);
const attributeValues = ref<Record<string, FieldValue>>({});
const errors = ref<{ address: Record<string, string>; attributes: Record<string, string> }>({ address: {}, attributes: {} });
const saving = ref(false);
const deleting = ref<CustomerAddressItem | null>(null);

const attributeFields = computed(() => attributeFormFields(list.value?.attributes.fields ?? [], editing.value?.attributes ?? {}));
const headers = computed(() => [
  { title: t('address.default'), key: 'default', sortable: false },
  { title: t('customers.company'), key: 'company', sortable: false },
  { title: t('address.name'), key: 'name', sortable: false },
  { title: t('customer.street'), key: 'street', sortable: false },
  { title: t('address.place'), key: 'place', sortable: false },
  { title: t('customers.country'), key: 'country', sortable: false },
  ...(props.options.settings.showPhone ? [{ title: t('customer.phone'), key: 'phone', sortable: false }] : []),
  { title: t('list.actions'), key: 'actions', sortable: false, align: 'end' as const },
]);

function problemText(error: unknown): string {
  if (error instanceof ApiError && error.problem.status === 403) {
    return t('customer.forbidden');
  }
  if (error instanceof ApiError && error.problem.status === 409) {
    return t('address.defaultNotDeletable');
  }
  return error instanceof ApiError && error.problem.detail ? error.problem.detail : t('error.generic');
}

async function load(): Promise<void> {
  loading.value = true;
  try {
    list.value = await session.api().get<CustomerAddressList>(`/customers/${props.customerId}/addresses`);
  } catch (error) {
    message.value = { type: 'warning', text: problemText(error) };
  } finally {
    loading.value = false;
  }
}

function open(item: CustomerAddressItem | null): void {
  editing.value = item;
  address.value = addressState(item, props.options.countries[0]?.id ?? null);
  defaultBilling.value = item?.defaultBilling ?? false;
  defaultShipping.value = item?.defaultShipping ?? false;
  attributeValues.value = initialValues(attributeFormFields(list.value?.attributes.fields ?? [], item?.attributes ?? {}));
  errors.value = { address: {}, attributes: {} };
  dialog.value = true;
}

async function save(): Promise<void> {
  saving.value = true;
  message.value = null;
  const body: Record<string, unknown> = { ...addressBody(address.value), defaultBilling: defaultBilling.value, defaultShipping: defaultShipping.value };
  const attributes = changedValues(attributeFields.value, attributeValues.value);
  if (Object.keys(attributes).length > 0) {
    body.attributes = attributes;
  }
  try {
    if (editing.value) {
      await session.api().put(`/customers/${props.customerId}/addresses/${editing.value.id}`, body);
    } else {
      await session.api().post(`/customers/${props.customerId}/addresses`, body);
    }
    dialog.value = false;
    message.value = { type: 'success', text: t('address.saved') };
    await load();
    emit('changed');
  } catch (error) {
    if (error instanceof ApiError && error.problem.status === 422 && error.problem.errors) {
      // field names of the address come without prefix here
      const split = splitErrors(error.problem.errors);
      errors.value = { address: split.customer, attributes: split.attributes };
    } else {
      message.value = { type: 'error', text: problemText(error) };
      dialog.value = false;
    }
  } finally {
    saving.value = false;
  }
}

async function remove(): Promise<void> {
  const item = deleting.value;
  deleting.value = null;
  if (!item) {
    return;
  }
  message.value = null;
  try {
    await session.api().delete(`/customers/${props.customerId}/addresses/${item.id}`);
    message.value = { type: 'success', text: t('address.deleted') };
    await load();
  } catch (error) {
    message.value = { type: 'error', text: problemText(error) };
  }
}

function name(item: CustomerAddressItem): string {
  return [item.title, item.firstname, item.lastname].filter(Boolean).join(' ');
}

onMounted(load);
</script>

<template>
  <v-card>
    <v-card-title class="d-flex align-center flex-wrap ga-2">
      <h2>{{ t('address.title') }}</h2>
      <v-spacer />
      <v-btn variant="tonal" color="primary" :disabled="!list" @click="open(null)">{{ t('address.add') }}</v-btn>
    </v-card-title>
    <v-card-text>
      <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="mb-2" closable @click:close="message = null">{{ message.text }}</v-alert>
      <v-data-table
        :headers="headers"
        :items="list?.items ?? []"
        :loading="loading"
        :items-per-page="-1"
        hide-default-footer
        density="compact"
        :no-data-text="t('address.none')"
      >
        <template #item.default="{ item }">
          <div class="d-flex flex-column ga-1 py-1">
            <v-chip v-if="item.defaultBilling" size="x-small" color="primary" variant="tonal" :title="t('customer.defaultBillingAddress')">{{ t('address.billing') }}</v-chip>
            <v-chip v-if="item.defaultShipping" size="x-small" color="primary" variant="tonal" :title="t('customer.defaultShippingAddress')">{{ t('address.shipping') }}</v-chip>
          </div>
        </template>
        <template #item.company="{ item }">
          <strong v-if="item.company">{{ item.company }}</strong>
          <div v-if="item.department">{{ item.department }}</div>
          <div v-if="item.vatId" class="text-medium-emphasis">{{ item.vatId }}</div>
        </template>
        <template #item.name="{ item }">{{ name(item) }}</template>
        <template #item.street="{ item }">
          <div>{{ item.street }}</div>
          <div v-if="item.additionalAddressLine1">{{ item.additionalAddressLine1 }}</div>
          <div v-if="item.additionalAddressLine2">{{ item.additionalAddressLine2 }}</div>
        </template>
        <template #item.place="{ item }">{{ [item.zipcode, item.city].filter(Boolean).join(' ') }}</template>
        <template #item.country="{ item }">{{ [item.state, item.country].filter(Boolean).join(', ') }}</template>
        <template #item.actions="{ item }">
          <v-btn :icon="mdiPencil" variant="text" size="small" :aria-label="t('address.edit')" @click="open(item)" />
          <v-btn
            v-if="!item.defaultBilling && !item.defaultShipping"
            :icon="mdiDelete"
            variant="text"
            size="small"
            :aria-label="t('address.delete')"
            @click="deleting = item"
          />
        </template>
      </v-data-table>
    </v-card-text>

    <v-dialog v-model="dialog" max-width="900" scrollable>
      <v-card>
        <v-card-title tag="h2">{{ editing ? t('address.edit') : t('address.add') }}</v-card-title>
        <v-card-text>
          <AddressFields v-model="address" :options="options" :errors="errors.address" />
          <div class="d-flex flex-wrap ga-4">
            <v-checkbox v-model="defaultBilling" :label="t('address.asDefaultBilling')" :disabled="editing?.defaultBilling" hide-details />
            <v-checkbox v-model="defaultShipping" :label="t('address.asDefaultShipping')" :disabled="editing?.defaultShipping" hide-details />
          </div>
          <template v-if="attributeFields.length > 0">
            <h3 class="mt-4 mb-2">{{ t('customer.attributes') }}</h3>
            <ConfigForm v-model="attributeValues" :fields="attributeFields" :errors="errors.attributes" :reset="new Set()" :resettable="false" />
          </template>
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn :disabled="saving" @click="dialog = false">{{ t('customers.cancel') }}</v-btn>
          <v-btn color="primary" :loading="saving" @click="save">{{ t('customer.save') }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <v-dialog :model-value="deleting !== null" max-width="480" @update:model-value="deleting = null">
      <v-card>
        <v-card-title tag="h2">{{ t('address.confirmDelete') }}</v-card-title>
        <v-card-text>{{ deleting ? `${name(deleting)}, ${deleting.street}, ${deleting.zipcode} ${deleting.city}` : '' }}</v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn @click="deleting = null">{{ t('customers.cancel') }}</v-btn>
          <v-btn color="error" @click="remove">{{ t('customers.delete') }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </v-card>
</template>

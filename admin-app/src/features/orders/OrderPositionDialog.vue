<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Add or change a position of an order (C3b5), as the row editor of the tab "Positions" in the Ext JS order module:
// product search with the price for the quantity, number, name, quantity, price, tax, status and free text fields.
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { FieldValue } from '../../api/types/common';
import type { OrderPosition, OrderPositionOptions, OrderPositionsResult, OrderProduct } from '../../api/types/orders';
import { attributeFormFields, formatMoney } from '../customers/customers';
import { changedValues, errorsByField, initialValues } from '../../forms';
import { decimalSeparator, positionBody, positionEditState, type PositionEdit } from './orders';
import { useSessionStore } from '../../stores/session';
import ConfigForm from '../../components/ConfigForm.vue';

const props = defineProps<{
  orderId: number;
  currency: string;
  changed: string | null;
  /** null adds a new position */
  position: OrderPosition | null;
  options: OrderPositionOptions;
}>();
const open = defineModel<boolean>({ required: true });
const emit = defineEmits<{ saved: [result: OrderPositionsResult] }>();
const { t, te, locale } = useI18n();
const session = useSessionStore();

const edit = ref<PositionEdit>(positionEditState(null));
const original = ref<PositionEdit | null>(null);
const attributeValues = ref<Record<string, FieldValue>>({});
const errors = ref<Record<string, string>>({});
const saving = ref(false);
const conflict = ref(false);
const message = ref<string | null>(null);
const search = ref('');
const products = ref<OrderProduct[]>([]);
const searching = ref(false);
const product = ref<OrderProduct | null>(null);
let searchRequest = 0;
let searchTimer: ReturnType<typeof setTimeout> | undefined;

const attributeFields = computed(() => attributeFormFields(props.options.attributes.fields, props.position?.attributes ?? {}));
const attributeChanges = computed(() => changedValues(attributeFields.value, attributeValues.value));
const attributeErrors = computed(() => Object.fromEntries(Object.entries(errors.value).filter(([key]) => key.startsWith('attributes.')).map(([key, code]) => [key.slice(11), code])));
const body = computed(() => positionBody(original.value, edit.value, attributeChanges.value));
const dirty = computed(() => Object.keys(body.value).length > 0);
const taxes = computed(() => props.options.taxes.map((tax) => ({ ...tax, title: `${tax.name} (${new Intl.NumberFormat(locale.value).format(tax.rate)} %)` })));

watch(open, (value) => {
  if (value) {
    const decimal = decimalSeparator(locale.value);
    edit.value = positionEditState(props.position, decimal);
    original.value = props.position ? positionEditState(props.position, decimal) : null;
    attributeValues.value = initialValues(attributeFields.value);
    errors.value = {};
    conflict.value = false;
    message.value = null;
    search.value = '';
    products.value = [];
    product.value = null;
  }
}, { immediate: true });

watch(search, (value) => {
  clearTimeout(searchTimer);
  const text = (value ?? '').trim();
  if (text.length < 2 || (product.value && text === productTitle(product.value))) {
    return;
  }
  searchTimer = setTimeout(() => void findProducts(text), 300);
});

async function findProducts(text: string): Promise<void> {
  const current = ++searchRequest;
  searching.value = true;
  const quantity = /^\d+$/.test(edit.value.quantity.trim()) && Number(edit.value.quantity) > 0 ? Number(edit.value.quantity) : 1;
  try {
    const result = await session.api().get<{ items: OrderProduct[] }>(
      `/orders/${props.orderId}/product-search?search=${encodeURIComponent(text)}&quantity=${quantity}`,
    );
    if (current === searchRequest) {
      products.value = result.items;
    }
  } catch {
    if (current === searchRequest) {
      products.value = [];
    }
  } finally {
    if (current === searchRequest) {
      searching.value = false;
    }
  }
}

function productTitle(item: OrderProduct): string {
  return `${item.number} – ${item.name}`;
}

function productDetails(item: OrderProduct): string {
  return [
    item.supplier,
    t('orderPosition.stock', { stock: item.inStock }),
    item.price === null ? t('orderPosition.noPrice') : formatMoney(item.price, props.currency, locale.value),
    item.active ? null : t('orderPosition.inactive'),
  ].filter((part): part is string => part !== null && part !== '').join(' · ');
}

/** A product from the search fills number, name, tax and the price for the quantity. */
function choose(item: OrderProduct | null): void {
  product.value = item;
  if (!item) {
    return;
  }
  edit.value.articleNumber = item.number;
  edit.value.articleName = item.name;
  edit.value.taxId = item.taxId;
  if (item.price !== null) {
    edit.value.price = item.price.toFixed(2).replace('.', decimalSeparator(locale.value));
  }
}

function errorText(code: string | undefined): string[] {
  if (!code) {
    return [];
  }
  return [te(`orderPosition.error.${code}`) ? t(`orderPosition.error.${code}`) : t('form.error.invalid')];
}

async function save(force = false): Promise<void> {
  saving.value = true;
  conflict.value = false;
  message.value = null;
  errors.value = {};
  const data = { ...body.value, changed: props.changed ?? null, ...(force ? { force: true } : {}) };
  try {
    const result = props.position
      ? await session.api().put<OrderPositionsResult>(`/orders/${props.orderId}/positions/${props.position.id}`, data)
      : await session.api().post<OrderPositionsResult>(`/orders/${props.orderId}/positions`, data);
    open.value = false;
    emit('saved', result);
  } catch (error) {
    if (error instanceof ApiError && error.problem.status === 409) {
      conflict.value = true;
    } else if (error instanceof ApiError && error.problem.status === 422 && error.problem.errors) {
      errors.value = errorsByField(error.problem.errors);
      message.value = t('order.invalid');
    } else if (error instanceof ApiError && error.problem.status === 403) {
      message.value = t('order.forbidden');
    } else if (error instanceof ApiError && error.problem.status === 404) {
      message.value = t('orderPosition.gone');
    } else {
      message.value = error instanceof ApiError && error.problem.detail ? error.problem.detail : t('error.generic');
    }
  } finally {
    saving.value = false;
  }
}
</script>

<template>
  <v-dialog v-model="open" max-width="720" scrollable>
    <v-card>
      <v-card-title tag="h2">{{ position ? t('orderPosition.editTitle') : t('orderPosition.addTitle') }}</v-card-title>
      <v-card-text>
        <v-alert v-if="message" type="warning" variant="tonal" density="compact" class="mb-4" role="alert">{{ message }}</v-alert>
        <v-alert v-if="conflict" type="warning" variant="tonal" density="compact" class="mb-4" role="alert">{{ t('orderPosition.conflict') }}</v-alert>
        <v-autocomplete
          v-model:search="search"
          :model-value="product"
          :items="products"
          :item-title="productTitle"
          return-object
          no-filter
          clearable
          :loading="searching"
          :label="t('orderPosition.search')"
          :hint="t('orderPosition.searchHint')"
          persistent-hint
          :no-data-text="search.trim().length < 2 ? t('orderPosition.searchMore') : t('orderPosition.noProducts')"
          class="mb-4"
          @update:model-value="choose"
        >
          <template #item="{ props: itemProps, item }">
            <v-list-item v-bind="itemProps" :title="productTitle(item)" :subtitle="productDetails(item)" />
          </template>
        </v-autocomplete>
        <div class="form-grid">
          <v-text-field v-model="edit.articleNumber" :label="t('orderList.articleNumber')" maxlength="255" :error-messages="errorText(errors.articleNumber)" />
          <v-text-field v-model="edit.articleName" :label="t('orderList.positionName')" maxlength="255" :error-messages="errorText(errors.articleName)" />
          <v-text-field v-model="edit.quantity" :label="t('orderList.quantity')" inputmode="numeric" :error-messages="errorText(errors.quantity)" />
          <v-text-field v-model="edit.price" :label="t('orderPosition.price', { currency })" inputmode="decimal" :error-messages="errorText(errors.price)" />
          <v-select v-model="edit.taxId" :items="taxes" item-title="title" item-value="id" :label="t('orderPosition.tax')" :error-messages="errorText(errors.taxId)" />
          <v-select v-model="edit.statusId" :items="options.statuses" item-title="name" item-value="id" :label="t('orderList.positionStatus')" :error-messages="errorText(errors.statusId)" />
        </div>
        <p class="text-caption text-medium-emphasis mt-2">{{ t('orderPosition.note') }}</p>
        <div v-if="attributeFields.length > 0" class="mt-4">
          <ConfigForm v-model="attributeValues" :fields="attributeFields" :errors="attributeErrors" :reset="new Set()" :resettable="false" />
        </div>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" :disabled="saving" @click="open = false">{{ t('orderStatus.cancel') }}</v-btn>
        <v-btn v-if="conflict" variant="text" color="warning" :loading="saving" @click="save(true)">{{ t('order.overwrite') }}</v-btn>
        <v-btn v-else color="primary" variant="flat" :loading="saving" :disabled="!dirty" @click="save()">{{ t('order.save') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.form-grid {
  display: grid;
  gap: 8px 16px;
  grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
}
</style>

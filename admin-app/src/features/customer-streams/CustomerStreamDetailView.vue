<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Customer stream (C3a6, preview): name, description, static or dynamic, freeze time, conditions, free text fields;
// preview of the matching customers, assigned customers, indexing in steps and orders per month of the stream.
import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { mdiDelete, mdiPlus } from '@mdi/js';
import { ApiError } from '../../api/client';
import type { FieldValue } from '../../api/types/common';
import type { CustomerStreamChart, CustomerStreamCustomer, CustomerStreamCustomerPage, CustomerStreamDetail, CustomerStreamFormOptions } from '../../api/types/customer-streams';
import type { CustomerSalesChart } from '../../api/types/customers';
import ConfigForm from '../../components/ConfigForm.vue';
import SalesChart from '../../components/SalesChart.vue';
import StreamConditionField from './StreamConditionField.vue';
import { attributeFormFields, formatAmount, formatDate, formatMonth } from '../customers/customers';
import { defaultCondition, streamBody, streamState, TYPE_GROUPS, type StreamEdit } from './customerStreams';
import { changedValues, initialValues } from '../../forms';
import ShellLayout from '../../layouts/ShellLayout.vue';
import { useSessionStore } from '../../stores/session';

const props = defineProps<{ id?: string }>();
const { t, te, locale } = useI18n();
const router = useRouter();
const session = useSessionStore();

const PAGE_SIZE = 25;
const SORTINGS = ['number', 'lastname', 'customerGroup', 'customerSince', 'city', 'orderCount', 'totalAmount', 'lastOrder'] as const;

const options = ref<CustomerStreamFormOptions | null>(null);
const stream = ref<CustomerStreamDetail | null>(null);
const edit = ref<StreamEdit>(streamState(null));
const original = ref<StreamEdit | null>(null);
const attributeValues = ref<Record<string, FieldValue>>({});
const errors = ref<Record<string, string>>({});
const loading = ref(false);
const saving = ref(false);
const message = ref<{ type: 'success' | 'warning' | 'error'; text: string } | null>(null);

const preview = ref<CustomerStreamCustomerPage | null>(null);
const previewPage = ref(1);
const previewSort = ref<string>('number');
const previewLoading = ref(false);
const previewError = ref<string | null>(null);

const assigned = ref<CustomerStreamCustomerPage | null>(null);
const assignedPage = ref(1);
const assignedSearch = ref('');
const assignedLoading = ref(false);
const newCustomerId = ref('');
const assigning = ref(false);

const indexing = ref<{ done: number; total: number } | null>(null);
const chart = ref<CustomerStreamChart | null>(null);
const chartError = ref<string | null>(null);
const chartTable = ref(false);

const creating = computed(() => props.id === undefined);
const parameters = computed(() => new Map((options.value?.conditionTypes ?? []).map((item) => [item.type, item.parameters])));
const attributeFields = computed(() => (options.value ? attributeFormFields(options.value.attributes.fields, stream.value?.attributes ?? {}) : []));
const attributeChanges = computed(() => changedValues(attributeFields.value, attributeValues.value));
const body = computed(() => streamBody(creating.value ? null : original.value, edit.value));
const dirty = computed(() => creating.value || Object.keys(body.value).length > 0 || Object.keys(attributeChanges.value).length > 0);
const heading = computed(() => (stream.value ? t('streams.detailHeading', { name: stream.value.name }) : t('streams.newHeading')));
const usedTypes = computed(() => new Set(edit.value.conditions.map((condition) => condition.type)));
const menuGroups = computed(() =>
  TYPE_GROUPS.map((group) => ({ key: group.key, types: group.types.filter((type) => parameters.value.has(type) && !usedTypes.value.has(type)) })).filter((group) => group.types.length > 0),
);
const sortItems = computed(() => SORTINGS.flatMap((key) => [
  { title: `${t(`streams.sort.${key}`)} ↑`, value: key },
  { title: `${t(`streams.sort.${key}`)} ↓`, value: `-${key}` },
]));
const indexable = computed(() => stream.value !== null && !stream.value.static && !stream.value.frozen);
const chartData = computed<CustomerSalesChart | null>(() =>
  chart.value ? { from: chart.value.from, to: chart.value.to, months: chart.value.months.map((month) => ({ month: month.month, amount: 0, count: month.orderCount })) } : null,
);

function typeTitle(type: string): string {
  return te(`streams.type.${type}`) ? t(`streams.type.${type}`) : type;
}

function errorText(code: string | undefined): string[] {
  if (!code) {
    return [];
  }
  return [te(`streams.error.${code}`) ? t(`streams.error.${code}`) : t('form.error.invalid')];
}

/** Errors of one condition, by parameter name (from "conditions.N.param"). */
function conditionErrors(index: number): Record<string, string> {
  const prefix = `conditions.${index}.`;
  return Object.fromEntries(Object.entries(errors.value).filter(([field]) => field.startsWith(prefix)).map(([field, code]) => [field.slice(prefix.length), code]));
}

const attributeErrors = computed(() =>
  Object.fromEntries(Object.entries(errors.value).filter(([field]) => field.startsWith('attributes.')).map(([field, code]) => [field.slice('attributes.'.length), code])),
);

function problemText(error: unknown): string {
  if (error instanceof ApiError && error.problem.status === 403) {
    return t('streams.forbidden');
  }
  if (error instanceof ApiError && error.problem.status === 404) {
    return t('streams.notFound');
  }
  return error instanceof ApiError && error.problem.detail ? error.problem.detail : t('error.generic');
}

function apply(data: CustomerStreamDetail): void {
  stream.value = data;
  edit.value = streamState(data);
  original.value = streamState(data);
  attributeValues.value = initialValues(attributeFormFields(options.value?.attributes.fields ?? [], data.attributes));
  errors.value = {};
}

async function load(): Promise<void> {
  loading.value = true;
  message.value = null;
  stream.value = null;
  preview.value = null;
  assigned.value = null;
  chart.value = null;
  try {
    options.value ??= await session.api().get<CustomerStreamFormOptions>('/customer-streams/form-options');
    if (creating.value) {
      edit.value = streamState(null);
      original.value = null;
      attributeValues.value = initialValues(attributeFormFields(options.value.attributes.fields, {}));
      errors.value = {};
    } else {
      apply(await session.api().get<CustomerStreamDetail>(`/customer-streams/${props.id}`));
      await Promise.all([loadAssigned(), loadChart()]);
    }
  } catch (error) {
    message.value = { type: 'warning', text: problemText(error) };
  } finally {
    loading.value = false;
  }
}

async function save(): Promise<void> {
  message.value = null;
  const data: Record<string, unknown> = { ...body.value };
  if (Object.keys(attributeChanges.value).length > 0) {
    data.attributes = attributeChanges.value;
  }
  saving.value = true;
  try {
    if (creating.value) {
      const created = await session.api().post<CustomerStreamDetail>('/customer-streams', data);
      message.value = { type: 'success', text: t('streams.created', { name: created.name }) };
      await router.replace({ name: 'customer-stream', params: { id: String(created.id) } });
      apply(created);
      await Promise.all([loadAssigned(), loadChart()]);
    } else {
      apply(await session.api().put<CustomerStreamDetail>(`/customer-streams/${props.id}`, data));
      message.value = { type: 'success', text: t('streams.saved') };
    }
  } catch (error) {
    if (error instanceof ApiError && error.problem.status === 422 && error.problem.errors) {
      errors.value = Object.fromEntries(error.problem.errors.map((item) => [item.field, item.code]));
      message.value = { type: 'error', text: t('streams.invalid') };
    } else {
      message.value = { type: 'error', text: problemText(error) };
    }
  } finally {
    saving.value = false;
  }
}

function addCondition(type: string): void {
  edit.value.conditions.push(defaultCondition(type, parameters.value.get(type) ?? {}, options.value?.attributeFields ?? []));
}

function removeCondition(index: number): void {
  edit.value.conditions.splice(index, 1);
  // the positions of the following conditions change; old errors would point to the wrong one
  errors.value = Object.fromEntries(Object.entries(errors.value).filter(([field]) => !field.startsWith('conditions.')));
}

async function loadPreview(page = 1): Promise<void> {
  previewLoading.value = true;
  previewError.value = null;
  try {
    preview.value = await session.api().post<CustomerStreamCustomerPage>('/customer-streams/preview', { conditions: edit.value.conditions, page, limit: PAGE_SIZE, sort: previewSort.value });
    previewPage.value = page;
  } catch (error) {
    if (error instanceof ApiError && error.problem.status === 422 && error.problem.errors) {
      errors.value = Object.fromEntries(error.problem.errors.map((item) => [item.field, item.code]));
      previewError.value = t('streams.invalid');
    } else {
      previewError.value = problemText(error);
    }
  } finally {
    previewLoading.value = false;
  }
}

async function loadAssigned(page = 1): Promise<void> {
  if (!stream.value) {
    return;
  }
  assignedLoading.value = true;
  try {
    const query = new URLSearchParams({ page: String(page), limit: String(PAGE_SIZE) });
    if (assignedSearch.value.trim() !== '') {
      query.set('search', assignedSearch.value.trim());
    }
    assigned.value = await session.api().get<CustomerStreamCustomerPage>(`/customer-streams/${stream.value.id}/customers?${query.toString()}`);
    assignedPage.value = page;
  } catch (error) {
    message.value = { type: 'warning', text: problemText(error) };
  } finally {
    assignedLoading.value = false;
  }
}

async function addCustomer(): Promise<void> {
  const id = Number(newCustomerId.value);
  if (!stream.value || !Number.isInteger(id) || id < 1) {
    errors.value = { ...errors.value, customerId: 'type' };
    return;
  }
  assigning.value = true;
  try {
    await session.api().post(`/customer-streams/${stream.value.id}/customers`, { customerId: id });
    newCustomerId.value = '';
    const { customerId: _ignored, ...rest } = errors.value;
    errors.value = rest;
    await Promise.all([loadAssigned(assignedPage.value), refreshSummary()]);
  } catch (error) {
    if (error instanceof ApiError && error.problem.status === 422) {
      errors.value = { ...errors.value, customerId: 'customer' };
    } else {
      message.value = { type: 'error', text: error instanceof ApiError && error.problem.code === 'not_static' ? t('streams.notStatic') : problemText(error) };
    }
  } finally {
    assigning.value = false;
  }
}

async function removeCustomer(customer: CustomerStreamCustomer): Promise<void> {
  if (!stream.value) {
    return;
  }
  try {
    await session.api().delete(`/customer-streams/${stream.value.id}/customers/${customer.id}`);
    await Promise.all([loadAssigned(assignedPage.value), refreshSummary()]);
  } catch (error) {
    message.value = { type: 'error', text: problemText(error) };
  }
}

/** New customer counts after a change of the assignment, without touching the edits of the form. */
async function refreshSummary(): Promise<void> {
  if (!stream.value) {
    return;
  }
  const fresh = await session.api().get<CustomerStreamDetail>(`/customer-streams/${stream.value.id}`);
  stream.value = { ...stream.value, customerCount: fresh.customerCount, newsletterCount: fresh.newsletterCount };
}

/** Assigns the customers matching the stored conditions, 250 per step (only saved, dynamic, not frozen streams). */
async function index(): Promise<void> {
  if (!stream.value) {
    return;
  }
  indexing.value = { done: 0, total: 1 };
  message.value = null;
  try {
    let offset = 0;
    for (;;) {
      const step = await session.api().post<{ indexed: boolean; total: number; offset: number; finished: boolean }>(`/customer-streams/${stream.value.id}/index`, { offset });
      indexing.value = { done: Math.min(step.offset, step.total), total: Math.max(1, step.total) };
      if (step.finished) {
        break;
      }
      offset = step.offset;
    }
    message.value = { type: 'success', text: t('streams.indexed') };
    await Promise.all([loadAssigned(), refreshSummary(), loadChart()]);
  } catch (error) {
    message.value = { type: 'error', text: problemText(error) };
  } finally {
    indexing.value = null;
  }
}

async function loadChart(): Promise<void> {
  if (!stream.value) {
    return;
  }
  chartError.value = null;
  try {
    chart.value = await session.api().get<CustomerStreamChart>(`/customer-streams/chart?months=12&streamId=${stream.value.id}`);
  } catch (error) {
    chart.value = null;
    chartError.value = error instanceof ApiError && error.problem.status === 403 ? t('streams.chartForbidden') : t('error.generic');
  }
}

function customerName(customer: CustomerStreamCustomer): string {
  return [customer.company, `${customer.firstname} ${customer.lastname}`.trim()].filter(Boolean).join(' – ');
}

function pages(page: CustomerStreamCustomerPage | null): number {
  return page ? Math.max(1, Math.ceil(page.total / page.limit)) : 1;
}

watch(() => props.id, (id, previous) => {
  // after creating, the route changes to the new id while the data is already there
  if (id !== undefined && stream.value?.id === Number(id) && previous === undefined) {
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
      <v-btn variant="text" :to="{ name: 'customer-streams' }">{{ t('streams.back') }}</v-btn>
      <v-btn color="primary" :loading="saving" :disabled="!dirty || loading || !options" @click="save()">{{ creating ? t('streams.create') : t('streams.save') }}</v-btn>
    </div>

    <v-alert v-if="message" :type="message.type" variant="tonal" class="mb-4" closable @click:close="message = null">{{ message.text }}</v-alert>
    <v-progress-linear v-if="loading" indeterminate class="mb-4" />

    <v-row v-if="options && (stream || creating)">
      <v-col cols="12" lg="8">
        <v-card :title="t('streams.masterData')" class="mb-4">
          <v-card-text>
            <v-row density="compact">
              <v-col cols="12">
                <v-text-field v-model="edit.name" :label="t('streams.name')" :error-messages="errorText(errors.name)" />
              </v-col>
              <v-col cols="12">
                <v-textarea v-model="edit.description" :label="t('streams.description')" auto-grow rows="2" :error-messages="errorText(errors.description)" />
              </v-col>
              <v-col cols="12">
                <v-switch v-model="edit.static" :label="t('streams.staticSwitch')" :hint="t('streams.staticHint')" persistent-hint color="primary" :error-messages="errorText(errors.static)" />
              </v-col>
              <template v-if="edit.static">
                <v-col cols="12" md="6">
                  <v-text-field v-model="edit.freezeDate" :label="t('streams.freezeDate')" type="date" clearable :hint="t('streams.freezeHint')" persistent-hint :error-messages="errorText(errors.freezeUp)" />
                </v-col>
                <v-col cols="12" md="6">
                  <v-text-field v-model="edit.freezeTime" :label="t('streams.freezeTime')" type="time" :disabled="edit.freezeDate === ''" />
                </v-col>
              </template>
            </v-row>
          </v-card-text>
        </v-card>

        <v-card :title="t('streams.conditions')" class="mb-4">
          <v-card-text>
            <p class="text-body-2 mb-4">{{ edit.static ? t('streams.conditionsStatic') : t('streams.conditionsDynamic') }}</p>
            <v-alert v-if="stream && stream.unsupportedConditions.length > 0" type="info" variant="tonal" density="compact" class="mb-4">
              {{ t('streams.unsupported', { conditions: stream.unsupportedConditions.join(', ') }) }}
            </v-alert>
            <v-alert v-if="errors.conditions" type="error" variant="tonal" density="compact" class="mb-4">{{ errorText(errors.conditions)[0] }}</v-alert>
            <StreamConditionField
              v-for="(condition, index) in edit.conditions"
              :key="condition.type"
              :model-value="condition"
              :parameters="parameters.get(condition.type) ?? {}"
              :options="options"
              :errors="conditionErrors(index)"
              class="mb-3"
              @update:model-value="edit.conditions[index] = $event"
              @remove="removeCondition(index)"
            />
            <p v-if="edit.conditions.length === 0" class="text-medium-emphasis">{{ t('streams.noConditions') }}</p>
            <div class="d-flex flex-wrap ga-2 mt-2">
              <v-menu max-height="420">
                <template #activator="{ props: activator }">
                  <v-btn v-bind="activator" variant="tonal" :prepend-icon="mdiPlus" :disabled="menuGroups.length === 0">{{ t('streams.addCondition') }}</v-btn>
                </template>
                <v-list density="compact">
                  <template v-for="group in menuGroups" :key="group.key">
                    <v-list-subheader>{{ t(`streams.group.${group.key}`) }}</v-list-subheader>
                    <v-list-item v-for="type in group.types" :key="type" :title="typeTitle(type)" @click="addCondition(type)" />
                  </template>
                </v-list>
              </v-menu>
            </div>
          </v-card-text>
        </v-card>

        <v-card :title="t('streams.preview')" class="mb-4">
          <v-card-text>
            <p class="text-body-2 mb-4">{{ t('streams.previewHint') }}</p>
            <div class="d-flex flex-wrap align-center ga-4 mb-2">
              <v-select v-model="previewSort" :items="sortItems" :label="t('streams.sortBy')" density="compact" hide-details style="max-width: 280px" />
              <v-btn variant="tonal" :loading="previewLoading" :disabled="edit.conditions.length === 0" @click="loadPreview(1)">{{ t('streams.showPreview') }}</v-btn>
            </div>
            <v-alert v-if="previewError" type="error" variant="tonal" density="compact" class="mb-2">{{ previewError }}</v-alert>
            <template v-if="preview">
              <p class="text-body-2 mb-2">{{ t('streams.previewTotal', { count: preview.total }, preview.total) }}</p>
              <v-table v-if="preview.items.length > 0" density="compact">
                <thead>
                  <tr>
                    <th>{{ t('customers.number') }}</th>
                    <th>{{ t('streams.customer') }}</th>
                    <th>{{ t('customers.customerGroup') }}</th>
                    <th>{{ t('streams.city') }}</th>
                    <th class="text-end">{{ t('streams.orderCount') }}</th>
                    <th class="text-end">{{ t('streams.totalAmount') }}</th>
                    <th>{{ t('streams.lastOrder') }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="customer in preview.items" :key="customer.id">
                    <td><router-link :to="{ name: 'customer', params: { id: String(customer.id) } }">{{ customer.number }}</router-link></td>
                    <td>{{ customerName(customer) }}</td>
                    <td>{{ customer.customerGroup ?? '–' }}</td>
                    <td>{{ [customer.zipcode, customer.city].filter(Boolean).join(' ') || '–' }}</td>
                    <td class="text-end">{{ customer.orderCount ?? '–' }}</td>
                    <td class="text-end">{{ customer.totalAmount === null ? '–' : formatAmount(customer.totalAmount, locale) }}</td>
                    <td>{{ formatDate(customer.lastOrder, locale) }}</td>
                  </tr>
                </tbody>
              </v-table>
              <v-pagination v-if="pages(preview) > 1" :model-value="previewPage" :length="pages(preview)" :total-visible="7" density="compact" @update:model-value="loadPreview" />
              <p v-if="preview.items.some((customer) => !customer.indexed)" class="text-caption mt-2">{{ t('streams.notIndexedHint') }}</p>
            </template>
          </v-card-text>
        </v-card>

        <v-card v-if="stream" :title="t('streams.assigned')" class="mb-4">
          <v-card-text>
            <div class="d-flex flex-wrap align-center ga-4 mb-2">
              <v-text-field
                v-model="assignedSearch"
                :label="t('streams.search')"
                density="compact"
                hide-details
                clearable
                style="max-width: 320px"
                @keyup.enter="loadAssigned(1)"
                @click:clear="assignedSearch = ''; loadAssigned(1)"
              />
              <v-spacer />
              <v-btn v-if="indexable" variant="tonal" :loading="indexing !== null" :disabled="dirty && !creating" @click="index">{{ t('streams.index') }}</v-btn>
            </div>
            <p v-if="indexable && dirty" class="text-caption mb-2">{{ t('streams.indexSaveFirst') }}</p>
            <div v-if="indexing" class="mb-2">
              <v-progress-linear :model-value="(indexing.done / indexing.total) * 100" color="primary" />
              <span class="text-caption">{{ t('streams.indexProgress', { done: indexing.done, total: indexing.total }) }}</span>
            </div>
            <div v-if="stream.static && !stream.frozen" class="d-flex flex-wrap align-start ga-4 mb-2">
              <v-text-field
                v-model="newCustomerId"
                :label="t('streams.customerId')"
                type="number"
                min="1"
                density="compact"
                style="max-width: 240px"
                :error-messages="errors.customerId ? [t(`streams.error.${errors.customerId === 'customer' ? 'customer' : 'type'}`)] : []"
                @keyup.enter="addCustomer"
              />
              <v-btn variant="tonal" :loading="assigning" @click="addCustomer">{{ t('streams.addCustomer') }}</v-btn>
            </div>
            <v-progress-linear v-if="assignedLoading" indeterminate />
            <template v-if="assigned">
              <p class="text-body-2 mb-2">{{ t('streams.assignedTotal', { count: assigned.total }, assigned.total) }}</p>
              <v-table v-if="assigned.items.length > 0" density="compact">
                <thead>
                  <tr>
                    <th>{{ t('customers.number') }}</th>
                    <th>{{ t('streams.customer') }}</th>
                    <th>{{ t('customers.email') }}</th>
                    <th class="text-end">{{ t('streams.orderCount') }}</th>
                    <th class="text-end">{{ t('streams.totalAmount') }}</th>
                    <th v-if="stream.static && !stream.frozen" />
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="customer in assigned.items" :key="customer.id">
                    <td><router-link :to="{ name: 'customer', params: { id: String(customer.id) } }">{{ customer.number }}</router-link></td>
                    <td>{{ customerName(customer) }}</td>
                    <td>{{ customer.email }}</td>
                    <td class="text-end">{{ customer.orderCount ?? '–' }}</td>
                    <td class="text-end">{{ customer.totalAmount === null ? '–' : formatAmount(customer.totalAmount, locale) }}</td>
                    <td v-if="stream.static && !stream.frozen" class="text-end">
                      <v-btn :icon="mdiDelete" size="small" variant="text" :aria-label="t('streams.removeCustomer', { number: customer.number })" @click="removeCustomer(customer)" />
                    </td>
                  </tr>
                </tbody>
              </v-table>
              <v-pagination v-if="pages(assigned) > 1" :model-value="assignedPage" :length="pages(assigned)" :total-visible="7" density="compact" @update:model-value="loadAssigned" />
            </template>
          </v-card-text>
        </v-card>

        <v-card v-if="stream" :title="t('streams.ordersPerMonth')" class="mb-4">
          <v-card-text>
            <v-alert v-if="chartError" type="info" variant="tonal" density="compact">{{ chartError }}</v-alert>
            <template v-else-if="chart && chartData">
              <v-switch v-model="chartTable" :label="t('orders.asTable')" density="compact" hide-details color="primary" />
              <SalesChart v-if="!chartTable" :chart="chartData" :table="false" measure="count" />
              <v-table v-else density="compact">
                <thead>
                  <tr>
                    <th>{{ t('orders.month') }}</th>
                    <th class="text-end">{{ t('orders.orders') }}</th>
                    <th class="text-end">{{ t('streams.minAmount') }}</th>
                    <th class="text-end">{{ t('streams.maxAmount') }}</th>
                    <th class="text-end">{{ t('streams.averageProductAmount') }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="month in chart.months" :key="month.month">
                    <td>{{ formatMonth(month.month, locale, 'long') }}</td>
                    <td class="text-end">{{ month.orderCount }}</td>
                    <td class="text-end">{{ formatAmount(month.minAmount, locale) }}</td>
                    <td class="text-end">{{ formatAmount(month.maxAmount, locale) }}</td>
                    <td class="text-end">{{ formatAmount(month.averageProductAmount, locale) }}</td>
                  </tr>
                </tbody>
              </v-table>
              <p class="text-caption mt-2">{{ t('streams.chartNote') }}</p>
            </template>
          </v-card-text>
        </v-card>
        <v-card v-if="attributeFields.length > 0 || options.attributes.unsupported.length > 0" :title="t('customer.attributes')" class="mb-4">
          <v-card-text>
            <ConfigForm v-model="attributeValues" :fields="attributeFields" :errors="attributeErrors" :reset="new Set()" :resettable="false" />
            <v-alert v-if="options.attributes.unsupported.length > 0" type="info" variant="tonal" density="compact" class="mt-2">
              {{ t('customer.unsupportedAttributes', { fields: options.attributes.unsupported.map((field) => field.label).join(', ') }) }}
            </v-alert>
          </v-card-text>
        </v-card>
      </v-col>

      <v-col v-if="stream" cols="12" lg="4">
        <v-card :title="t('streams.info')" class="mb-4">
          <v-card-text>
            <dl class="info-list">
              <dt>{{ t('streams.kind') }}</dt>
              <dd>{{ stream.frozen ? t('streams.frozen') : stream.static ? t('streams.static') : t('streams.dynamic') }}</dd>
              <dt>{{ t('streams.customerCount') }}</dt><dd>{{ stream.customerCount }}</dd>
              <dt>{{ t('streams.newsletterCount') }}</dt><dd>{{ stream.newsletterCount }}</dd>
            </dl>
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

<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Customers (C3a1, preview): customer overview of the Ext JS backend with filter panel, search, sorting and
// deleting several customers. The classic module stays the default until the dev shops release this one.
import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { mdiDeleteOutline, mdiFilterVariant, mdiPlus } from '@mdi/js';
import { useRoute, useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { CustomerFilterOptions, CustomerListItem } from '../../api/types/customers';
import FlagIcon from '../../components/FlagIcon.vue';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import MerchantRequestDialog from './MerchantRequestDialog.vue';
import { countCustomerFilters, emptyFilters, formatDate, operatorFilters, TEXT_FILTERS } from './customers';
import { formatDateTime } from '../integration-tokens/integrationTokens';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';

const { t, te, locale } = useI18n();
const session = useSessionStore();
const router = useRouter();

const columns = computed(() => [
  ...(applied.value.merchantRequest ? [{ key: 'requestedGroup', title: t('merchantRequest.column') }] : []),
  { key: 'active', title: t('customers.active') },
  { key: 'number', title: t('customers.number') },
  { key: 'email', title: t('customers.email') },
  { key: 'salutation', title: t('customers.salutation') },
  { key: 'title', title: t('customers.title') },
  { key: 'company', title: t('customers.company') },
  { key: 'firstname', title: t('customers.firstname') },
  { key: 'lastname', title: t('customers.lastname') },
  { key: 'zipcode', title: t('customers.zipcode') },
  { key: 'city', title: t('customers.city') },
  { key: 'country', title: t('customers.country') },
  { key: 'customerGroup', title: t('customers.customerGroup') },
  { key: 'shop', title: t('customers.shop') },
  { key: 'firstLogin', title: t('customers.firstLogin') },
  { key: 'lastLogin', title: t('customers.lastLogin') },
  { key: 'guest', title: t('customers.accountMode') },
  { key: 'lockedUntil', title: t('customers.lockedUntil') },
  { key: 'birthday', title: t('customers.birthday') },
  { key: 'id', title: t('customers.id'), align: 'end' as const },
]);
const booleanFilters = computed(() => [
  { key: 'active', title: t('customers.active') },
  { key: 'guest', title: t('customers.guest') },
  { key: 'newsletter', title: t('customers.newsletter') },
]);
const classicModule = computed(() => findMenuItemByController(session.menu, 'Customer'));

const showFilters = ref(false);
// "?merchantRequests=1": link from the start page
const filterState = ref({ ...emptyFilters(), merchantRequest: useRoute().query.merchantRequests === '1' });
const filterCount = computed(() => countCustomerFilters(filterState.value));
const applied = ref(operatorFilters(filterState.value));
let filterTimer: ReturnType<typeof setTimeout> | undefined;
watch(filterState, () => {
  clearTimeout(filterTimer);
  filterTimer = setTimeout(() => (applied.value = operatorFilters(filterState.value)), 300);
}, { deep: true });

const options = ref<CustomerFilterOptions>({ customerGroups: [], shops: [], countries: [] });
onMounted(async () => {
  try {
    options.value = await session.api().get<CustomerFilterOptions>('/customers/filter-options');
  } catch {
    // the list shows its own error if the user may not read customers
  }
});

const list = ref<{ reload: () => Promise<void> } | null>(null);
const selected = ref<unknown[]>([]);
const confirmDelete = ref(false);
// Kept while the dialog closes, so its text does not jump to 0 after the list reloads.
const confirmCount = ref(0);
const deleting = ref(false);
const message = ref<{ type: 'success' | 'warning'; text: string } | null>(null);

async function deleteSelected(): Promise<void> {
  deleting.value = true;
  message.value = null;
  try {
    const result = await session.api().post<{ deleted: number[]; notFound: number[] }>('/customers/delete', { ids: selected.value });
    message.value = result.notFound.length === 0
      ? { type: 'success', text: t('customers.deleted', result.deleted.length) }
      : { type: 'warning', text: t('customers.deletedPartly', { deleted: result.deleted.length, missing: result.notFound.length }) };
    await list.value?.reload();
  } catch (e) {
    message.value = { type: 'warning', text: e instanceof ApiError && e.problem.status === 403 ? t('customers.deleteForbidden') : t('customers.deleteFailed') };
  } finally {
    deleting.value = false;
    confirmDelete.value = false;
  }
}

// Requests for a merchant group
const canAnswerRequests = computed(() => session.can('widgets', 'swag-merchant-widget'));
const requestOpen = ref(false);
const request = ref<{ id: number; accept: boolean } | null>(null);

function answerRequest(row: CustomerListItem, accept: boolean): void {
  request.value = { id: row.id, accept };
  requestOpen.value = true;
}

async function requestAnswered(text: string): Promise<void> {
  message.value = { type: 'success', text };
  await list.value?.reload();
}

function customer(row: Record<string, unknown>): CustomerListItem {
  return row as unknown as CustomerListItem;
}

/** A click on a row opens the customer page; number and name are links for the keyboard. */
function openCustomer(row: Record<string, unknown>): void {
  void router.push({ name: 'customer', params: { id: String(customer(row).id) } });
}

function salutation(value: string | null): string {
  return value === null ? '' : te(`customers.salutations.${value}`) ? t(`customers.salutations.${value}`) : value;
}
</script>

<template>
  <PageHeader
    :title="t('customers.heading')"
    :subtitle="t('customers.intro')"
    preview
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
    :classic-label="t('customers.classic')"
  >
    <template #actions>
      <v-btn color="primary" variant="flat" :prepend-icon="mdiPlus" :to="{ name: 'customer-new' }">{{ t('customers.create') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="mb-2" role="status" closable @click:close="message = null">{{ message.text }}</v-alert>

  <ResourceList
    ref="list"
    v-model:selected="selected"
    resource="/customers"
    item-key="id"
    :columns="columns"
    exportable
    :boolean-filters="booleanFilters"
    :operator-filters="applied"
    :search-label="t('customers.search')"
    selectable
    clickable
    @select="openCustomer"
  >
    <template #toolbar>
      <v-btn
        :prepend-icon="mdiFilterVariant"
        :variant="filterCount > 0 ? 'tonal' : 'text'"
        :color="filterCount > 0 ? 'primary' : undefined"
        :aria-expanded="showFilters"
        aria-controls="customer-filters"
        @click="showFilters = !showFilters"
      >
        {{ filterCount > 0 ? t('customers.filtersActive', { count: filterCount }) : t('customers.filters') }}
      </v-btn>
      <v-btn v-if="filterCount > 0" variant="text" size="small" @click="filterState = emptyFilters()">{{ t('customers.resetFilters') }}</v-btn>
    </template>
    <template #below-toolbar>
      <v-card v-show="showFilters" id="customer-filters" variant="outlined" class="pa-4 mb-4">
        <div class="filter-grid">
          <v-text-field v-for="key in TEXT_FILTERS" :key="key" v-model="filterState.text[key]" :label="t(`customers.${key}`)" maxlength="255" hide-details clearable />
          <v-select v-model="filterState.customerGroupId" :items="options.customerGroups" item-title="name" item-value="id" :label="t('customers.customerGroup')" hide-details clearable />
          <v-select v-model="filterState.shopId" :items="options.shops" item-title="name" item-value="id" :label="t('customers.shop')" hide-details clearable />
          <v-select v-model="filterState.countryId" :items="options.countries" item-title="name" item-value="id" :label="t('customers.country')" hide-details clearable />
          <v-text-field v-model="filterState.firstLoginFrom" type="date" :label="t('customers.firstLoginFrom')" hide-details />
          <v-text-field v-model="filterState.lastLoginFrom" type="date" :label="t('customers.lastLoginFrom')" hide-details />
          <v-text-field v-model="filterState.lockedUntilTo" type="date" :label="t('customers.lockedUntilTo')" hide-details />
          <v-text-field v-model="filterState.birthdayFrom" type="date" :label="t('customers.birthdayFrom')" hide-details />
          <v-text-field v-model="filterState.birthdayTo" type="date" :label="t('customers.birthdayTo')" hide-details />
          <v-checkbox v-model="filterState.merchantRequest" :label="t('merchantRequest.filter')" density="compact" hide-details />
        </div>
      </v-card>
    </template>
    <template #bulk>
      <v-btn variant="tonal" color="error" size="small" :prepend-icon="mdiDeleteOutline" @click="confirmCount = selected.length; confirmDelete = true">{{ t('customers.delete') }}</v-btn>
    </template>
    <template #item.requestedGroup="{ item }">
      <div class="d-flex flex-wrap align-center ga-2 py-1">
        <span>{{ customer(item).requestedGroup ?? '–' }}</span>
        <template v-if="canAnswerRequests && customer(item).requestedGroup !== null">
          <v-btn size="small" variant="tonal" color="primary" :aria-label="t('merchantRequest.acceptFor', { name: customer(item).company || customer(item).lastname })" @click.stop="answerRequest(customer(item), true)">{{ t('merchantRequest.accept') }}</v-btn>
          <v-btn size="small" variant="text" :aria-label="t('merchantRequest.rejectFor', { name: customer(item).company || customer(item).lastname })" @click.stop="answerRequest(customer(item), false)">{{ t('merchantRequest.reject') }}</v-btn>
        </template>
      </div>
    </template>
    <template #item.active="{ item }"><FlagIcon :value="customer(item).active" /></template>
    <template #item.number="{ item }"><router-link :to="{ name: 'customer', params: { id: String(customer(item).id) } }" class="row-link" @click.stop>{{ customer(item).number || '–' }}</router-link></template>
    <template #item.lastname="{ item }"><router-link :to="{ name: 'customer', params: { id: String(customer(item).id) } }" class="row-link" @click.stop>{{ customer(item).lastname }}</router-link></template>
    <template #item.email="{ item }"><a :href="`mailto:${customer(item).email}`" class="row-link font-weight-regular" @click.stop>{{ customer(item).email }}</a></template>
    <template #item.salutation="{ item }">{{ salutation(customer(item).salutation) }}</template>
    <template #item.firstLogin="{ item }">{{ formatDate(customer(item).firstLogin, locale) }}</template>
    <template #item.lastLogin="{ item }">{{ formatDateTime(customer(item).lastLogin, locale) }}</template>
    <template #item.guest="{ item }">{{ customer(item).guest ? t('customers.guest') : t('customers.normal') }}</template>
    <template #item.lockedUntil="{ item }">{{ customer(item).lockedUntil ? formatDateTime(customer(item).lockedUntil, locale) : '' }}</template>
    <template #item.birthday="{ item }">{{ customer(item).birthday ? formatDate(customer(item).birthday, locale) : '' }}</template>
  </ResourceList>

  <MerchantRequestDialog v-model:open="requestOpen" :request="request" @answered="requestAnswered" />

  <v-dialog v-model="confirmDelete" max-width="480">
    <v-card :title="t('customers.confirmTitle')">
      <v-card-text>{{ t('customers.confirmText', confirmCount) }}</v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn :disabled="deleting" @click="confirmDelete = false">{{ t('customers.cancel') }}</v-btn>
        <v-btn color="error" :loading="deleting" @click="deleteSelected">{{ t('customers.delete') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.filter-grid {
  display: grid;
  gap: 16px;
  grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
}
</style>

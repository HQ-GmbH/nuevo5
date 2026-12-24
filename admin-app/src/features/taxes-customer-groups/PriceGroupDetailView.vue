<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// A price group: discounts by quantity per customer group, with the prices they give for an example price.
import { mdiDelete } from '@mdi/js';
import { computed, nextTick, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { ListPage } from '../../api/types/common';
import type { CustomerGroupListItem, PriceGroup } from '../../api/types/taxes-customer-groups';
import PageHeader from '../../components/PageHeader.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import { useDelete } from '../../composables/useDelete';
import { useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { formatMoney, formatNumber, formatPercent } from '../../format';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';
import { copyDiscounts, discounted, tierPreview, toNumber, useCurrency, useFieldErrors } from './groups';

const props = defineProps<{ id?: string }>();
const { t } = useI18n();
const router = useRouter();
const session = useSessionStore();
const noteMissing = useMissingRecord();
const currency = useCurrency();

interface Row {
  key: number;
  customerGroupId: number;
  from: number | string | null;
  discount: number | string | null;
}

const group = ref<PriceGroup | null>(null);
const customerGroups = ref<CustomerGroupListItem[]>([]);
const name = ref('');
const rows = ref<Row[]>([]);
const examplePrice = ref<number | string | null>(100);
const loadError = ref<string | null>(null);
const copied = ref('');
const canSave = computed(() => session.can('config', props.id ? 'update' : 'create'));
let nextKey = 0;

const body = computed(() => ({
  name: name.value,
  discounts: rows.value.map((row) => ({ customerGroupId: row.customerGroupId, from: toNumber(row.from), discount: toNumber(row.discount) })),
}));
const original = ref('');
const dirty = computed(() => JSON.stringify(body.value) !== original.value);
let leaving = false;
useUnsavedChanges(() => dirty.value && !leaving);

function show(next: PriceGroup | null): void {
  group.value = next;
  name.value = next?.name ?? '';
  rows.value = (next?.discounts ?? []).map((discount) => ({ ...discount, key: nextKey++ }));
  copied.value = '';
  original.value = JSON.stringify(body.value);
}

async function load(): Promise<void> {
  leaving = false;
  loadError.value = null;
  show(null);
  try {
    const [groups, record] = await Promise.all([
      session.api().get<ListPage<CustomerGroupListItem>>('/customer-groups?limit=500&sort=id'),
      props.id ? session.api().get<PriceGroup>(`/price-groups/${props.id}`) : null,
    ]);
    customerGroups.value = groups.data;
    show(record);
  } catch (error) {
    noteMissing(error);
    loadError.value = t(error instanceof ApiError && error.status === 404 ? 'priceGroups.notFound' : 'groupForm.loadFailed');
  }
}
watch(() => props.id, () => void load(), { immediate: true });

const saver = useSave<object, PriceGroup>({
  // read with every saving: after creating, the same component goes on as the page of the new record
  get method() { return props.id ? 'put' : 'post'; },
  path: () => (props.id ? `/price-groups/${props.id}` : '/price-groups'),
  changed: () => group.value?.changed ?? null,
  done: (answer) => {
    show(answer);
    if (!props.id) {
      leaving = true;
      void router.replace({ name: 'price-group', params: { id: answer.id } });
    }
  },
});
const errors = useFieldErrors(saver.errors);

const remover = useDelete({
  type: 'price-group',
  path: (id) => `/price-groups/${id}`,
  done: () => {
    leaving = true;
    void router.push({ name: 'price-groups' });
  },
});

/** Per customer group: its rows with their place in the list (for the errors) and the resulting prices */
const sections = computed(() => customerGroups.value.map((customerGroup) => {
  const own = rows.value.map((row, index) => ({ row, index })).filter(({ row }) => row.customerGroupId === customerGroup.id);

  return { customerGroup, own, preview: tierPreview(own.map(({ row }) => row), 1, 1) };
}));
const price = computed(() => toNumber(examplePrice.value) ?? 0);

function range(from: number, to: number | null): string {
  if (to === null) {
    return t('priceGroups.fromPieces', { from: formatNumber(from, 0) });
  }

  return from === to ? formatNumber(from, 0) : t('priceGroups.rangePieces', { from: formatNumber(from, 0), to: formatNumber(to, 0) });
}

async function add(customerGroupId: number): Promise<void> {
  saver.clear();
  rows.value.push({ key: nextKey++, customerGroupId, from: null, discount: null });
  await nextTick();
  const inputs = document.querySelectorAll<HTMLInputElement>(`#price-group-${customerGroupId} [data-field="from"] input`);
  inputs[inputs.length - 1]?.focus();
}

function remove(index: number, customerGroupId: number): void {
  saver.clear();
  rows.value.splice(index, 1);
  document.getElementById(`price-group-add-${customerGroupId}`)?.focus();
}

function copy(source: CustomerGroupListItem): void {
  saver.clear();
  rows.value = copyDiscounts(rows.value, source.id, customerGroups.value.map((item) => item.id), (row, customerGroupId) => ({ ...row, customerGroupId, key: nextKey++ }));
  copied.value = t('priceGroups.copied', { name: source.name });
}
</script>

<template>
  <PageHeader :title="id ? (group?.name ?? t('priceGroups.one')) : t('priceGroups.create')" preview>
    <template #actions>
      <v-btn variant="text" :to="{ name: 'price-groups' }">{{ t('priceGroups.back') }}</v-btn>
      <v-btn v-if="group && session.can('config', 'delete')" variant="text" color="error" :loading="remover.busy.value" @click="remover.remove(group.id, group.name)">{{ t('confirm.delete') }}</v-btn>
    </template>
  </PageHeader>
  <v-alert v-if="loadError" type="error" variant="tonal" role="alert">{{ loadError }}</v-alert>
  <v-alert v-if="remover.error.value" type="error" variant="tonal" role="alert" class="mb-3">{{ remover.error.value }}</v-alert>
  <v-progress-linear v-if="customerGroups.length === 0 && !loadError" indeterminate :aria-label="t('groupForm.loading')" />

  <form v-if="(!id || group) && customerGroups.length > 0" @submit.prevent="saver.save(body)">
    <v-card variant="outlined" class="mb-4">
      <v-card-title tag="h2">{{ t('priceGroups.baseTitle') }}</v-card-title>
      <v-card-text>
        <v-text-field v-model="name" class="group-field" :label="`${t('priceGroups.name')} *`" :hint="t('priceGroups.nameHint')" persistent-hint maxlength="30" :readonly="!canSave" :error-messages="errors('name')" />
        <p v-if="group" class="mt-3 mb-0">{{ t('priceGroups.articleCount', { count: formatNumber(group.articleCount, 0) }, group.articleCount) }}</p>
      </v-card-text>
    </v-card>

    <h2>{{ t('priceGroups.discounts') }}</h2>
    <p class="group-text">{{ t('priceGroups.explanation') }}</p>
    <v-text-field v-model="examplePrice" class="group-field" type="number" min="0" step="0.01" density="compact" :suffix="currency ?? undefined" :label="t('priceGroups.examplePrice')" :hint="t('priceGroups.examplePriceHint')" persistent-hint />
    <v-alert v-if="copied" type="info" variant="tonal" density="compact" class="my-3" role="status">{{ copied }}</v-alert>

    <v-card v-for="{ customerGroup, own, preview } in sections" :id="`price-group-${customerGroup.id}`" :key="customerGroup.id" variant="outlined" class="my-4">
      <v-card-title tag="h3">{{ customerGroup.name }} ({{ customerGroup.key }})</v-card-title>
      <v-card-text>
        <p v-if="own.length === 0">{{ t('priceGroups.noDiscounts') }}</p>
        <div v-else class="d-flex flex-wrap ga-6">
          <v-table density="compact" class="group-table">
            <caption class="d-sr-only">{{ t('priceGroups.tableLabel', { name: customerGroup.name }) }}</caption>
            <thead>
              <tr>
                <th scope="col">{{ t('priceGroups.from') }}</th>
                <th scope="col">{{ t('priceGroups.discount') }}</th>
                <th scope="col" class="position-relative"><span class="d-sr-only">{{ t('taxes.actions') }}</span></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="({ row, index }, position) in own" :key="row.key">
                <td data-field="from"><v-text-field v-model="row.from" type="number" min="1" step="1" density="compact" hide-details="auto" :aria-label="t('priceGroups.fromRow', { name: customerGroup.name, row: position + 1 })" :readonly="!canSave" :error-messages="errors(`discounts.${index}.from`)" /></td>
                <td><v-text-field v-model="row.discount" type="number" min="0" max="100" step="0.01" suffix="%" density="compact" hide-details="auto" :aria-label="t('priceGroups.discountRow', { name: customerGroup.name, row: position + 1 })" :readonly="!canSave" :error-messages="errors(`discounts.${index}.discount`)" /></td>
                <td class="text-end"><v-btn v-if="canSave" :icon="mdiDelete" size="small" variant="text" :aria-label="t('groupForm.removeRow', { row: position + 1 })" @click="remove(index, customerGroup.id)" /></td>
              </tr>
            </tbody>
          </v-table>
          <v-table v-if="preview.length > 0" density="compact" class="group-table">
            <caption class="text-start text-body-2 pb-1">{{ t('groupForm.preview') }}</caption>
            <thead>
              <tr>
                <th scope="col">{{ t('priceGroups.quantity') }}</th>
                <th scope="col" class="text-end">{{ t('priceGroups.discount') }}</th>
                <th scope="col" class="text-end">{{ t('priceGroups.piecePrice') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="tier in preview" :key="tier.from">
                <td>{{ range(tier.from, tier.to) }}</td>
                <td class="text-end">{{ formatPercent(tier.discount) }}</td>
                <td class="text-end">{{ formatMoney(discounted(price, tier.discount), currency) }}</td>
              </tr>
            </tbody>
          </v-table>
        </div>
      </v-card-text>
      <v-card-actions v-if="canSave" class="flex-wrap">
        <v-btn :id="`price-group-add-${customerGroup.id}`" variant="tonal" size="small" @click="add(customerGroup.id)">{{ t('groupForm.addRow') }}</v-btn>
        <v-btn v-if="own.length > 0 && customerGroups.length > 1" variant="text" size="small" :aria-label="t('priceGroups.copyFrom', { name: customerGroup.name })" @click="copy(customerGroup)">{{ t('priceGroups.copy') }}</v-btn>
      </v-card-actions>
    </v-card>

    <SaveMessages :message="saver.message.value" :conflict="saver.conflict.value" @reload="() => { saver.clear(); void load(); }" @force="saver.save(body, true)" />
    <div v-if="canSave" class="save-row">
      <v-btn type="submit" color="primary" variant="flat" :loading="saver.saving.value" :disabled="!dirty">{{ t('groupForm.save') }}</v-btn>
    </div>
  </form>
</template>

<style scoped>
.group-field {
  max-width: 360px;
}
.group-text {
  max-width: 80ch;
}
.group-table {
  flex: 1 1 320px;
}
</style>

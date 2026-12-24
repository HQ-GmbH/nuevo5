<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// A customer group: names, prices and discount, minimum order value, discounts by basket value, free text fields; its
// customers can be moved to another group, e.g. before deleting it. Every setting says in a sentence what it does.
import { mdiDelete } from '@mdi/js';
import { computed, nextTick, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { FieldValue } from '../../api/types/common';
import type { CustomerGroup } from '../../api/types/taxes-customer-groups';
import AttributeForm from '../../components/AttributeForm.vue';
import InfoHint from '../../components/InfoHint.vue';
import PageHeader from '../../components/PageHeader.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import { useDelete } from '../../composables/useDelete';
import { useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { formatMoney, formatNumber, formatPercent } from '../../format';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';
import { discounted, tierPreview, toNumber, useCurrency, useFieldErrors } from './groups';
import MoveCustomersDialog from './MoveCustomersDialog.vue';

const props = defineProps<{ id?: string }>();
const { t } = useI18n();
const router = useRouter();
const session = useSessionStore();
const noteMissing = useMissingRecord();
const currency = useCurrency();

type Input = number | string | null;
interface Tier {
  key: number;
  from: Input;
  discount: Input;
}
interface Edit {
  key: string;
  name: string;
  showGross: boolean;
  enterGross: boolean;
  discountActive: boolean;
  discount: Input;
  minimumOrder: Input;
  minimumOrderSurcharge: Input;
  basketDiscounts: Tier[];
}

const group = ref<CustomerGroup | null>(null);
const edit = ref<Edit>(editOf(null));
const attributes = ref<Record<string, FieldValue>>({});
const surcharge = ref(false);
const loadError = ref<string | null>(null);
const canSave = computed(() => session.can('config', props.id ? 'update' : 'create'));
let nextKey = 0;

function editOf(source: CustomerGroup | null): Edit {
  return {
    key: source?.key ?? '',
    name: source?.name ?? '',
    showGross: source?.showGross ?? true,
    enterGross: source?.enterGross ?? true,
    discountActive: source?.discountActive ?? false,
    discount: source?.discount ?? 0,
    minimumOrder: source?.minimumOrder ?? 0,
    minimumOrderSurcharge: source?.minimumOrderSurcharge ?? 0,
    basketDiscounts: (source?.basketDiscounts ?? []).map((tier) => ({ ...tier, key: nextKey++ })),
  };
}

const body = computed(() => ({
  key: edit.value.key,
  name: edit.value.name,
  showGross: edit.value.showGross,
  enterGross: edit.value.enterGross,
  discountActive: edit.value.discountActive,
  // Empty means none; the server would call for a number
  discount: toNumber(edit.value.discount) ?? 0,
  minimumOrder: toNumber(edit.value.minimumOrder) ?? 0,
  minimumOrderSurcharge: surcharge.value ? toNumber(edit.value.minimumOrderSurcharge) ?? 0 : 0,
  basketDiscounts: edit.value.basketDiscounts.map((tier) => ({ from: toNumber(tier.from), discount: toNumber(tier.discount) })),
  attributes: attributes.value,
}));
const original = ref('');
const dirty = computed(() => JSON.stringify(body.value) !== original.value);
let leaving = false;
useUnsavedChanges(() => dirty.value && !leaving);

function show(next: CustomerGroup | null): void {
  group.value = next;
  edit.value = editOf(next);
  surcharge.value = (next?.minimumOrderSurcharge ?? 0) > 0;
  attributes.value = { ...next?.attributes };
  original.value = JSON.stringify(body.value);
}

async function load(): Promise<void> {
  leaving = false;
  loadError.value = null;
  show(null);
  if (!props.id) {
    return;
  }
  try {
    show(await session.api().get<CustomerGroup>(`/customer-groups/${props.id}`));
  } catch (error) {
    noteMissing(error);
    loadError.value = t(error instanceof ApiError && error.status === 404 ? 'customerGroups.notFound' : 'groupForm.loadFailed');
  }
}
watch(() => props.id, () => void load(), { immediate: true });

const saver = useSave<object, CustomerGroup>({
  // read with every saving: after creating, the same component goes on as the page of the new record
  get method() { return props.id ? 'put' : 'post'; },
  path: () => (props.id ? `/customer-groups/${props.id}` : '/customer-groups'),
  changed: () => group.value?.changed ?? null,
  done: (answer) => {
    show(answer);
    if (!props.id) {
      leaving = true;
      void router.replace({ name: 'customer-group', params: { id: answer.id } });
    }
  },
});
const errors = useFieldErrors(saver.errors);
const attributeErrors = computed(() => Object.fromEntries(saver.errors.value.filter((error) => error.field.startsWith('attributes.')).map((error) => [error.field.slice('attributes.'.length), error.code])));

const remover = useDelete({
  type: 'customer-group',
  path: (id) => `/customer-groups/${id}`,
  done: () => {
    leaving = true;
    void router.push({ name: 'customer-groups' });
  },
});

// Discounts by basket value

const tierTable = ref<HTMLElement | null>(null);

async function addTier(): Promise<void> {
  edit.value.basketDiscounts.push({ key: nextKey++, from: null, discount: null });
  await nextTick();
  tierTable.value?.querySelector<HTMLInputElement>('tbody tr:last-child input')?.focus();
}

function removeTier(index: number): void {
  edit.value.basketDiscounts.splice(index, 1);
  document.getElementById('group-add-tier')?.focus();
}

// Sentences

const money = (value: number): string => formatMoney(value, currency.value);
const EXAMPLE = 100;
const discountExample = computed(() => t('customerGroups.discountExample', {
  price: money(EXAMPLE),
  discount: formatPercent(body.value.discount),
  result: money(discounted(EXAMPLE, body.value.discount)),
}));
const minimumText = computed(() => {
  if (body.value.minimumOrder <= 0) {
    return t('customerGroups.minimumNone');
  }

  return body.value.minimumOrderSurcharge > 0
    ? t('customerGroups.minimumSurcharge', { minimum: money(body.value.minimumOrder), surcharge: money(body.value.minimumOrderSurcharge) })
    : t('customerGroups.minimumRefused', { minimum: money(body.value.minimumOrder) });
});
const basketPreview = computed(() => tierPreview(edit.value.basketDiscounts, 0, 0.01).map((tier) => t(tier.to === null ? 'customerGroups.basketFrom' : 'customerGroups.basketRange', {
  from: money(tier.from),
  to: tier.to === null ? '' : money(tier.to),
  discount: formatPercent(tier.discount),
})));
const keyHint = computed(() => {
  if (group.value?.default) {
    return t('customerGroups.keyDefault');
  }
  if (group.value?.keyLocked) {
    return t('customerGroups.keyLocked', { usages: group.value.keyUsages.map(({ type, count }) => t(`customerGroups.keyUsage.${type}`, { count: formatNumber(count, 0) }, count)).join(', ') });
  }

  return t('customerGroups.keyHint');
});

const moving = ref(false);
async function moved(): Promise<void> {
  if (group.value) {
    // Only the numbers, unsaved input stays
    const next = await session.api().get<CustomerGroup>(`/customer-groups/${group.value.id}`);
    group.value = { ...group.value, customerCount: next.customerCount, pendingCustomerCount: next.pendingCustomerCount, keyLocked: next.keyLocked, keyUsages: next.keyUsages };
  }
}
</script>

<template>
  <PageHeader :title="id ? (group?.name ?? t('customerGroups.one')) : t('customerGroups.create')" preview>
    <template #actions>
      <v-btn variant="text" :to="{ name: 'customer-groups' }">{{ t('customerGroups.back') }}</v-btn>
      <v-btn v-if="group && !group.default && session.can('config', 'delete')" variant="text" color="error" :loading="remover.busy.value" @click="remover.remove(group.id, group.name)">{{ t('confirm.delete') }}</v-btn>
    </template>
  </PageHeader>
  <v-alert v-if="loadError" type="error" variant="tonal" role="alert">{{ loadError }}</v-alert>
  <v-alert v-if="remover.error.value" type="error" variant="tonal" role="alert" class="mb-3">{{ remover.error.value }}</v-alert>
  <v-progress-linear v-if="id && !group && !loadError" indeterminate :aria-label="t('groupForm.loading')" />

  <template v-if="!id || group">
    <v-alert v-if="group && group.taxRules.active < group.taxRules.activeOfOthers" type="warning" variant="tonal" class="mb-3">
      {{ t('customerGroups.taxRulesMissing', { own: group.taxRules.active, others: group.taxRules.activeOfOthers }) }}
      <router-link :to="{ name: 'taxes' }">{{ t('customerGroups.toTaxes') }}</router-link>
    </v-alert>

    <form @submit.prevent="saver.save(body)">
      <v-card variant="outlined" class="mb-4">
        <v-card-title tag="h2">{{ t('customerGroups.baseTitle') }}</v-card-title>
        <v-card-text class="d-flex flex-wrap ga-4">
          <v-text-field v-model="edit.name" class="group-field" :label="`${t('customerGroups.name')} *`" :hint="t('customerGroups.nameHint')" persistent-hint maxlength="30" :readonly="!canSave" :error-messages="errors('name')" />
          <v-text-field v-model="edit.key" class="group-field" :label="`${t('customerGroups.key')} *`" :hint="keyHint" persistent-hint maxlength="15" :readonly="!canSave || group?.keyLocked" :error-messages="errors('key')" />
        </v-card-text>
      </v-card>

      <v-card variant="outlined" class="mb-4">
        <v-card-title tag="h2">{{ t('customerGroups.pricesTitle') }}</v-card-title>
        <v-card-text>
          <v-radio-group v-model="edit.showGross" :label="t('customerGroups.showLabel')" :readonly="!canSave" :error-messages="errors('showGross')">
            <v-radio :value="true" :label="t('customerGroups.showGross')" />
            <v-radio :value="false" :label="t('customerGroups.showNet')" />
          </v-radio-group>
          <div class="d-flex align-start">
            <v-radio-group v-model="edit.enterGross" class="flex-grow-0" :label="t('customerGroups.enterLabel')" aria-describedby="group-enter-hint" :readonly="!canSave" :error-messages="errors('enterGross')">
              <v-radio :value="true" :label="t('customerGroups.enterGross')" />
              <v-radio :value="false" :label="t('customerGroups.enterNet')" />
            </v-radio-group>
            <InfoHint id="group-enter-hint" :label="t('customerGroups.enterLabel')" :text="t('customerGroups.enterHint')" />
          </div>
          <v-switch v-model="edit.discountActive" color="primary" :label="t('customerGroups.discountActive')" :hint="t('customerGroups.discountHint')" persistent-hint :readonly="!canSave" />
          <div v-if="edit.discountActive" class="mt-3">
            <v-text-field v-model="edit.discount" class="group-field" type="number" min="0" max="100" step="0.01" suffix="%" :label="t('customerGroups.discount')" :readonly="!canSave" :error-messages="errors('discount')" />
            <p class="mb-0" role="status">{{ discountExample }}</p>
          </div>
        </v-card-text>
      </v-card>

      <v-card variant="outlined" class="mb-4">
        <v-card-title tag="h2">{{ t('customerGroups.minimumTitle') }}</v-card-title>
        <v-card-text>
          <v-text-field v-model="edit.minimumOrder" class="group-field" type="number" min="0" step="0.01" :suffix="currency ?? undefined" :label="t('customerGroups.minimumOrder')" :hint="t('customerGroups.minimumHint')" persistent-hint :readonly="!canSave" :error-messages="errors('minimumOrder')" />
          <template v-if="body.minimumOrder > 0">
            <v-radio-group v-model="surcharge" :label="t('customerGroups.belowLabel')" class="mt-3" :readonly="!canSave">
              <v-radio :value="false" :label="t('customerGroups.belowRefuse')" />
              <v-radio :value="true" :label="t('customerGroups.belowSurcharge')" />
            </v-radio-group>
            <v-text-field v-if="surcharge" v-model="edit.minimumOrderSurcharge" class="group-field" type="number" min="0" step="0.01" :suffix="currency ?? undefined" :label="t('customerGroups.surcharge')" :readonly="!canSave" :error-messages="errors('minimumOrderSurcharge')" />
          </template>
          <p class="mt-3 mb-0" role="status">{{ minimumText }}</p>
        </v-card-text>
      </v-card>

      <v-card variant="outlined" class="mb-4">
        <v-card-title tag="h2">{{ t('customerGroups.basketTitle') }}</v-card-title>
        <v-card-text>
          <p class="group-text">{{ t('customerGroups.basketText') }}</p>
          <div v-if="edit.basketDiscounts.length > 0" ref="tierTable">
            <v-table density="compact">
              <caption class="d-sr-only">{{ t('customerGroups.basketTitle') }}</caption>
              <thead>
                <tr>
                  <th scope="col">{{ t('customerGroups.basketValue') }}</th>
                  <th scope="col">{{ t('customerGroups.discount') }}</th>
                  <th scope="col" class="position-relative"><span class="d-sr-only">{{ t('taxes.actions') }}</span></th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(tier, index) in edit.basketDiscounts" :key="tier.key">
                  <td><v-text-field v-model="tier.from" type="number" min="0" step="0.01" density="compact" hide-details="auto" :suffix="currency ?? undefined" :aria-label="t('customerGroups.basketValueRow', { row: index + 1 })" :readonly="!canSave" :error-messages="errors(`basketDiscounts.${index}.from`)" /></td>
                  <td><v-text-field v-model="tier.discount" type="number" min="0" max="100" step="0.01" density="compact" hide-details="auto" suffix="%" :aria-label="t('customerGroups.discountRow', { row: index + 1 })" :readonly="!canSave" :error-messages="errors(`basketDiscounts.${index}.discount`)" /></td>
                  <td class="text-end"><v-btn v-if="canSave" :icon="mdiDelete" size="small" variant="text" :aria-label="t('groupForm.removeRow', { row: index + 1 })" @click="removeTier(index)" /></td>
                </tr>
              </tbody>
            </v-table>
          </div>
          <v-btn v-if="canSave" id="group-add-tier" variant="tonal" size="small" class="mt-3" @click="addTier">{{ t('groupForm.addRow') }}</v-btn>
          <ul v-if="basketPreview.length > 0" class="mt-3 ms-6" :aria-label="t('groupForm.preview')">
            <li v-for="line in basketPreview" :key="line">{{ line }}</li>
          </ul>
        </v-card-text>
      </v-card>

      <v-card variant="outlined" class="mb-4">
        <v-card-title tag="h2">{{ t('customerGroups.attributesTitle') }}</v-card-title>
        <v-card-text>
          <AttributeForm v-model="attributes" table="s_core_customergroups_attributes" :errors="attributeErrors" :readonly="!canSave" />
        </v-card-text>
      </v-card>

      <SaveMessages :message="saver.message.value" :conflict="saver.conflict.value" @reload="() => { saver.clear(); void load(); }" @force="saver.save(body, true)" />
      <div v-if="canSave" class="save-row">
        <v-btn type="submit" color="primary" variant="flat" :loading="saver.saving.value" :disabled="!dirty">{{ t('groupForm.save') }}</v-btn>
      </div>
    </form>

    <v-card v-if="group" variant="outlined" class="mt-6">
      <v-card-title tag="h2">{{ t('customerGroups.customers') }}</v-card-title>
      <v-card-text>
        <p>{{ t('customerGroups.customerCount', { count: formatNumber(group.customerCount, 0) }, group.customerCount) }}</p>
        <p v-if="group.pendingCustomerCount > 0">{{ t('customerGroups.pendingCount', { count: formatNumber(group.pendingCustomerCount, 0) }, group.pendingCustomerCount) }}</p>
        <v-btn v-if="group.customerCount > 0 && session.can('customer', 'update')" variant="tonal" size="small" @click="moving = true">{{ t('customerGroups.move') }}</v-btn>
      </v-card-text>
    </v-card>
    <MoveCustomersDialog v-if="group" v-model="moving" :group="group" @moved="moved" />
  </template>
</template>

<style scoped>
.group-field {
  flex: 1 1 240px;
  max-width: 360px;
}
.group-text {
  max-width: 80ch;
}
</style>

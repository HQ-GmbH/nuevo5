<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One voucher: codes, value, validity and restrictions, with sentences that say what the customer gets. A copy
// (?copy=<id>) starts as a new voucher with the values of another one (docs/backend/vouchers.md).
import { mdiAutoFix, mdiCalendarRemoveOutline, mdiContentCopy, mdiDeleteOutline, mdiDotsVertical } from '@mdi/js';
import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { AttributeField } from '../../api/types/common';
import type { Voucher, VoucherFormOptions } from '../../api/types/vouchers';
import AttributeForm from '../../components/AttributeForm.vue';
import DateRange from '../../components/DateRange.vue';
import EntityField from '../../components/EntityField.vue';
import PageHeader from '../../components/PageHeader.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import { useConfirm } from '../../composables/confirm';
import { useDelete } from '../../composables/useDelete';
import { problemKey, useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { formatDate, formatMoney, formatNumber, formatPercent } from '../../format';
import { attributeFields, initialValues } from '../../forms';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';
import { parsePrice } from '../manufacturers/manufacturers';
import { copyState, endedValidity, exampleCode, LIMITS, STATUS_COLORS, type VoucherBody, voucherBody, type VoucherEdit, voucherState } from './vouchers';
import HintField from '../banners-partners/HintField.vue';
import VoucherCodes from './VoucherCodes.vue';

const props = defineProps<{ id?: string }>();
const { t, locale } = useI18n();
const route = useRoute();
const router = useRouter();
const session = useSessionStore();
const noteMissing = useMissingRecord();
const ask = useConfirm();

const data = ref<Voucher | null>(null);
const edit = ref<VoucherEdit>(voucherState(null, locale.value));
const stored = ref<VoucherEdit>(voucherState(null, locale.value));
const options = ref<VoucherFormOptions | null>(null);
const loading = ref(false);
const loadError = ref<string | null>(null);
const removed = ref(false);

const isNew = computed(() => props.id === undefined);
/** Voucher to copy, only on the page of a new one */
const source = computed(() => (isNew.value && /^\d+$/.test(String(route.query.copy ?? '')) ? String(route.query.copy) : null));
const readonly = computed(() => !session.can('voucher', isNew.value ? 'create' : 'update'));
const dirty = computed(() => JSON.stringify(edit.value) !== JSON.stringify(stored.value));
const body = computed<VoucherBody>(() => voucherBody(isNew.value ? null : stored.value, edit.value));
const classicModule = computed(() => findMenuItemByController(session.menu, 'Voucher'));
const general = computed(() => edit.value.mode === 'general');
const modeFixed = computed(() => (data.value?.codes?.total ?? 0) > 0 || (data.value?.run ?? null) !== null);
const currency = computed(() => options.value?.currency ?? data.value?.currency ?? null);
const limitedToArticles = computed(() => edit.value.manufacturerId !== null || edit.value.articleNumbers.length > 0);

const typeItems = computed(() => [
  { value: 'discount', title: t('vouchers.field.typeDiscount') },
  { value: 'none', title: t('vouchers.field.typeNone') },
]);
const taxItems = computed(() => {
  const items = [
    { value: 'default', title: t('vouchers.field.taxDefault', { rate: formatPercent(options.value?.defaultTaxRate ?? null, locale.value) }) },
    { value: 'auto', title: t('vouchers.field.taxAuto') },
    { value: 'none', title: t('vouchers.field.taxNone') },
    ...(options.value?.taxes ?? []).map((tax) => ({ value: String(tax.id), title: tax.name })),
  ];
  // the tax rate of the voucher may be gone
  return options.value === null || items.some((item) => item.value === edit.value.tax) ? items : [...items, { value: edit.value.tax, title: t('vouchers.field.taxMissing', { id: edit.value.tax }) }];
});

/** What the customer gets, in sentences */
const summary = computed<string[]>(() => {
  const value = parsePrice(edit.value.value);
  if (value === null || (value === 0 && !edit.value.shippingFree)) {
    return [t('vouchers.summary.incomplete')];
  }
  const money = (amount: number): string => formatMoney(amount, currency.value, locale.value);
  const discount = edit.value.percental ? formatPercent(value, locale.value) : money(value);
  const lines = [value === 0 ? t('vouchers.summary.freeShipping') : t(edit.value.shippingFree ? 'vouchers.summary.valueAndShipping' : 'vouchers.summary.value', { value: discount })];
  const minimum = parsePrice(edit.value.minimumCharge) ?? (isNew.value && !edit.value.percental ? value : 0);
  if (minimum > 0) {
    lines.push(t('vouchers.summary.minimum', { amount: money(minimum) }));
  }
  if (value > 0) {
    lines.push(t(`vouchers.summary.${edit.value.type}`));
  }
  const { from, to } = edit.value.validity;
  const days = { from: formatDate(from, locale.value), to: formatDate(to, locale.value) };
  lines.push(t(`vouchers.summary.${from !== null && to !== null ? 'between' : from !== null ? 'from' : to !== null ? 'to' : 'always'}`, days));
  const count = (text: string | null): string => (/^\d+$/.test((text ?? '').trim()) ? formatNumber(Number(text), 0, locale.value) : '–');
  lines.push(general.value ? t('vouchers.summary.units', { units: count(edit.value.numberOfUnits), customer: count(edit.value.perCustomer) }) : t('vouchers.summary.individual'));
  if (limitedToArticles.value || edit.value.shopId !== null || edit.value.customerGroupId !== null || edit.value.customerStreamIds.length > 0) {
    lines.push(t('vouchers.summary.limited'));
  }

  return lines;
});

function apply(answer: Voucher): void {
  data.value = answer;
  edit.value = voucherState(answer, locale.value);
  stored.value = voucherState(answer, locale.value);
}

const { saving, conflict, errors, message, save, fieldErrors, clear } = useSave<VoucherBody, Voucher>({
  get method() {
    return isNew.value ? 'post' as const : 'put' as const;
  },
  path: () => (isNew.value ? '/vouchers' : `/vouchers/${props.id}`),
  changed: () => data.value?.changed ?? null,
  done: (answer) => {
    apply(answer);
    if (isNew.value) {
      void router.replace({ name: 'voucher', params: { id: String(answer.id) } });
    }
  },
  problemKey: (problem) => (problem.code === 'busy' ? 'vouchers.problem.busy' : null),
});
useUnsavedChanges(() => dirty.value && !removed.value);

const attributeErrors = computed(() => Object.fromEntries(errors.value.filter((error) => error.field.startsWith('attributes.')).map((error) => [error.field.slice('attributes.'.length), error.code])));

/** Defaults of the free text fields for a new voucher; a copy has the values of the other one */
function fieldsLoaded(fields: AttributeField[]): void {
  if (isNew.value && data.value === null) {
    const defaults = initialValues(attributeFields(fields, {}));
    edit.value.attributes = { ...defaults, ...edit.value.attributes };
    // Not an input of the user: nothing to save and no question when leaving the page
    stored.value.attributes = defaults;
  }
}

async function load(): Promise<void> {
  const { id } = props;
  const copy = source.value;
  loadError.value = null;
  clear();
  data.value = null;
  edit.value = voucherState(null, locale.value);
  stored.value = voucherState(null, locale.value);
  if (id === undefined && copy === null) {
    return;
  }
  loading.value = true;
  try {
    const answer = await session.api().get<Voucher>(`/vouchers/${id ?? copy}`);
    if (id !== props.id || copy !== source.value) {
      return;
    }
    if (id === undefined) {
      edit.value = copyState(answer, t('vouchers.copyOf', { name: answer.description }), locale.value);
    } else {
      apply(answer);
    }
  } catch (error) {
    noteMissing(error);
    if (!(error instanceof ApiError)) {
      throw error;
    }
    loadError.value = t(problemKey(error.problem));
  } finally {
    loading.value = false;
  }
}
// After creating, the address changes to the new record, which is there already
watch(() => [props.id, source.value], ([id]) => {
  if (!id || data.value?.id !== Number(id)) {
    void load();
  }
}, { immediate: true });
onMounted(async () => {
  try {
    options.value = await session.api().get<VoucherFormOptions>('/vouchers/form-options');
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    loadError.value = t(problemKey(error.problem));
  }
});

/** Saved with individual codes: they have a tab of their own, "?tab=codes" opens it. */
const hasCodes = computed(() => data.value?.mode === 'individual');
const tab = ref(route.query.tab === 'codes' ? 'codes' : 'voucher');
watch(() => props.id, () => {
  tab.value = 'voucher';
});

/** Numbers of codes and orders, without touching the input. */
async function refreshFacts(): Promise<void> {
  const { id } = props;
  try {
    const answer = await session.api().get<Voucher>(`/vouchers/${id}`);
    if (id === props.id && data.value !== null) {
      const { codes, run, redeemed, status, numberOfUnits } = answer;
      data.value = { ...data.value, codes, run, redeemed, status, numberOfUnits };
    }
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    // the numbers stay as they are; saving and the list report their own problems
  }
}

/** Part of the name with a random end, e.g. "SOMMERAKTION-7KQ2". */
function suggestOrderCode(): void {
  const name = edit.value.description.normalize('NFD').replace(/[^A-Za-z0-9]+/gu, '').toUpperCase().slice(0, 20);
  edit.value.orderCode = `${name || t('vouchers.column.code').toUpperCase()}-${exampleCode().slice(0, 4)}`;
}
function suggestCode(): void {
  edit.value.voucherCode = exampleCode().slice(0, 8);
}

async function end(): Promise<void> {
  if (!(await ask({ title: t('vouchers.endTitle'), text: t('vouchers.endText'), confirmLabel: t('vouchers.end') }))) {
    return;
  }
  const before = edit.value.validity;
  edit.value.validity = endedValidity(before);
  if (!(await save(body.value)) && !conflict.value) {
    edit.value.validity = before;
  }
}

const { remove, busy, error: deleteError } = useDelete({
  type: 'voucher',
  path: (id) => `/vouchers/${id}`,
  text: () => t('vouchers.deleteText'),
  problemKey: (problem) => (problem.code === 'busy' ? 'vouchers.problem.busy' : null),
  done: () => {
    removed.value = true;
    void router.push({ name: 'vouchers' });
  },
});
</script>

<template>
  <PageHeader
    :title="isNew ? t('vouchers.new') : (data ? data.description || data.orderCode : t('vouchers.title'))"
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
  >
    <template #actions>
      <v-btn variant="text" :to="{ name: 'vouchers' }">{{ t('vouchers.backToList') }}</v-btn>
      <v-menu v-if="data">
        <template #activator="{ props: activator }">
          <v-btn v-bind="activator" variant="text" :append-icon="mdiDotsVertical" :loading="busy">{{ t('vouchers.more') }}</v-btn>
        </template>
        <v-list>
          <!-- An entry with an address has the role "link", which a list may only contain inside a list item -->
          <div v-if="session.can('voucher', 'create')" role="listitem">
            <v-list-item :prepend-icon="mdiContentCopy" :title="t('vouchers.duplicate')" :to="{ name: 'voucher-new', query: { copy: String(data.id) } }" />
          </div>
          <v-list-item v-if="!readonly && data.status !== 'expired'" :prepend-icon="mdiCalendarRemoveOutline" :title="t('vouchers.end')" @click="end" />
          <v-list-item v-if="session.can('voucher', 'delete')" :prepend-icon="mdiDeleteOutline" base-color="error" :title="t('vouchers.delete')" @click="remove(data.id, data.description || data.orderCode)" />
        </v-list>
      </v-menu>
      <v-btn v-if="!readonly" color="primary" variant="flat" :loading="saving" :disabled="!dirty || loading || loadError !== null" @click="save(body)">{{ t('vouchers.save') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-if="loadError" type="warning" variant="tonal" class="mb-4" role="alert">{{ loadError }}</v-alert>
  <v-alert v-if="deleteError" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ deleteError }}</v-alert>
  <SaveMessages :message="message" :conflict="conflict" @reload="load" @force="save(body, true)" />
  <v-progress-linear v-if="loading" indeterminate :aria-label="t('vouchers.title')" />

  <v-tabs v-if="data && hasCodes" v-model="tab" color="primary" class="mb-4" :aria-label="t('vouchers.title')">
    <v-tab id="voucher-tab-voucher" value="voucher" aria-controls="voucher-form">{{ t('vouchers.tab.voucher') }}</v-tab>
    <v-tab id="voucher-tab-codes" value="codes" aria-controls="voucher-codes">{{ t('vouchers.tab.codes', { n: formatNumber(data.codes?.total ?? 0, 0, locale) }) }}</v-tab>
  </v-tabs>

  <!-- stays in the page beside the codes: its input is not saved yet -->
  <v-form v-if="(isNew && !loading) || data" v-show="!hasCodes || tab === 'voucher'" id="voucher-form" :readonly="readonly" @submit.prevent>
    <v-alert v-if="readonly" type="info" variant="tonal" density="compact" class="mb-4">{{ t('vouchers.readOnly') }}</v-alert>
    <v-alert v-if="source !== null && loadError === null" type="info" variant="tonal" density="compact" class="mb-4">{{ t('vouchers.copied') }}</v-alert>
    <p v-if="data" class="d-flex flex-wrap align-center ga-2 mb-4">
      <v-chip size="small" variant="tonal" :color="STATUS_COLORS[data.status]">{{ t(`vouchers.status.${data.status}`) }}</v-chip>
      <span>{{ t('vouchers.column.redeemed') }}: {{ t('vouchers.redeemedOf', { redeemed: formatNumber(data.redeemed, 0, locale), total: formatNumber(data.numberOfUnits, 0, locale) }) }}</span>
    </p>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('vouchers.group.base') }}</v-card-title>
      <v-card-text>
        <v-text-field v-model="edit.description" required aria-required="true" :maxlength="LIMITS.description" :label="t('vouchers.field.description')" :hint="t('vouchers.field.descriptionHint')" persistent-hint class="mb-4" :error-messages="fieldErrors('description')" />
        <HintField v-slot="{ describedBy }" :label="t('vouchers.field.type')" :text="t('vouchers.field.typeHint')" class="mb-4">
          <v-select v-model="edit.type" :items="typeItems" :label="t('vouchers.field.type')" :aria-describedby="describedBy" hide-details="auto" :error-messages="fieldErrors('type')" />
        </HintField>
        <v-radio-group v-model="edit.mode" :label="t('vouchers.field.mode')" :disabled="modeFixed" :error-messages="fieldErrors('mode')" :messages="modeFixed ? [t('vouchers.field.modeFixed')] : []" class="mb-2">
          <v-radio value="general" :label="t('vouchers.field.modeGeneral')" />
          <v-radio value="individual" :label="t('vouchers.field.modeIndividual')" />
        </v-radio-group>
        <div v-if="general" class="with-button mb-4">
          <v-text-field v-model="edit.voucherCode" required aria-required="true" autocomplete="off" spellcheck="false" :maxlength="LIMITS.code" :label="t('vouchers.field.voucherCode')" :hint="t('vouchers.field.voucherCodeHint')" persistent-hint :error-messages="fieldErrors('voucherCode')" />
          <v-btn v-if="!readonly" variant="text" :prepend-icon="mdiAutoFix" :aria-label="t('vouchers.field.suggestFor', { field: t('vouchers.field.voucherCode') })" @click="suggestCode">{{ t('vouchers.field.suggest') }}</v-btn>
        </div>
        <div class="with-button mb-4">
          <v-text-field v-model="edit.orderCode" required aria-required="true" autocomplete="off" spellcheck="false" :maxlength="LIMITS.code" :label="t('vouchers.field.orderCode')" :hint="t('vouchers.field.orderCodeHint')" persistent-hint :error-messages="fieldErrors('orderCode')" />
          <v-btn v-if="!readonly" variant="text" :prepend-icon="mdiAutoFix" :aria-label="t('vouchers.field.suggestFor', { field: t('vouchers.field.orderCode') })" @click="suggestOrderCode">{{ t('vouchers.field.suggest') }}</v-btn>
        </div>
        <v-alert v-if="data && data.redeemed > 0 && data.mode === 'general' && edit.orderCode !== stored.orderCode" type="warning" variant="tonal" density="compact" class="mb-4" role="status">{{ t('vouchers.field.orderCodeWarning') }}</v-alert>
        <v-alert v-if="data && (data.codes?.inCart ?? 0) > 0 && edit.orderCode !== stored.orderCode" type="warning" variant="tonal" density="compact" class="mb-4" role="status">{{ t('vouchers.field.orderCodeCartWarning') }}</v-alert>
        <template v-if="general">
          <v-text-field v-model="edit.numberOfUnits" required aria-required="true" inputmode="numeric" maxlength="7" class="short mb-4" :label="t('vouchers.field.numberOfUnits')" :hint="t('vouchers.field.numberOfUnitsHint')" persistent-hint :error-messages="fieldErrors('numberOfUnits')" />
          <v-text-field v-model="edit.perCustomer" required aria-required="true" inputmode="numeric" maxlength="7" class="short" :label="t('vouchers.field.perCustomer')" :hint="t('vouchers.field.perCustomerHint')" persistent-hint :error-messages="fieldErrors('perCustomer')" />
        </template>
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('vouchers.group.value') }}</v-card-title>
      <v-card-text>
        <v-radio-group v-model="edit.percental" :label="t('vouchers.field.kind')" :error-messages="fieldErrors('percental')">
          <v-radio :value="false" :label="t('vouchers.field.absolute')" />
          <v-radio :value="true" :label="t('vouchers.field.percental')" />
        </v-radio-group>
        <v-text-field v-model="edit.value" required aria-required="true" inputmode="decimal" maxlength="15" class="short mb-4" :label="t(edit.percental ? 'vouchers.field.valuePercent' : 'vouchers.field.value')" :suffix="edit.percental ? '%' : currency ?? undefined" :hint="t('vouchers.field.valueHint')" persistent-hint :error-messages="fieldErrors('value')" />
        <v-text-field v-model="edit.minimumCharge" inputmode="decimal" maxlength="15" class="short mb-2" :label="t('vouchers.field.minimumCharge')" :suffix="currency ?? undefined" :hint="t(edit.percental ? 'vouchers.field.minimumChargeHint' : edit.type === 'discount' ? 'vouchers.field.minimumChargeHintDiscount' : 'vouchers.field.minimumChargeHintAbsolute')" persistent-hint :error-messages="fieldErrors('minimumCharge')" />
        <v-switch v-model="edit.shippingFree" color="primary" :label="t('vouchers.field.shippingFree')" :hint="t('vouchers.field.shippingFreeHint')" persistent-hint class="mb-4" :error-messages="fieldErrors('shippingFree')" />
        <v-select v-model="edit.tax" :items="taxItems" :label="t('vouchers.field.tax')" :hint="t('vouchers.field.taxHint')" persistent-hint :error-messages="fieldErrors('tax')" />
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('vouchers.group.validity') }}</v-card-title>
      <v-card-text>
        <DateRange v-model="edit.validity" :presets="[]" :label="t('vouchers.field.validity')" :hint="t('vouchers.field.validityHint')" :readonly="readonly" :error-messages="[...fieldErrors('validFrom'), ...fieldErrors('validTo')]" />
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('vouchers.group.limits') }}</v-card-title>
      <v-card-text>
        <p class="mb-4">{{ t('vouchers.field.limitsIntro') }}</p>
        <EntityField v-model="edit.shopId" type="shop" :label="t('vouchers.field.shop')" :readonly="readonly" :error-messages="fieldErrors('shopId')" class="mb-2" />
        <EntityField v-model="edit.customerGroupId" type="customer-group" :label="t('vouchers.field.customerGroup')" :readonly="readonly" :error-messages="fieldErrors('customerGroupId')" class="mb-2" />
        <EntityField v-model="edit.customerStreamIds" type="customer-stream" multiple :label="t('vouchers.field.customerStreams')" :hint="t('vouchers.field.customerStreamsHint')" :readonly="readonly" :error-messages="fieldErrors('customerStreamIds')" class="mb-4" />
        <EntityField v-model="edit.manufacturerId" type="manufacturer" :label="t('vouchers.field.manufacturer')" :readonly="readonly" :error-messages="fieldErrors('manufacturerId')" class="mb-2" />
        <EntityField v-model="edit.articleNumbers" type="variant" value-key="number" multiple :max-items="LIMITS.articles" :label="t('vouchers.field.articles')" :hint="t('vouchers.field.articlesHint')" :readonly="readonly" :error-messages="fieldErrors('articleNumbers')" />
        <v-switch v-if="limitedToArticles || edit.strict" v-model="edit.strict" color="primary" :label="t('vouchers.field.strict')" :hint="t('vouchers.field.strictHint')" persistent-hint :error-messages="fieldErrors('strict')" />
      </v-card-text>
    </v-card>

    <v-card tag="section" variant="tonal" class="mb-4">
      <v-card-title tag="h2" class="text-wrap">{{ t('vouchers.summary.title') }}</v-card-title>
      <v-card-text>
        <div aria-live="polite">
          <p v-for="line in summary" :key="line">{{ line }}</p>
        </div>
        <p class="text-body-2 mt-2">{{ t('vouchers.summary.currency') }}</p>
      </v-card-text>
    </v-card>

    <v-card v-if="!general && !hasCodes" tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('vouchers.group.codes') }}</v-card-title>
      <v-card-text>{{ t('vouchers.codes.saveFirst') }}</v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('vouchers.group.attributes') }}</v-card-title>
      <v-card-text>
        <AttributeForm v-model="edit.attributes" table="s_emarketing_vouchers_attributes" :errors="attributeErrors" :readonly="readonly" @loaded="fieldsLoaded" />
      </v-card-text>
    </v-card>
  </v-form>
  <section v-if="data && hasCodes && tab === 'codes'" id="voucher-codes" role="tabpanel" aria-labelledby="voucher-tab-codes">
    <VoucherCodes :voucher="data" @changed="refreshFacts" />
  </section>
</template>

<style scoped>
.short {
  max-width: 360px;
}
.with-button {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  gap: 8px;
}
.with-button > :first-child {
  flex: 1 1 260px;
}
.with-button > .v-btn {
  margin-top: 8px;
}
</style>

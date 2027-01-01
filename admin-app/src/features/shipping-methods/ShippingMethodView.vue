<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One shipping method: where it applies, what it costs with an example, when it applies, own SQL with a trial, and a
// summary in sentences (docs/backend/shipping-methods.md).
import { mdiContentCopy, mdiDeleteOutline, mdiSelectAll } from '@mdi/js';
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { VExpansionPanel, VExpansionPanels, VExpansionPanelText, VExpansionPanelTitle } from 'vuetify/components';
import { ApiError, type Problem } from '../../api/client';
import type { AttributeField } from '../../api/types/common';
import type { ShippingCalculation, ShippingConsequence, ShippingMethod } from '../../api/types/shipping-methods';
import AttributeForm from '../../components/AttributeForm.vue';
import EntityField from '../../components/EntityField.vue';
import PageHeader from '../../components/PageHeader.vue';
import SandboxPreview from '../../components/SandboxPreview.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import ShopSelect from '../../components/ShopSelect.vue';
import TranslationButton from '../../components/TranslationButton.vue';
import { useConfirm } from '../../composables/confirm';
import type { EntityHits } from '../../composables/useEntityLabels';
import { problemKey, useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { formatMoney } from '../../format';
import { attributeFields, initialValues } from '../../forms';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';
import { parseAmount } from '../payment-methods/payment';
import { consequencesOf, useConsequences, useShippingDelete } from './confirmation';
import CostTable from './CostTable.vue';
import DuplicateDialog from './DuplicateDialog.vue';
import { CALCULATIONS, emptyCosts, errorKey, hiddenErrors, LIMITS, offeredWeekdays, type ShippingBody, shippingBody, type ShippingEdit, shippingState, sortCosts, TYPES, usedFields } from './shipping';
import SqlEditor from './SqlEditor.vue';

const HtmlEditor = defineAsyncComponent(() => import('../../components/HtmlEditor.vue'));

/** Filled in by the shop in the tracking link */
const TRACKING_PLACEHOLDER = '{$offerPosition.trackingcode}';
const PAGE_SIZE = 100;

const props = defineProps<{ id?: string }>();
const { t, te, locale } = useI18n();
const router = useRouter();
const session = useSessionStore();
const noteMissing = useMissingRecord();
const ask = useConfirm();
const askConsequences = useConsequences();

const data = ref<ShippingMethod | null>(null);
const edit = ref<ShippingEdit>(shippingState(null, locale.value));
const stored = ref<ShippingEdit>(shippingState(null, locale.value));
const loading = ref(false);
const loadError = ref<string | null>(null);
const removed = ref(false);
const duplicating = ref(false);
const choosing = ref<'country' | 'payment-method' | null>(null);
const chooseError = ref<string | null>(null);
/** Open one: comment and position */
const moreOpen = ref<number | undefined>(undefined);

const isNew = computed(() => props.id === undefined);
const readonly = computed(() => !session.can('shipping', isNew.value ? 'create' : 'update'));
const dirty = computed(() => JSON.stringify(edit.value) !== JSON.stringify(stored.value));
const body = computed<ShippingBody>(() => shippingBody(stored.value, edit.value, isNew.value));
const classicModule = computed(() => findMenuItemByController(session.menu, 'Shipping'));
const currency = computed(() => data.value?.currency ?? 'EUR');
const uses = computed(() => usedFields(edit.value.type));
const isSurcharge = computed(() => edit.value.type > 1);
const canSql = computed(() => (data.value ? data.value.sqlEditable : session.can('shipping', 'sql_rule')));

const typeItems = computed(() => TYPES.map((value) => ({ value, title: t(`shippingMethod.type.${value}`) })));
const calculationItems = computed(() => CALCULATIONS.map((value) => ({ value, title: t(`shippingMethod.calculation.${value}`) })));
const surchargeItems = computed(() => [0, 1, 2, 3].map((value) => ({ value, title: t(`shippingMethod.field.surchargeCalculationItems.${value}`) })));
const inStockItems = computed(() => [0, 1, 2].map((value) => ({ value, title: t(`shippingMethod.field.bindInStockItems.${value}`) })));
const shippingFreeItems = computed(() => [0, 1, 2].map((value) => ({ value, title: t(isSurcharge.value ? `shippingMethod.field.bindShippingFreeSurcharge.${value}` : `shippingMethod.field.bindShippingFreeItems.${value}`) })));

/** Name of a day, 1 Monday (1 January 2024 was one) */
function dayName(day: number): string {
  return new Intl.DateTimeFormat(locale.value, { weekday: 'long' }).format(new Date(2024, 0, day));
}
const dayItems = computed(() => [{ value: null, title: t('shippingMethod.field.anyDay') }, ...[1, 2, 3, 4, 5, 6, 7].map((value) => ({ value, title: dayName(value) }))]);
const offeredDays = computed(() => offeredWeekdays(edit.value.weekdayFrom, edit.value.weekdayTo));
const wraps = computed(() => edit.value.weekdayFrom !== null && edit.value.weekdayTo !== null && edit.value.weekdayFrom > edit.value.weekdayTo);

/** What the settings mean in the shop, in sentences */
const summary = computed<string[]>(() => {
  const now = edit.value;
  const lines = now.active ? [] : [t('shippingMethod.summary.inactive')];
  if (!uses.value.scope) {
    return [...lines, t('shippingMethod.summary.fallback')];
  }
  if (now.countryIds.length === 0 || now.paymentIds.length === 0) {
    return [...lines, t('shippingMethod.summary.never')];
  }
  lines.push(t('shippingMethod.summary.where', {
    countries: t('shippingMethod.scope.countries', now.countryIds.length),
    payments: t('shippingMethod.scope.payments', now.paymentIds.length),
    shop: t(now.shopId === null ? 'shippingMethod.summary.allShops' : 'shippingMethod.summary.oneShop'),
    group: t(now.customerGroupId === null ? 'shippingMethod.summary.allGroups' : 'shippingMethod.summary.oneGroup'),
  }));
  const freeFrom = parseAmount(now.shippingFreeFrom);
  if (freeFrom !== null && !isSurcharge.value) {
    lines.push(t('shippingMethod.summary.freeFrom', { amount: formatMoney(freeFrom, currency.value, locale.value) }));
  }
  const conditions = [
    ...(now.timeFrom || now.timeTo ? [t('shippingMethod.field.time')] : []),
    ...(offeredDays.value.length < 7 ? [t('shippingMethod.field.weekdays')] : []),
    ...(now.weightFrom || now.weightTo ? [t('shippingMethod.field.weight')] : []),
    ...(now.priceFrom || now.priceTo ? [t('shippingMethod.field.price')] : []),
    ...(now.bindInStock > 0 ? [t('shippingMethod.field.bindInStock')] : []),
    ...(now.bindLastStock ? [t('shippingMethod.field.bindLastStock')] : []),
    ...(now.categoryIds.length > 0 ? [t('shippingMethod.field.categories')] : []),
    ...(now.holidayIds.length > 0 ? [t('shippingMethod.holidays')] : []),
    ...((canSql.value ? now.bindSql.trim() !== '' : data.value?.hasBindSql) ? [t('shippingMethod.summary.ownSql')] : []),
  ];
  if (conditions.length > 0) {
    lines.push(t('shippingMethod.summary.conditions', { names: conditions.join(', ') }));
  }

  return lines;
});

function apply(answer: ShippingMethod): void {
  data.value = answer;
  edit.value = shippingState(answer, locale.value);
  stored.value = shippingState(answer, locale.value);
}

let consequences: ShippingConsequence[] | null = null;
function problemText(problem: Problem): string | null {
  consequences = consequencesOf(problem);

  return consequences === null ? null : 'shippingMethod.problem.confirm';
}

const { saving, conflict, errors, message, save, clear } = useSave<ShippingBody, ShippingMethod>({
  get method() {
    return isNew.value ? 'post' as const : 'put' as const;
  },
  path: () => (isNew.value ? '/shipping-methods' : `/shipping-methods/${props.id}`),
  changed: () => data.value?.changed ?? null,
  done: (answer) => {
    apply(answer);
    if (isNew.value) {
      void router.replace({ name: 'shipping-method', params: { id: String(answer.id) } });
    }
  },
  problemKey: problemText,
});
useUnsavedChanges(() => dirty.value && !removed.value);

function fieldErrors(field: string): string[] {
  return errors.value.filter((error) => error.field === field).map(({ code }) => t(errorKey('shippingMethod', code, te)));
}
const hidden = computed(() => hiddenErrors(edit.value.type, errors.value.map(({ field }) => field)).map((name) => t(`shippingMethod.field.${name}`)));
const attributeErrors = computed(() => Object.fromEntries(errors.value.filter((error) => error.field.startsWith('attributes.')).map((error) => [error.field.slice('attributes.'.length), error.code])));

/** Saves; if customers could lose their shipping method, asks first and saves again. */
async function submit(force = false): Promise<void> {
  // The shop reads the rows by their start; errors must point to the rows as they are shown
  edit.value.costs = sortCosts(edit.value.costs, edit.value.calculation);
  consequences = null;
  if (await save(body.value, force)) {
    return;
  }
  const found = consequences as ShippingConsequence[] | null;
  if (found === null) {
    // the wrong field may be in the closed part
    if (errors.value.some((error) => ['comment', 'position'].includes(error.field))) {
      moreOpen.value = 0;
    }

    return;
  }
  if (await askConsequences(found, false)) {
    await save({ ...body.value, confirmed: true }, force);
  }
}

/** Another unit makes the limits of the rows meaningless */
async function changeCalculation(calculation: ShippingCalculation): Promise<void> {
  const before = edit.value.calculation;
  if (calculation === before) {
    return;
  }
  const filled = JSON.stringify(edit.value.costs) !== JSON.stringify(emptyCosts(before, locale.value));
  if (filled && !(await ask({
    title: t('shippingMethod.field.calculationConfirmTitle'),
    text: t('shippingMethod.field.calculationConfirmText', { old: t(`shippingMethod.calculation.${before}`), new: t(`shippingMethod.calculation.${calculation}`) }),
    confirmLabel: t('shippingMethod.field.calculationConfirmYes'),
  }))) {
    return;
  }
  edit.value.calculation = calculation;
  // Back to the stored unit: the stored rows fit again
  edit.value.costs = calculation === stored.value.calculation ? stored.value.costs.map((row) => ({ ...row })) : emptyCosts(calculation, locale.value);
}

/** Chooses all active records customers can use; those already chosen stay */
async function chooseAll(type: 'country' | 'payment-method'): Promise<void> {
  choosing.value = type;
  chooseError.value = null;
  try {
    const ids: number[] = [];
    for (let page = 1, total = 1; ids.length < total; page++) {
      const query = new URLSearchParams({ 'filter[active][eq]': '1', ...(type === 'country' ? { 'filter[allowShipping][eq]': '1' } : {}), limit: String(PAGE_SIZE), page: String(page) });
      const answer = await session.api().get<EntityHits>(`/entities/${type}?${query}`);
      ids.push(...answer.data.map(({ id }) => id));
      total = answer.data.length === 0 ? 0 : answer.meta.total;
    }
    const field = type === 'country' ? 'countryIds' : 'paymentIds';
    edit.value[field] = [...new Set([...edit.value[field], ...ids])];
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    chooseError.value = t(problemKey(error.problem));
  } finally {
    choosing.value = null;
  }
}

/** Defaults of the free text fields for a new shipping method: no input of the user */
function fieldsLoaded(fields: AttributeField[]): void {
  if (isNew.value && data.value === null) {
    const defaults = initialValues(attributeFields(fields, {}));
    edit.value.attributes = { ...defaults, ...edit.value.attributes };
    stored.value.attributes = defaults;
  }
}

async function load(): Promise<void> {
  const { id } = props;
  loadError.value = null;
  clear();
  data.value = null;
  edit.value = shippingState(null, locale.value);
  stored.value = shippingState(null, locale.value);
  if (id === undefined) {
    return;
  }
  loading.value = true;
  try {
    const answer = await session.api().get<ShippingMethod>(`/shipping-methods/${id}`);
    if (id === props.id) {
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
watch(() => props.id, (id) => {
  if (!id || data.value?.id !== Number(id)) {
    void load();
  }
}, { immediate: true });

const { remove, busy, error: deleteError } = useShippingDelete(() => {
  removed.value = true;
  void router.push({ name: 'shipping-methods' });
});
</script>

<template>
  <PageHeader
    :title="isNew ? t('shippingMethod.new') : (data?.name || t('shippingMethod.title'))"
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
  >
    <template #actions>
      <v-btn variant="text" :to="{ name: 'shipping-methods' }">{{ t('shippingMethod.backToList') }}</v-btn>
      <v-btn v-if="data && session.can('shipping', 'create')" variant="text" :prepend-icon="mdiContentCopy" @click="duplicating = true">{{ t('shippingMethod.duplicate') }}</v-btn>
      <v-btn v-if="data && session.can('shipping', 'delete')" variant="text" color="error" :prepend-icon="mdiDeleteOutline" :loading="busy" @click="remove([{ id: data.id, name: data.name }])">{{ t('shippingMethod.delete') }}</v-btn>
      <v-btn v-if="!readonly" color="primary" variant="flat" :loading="saving" :disabled="!dirty || loading || loadError !== null" @click="submit()">{{ t('shippingMethod.save') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-if="loadError" type="warning" variant="tonal" class="mb-4" role="alert">{{ loadError }}</v-alert>
  <v-alert v-if="deleteError" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ deleteError }}</v-alert>
  <SaveMessages :message="message" :conflict="conflict" @reload="load" @force="submit(true)" />
  <v-alert v-if="hidden.length > 0" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ t('shippingMethod.problem.hidden', { names: hidden.join(', ') }) }}</v-alert>
  <v-progress-linear v-if="loading" indeterminate :aria-label="t('shippingMethod.title')" />
  <DuplicateDialog v-if="data" :id="data.id" v-model="duplicating" :name="data.name" :unsaved="dirty" @created="(id) => router.push({ name: 'shipping-method', params: { id: String(id) } })" />

  <v-form v-if="isNew || data" :readonly="readonly" @submit.prevent>
    <v-alert v-if="readonly" type="info" variant="tonal" density="compact" class="mb-4">{{ t('shippingMethod.readOnly') }}</v-alert>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('shippingMethod.group.base') }}</v-card-title>
      <v-card-text>
        <v-switch v-model="edit.active" color="primary" :label="t('shippingMethod.field.active')" :hint="t('shippingMethod.field.activeHint')" persistent-hint class="mb-4" :error-messages="fieldErrors('active')" />
        <v-select v-model="edit.type" :items="typeItems" class="short mb-1" hide-details="auto" :label="t('shippingMethod.field.type')" :error-messages="fieldErrors('type')" />
        <p class="text-body-2 mb-4" aria-live="polite">{{ t(`shippingMethod.typeHint.${edit.type}`) }}</p>
        <div class="with-button mb-4">
          <v-text-field v-model="edit.name" required aria-required="true" :maxlength="LIMITS.name" :label="t('shippingMethod.field.name')" :hint="t(uses.customerTexts ? 'shippingMethod.field.nameHint' : 'shippingMethod.field.nameHintInternal')" persistent-hint :error-messages="fieldErrors('name')" />
          <TranslationButton v-if="uses.customerTexts" type="shipping-method" :record-id="data?.id ?? null" field="name" :label="t('shippingMethod.field.name')" />
        </div>
        <template v-if="uses.customerTexts">
          <div class="with-button mb-4">
            <div>
              <HtmlEditor v-model="edit.description" :label="t('shippingMethod.field.description')" :hint="t('shippingMethod.field.descriptionHint')" :maxlength="LIMITS.text" :disabled="readonly" :error-messages="fieldErrors('description')" />
            </div>
            <TranslationButton type="shipping-method" :record-id="data?.id ?? null" field="description" :label="t('shippingMethod.field.description')" />
          </div>
          <div class="with-button">
            <v-text-field v-model="edit.statusLink" autocomplete="off" spellcheck="false" :maxlength="LIMITS.text" :label="t('shippingMethod.field.statusLink')" :hint="t('shippingMethod.field.statusLinkHint', { placeholder: TRACKING_PLACEHOLDER })" persistent-hint :error-messages="fieldErrors('statusLink')" />
            <TranslationButton type="shipping-method" :record-id="data?.id ?? null" field="statusLink" :label="t('shippingMethod.field.statusLink')" />
          </div>
        </template>
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('shippingMethod.group.scope') }}</v-card-title>
      <v-card-text>
        <v-alert v-if="!uses.scope" type="info" variant="tonal" density="compact">{{ t('shippingMethod.field.fallbackScope') }}</v-alert>
        <template v-else>
          <v-alert v-if="chooseError" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ chooseError }}</v-alert>
          <EntityField v-model="edit.countryIds" type="country" multiple :max-items="1000" :label="t('shippingMethod.field.countries')" :hint="t('shippingMethod.field.countriesHint')" :readonly="readonly" :error-messages="fieldErrors('countryIds')" class="mb-2" />
          <v-alert v-if="edit.countryIds.length === 0" type="warning" variant="tonal" density="compact" class="mb-2" role="status">{{ t('shippingMethod.field.noCountry') }}</v-alert>
          <v-btn v-if="!readonly" variant="tonal" size="small" :prepend-icon="mdiSelectAll" :loading="choosing === 'country'" class="mb-6" @click="chooseAll('country')">{{ t('shippingMethod.field.allCountries') }}</v-btn>

          <EntityField v-model="edit.paymentIds" type="payment-method" multiple :max-items="1000" :label="t('shippingMethod.field.payments')" :hint="t('shippingMethod.field.paymentsHint')" :readonly="readonly" :error-messages="fieldErrors('paymentIds')" class="mb-2" />
          <v-alert v-if="edit.paymentIds.length === 0" type="warning" variant="tonal" density="compact" class="mb-2" role="status">{{ t('shippingMethod.field.noPayment') }}</v-alert>
          <v-btn v-if="!readonly" variant="tonal" size="small" :prepend-icon="mdiSelectAll" :loading="choosing === 'payment-method'" class="mb-6" @click="chooseAll('payment-method')">{{ t('shippingMethod.field.allPayments') }}</v-btn>

          <ShopSelect v-model="edit.shopId" allow-all main-only class="short mb-4" :label="t('shippingMethod.field.shop')" :hint="t('shippingMethod.field.shopHint')" :readonly="readonly" :error-messages="fieldErrors('shopId')" />
          <v-alert v-if="data?.shopMissing && edit.shopId === stored.shopId" type="warning" variant="tonal" density="compact" class="mb-4">{{ t('shippingMethod.field.shopMissing') }}</v-alert>
          <EntityField v-model="edit.customerGroupId" type="customer-group" class="short" :label="t('shippingMethod.field.customerGroup')" :hint="t('shippingMethod.field.customerGroupHint')" :readonly="readonly" :error-messages="fieldErrors('customerGroupId')" />
          <v-alert v-if="data?.customerGroupMissing && edit.customerGroupId === stored.customerGroupId" type="warning" variant="tonal" density="compact" class="mt-2">{{ t('shippingMethod.field.customerGroupMissing') }}</v-alert>
        </template>
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('shippingMethod.group.costs') }}</v-card-title>
      <v-card-text>
        <v-select :model-value="edit.calculation" :items="calculationItems" class="short mb-4" :label="t('shippingMethod.field.calculation')" :hint="t(`shippingMethod.calculationHint.${edit.calculation}`)" persistent-hint :error-messages="fieldErrors('calculation')" @update:model-value="changeCalculation" />
        <template v-if="edit.calculation === 3">
          <SqlEditor v-if="canSql" :id="data?.id ?? null" v-model="edit.calculationSql" kind="calculation" :label="t('shippingMethod.field.calculationSql')" :hint="t('shippingMethod.field.calculationSqlHint')" :readonly="readonly" :error-messages="fieldErrors('calculationSql')" />
          <v-alert v-else type="info" variant="tonal" density="compact" class="mb-4">{{ t('shippingMethod.field.calculationSqlHidden') }}<template v-for="text in fieldErrors('calculationSql')" :key="text"> {{ text }}</template></v-alert>
        </template>
        <CostTable v-model="edit.costs" :calculation="edit.calculation" :type="edit.type" :currency="currency" :readonly="readonly" :errors="fieldErrors" />
        <v-text-field v-model="edit.shippingFreeFrom" inputmode="decimal" maxlength="15" class="short mb-4" :suffix="currency" :label="t(isSurcharge ? 'shippingMethod.field.surchargeFreeFrom' : 'shippingMethod.field.shippingFreeFrom')" :hint="t(isSurcharge ? 'shippingMethod.field.surchargeFreeFromHint' : 'shippingMethod.field.shippingFreeFromHint')" persistent-hint :error-messages="fieldErrors('shippingFreeFrom')" />
        <v-alert v-if="isSurcharge && parseAmount(edit.shippingFreeFrom) === 0" type="warning" variant="tonal" density="compact" class="mb-4" role="status">{{ t('shippingMethod.field.surchargeNever') }}</v-alert>
        <template v-if="uses.tax">
          <EntityField v-model="edit.taxId" type="tax" class="short mb-4" :label="t('shippingMethod.field.tax')" :hint="t('shippingMethod.field.taxHint')" :readonly="readonly" :error-messages="fieldErrors('taxId')" />
          <v-alert v-if="edit.taxId !== null" type="warning" variant="tonal" density="compact" class="mb-4" role="status">{{ t('shippingMethod.field.taxFixed') }}</v-alert>
          <v-select v-model="edit.surchargeCalculation" :items="surchargeItems" class="short" :label="t('shippingMethod.field.surchargeCalculation')" :error-messages="fieldErrors('surchargeCalculation')" />
        </template>
      </v-card-text>
    </v-card>

    <template v-if="uses.scope">
      <v-card tag="section" class="mb-4">
        <v-card-title tag="h2">{{ t('shippingMethod.group.conditions') }}</v-card-title>
        <v-card-text>
          <p class="mb-4">{{ t('shippingMethod.field.emptyIsAny') }}</p>
          <fieldset class="pair">
            <legend>{{ t('shippingMethod.field.weekdays') }}</legend>
            <v-select v-model="edit.weekdayFrom" :items="dayItems" hide-details="auto" :label="t('shippingMethod.field.weekdayFrom')" :error-messages="fieldErrors('weekdayFrom')" />
            <v-select v-model="edit.weekdayTo" :items="dayItems" hide-details="auto" :label="t('shippingMethod.field.weekdayTo')" :error-messages="fieldErrors('weekdayTo')" />
            <div class="pair__note text-body-2" aria-live="polite">
              <p v-if="offeredDays.length > 0 && offeredDays.length < 7">{{ t('shippingMethod.field.weekdaysOffered', { days: offeredDays.map(dayName).join(', ') }) }}</p>
              <v-alert v-if="offeredDays.length === 0 || wraps" type="warning" variant="tonal" density="compact" class="mt-2">{{ offeredDays.length === 0 ? `${t('shippingMethod.field.weekdaysNever')} ` : '' }}{{ wraps ? t('shippingMethod.field.weekdaysWrap') : '' }}</v-alert>
            </div>
          </fieldset>
          <fieldset class="pair">
            <legend>{{ t('shippingMethod.field.time') }}</legend>
            <v-text-field v-model="edit.timeFrom" type="time" clearable hide-details="auto" :label="t('shippingMethod.field.timeFrom')" :error-messages="fieldErrors('timeFrom')" />
            <v-text-field v-model="edit.timeTo" type="time" clearable hide-details="auto" :label="t('shippingMethod.field.timeTo')" :error-messages="fieldErrors('timeTo')" />
            <p class="pair__note text-body-2">{{ t('shippingMethod.field.timeHint') }}</p>
          </fieldset>
          <fieldset class="pair">
            <legend>{{ t('shippingMethod.field.weight') }}</legend>
            <v-text-field v-model="edit.weightFrom" inputmode="decimal" maxlength="15" suffix="kg" hide-details="auto" :label="t('shippingMethod.field.weightFrom')" :error-messages="fieldErrors('weightFrom')" />
            <v-text-field v-model="edit.weightTo" inputmode="decimal" maxlength="15" suffix="kg" hide-details="auto" :label="t('shippingMethod.field.weightTo')" :error-messages="fieldErrors('weightTo')" />
          </fieldset>
          <fieldset class="pair">
            <legend>{{ t('shippingMethod.field.price') }}</legend>
            <v-text-field v-model="edit.priceFrom" inputmode="decimal" maxlength="15" :suffix="currency" hide-details="auto" :label="t('shippingMethod.field.priceFrom')" :error-messages="fieldErrors('priceFrom')" />
            <v-text-field v-model="edit.priceTo" inputmode="decimal" maxlength="15" :suffix="currency" hide-details="auto" :label="t('shippingMethod.field.priceTo')" :error-messages="fieldErrors('priceTo')" />
          </fieldset>
          <v-select v-model="edit.bindInStock" :items="inStockItems" class="short" :label="t('shippingMethod.field.bindInStock')" :error-messages="fieldErrors('bindInStock')" />
          <v-switch v-model="edit.bindLastStock" color="primary" :label="t('shippingMethod.field.bindLastStock')" :hint="t('shippingMethod.field.bindLastStockHint')" persistent-hint class="mb-4" :error-messages="fieldErrors('bindLastStock')" />
          <v-select v-model="edit.bindShippingFree" :items="shippingFreeItems" class="short" hide-details="auto" :label="t('shippingMethod.field.bindShippingFree')" :error-messages="fieldErrors('bindShippingFree')" />
        </v-card-text>
      </v-card>

      <v-card tag="section" class="mb-4">
        <v-card-title tag="h2">{{ t('shippingMethod.group.exceptions') }}</v-card-title>
        <v-card-text>
          <EntityField v-model="edit.categoryIds" type="category" multiple :max-items="1000" :label="t('shippingMethod.field.categories')" :hint="t('shippingMethod.field.categoriesHint')" :readonly="readonly" :error-messages="fieldErrors('categoryIds')" class="mb-6" />
          <EntityField v-model="edit.holidayIds" type="holiday" multiple :max-items="1000" :label="t('shippingMethod.field.holidays')" :hint="t('shippingMethod.field.holidaysHint')" :readonly="readonly" :error-messages="fieldErrors('holidayIds')" class="mb-2" />
          <v-btn variant="text" size="small" :to="{ name: 'holidays' }">{{ t('shippingMethod.field.holidaysManage') }}</v-btn>
        </v-card-text>
      </v-card>

      <v-card v-if="canSql || data?.hasBindSql" tag="section" class="mb-4">
        <v-card-title tag="h2">{{ t('shippingMethod.group.sql') }}</v-card-title>
        <v-card-text>
          <template v-if="canSql">
            <p class="mb-4">{{ t('shippingMethod.sql.intro') }}</p>
            <SqlEditor :id="data?.id ?? null" v-model="edit.bindSql" kind="condition" :label="t('shippingMethod.field.bindSql')" :hint="t('shippingMethod.field.bindSqlHint')" :readonly="readonly" :error-messages="fieldErrors('bindSql')" />
          </template>
          <v-alert v-else type="info" variant="tonal" density="compact">{{ t('shippingMethod.sql.hidden') }}<template v-for="text in fieldErrors('bindSql')" :key="text"> {{ text }}</template></v-alert>
        </v-card-text>
      </v-card>
    </template>

    <v-card tag="section" variant="tonal" class="mb-4">
      <v-card-title tag="h2">{{ t('shippingMethod.group.summary') }}</v-card-title>
      <v-card-text>
        <div aria-live="polite" class="mb-4">
          <p v-for="line in summary" :key="line">{{ line }}</p>
        </div>
        <template v-if="uses.customerTexts">
          <h3 class="mb-1">{{ t('shippingMethod.summary.preview') }}</h3>
          <div class="checkout">
            <span class="checkout__radio" aria-hidden="true" />
            <div class="checkout__text">
              <strong>{{ edit.name || t('shippingMethod.summary.noName') }}</strong>
              <SandboxPreview v-if="edit.description" :html="edit.description" :title="t('shippingMethod.summary.frame')" :height="120" :devices="false" class="mt-2" />
            </div>
          </div>
        </template>
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('shippingMethod.group.attributes') }}</v-card-title>
      <v-card-text>
        <p class="mb-3">{{ t('shippingMethod.field.attributesHint') }}</p>
        <AttributeForm v-model="edit.attributes" table="s_premium_dispatch_attributes" :errors="attributeErrors" :readonly="readonly" :translation="data ? { type: 'shipping-method', recordId: data.id } : undefined" @loaded="fieldsLoaded" />
      </v-card-text>
    </v-card>

    <v-expansion-panels v-model="moreOpen" class="mb-4">
      <v-expansion-panel>
        <v-expansion-panel-title>
          <h2>{{ t('shippingMethod.group.more') }}</h2>
        </v-expansion-panel-title>
        <v-expansion-panel-text>
          <v-text-field v-model="edit.comment" :maxlength="LIMITS.comment" class="mb-4" :label="t('shippingMethod.field.comment')" :hint="t('shippingMethod.field.commentHint')" persistent-hint :error-messages="fieldErrors('comment')" />
          <v-text-field v-model="edit.position" inputmode="numeric" maxlength="7" class="short" :label="t('shippingMethod.field.position')" :hint="t('shippingMethod.field.positionHint')" persistent-hint :error-messages="fieldErrors('position')" />
        </v-expansion-panel-text>
      </v-expansion-panel>
    </v-expansion-panels>
  </v-form>
</template>

<style scoped>
.short {
  max-width: 420px;
}
.with-button {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  gap: 8px;
}
.with-button > :first-child {
  flex: 1 1 260px;
  min-width: 0;
}
.with-button > :not(:first-child) {
  margin-top: 8px;
}
.pair {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 8px 16px;
  max-width: 560px;
  margin-bottom: 24px;
  padding: 0;
  border: 0;
}
.pair legend {
  margin-bottom: 8px;
  font-weight: 500;
}
.pair__note {
  grid-column: 1 / -1;
}
.checkout {
  display: flex;
  gap: 12px;
  padding: 16px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 4px;
  background: rgb(var(--v-theme-surface));
  color: rgb(var(--v-theme-on-surface));
}
.checkout__radio {
  flex: none;
  width: 18px;
  height: 18px;
  margin-top: 3px;
  border: 5px solid rgb(var(--v-theme-primary));
  border-radius: 50%;
}
.checkout__text {
  flex: 1 1 auto;
  min-width: 0;
}
</style>

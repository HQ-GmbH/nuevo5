<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One payment method: where it applies, what it costs, a preview of the checkout and the rules that block it
// (docs/backend/payment-methods.md).
import { mdiAutoFix, mdiClose, mdiDeleteOutline, mdiPlus } from '@mdi/js';
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { VExpansionPanel, VExpansionPanels, VExpansionPanelText, VExpansionPanelTitle } from 'vuetify/components';
import { ApiError, type Problem } from '../../api/client';
import type { AttributeField, EntityItem } from '../../api/types/common';
import type { PaymentConsequence, PaymentMethod, PaymentMethodProblem } from '../../api/types/payment-methods';
import AttributeForm from '../../components/AttributeForm.vue';
import EntityField from '../../components/EntityField.vue';
import PageHeader from '../../components/PageHeader.vue';
import SandboxPreview from '../../components/SandboxPreview.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import ShopSelect from '../../components/ShopSelect.vue';
import TranslationButton from '../../components/TranslationButton.vue';
import { useConfirm } from '../../composables/confirm';
import { useDelete } from '../../composables/useDelete';
import { useEntityLabels } from '../../composables/useEntityLabels';
import { problemKey, useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { formatMoney } from '../../format';
import { attributeFields, initialValues } from '../../forms';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';
import { exampleSurcharge, LIMITS, missingChoice, type PaymentBody, paymentBody, type PaymentEdit, paymentState, suggestName } from './payment';
import RiskRuleEditor from './RiskRuleEditor.vue';

const HtmlEditor = defineAsyncComponent(() => import('../../components/HtmlEditor.vue'));

/** Cart of the example in the summary */
const EXAMPLE_CART = 100;

const props = defineProps<{ id?: string }>();
const { t, locale } = useI18n();
const router = useRouter();
const session = useSessionStore();
const noteMissing = useMissingRecord();
const ask = useConfirm();
const labels = useEntityLabels();

const data = ref<PaymentMethod | null>(null);
const edit = ref<PaymentEdit>(paymentState(null, locale.value));
const stored = ref<PaymentEdit>(paymentState(null, locale.value));
const loading = ref(false);
const loadError = ref<string | null>(null);
const removed = ref(false);
/** Countries of the surcharges by ISO code */
const countryNames = ref<Record<string, string>>({});
const countryIdByCode = ref<Record<string, number>>({});

const isNew = computed(() => props.id === undefined);
const readonly = computed(() => !session.can('payment', isNew.value ? 'create' : 'update'));
const dirty = computed(() => JSON.stringify(edit.value) !== JSON.stringify(stored.value));
const body = computed<PaymentBody>(() => paymentBody(stored.value, edit.value, isNew.value));
const missing = computed(() => missingChoice(edit.value));
const classicModule = computed(() => findMenuItemByController(session.menu, 'Payment'));
const currency = computed(() => data.value?.currency ?? null);
const fromPlugin = computed(() => data.value?.owner === 'plugin');
const technicalOpen = ref<number | undefined>(undefined);

/** What the settings mean in the shop, in sentences */
const summary = computed<string[]>(() => {
  const now = edit.value;
  const lines = now.active ? [] : [t('payment.summary.inactive')];
  lines.push(t('payment.summary.where', {
    countries: now.limitCountries ? t('payment.scope.countries', now.countryIds.length) : t('payment.scope.allCountries'),
    shops: now.limitShops ? t('payment.scope.shops', now.shopIds.length) : t('payment.scope.allShops'),
  }));
  if (data.value !== null && data.value.shippingMethods.count > 0) {
    const { count, examples } = data.value.shippingMethods;
    lines.push(t(count > examples.length ? 'payment.summary.shippingMore' : 'payment.summary.shipping', { names: examples.join(', ') }));
  }
  const amount = exampleSurcharge(now, EXAMPLE_CART);
  if (amount !== null) {
    const money = (value: number): string => formatMoney(value, currency.value, locale.value);
    lines.push(amount === 0 ? t('payment.summary.noSurcharge') : t(amount > 0 ? 'payment.summary.surcharge' : 'payment.summary.discount', { cart: money(EXAMPLE_CART), amount: money(Math.abs(amount)) }));
  }
  if (now.countrySurcharges.length > 0) {
    lines.push(t('payment.summary.perCountry'));
  }
  if ((data.value?.riskRuleCount ?? 0) > 0) {
    lines.push(t('payment.summary.rules', data.value!.riskRuleCount));
  }

  return lines;
});

function apply(answer: PaymentMethod): void {
  data.value = answer;
  edit.value = paymentState(answer, locale.value);
  stored.value = paymentState(answer, locale.value);
  // Only for hints: without these names the page works as well
  void labels.resolve('country', 'number', answer.countrySurcharges.map((entry) => entry.iso)).then(({ items }) => countryPicked([...items.values()])).catch(() => undefined);
}

let consequences: PaymentConsequence[] | null = null;
function problemText(problem: Problem): string | null {
  if (problem.code === 'confirm_changes') {
    consequences = (problem as PaymentMethodProblem).consequences ?? [];

    return 'payment.problem.confirm';
  }

  return problem.code === 'protected' ? 'payment.problem.protected' : null;
}

const { saving, conflict, errors, message, save, fieldErrors, clear } = useSave<PaymentBody, PaymentMethod>({
  get method() {
    return isNew.value ? 'post' as const : 'put' as const;
  },
  path: () => (isNew.value ? '/payment-methods' : `/payment-methods/${props.id}`),
  changed: () => data.value?.changed ?? null,
  done: (answer) => {
    apply(answer);
    if (isNew.value) {
      void router.replace({ name: 'payment-method', params: { id: String(answer.id) } });
    }
  },
  problemKey: problemText,
});
useUnsavedChanges(() => dirty.value && !removed.value);

const attributeErrors = computed(() => Object.fromEntries(errors.value.filter((error) => error.field.startsWith('attributes.')).map((error) => [error.field.slice('attributes.'.length), error.code])));

function consequenceText(consequence: PaymentConsequence): string {
  return consequence.type === 'product_exports'
    ? t('payment.confirm.product_exports', { names: consequence.examples.join(', ') })
    : t(`payment.confirm.${consequence.type}`, consequence.count);
}

/** Saves; if the change means more than it looks like, asks first and saves again. */
async function submit(force = false): Promise<void> {
  if (missing.value.countries || missing.value.shops) {
    return;
  }
  consequences = null;
  if (await save(body.value, force)) {
    return;
  }
  const found = consequences as PaymentConsequence[] | null;
  if (found === null) {
    // the wrong field may be in the closed part
    if (errors.value.some((error) => ['class', 'template', 'table', 'embedIFrame', 'position'].includes(error.field))) {
      technicalOpen.value = 0;
    }

    return;
  }
  const everywhere = found.some((consequence) => consequence.type !== 'product_exports');
  if (await ask({
    title: t(everywhere ? 'payment.confirm.everywhereTitle' : 'payment.confirm.title'),
    text: [...found.map(consequenceText), ...(everywhere ? [t('payment.confirm.deactivate')] : [])].join(' '),
    confirmLabel: t('payment.confirm.yes'),
  })) {
    await save({ ...body.value, confirmed: true }, force);
  }
}

/** Defaults of the free text fields for a new payment method: no input of the user */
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
  applyNew();
  if (id === undefined) {
    return;
  }
  loading.value = true;
  try {
    const answer = await session.api().get<PaymentMethod>(`/payment-methods/${id}`);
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
function applyNew(): void {
  edit.value = paymentState(null, locale.value);
  stored.value = paymentState(null, locale.value);
}
// After creating, the address changes to the new record, which is there already
watch(() => props.id, (id) => {
  if (!id || data.value?.id !== Number(id)) {
    void load();
  }
}, { immediate: true });

function countryPicked(items: EntityItem[]): void {
  for (const item of items) {
    countryNames.value = { ...countryNames.value, [String(item.value)]: item.label };
    countryIdByCode.value = { ...countryIdByCode.value, [String(item.value)]: item.id };
  }
}

/** The surcharge of a country the payment method does not apply in */
function withoutEffect(iso: string | null): boolean {
  const id = iso === null ? undefined : countryIdByCode.value[iso];

  return edit.value.limitCountries && id !== undefined && !edit.value.countryIds.includes(id);
}

const { remove, busy, error: deleteError } = useDelete({
  type: 'payment-method',
  path: (id) => `/payment-methods/${id}`,
  text: () => t('payment.deleteText'),
  problemKey: problemText,
  done: () => {
    removed.value = true;
    void router.push({ name: 'payment-methods' });
  },
});
</script>

<template>
  <PageHeader
    :title="isNew ? t('payment.new') : (data ? data.description || data.name : t('payment.title'))"
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
  >
    <template #actions>
      <v-btn variant="text" :to="{ name: 'payment-methods' }">{{ t('payment.backToList') }}</v-btn>
      <v-btn v-if="data?.deletable && session.can('payment', 'delete')" variant="text" color="error" :prepend-icon="mdiDeleteOutline" :loading="busy" @click="remove(data.id, data.description || data.name)">{{ t('payment.delete') }}</v-btn>
      <v-btn v-if="!readonly" color="primary" variant="flat" :loading="saving" :disabled="!dirty || loading || loadError !== null || missing.countries || missing.shops" @click="submit()">{{ t('payment.save') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-if="loadError" type="warning" variant="tonal" class="mb-4" role="alert">{{ loadError }}</v-alert>
  <v-alert v-if="deleteError" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ deleteError }}</v-alert>
  <SaveMessages :message="message" :conflict="conflict" @reload="load" @force="submit(true)" />
  <v-progress-linear v-if="loading" indeterminate :aria-label="t('payment.title')" />

  <template v-if="isNew || data">
    <v-form :readonly="readonly" @submit.prevent>
      <v-alert v-if="readonly" type="info" variant="tonal" density="compact" class="mb-4">{{ t('payment.readOnly') }}</v-alert>
      <v-alert v-if="data && data.owner !== 'own'" type="info" variant="tonal" density="compact" class="mb-4">
        {{ data.owner === 'core' ? t('payment.hint.core') : data.plugin ? t('payment.hint.plugin', { name: data.plugin }) : t('payment.hint.pluginGone') }}
      </v-alert>
      <v-alert v-if="data && data.shippingMethods.count === 0" type="warning" variant="tonal" density="compact" class="mb-4">{{ t('payment.hint.noShipping') }}</v-alert>
      <v-alert v-if="data && data.fallbackShops.length > 0" type="info" variant="tonal" density="compact" class="mb-4">{{ t('payment.hint.fallback', { shops: data.fallbackShops.join(', ') }) }}</v-alert>

      <v-card tag="section" class="mb-4">
        <v-card-title tag="h2">{{ t('payment.group.base') }}</v-card-title>
        <v-card-text>
          <v-switch v-model="edit.active" color="primary" :label="t('payment.field.active')" :hint="t('payment.field.activeHint')" persistent-hint class="mb-4" :error-messages="fieldErrors('active')" />
          <div class="with-button mb-4">
            <v-text-field v-model="edit.description" required aria-required="true" :maxlength="LIMITS.name" :label="t('payment.field.description')" :hint="t('payment.field.descriptionHint')" persistent-hint :error-messages="fieldErrors('description')" />
            <TranslationButton type="payment-method" :record-id="data?.id ?? null" field="description" :label="t('payment.field.description')" />
          </div>
          <div class="with-button mb-4">
            <div>
              <HtmlEditor v-model="edit.additionalDescription" :label="t('payment.field.additionalDescription')" :hint="t('payment.field.additionalDescriptionHint')" :maxlength="LIMITS.additionalDescription" :disabled="readonly" :error-messages="fieldErrors('additionalDescription')" />
            </div>
            <TranslationButton type="payment-method" :record-id="data?.id ?? null" field="additionalDescription" :label="t('payment.field.additionalDescription')" />
          </div>
          <div class="with-button">
            <v-text-field v-model="edit.name" required aria-required="true" autocomplete="off" spellcheck="false" :maxlength="LIMITS.name" :disabled="fromPlugin" :label="t('payment.field.name')" :hint="fromPlugin ? t('payment.field.technicalPlugin') : t('payment.field.nameHint')" persistent-hint :error-messages="fieldErrors('name')" />
            <v-btn v-if="isNew && !readonly" variant="text" :prepend-icon="mdiAutoFix" :aria-label="t('payment.field.suggestFor')" :disabled="!edit.description" @click="edit.name = suggestName(edit.description)">{{ t('payment.field.suggest') }}</v-btn>
          </div>
          <v-alert v-if="!isNew && edit.name !== stored.name" type="warning" variant="tonal" density="compact" class="mt-3" role="status">{{ t('payment.field.nameWarning') }}</v-alert>
        </v-card-text>
      </v-card>

      <v-card tag="section" class="mb-4">
        <v-card-title tag="h2">{{ t('payment.group.scope') }}</v-card-title>
        <v-card-text>
          <v-radio-group v-model="edit.limitCountries" :label="t('payment.field.countries')" hide-details class="mb-2">
            <v-radio :value="false" :label="t('payment.field.allCountries')" />
            <v-radio :value="true" :label="t('payment.field.someCountries')" />
          </v-radio-group>
          <template v-if="edit.limitCountries">
            <EntityField v-model="edit.countryIds" type="country" multiple :max-items="300" :label="t('payment.field.countryIds')" :hint="t('payment.field.countriesHint')" :readonly="readonly" :error-messages="fieldErrors('countryIds')" class="mb-2" />
            <v-alert v-if="missing.countries" type="warning" variant="tonal" density="compact" class="mb-2" role="status">{{ t('payment.field.chooseCountry') }}</v-alert>
          </template>
          <v-radio-group v-model="edit.limitShops" :label="t('payment.field.shops')" hide-details class="mt-4 mb-2">
            <v-radio :value="false" :label="t('payment.field.allShops')" />
            <v-radio :value="true" :label="t('payment.field.someShops')" />
          </v-radio-group>
          <template v-if="edit.limitShops">
            <ShopSelect v-model="edit.shopIds" multiple :label="t('payment.field.shopIds')" :readonly="readonly" :error-messages="fieldErrors('shopIds')" />
            <v-alert v-if="missing.shops" type="warning" variant="tonal" density="compact" class="mt-2" role="status">{{ t('payment.field.chooseShop') }}</v-alert>
          </template>
          <p class="text-body-2 mt-4">{{ t('payment.field.scopeNote') }}</p>
        </v-card-text>
      </v-card>

      <v-card tag="section" class="mb-4">
        <v-card-title tag="h2">{{ t('payment.group.surcharge') }}</v-card-title>
        <v-card-text>
          <p class="mb-4">{{ t('payment.field.surchargeIntro', { currency: currency ?? 'EUR' }) }}</p>
          <v-text-field v-model="edit.surcharge" inputmode="text" maxlength="15" class="short mb-2" :label="t('payment.field.surcharge')" :suffix="currency ?? undefined" :error-messages="fieldErrors('surcharge')" />
          <v-text-field v-model="edit.debitPercent" inputmode="text" maxlength="15" class="short mb-2" :label="t('payment.field.debitPercent')" suffix="%" :error-messages="fieldErrors('debitPercent')" />
          <h3 class="mb-1">{{ t('payment.field.countrySurcharges') }}</h3>
          <p class="text-body-2 mb-3">{{ t('payment.field.countrySurchargesHint') }}</p>
          <div v-for="(entry, index) in edit.countrySurcharges" :key="index" class="surcharge mb-2">
            <EntityField v-model="entry.iso" type="country" value-key="number" :label="t('payment.field.surchargeCountry')" :readonly="readonly" :error-messages="fieldErrors(`countrySurcharges.${index}.iso`)" @picked="countryPicked" />
            <v-text-field v-model="entry.amount" inputmode="text" maxlength="15" :label="t('payment.field.surchargeAmount')" :suffix="currency ?? undefined" :error-messages="fieldErrors(`countrySurcharges.${index}.amount`)" :messages="withoutEffect(entry.iso) ? [t('payment.field.surchargeUnused')] : []" />
            <v-btn v-if="!readonly" :icon="mdiClose" variant="text" density="comfortable" class="mt-1" :aria-label="t('payment.field.surchargeRemove', { country: countryNames[entry.iso ?? ''] ?? entry.iso ?? '' })" @click="edit.countrySurcharges.splice(index, 1)" />
          </div>
          <v-alert v-for="text in fieldErrors('countrySurcharges')" :key="text" type="error" variant="tonal" density="compact" class="mb-2">{{ text }}</v-alert>
          <v-btn v-if="!readonly" variant="tonal" size="small" :prepend-icon="mdiPlus" @click="edit.countrySurcharges.push({ iso: null, amount: '' })">{{ t('payment.field.surchargeAdd') }}</v-btn>
        </v-card-text>
      </v-card>

      <v-card tag="section" class="mb-4">
        <v-card-title tag="h2">{{ t('payment.group.limits') }}</v-card-title>
        <v-card-text>
          <v-switch v-model="edit.esdActive" color="primary" :label="t('payment.field.esdActive')" :hint="t('payment.field.esdActiveHint')" persistent-hint class="mb-4" :error-messages="fieldErrors('esdActive')" />
          <v-switch v-model="edit.mobileInactive" color="primary" :label="t('payment.field.mobileInactive')" :hint="t('payment.field.mobileInactiveHint')" persistent-hint :error-messages="fieldErrors('mobileInactive')" />
        </v-card-text>
      </v-card>

      <v-card tag="section" variant="tonal" class="mb-4">
        <v-card-title tag="h2" class="text-wrap">{{ t('payment.group.preview') }}</v-card-title>
        <v-card-text>
          <div class="checkout mb-4">
            <span class="checkout__radio" aria-hidden="true" />
            <div class="checkout__text">
              <strong>{{ edit.description || t('payment.summary.noName') }}</strong>
              <SandboxPreview v-if="edit.additionalDescription" :html="edit.additionalDescription" :title="t('payment.summary.frame')" :height="120" :devices="false" class="mt-2" />
            </div>
          </div>
          <h3 class="mb-1">{{ t('payment.summary.title') }}</h3>
          <div aria-live="polite">
            <p v-for="line in summary" :key="line">{{ line }}</p>
          </div>
        </v-card-text>
      </v-card>

      <v-card tag="section" class="mb-4">
        <v-card-title tag="h2">{{ t('payment.group.attributes') }}</v-card-title>
        <v-card-text>
          <p class="mb-3">{{ t('payment.field.attributesHint') }}</p>
          <AttributeForm v-model="edit.attributes" table="s_core_paymentmeans_attributes" :errors="attributeErrors" :readonly="readonly" :translation="data ? { type: 'payment-method', recordId: data.id } : undefined" @loaded="fieldsLoaded" />
        </v-card-text>
      </v-card>

      <v-expansion-panels v-model="technicalOpen" class="mb-4">
        <v-expansion-panel>
          <v-expansion-panel-title>
            <h2>{{ t('payment.group.technical') }}</h2>
          </v-expansion-panel-title>
          <v-expansion-panel-text>
            <p class="mb-4">{{ t(fromPlugin ? 'payment.field.technicalPlugin' : 'payment.field.technicalIntro') }}</p>
            <v-text-field v-model="edit.position" inputmode="numeric" maxlength="7" class="short mb-4" :label="t('payment.field.position')" :hint="t('payment.field.positionHint')" persistent-hint :error-messages="fieldErrors('position')" />
            <v-text-field v-for="name in (['class', 'template', 'table', 'embedIFrame'] as const)" :key="name" v-model="edit[name]" autocomplete="off" spellcheck="false" :maxlength="name === 'table' ? LIMITS.table : LIMITS.name" :disabled="fromPlugin" class="mb-4" :label="t(`payment.field.${name}`)" :hint="t(`payment.field.${name}Hint`)" persistent-hint :error-messages="fieldErrors(name)" />
            <v-text-field v-if="data?.action" :model-value="data.action" disabled :label="t('payment.field.action')" :hint="t('payment.field.actionHint')" persistent-hint />
          </v-expansion-panel-text>
        </v-expansion-panel>
      </v-expansion-panels>
    </v-form>

    <v-card v-if="data && session.can('riskmanagement', 'read')" tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('payment.group.rules') }}</v-card-title>
      <v-card-text>
        <RiskRuleEditor :key="data.id" :payment-id="data.id" @saved="(count) => { data!.riskRuleCount = count; }" />
      </v-card-text>
    </v-card>
  </template>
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
  min-width: 0;
}
.with-button > :not(:first-child) {
  margin-top: 8px;
}
.surcharge {
  display: grid;
  grid-template-columns: minmax(0, 2fr) minmax(0, 1fr) auto;
  gap: 8px;
  align-items: start;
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
@media (max-width: 599px) {
  .surcharge {
    grid-template-columns: minmax(0, 1fr) auto;
  }
  .surcharge > :first-child {
    grid-column: 1 / -1;
  }
}
</style>

<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Article page (C3c2 master data, C3c3 prices, preview): master data of the article and its main variant, prices
// per customer group with graduated prices, free text fields; price history and lowest price of the last 30 days
// (R7) read only. Creating and duplicating. Categories and images in their own cards (C3c4, C3c5), variants and
// configurator in VariantsTab (C3c6), properties, cross-selling and legal information in their own cards (C3c7 to
// C3c9). The other tabs of the Ext JS module stay in the classic module (link in the
// header). Saves through PUT/POST /v1/articles.
import { mdiArrowLeft, mdiContentCopy } from '@mdi/js';
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { ArticleDetail, ArticleFormOptions, ArticlePriceHistory } from '../../api/types/articles';
import type { FieldValue } from '../../api/types/common';
import { addRow, articleBody, changedFields, editState, priceErrors, priceState, pricesBody, splitErrors, standardTax, withoutMissing, type ArticleEdit, type PriceEdit } from './articleDetail';
import ConfigForm from '../../components/ConfigForm.vue';
import PageHeader from '../../components/PageHeader.vue';
import { provideDirtyParts } from '../../composables/useDirtyParts';
import { useRecordChanges } from '../../composables/useRecordChanges';
import { useDiscardQuestion } from '../../composables/useUnsavedChanges';
import { useExtensionActions } from '../../extensions/actions';
import ExtensionActionMessage from '../../extensions/ExtensionActionMessage.vue';
import ExtensionActions from '../../extensions/ExtensionActions.vue';
import ExtensionCards from '../../extensions/ExtensionCards.vue';
import ExtensionTabs from '../../extensions/ExtensionTabs.vue';
import { type RecordOfPage, useRecordRefresh } from '../../extensions/recordParts';
import ArticlePriceEditor from './components/ArticlePriceEditor.vue';
import VariantsTab from './components/VariantsTab.vue';
// C3c4 categories and C3c5 images: own cards with their own save
import ArticleCategoriesTab from './components/ArticleCategoriesTab.vue';
import ArticleImagesTab from './components/ArticleImagesTab.vue';
// C3c7 to C3c9 properties, cross-selling, legal information: own cards with their own save
import { withoutLegalAttributes } from './articleTabs';
import ArticleBlogTab from './components/ArticleBlogTab.vue';
import ArticleCrossSellingTab from './components/ArticleCrossSellingTab.vue';
import ArticleLegalTab from './components/ArticleLegalTab.vue';
import ArticlePropertiesTab from './components/ArticlePropertiesTab.vue';
// C3c10: translations, SEO and preview in the shop
import ArticleSeoTab from './components/ArticleSeoTab.vue';
import ArticleTranslationsTab from './components/ArticleTranslationsTab.vue';
// C3c11: downloads (ESD) and statistic
import ArticleEsdTab from './components/ArticleEsdTab.vue';
import ArticleStatisticTab from './components/ArticleStatisticTab.vue';
import { attributeFormFields } from '../customers/customers';
import { changedValues, initialValues } from '../../forms';
import { formatDateTime, formatNumber } from '../../format';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';

// Tiptap is loaded only when the page is opened
const HtmlEditor = defineAsyncComponent(() => import('../../components/HtmlEditor.vue'));

const props = defineProps<{ id?: string }>();
const { t, te, locale } = useI18n();
const router = useRouter();
const session = useSessionStore();
const noteMissing = useMissingRecord();

const options = ref<ArticleFormOptions | null>(null);

// C3c4/C3c5: the cards save on their own and return the new change time of the article
function partSaved(changed: string | null): void {
  if (article.value) {
    article.value.changed = changed;
  }
}
const article = ref<ArticleDetail | null>(null);
const edit = ref<ArticleEdit>(editState(null, locale.value));
const original = ref<Record<string, unknown> | null>(null);
const prices = ref<PriceEdit>({});
const originalPrices = ref<string>('[]');
const attributeValues = ref<Record<string, FieldValue>>({});
const history = ref<ArticlePriceHistory | null>(null);
const errors = ref<{ article: Record<string, string>; attributes: Record<string, string>; prices: Record<string, string> }>({ article: {}, attributes: {}, prices: {} });
const numberCode = ref<string | null>(null);
const loading = ref(false);
const saving = ref(false);
const duplicating = ref(false);
const conflict = ref(false);
const editorKey = ref(0);
const message = ref<{ type: 'success' | 'warning' | 'error'; text: string } | null>(null);

const creating = computed(() => props.id === undefined);
const canSave = computed(() => creating.value || (article.value?.canSave ?? false));
const groups = computed(() => options.value?.customerGroups ?? []);
const groupOrder = computed(() => groups.value.map((group) => group.key));
const requiredGroups = computed(() => groups.value.filter((group) => group.requiresPrices).map((group) => group.key));
const taxRate = computed(() => options.value?.taxes.find((tax) => tax.id === edit.value.taxId)?.rate ?? article.value?.taxRate ?? 0);
const body = computed(() => (options.value ? articleBody(edit.value, options.value.suppliers) : {}));
const changes = computed(() => changedFields(creating.value ? null : original.value, body.value));
const sentPrices = computed(() => pricesBody(prices.value, groupOrder.value));
// Prices are sent when changed, and when the tax rate changes: the shown (gross) prices stay, the stored net
// prices follow the new rate, as in the Ext JS backend
const pricesChanged = computed(() => creating.value || JSON.stringify(sentPrices.value) !== originalPrices.value || 'taxId' in changes.value);
// The fields of the legal information (C3c9) are edited in their own card
const attributeFields = computed(() => (options.value ? attributeFormFields(withoutLegalAttributes(options.value.attributes.fields), article.value?.attributes ?? {}) : []));
const unsupportedAttributes = computed(() => withoutLegalAttributes(options.value?.attributes.unsupported ?? []));
const attributeChanges = computed(() => changedValues(attributeFields.value, attributeValues.value));
// Without its article the form is empty: that is no change
const dirty = computed(() => creating.value || (article.value !== null && (Object.keys(changes.value).length > 0 || pricesChanged.value || Object.keys(attributeChanges.value).length > 0)));
// The cards below and the variants save on their own; one question covers the whole page
const dirtyCards = provideDirtyParts();
useRecordChanges({ dirty: computed(() => dirty.value || dirtyCards.value > 0), saving, creating });
const confirmDiscard = useDiscardQuestion(() => true);
const localPriceErrors = computed(() => priceErrors(prices.value, requiredGroups.value));
/** Set by the first attempt to save: until then an empty price of a new article is no mistake. */
const priceTried = ref(false);
const shownPriceErrors = computed(() => ({ ...errors.value.prices, ...(creating.value && !priceTried.value ? withoutMissing(localPriceErrors.value) : localPriceErrors.value) }));
const heading = computed(() => (article.value ? t('article.heading', { name: article.value.name, number: article.value.mainVariant?.number ?? '' }) : t(creating.value ? 'article.newHeading' : 'article.one')));

const supplierItems = computed(() => (options.value?.suppliers ?? []).map((supplier) => ({ title: supplier.name, value: supplier.id })));
const taxItems = computed(() => (options.value?.taxes ?? []).map((tax) => ({ title: tax.name, value: tax.id })));
const priceGroupItems = computed(() => (options.value?.priceGroups ?? []).map((group) => ({ title: group.name, value: group.id })));
const unitItems = computed(() => (options.value?.units ?? []).map((unit) => ({ title: `${unit.name} (${unit.unit})`, value: unit.id })));
const groupItems = computed(() => groups.value.map((group) => ({ title: group.name, value: group.key })));
const templateItems = computed(() => {
  const items = [{ title: t('article.templateDefault'), value: '' }, ...(options.value?.templates ?? []).map((template) => ({ title: template.label, value: template.value }))];
  const stored = article.value?.template ?? '';
  if (stored !== '' && !items.some((item) => item.value === stored)) {
    items.push({ title: stored, value: stored });
  }
  return items;
});
const classicLink = computed(() =>
  options.value?.classicModuleId && article.value
    ? { name: 'legacy', params: { id: String(options.value.classicModuleId) }, query: { record: String(article.value.id) } }
    : null,
);

function errorText(code: string | undefined, prefix = 'article.error'): string[] {
  if (!code) {
    return [];
  }
  if (te(`${prefix}.${code}`)) {
    return [t(`${prefix}.${code}`)];
  }
  return [te(`form.error.${code}`) ? t(`form.error.${code}`) : t('form.error.invalid')];
}

function fieldError(field: string): string[] {
  return errorText(errors.value.article[field]);
}

function variantError(field: string): string[] {
  if (field === 'number' && numberCode.value && !errors.value.article['mainVariant.number']) {
    return errorText(numberCode.value, 'article.numberError');
  }
  return errorText(errors.value.article[`mainVariant.${field}`], field === 'number' ? 'article.numberError' : 'article.error');
}

function problemText(error: unknown): string {
  if (error instanceof ApiError && error.problem.status === 403) {
    return t('article.forbidden');
  }
  if (error instanceof ApiError && error.problem.status === 404) {
    return t('article.notFound');
  }
  return error instanceof ApiError && error.problem.detail ? error.problem.detail : t('error.generic');
}

function apply(data: ArticleDetail): void {
  article.value = data;
  edit.value = editState(data, locale.value);
  original.value = options.value ? articleBody(edit.value, options.value.suppliers) : null;
  prices.value = priceState(data.prices, locale.value);
  originalPrices.value = JSON.stringify(pricesBody(prices.value, groupOrder.value));
  attributeValues.value = initialValues(attributeFormFields(options.value?.attributes.fields ?? [], data.attributes));
  errors.value = { article: {}, attributes: {}, prices: {} };
  numberCode.value = null;
  editorKey.value += 1;
}

async function loadHistory(): Promise<void> {
  history.value = null;
  if (!article.value) {
    return;
  }
  try {
    history.value = await session.api().get<ArticlePriceHistory>(`/articles/${article.value.id}/price-history`);
  } catch {
    // the history is additional information; the page works without it
  }
}

async function load(): Promise<void> {
  loading.value = true;
  message.value = null;
  conflict.value = false;
  article.value = null;
  history.value = null;
  try {
    // Together; if both fail, the message is that of the choices
    const record = creating.value ? null : session.api().get<ArticleDetail>(`/articles/${props.id}`);
    record?.catch(() => undefined);
    options.value ??= await session.api().get<ArticleFormOptions>('/articles/form-options');
    if (record === null) {
      edit.value = editState(null, locale.value);
      edit.value.taxId = standardTax(options.value.taxes);
      edit.value.mainVariant.number = options.value.numberSuggestion ?? '';
      original.value = null;
      // As the Ext JS module: a new article starts with one price row for the customer groups that need prices
      prices.value = Object.fromEntries(requiredGroups.value.map((key) => [key, addRow([])]));
      originalPrices.value = '[]';
      priceTried.value = false;
      attributeValues.value = initialValues(attributeFormFields(options.value.attributes.fields, {}));
      errors.value = { article: {}, attributes: {}, prices: {} };
      editorKey.value += 1;
    } else {
      apply(await record);
      void loadHistory();
    }
  } catch (error) {
    noteMissing(error);
    message.value = { type: 'warning', text: problemText(error) };
  } finally {
    loading.value = false;
  }
}

/** The button in the message of a conflict throws away the input of its own place; ask if there is more. */
async function reload(more: boolean): Promise<void> {
  if (!more || await confirmDiscard()) {
    await load();
  }
}

function reloadFromCard(): void {
  void reload(dirty.value || dirtyCards.value > 1);
}

async function save(force = false): Promise<void> {
  conflict.value = false;
  message.value = null;
  if (Object.keys(localPriceErrors.value).length > 0) {
    priceTried.value = true;
    message.value = { type: 'error', text: t('article.invalidPrices') };
    extensionTabs.value?.showOverview();
    return;
  }
  const request: Record<string, unknown> = { ...changes.value };
  const sent = pricesChanged.value ? sentPrices.value : [];
  if (pricesChanged.value) {
    request.prices = sent;
  }
  if (Object.keys(attributeChanges.value).length > 0) {
    request.attributes = attributeChanges.value;
  }
  saving.value = true;
  try {
    if (creating.value) {
      const created = await session.api().post<ArticleDetail>('/articles', request);
      apply(created);
      await router.replace({ name: 'article', params: { id: String(created.id) } });
      message.value = { type: 'success', text: t('article.created', { number: created.mainVariant?.number ?? '' }) };
    } else {
      request.changed = article.value?.changed ?? null;
      if (force) {
        request.force = true;
      }
      apply(await session.api().put<ArticleDetail>(`/articles/${props.id}`, request));
      message.value = { type: 'success', text: t('article.saved') };
    }
    void loadHistory();
  } catch (error) {
    if (error instanceof ApiError && error.problem.status === 409 && error.problem.code === 'changed') {
      conflict.value = true;
    } else if (error instanceof ApiError && error.problem.status === 422 && error.problem.errors) {
      errors.value = splitErrors(error.problem.errors, sent);
      message.value = { type: 'error', text: t('article.invalid') };
      extensionTabs.value?.showOverview();
    } else {
      message.value = { type: 'error', text: problemText(error) };
    }
  } finally {
    saving.value = false;
  }
}

/**
 * Copies the article and opens the copy, as "Duplizieren" in the Ext JS module. Articles with variants: the copy gets
 * the configurator; its variants are generated again (C3c6).
 */
async function duplicate(): Promise<void> {
  if (!article.value) {
    return;
  }
  duplicating.value = true;
  message.value = null;
  try {
    const copy = await session.api().post<ArticleDetail>(`/articles/${article.value.id}/duplicate`, {});
    apply(copy);
    await router.push({ name: 'article', params: { id: String(copy.id) } });
    message.value = { type: 'success', text: t(copy.configurator ? 'article.duplicatedConfigurator' : 'article.duplicated', { number: copy.mainVariant?.number ?? '' }) };
    void loadHistory();
  } catch (error) {
    message.value = { type: 'error', text: problemText(error) };
  } finally {
    duplicating.value = false;
  }
}

// Check of the article number while typing, as the Ext JS form (unique over all variants, pattern of the core)
let numberTimer: ReturnType<typeof setTimeout> | undefined;
watch(() => edit.value.mainVariant.number, (number) => {
  clearTimeout(numberTimer);
  numberCode.value = null;
  if (number.trim() === '' || number === article.value?.mainVariant?.number) {
    return;
  }
  numberTimer = setTimeout(async () => {
    try {
      const variantId = article.value?.mainVariant?.id;
      const query = new URLSearchParams({ number, ...(variantId ? { variantId: String(variantId) } : {}) });
      const result = await session.api().get<{ valid: boolean; code: string | null }>(`/articles/number-check?${query.toString()}`);
      if (edit.value.mainVariant.number === number) {
        numberCode.value = result.valid ? null : result.code;
      }
    } catch {
      // checked again when saving
    }
  }, 400);
});
onBeforeUnmount(() => clearTimeout(numberTimer));

function formatAmount(value: number | null): string {
  return formatNumber(value, 2, locale.value);
}

function dateTime(value: string | null): string {
  return formatDateTime(value, locale.value);
}

// Variants (C3c6): changes of the main variant or the configurator change the article; reload it when nothing on
// the page is unsaved, otherwise the next save reports the conflict as usual
async function variantsChanged(): Promise<void> {
  if (!article.value || dirty.value || saving.value) {
    return;
  }
  try {
    apply(await session.api().get<ArticleDetail>(`/articles/${article.value.id}`));
  } catch {
    // the page keeps its data; saving reports a conflict
  }
}

// Tabs, cards and actions of plugins (docs/backend/plugin-sdk-ui.md)
const extensionTabs = ref<{ showOverview: () => void } | null>(null);
const extensionRecord = computed(() => ({ kind: 'article', recordId: article.value?.id ?? null, changed: article.value?.changed ?? null, readonly: !canSave.value }) satisfies RecordOfPage);
const refreshRecord = useRecordRefresh({
  record: article,
  path: (id) => `/articles/${id}`,
  dirty: () => dirty.value,
  saving: () => saving.value,
  show: (fresh: ArticleDetail) => {
    apply(fresh);
    void loadHistory();
  },
  setChanged: partSaved,
});
const extensionActions = useExtensionActions({ reload: refreshRecord, scope: () => article.value?.id });

watch(() => props.id, (id) => {
  // after creating or duplicating, the route changes to the new id while the data is already there
  if (id !== undefined && article.value?.id === Number(id)) {
    return;
  }
  void load();
});
onMounted(load);
</script>

<template>
  <!-- Head stays visible while scrolling, so saving is always one click away -->
  <div class="article-head">
    <router-link :to="{ name: 'articles' }" class="article-head__back text-body-2">
      <v-icon :icon="mdiArrowLeft" size="16" aria-hidden="true" />{{ t('article.back') }}
    </router-link>
    <PageHeader :title="heading" preview :classic-to="classicLink" :classic-label="t('article.classic')" class="mb-0">
      <template #actions>
        <v-btn v-if="article && canSave" variant="outlined" :prepend-icon="mdiContentCopy" :loading="duplicating" :disabled="dirty || dirtyCards > 0 || loading" @click="duplicate">{{ t('article.duplicate') }}</v-btn>
        <ExtensionActions kind="article" :record-id="extensionRecord.recordId" :runner="extensionActions" />
        <v-btn v-if="canSave" color="primary" variant="flat" :loading="saving" :disabled="!dirty || loading || !options" @click="save()">{{ creating ? t('article.create') : t('article.save') }}</v-btn>
      </template>
    </PageHeader>
  </div>

  <ExtensionActionMessage :runner="extensionActions" />
  <v-alert v-if="message" :type="message.type" variant="tonal" class="mb-4" closable @click:close="message = null">{{ message.text }}</v-alert>
  <v-alert v-if="conflict" type="warning" variant="tonal" class="mb-4">
    {{ t('article.conflict') }}
    <template #append>
      <v-btn variant="text" @click="reload(dirtyCards > 0)">{{ t('article.reload') }}</v-btn>
      <v-btn variant="text" color="warning" @click="save(true)">{{ t('article.overwrite') }}</v-btn>
    </template>
  </v-alert>
  <v-alert v-if="article?.configurator" type="info" variant="tonal" density="compact" class="mb-4">
    {{ t('article.configuratorHint', { count: article.variantCount }) }}
  </v-alert>
  <v-alert v-if="article && !article.canSave" type="info" variant="tonal" density="compact" class="mb-4">{{ t('article.readOnly') }}</v-alert>
  <v-progress-linear v-if="loading" indeterminate class="mb-4" />

  <ExtensionTabs ref="extensionTabs" v-bind="extensionRecord" @refresh="refreshRecord">
  <v-row v-if="options && (article || creating)">
    <v-col cols="12" lg="8">
      <!-- Without the privilege to save, all fields are read only (Vuetify form); tabs stay usable -->
      <v-form :readonly="!canSave" @submit.prevent>
        <v-card class="mb-4">
          <v-card-title tag="h2">{{ t('article.masterData') }}</v-card-title>
          <v-card-text>
            <v-row density="compact">
              <v-col cols="12" xl="8">
                <v-text-field v-model="edit.name" :label="t('article.name')" counter="100" :error-messages="fieldError('name')" />
              </v-col>
              <v-col cols="12" xl="4" class="d-flex align-center ga-4">
                <v-switch v-model="edit.active" :label="t('article.active')" color="primary" hide-details />
                <v-switch v-model="edit.highlight" :label="t('article.highlight')" color="primary" hide-details />
              </v-col>
              <v-col cols="12" md="6">
                <v-text-field
                  v-model="edit.mainVariant.number"
                  :label="t('article.number')"
                  autocomplete="off"
                  :hint="t('article.numberHint')"
                  :error-messages="variantError('number')"
                />
              </v-col>
              <v-col cols="12" md="6">
                <v-combobox
                  v-model="edit.supplier"
                  :items="supplierItems"
                  :label="t('article.supplier')"
                  :return-object="false"
                  :hint="t('article.supplierHint')"
                  :error-messages="fieldError('supplierId').concat(fieldError('supplierName'))"
                />
              </v-col>
              <v-col cols="12" md="6">
                <v-text-field v-model="edit.mainVariant.additionalText" :label="t('article.additionalText')" :error-messages="variantError('additionalText')" />
              </v-col>
              <v-col cols="12" md="6">
                <v-select v-model="edit.taxId" :items="taxItems" :label="t('article.tax')" :hint="t('article.taxHint')" :persistent-hint="!creating" :error-messages="fieldError('taxId')" />
              </v-col>
              <v-col cols="12" md="6">
                <v-text-field v-model="edit.mainVariant.ean" :label="t('article.ean')" :error-messages="variantError('ean')" />
              </v-col>
              <v-col cols="12" md="6">
                <v-text-field v-model="edit.mainVariant.supplierNumber" :label="t('article.supplierNumber')" :error-messages="variantError('supplierNumber')" />
              </v-col>
              <v-col cols="12" md="4">
                <v-text-field v-model="edit.added" type="date" :label="t('article.added')" :error-messages="fieldError('added')" />
              </v-col>
              <v-col cols="12" md="4">
                <v-text-field v-model="edit.mainVariant.releaseDate" type="date" :label="t('article.releaseDate')" :error-messages="variantError('releaseDate')" />
              </v-col>
              <v-col cols="12" md="4">
                <v-text-field v-model="edit.pseudoSales" inputmode="numeric" :label="t('article.pseudoSales')" :hint="t('article.pseudoSalesHint')" :error-messages="fieldError('pseudoSales')" />
              </v-col>
              <v-col cols="12" md="6">
                <v-select v-model="edit.template" :items="templateItems" :label="t('article.template')" :error-messages="fieldError('template')" />
              </v-col>
              <v-col cols="12" md="6">
                <v-select
                  v-model="edit.hiddenForCustomerGroups"
                  :items="groupItems"
                  multiple
                  chips
                  closable-chips
                  :label="t('article.hiddenForCustomerGroups')"
                  :hint="t('article.hiddenForCustomerGroupsHint')"
                  :error-messages="fieldError('hiddenForCustomerGroups')"
                />
              </v-col>
              <v-col cols="12" md="6">
                <v-select v-model="edit.priceGroupId" :items="priceGroupItems" clearable :label="t('article.priceGroup')" :error-messages="fieldError('priceGroupId')" />
              </v-col>
              <v-col cols="12" md="6" class="d-flex align-center ga-4 flex-wrap">
                <v-switch v-model="edit.priceGroupActive" :label="t('article.priceGroupActive')" color="primary" hide-details />
                <v-switch v-model="edit.notification" :label="t('article.notification')" color="primary" hide-details />
              </v-col>
            </v-row>
          </v-card-text>
        </v-card>

        <v-card class="mb-4">
          <v-card-title tag="h2">{{ t('article.prices') }}</v-card-title>
          <v-card-text>
            <p class="text-body-2 mb-2">{{ t('article.pricesIntro') }}</p>
            <ArticlePriceEditor v-model="prices" :groups="groups" :tax-rate="taxRate" :errors="shownPriceErrors" :can-save="canSave" />
          </v-card-text>
        </v-card>

        <v-card class="mb-4">
          <v-card-title tag="h2">{{ t('article.descriptions') }}</v-card-title>
          <v-card-text>
            <v-textarea v-model="edit.description" :label="t('article.description')" :hint="t('article.descriptionHint')" auto-grow rows="2" :error-messages="fieldError('description')" />
            <HtmlEditor :key="editorKey" v-model="edit.descriptionLong" :label="t('article.descriptionLong')" :maxlength="1000000" :disabled="!canSave" :error-messages="fieldError('descriptionLong')" />
            <v-row density="compact" class="mt-2">
              <v-col cols="12" md="6">
                <v-text-field v-model="edit.metaTitle" :label="t('article.metaTitle')" counter="255" :error-messages="fieldError('metaTitle')" />
              </v-col>
              <v-col cols="12" md="6">
                <v-text-field v-model="edit.keywords" :label="t('article.keywords')" counter="255" :error-messages="fieldError('keywords')" />
              </v-col>
            </v-row>
          </v-card-text>
        </v-card>

        <v-card class="mb-4">
          <v-card-title tag="h2">{{ t('article.stock') }}</v-card-title>
          <v-card-text>
            <v-row density="compact">
              <v-col cols="6" md="3">
                <v-text-field v-model="edit.mainVariant.inStock" inputmode="numeric" :label="t('article.inStock')" :error-messages="variantError('inStock')" />
              </v-col>
              <v-col cols="6" md="3">
                <v-text-field v-model="edit.mainVariant.stockMin" inputmode="numeric" :label="t('article.stockMin')" :error-messages="variantError('stockMin')" />
              </v-col>
              <v-col cols="12" md="6" class="d-flex align-center ga-4 flex-wrap">
                <v-switch v-model="edit.mainVariant.lastStock" :label="t('article.lastStock')" color="primary" hide-details />
                <v-switch v-model="edit.mainVariant.shippingFree" :label="t('article.shippingFree')" color="primary" hide-details />
              </v-col>
              <v-col cols="6" md="3">
                <v-text-field v-model="edit.mainVariant.shippingTime" :label="t('article.shippingTime')" counter="11" :error-messages="variantError('shippingTime')" />
              </v-col>
              <v-col cols="6" md="3">
                <v-text-field v-model="edit.mainVariant.minPurchase" inputmode="numeric" :label="t('article.minPurchase')" :error-messages="variantError('minPurchase')" />
              </v-col>
              <v-col cols="6" md="3">
                <v-text-field v-model="edit.mainVariant.purchaseSteps" inputmode="numeric" :label="t('article.purchaseSteps')" :error-messages="variantError('purchaseSteps')" />
              </v-col>
              <v-col cols="6" md="3">
                <v-text-field v-model="edit.mainVariant.maxPurchase" inputmode="numeric" :label="t('article.maxPurchase')" :error-messages="variantError('maxPurchase')" />
              </v-col>
              <v-col v-for="name in (['weight', 'width', 'height', 'length'] as const)" :key="name" cols="6" md="3">
                <v-text-field v-model="edit.mainVariant[name]" inputmode="decimal" :label="t(`article.${name}`)" :error-messages="variantError(name)" />
              </v-col>
            </v-row>
          </v-card-text>
        </v-card>

        <v-card class="mb-4">
          <v-card-title tag="h2">{{ t('article.basePrice') }}</v-card-title>
          <v-card-text>
            <v-row density="compact">
              <v-col cols="12" md="6">
                <v-text-field v-model="edit.mainVariant.purchasePrice" inputmode="decimal" :label="t('article.purchasePrice')" :hint="t('article.purchasePriceHint')" :error-messages="variantError('purchasePrice')" />
              </v-col>
              <v-col cols="12" md="6">
                <v-select v-model="edit.mainVariant.unitId" :items="unitItems" clearable :label="t('article.unit')" :error-messages="variantError('unitId')" />
              </v-col>
              <v-col cols="6" md="4">
                <v-text-field v-model="edit.mainVariant.purchaseUnit" inputmode="decimal" :label="t('article.purchaseUnit')" :error-messages="variantError('purchaseUnit')" />
              </v-col>
              <v-col cols="6" md="4">
                <v-text-field v-model="edit.mainVariant.referenceUnit" inputmode="decimal" :label="t('article.referenceUnit')" :error-messages="variantError('referenceUnit')" />
              </v-col>
              <v-col cols="12" md="4">
                <v-text-field v-model="edit.mainVariant.packUnit" :label="t('article.packUnit')" :error-messages="variantError('packUnit')" />
              </v-col>
            </v-row>
          </v-card-text>
        </v-card>

        <v-card v-if="attributeFields.length > 0 || unsupportedAttributes.length > 0" class="mb-4">
          <v-card-title tag="h2">{{ t('article.attributes') }}</v-card-title>
          <v-card-text>
            <ConfigForm v-model="attributeValues" :fields="attributeFields" :errors="errors.attributes" :reset="new Set()" :resettable="false" />
            <v-alert v-if="unsupportedAttributes.length > 0" type="info" variant="tonal" density="compact" class="mt-2">
              {{ t('article.unsupportedAttributes', { fields: unsupportedAttributes.map((field) => field.label).join(', ') }) }}
            </v-alert>
          </v-card-text>
        </v-card>
      </v-form>
      <template v-if="article && !creating">
        <ArticleCategoriesTab :article-id="article.id" :changed="article.changed" @saved="partSaved" @reload="reloadFromCard" />
        <ArticleImagesTab :article-id="article.id" :changed="article.changed" @saved="partSaved" @reload="reloadFromCard" />
        <!-- C3c7 to C3c9 -->
        <ArticlePropertiesTab :key="`properties-${article.id}`" :article-id="article.id" :changed="article.changed" @saved="partSaved" @reload="reloadFromCard" />
        <ArticleCrossSellingTab :key="`cross-${article.id}`" :article-id="article.id" :changed="article.changed" @saved="partSaved" @reload="reloadFromCard" />
        <ArticleBlogTab v-if="session.can('blog', 'read')" :key="`blog-${article.id}`" :article-id="article.id" />
        <ArticleLegalTab :key="`legal-${article.id}`" :article-id="article.id" :changed="article.changed" @saved="partSaved" @reload="reloadFromCard" />
        <!-- C3c10 -->
        <ArticleTranslationsTab :key="`translations-${article.id}`" :article-id="article.id" :changed="article.changed" @saved="partSaved" @reload="reloadFromCard" />
        <ArticleSeoTab :key="`seo-${article.id}`" :article-id="article.id" :changed="article.changed" />
        <!-- C3c11 -->
        <ArticleEsdTab :key="`esd-${article.id}`" :article-id="article.id" />
        <ArticleStatisticTab :key="`statistic-${article.id}`" :article-id="article.id" />
      </template>
      <ExtensionCards v-bind="extensionRecord" kind="article" position="main" @refresh="refreshRecord" />
    </v-col>

    <v-col cols="12" lg="4">
      <v-card class="mb-4">
        <v-card-title tag="h2">{{ t('article.classicTitle') }}</v-card-title>
        <v-card-text>
          <p class="text-body-2">{{ t('article.classicHint') }}</p>
          <v-btn v-if="classicLink" variant="tonal" size="small" class="mt-2" :to="classicLink">{{ t('article.classic') }}</v-btn>
        </v-card-text>
      </v-card>

      <v-card v-if="article" class="mb-4">
        <v-card-title tag="h2">{{ t('article.history') }}</v-card-title>
        <v-card-text>
          <p class="text-body-2 mb-2">{{ t('article.historyHint', { days: history?.periodDays ?? 30 }) }}</p>
          <template v-if="history && history.groups.length > 0">
            <section v-for="group in history.groups" :key="group.customerGroupKey" class="mb-4">
              <h2>{{ group.name }} <span class="text-caption">({{ group.taxInput ? t('article.gross') : t('article.net') }})</span></h2>
              <v-table density="compact">
                <caption class="d-sr-only">{{ t('article.lowestTable', { group: group.name }) }}</caption>
                <thead>
                  <tr>
                    <th scope="col">{{ t('article.from') }}</th>
                    <th scope="col">{{ t('article.currentPrice') }}</th>
                    <th scope="col">{{ t('article.lowestPrice', { days: history.periodDays }) }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="step in group.steps" :key="step.from">
                    <td>{{ step.from }}</td>
                    <td>{{ formatAmount(step.current) }}</td>
                    <td>{{ step.lowest === null ? t('article.lowestUnknown') : formatAmount(step.lowest) }}</td>
                  </tr>
                </tbody>
              </v-table>
              <details class="mt-1">
                <summary class="text-body-2">{{ t('article.historyRows', { count: group.history.length }) }}</summary>
                <v-table density="compact">
                  <caption class="d-sr-only">{{ t('article.historyTable', { group: group.name }) }}</caption>
                  <thead>
                    <tr>
                      <th scope="col">{{ t('article.from') }}</th>
                      <th scope="col">{{ t('article.price') }}</th>
                      <th scope="col">{{ t('article.validFrom') }}</th>
                      <th scope="col">{{ t('article.validUntil') }}</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="(row, index) in group.history" :key="index">
                      <td>{{ row.from }}</td>
                      <td>
                        {{ formatAmount(row.price) }}
                        <span v-if="row.seed" class="text-caption">({{ t('article.seed') }})</span>
                      </td>
                      <td>{{ dateTime(row.validFrom) }}</td>
                      <td>{{ row.validUntil ? dateTime(row.validUntil) : t('article.current') }}</td>
                    </tr>
                  </tbody>
                </v-table>
              </details>
            </section>
          </template>
          <span v-else-if="history">{{ t('article.noHistory') }}</span>
        </v-card-text>
      </v-card>
      <ExtensionCards v-bind="extensionRecord" kind="article" position="side" @refresh="refreshRecord" />
    </v-col>
  </v-row>

  <!-- Variants and configurator (C3c6) -->
  <VariantsTab
    v-if="options && article"
    :key="article.id"
    :article-id="article.id"
    :options="options"
    :can-save="article.canSave"
    :tax-rate="taxRate"
    :article-dirty="dirty"
    @article-changed="variantsChanged"
  />
  </ExtensionTabs>
</template>

<style scoped>
.article-head {
  position: sticky;
  top: calc(var(--v-layout-top, 56px) + var(--shell-tabs, 0px));
  z-index: 2;
  margin: -16px -16px 16px;
  padding: 8px 16px 12px;
  background: rgb(var(--v-theme-background));
  border-bottom: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}
.article-head__back {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  color: rgb(var(--v-theme-primary));
  text-decoration: none;
}
.article-head__back:hover,
.article-head__back:focus-visible {
  text-decoration: underline;
}
:deep(.v-card-title) {
  white-space: normal;
}
</style>

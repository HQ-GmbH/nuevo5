<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Article page (C3c2 master data, C3c3 prices, preview): master data of the article and its main variant, prices
// per customer group with graduated prices, free text fields; price history and lowest price of the last 30 days
// (R7) read only. Creating and duplicating. Variants, images, categories and the other tabs of the Ext JS module
// stay in the classic module (link in the header). Saves through PUT/POST /v1/articles.
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { mdiDelete, mdiPlus } from '@mdi/js';
import { ApiError } from '../api/client';
import type { ArticleDetail, ArticleFormOptions, ArticlePriceHistory, FieldValue } from '../api/types';
import {
  addRow, amountInput, articleBody, changedFields, copyRows, editState, otherAmount, percentOf, priceErrors, priceFromPercent, priceWarnings,
  priceState, pricesBody, removeRow, rowTo, splitErrors, type ArticleEdit, type PriceEdit, type PriceRowEdit,
} from '../articleDetail';
import ConfigForm from '../components/ConfigForm.vue';
// Tabs with their own endpoints and save buttons (C3c7 to C3c9)
import { withoutLegalAttributes } from '../articleTabs';
import ArticleCrossSellingTab from '../components/article/ArticleCrossSellingTab.vue';
import ArticleLegalTab from '../components/article/ArticleLegalTab.vue';
import ArticlePropertiesTab from '../components/article/ArticlePropertiesTab.vue';
import { attributeFormFields } from '../customers';
import { changedValues, initialValues } from '../forms';
import ShellLayout from '../layouts/ShellLayout.vue';
import { useSessionStore } from '../stores/session';

// Tiptap is loaded only when the page is opened
const HtmlEditor = defineAsyncComponent(() => import('../components/HtmlEditor.vue'));

const props = defineProps<{ id?: string }>();
const { t, te, locale } = useI18n();
const router = useRouter();
const session = useSessionStore();

const options = ref<ArticleFormOptions | null>(null);
const article = ref<ArticleDetail | null>(null);
const edit = ref<ArticleEdit>(editState(null, locale.value));
const original = ref<Record<string, unknown> | null>(null);
const prices = ref<PriceEdit>({});
const originalPrices = ref<string>('[]');
const attributeValues = ref<Record<string, FieldValue>>({});
const history = ref<ArticlePriceHistory | null>(null);
const errors = ref<{ article: Record<string, string>; attributes: Record<string, string>; prices: Record<string, string> }>({ article: {}, attributes: {}, prices: {} });
const numberCode = ref<string | null>(null);
const priceTab = ref<string | null>(null);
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
const fallbackGroup = computed(() => groups.value.find((group) => group.requiresPrices) ?? groups.value[0] ?? null);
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
const dirty = computed(() => creating.value || Object.keys(changes.value).length > 0 || pricesChanged.value || Object.keys(attributeChanges.value).length > 0);
const localPriceErrors = computed(() => priceErrors(prices.value, requiredGroups.value));
const shownPriceErrors = computed(() => ({ ...errors.value.prices, ...localPriceErrors.value }));
const shownPriceWarnings = computed(() => priceWarnings(prices.value));
const heading = computed(() => (article.value ? t('article.heading', { name: article.value.name, number: article.value.mainVariant?.number ?? '' }) : t('article.newHeading')));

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

function priceError(group: string, index: number, field: keyof PriceRowEdit): string[] {
  return errorText(shownPriceErrors.value[`${group}.${index}.${field}`], 'article.priceError');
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
  priceTab.value ??= groupOrder.value[0] ?? null;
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

// Tabs C3c7 to C3c9: a new key loads them again after reloading the page
const tabKey = ref(0);

/** A tab saved: the article has a new time of the change, the main form must send it. */
function tabSaved(changed: string | null): void {
  if (article.value) {
    article.value = { ...article.value, changed: changed ?? article.value.changed };
  }
}

async function load(): Promise<void> {
  loading.value = true;
  message.value = null;
  conflict.value = false;
  article.value = null;
  history.value = null;
  tabKey.value += 1;
  try {
    options.value ??= await session.api().get<ArticleFormOptions>('/articles/form-options');
    if (creating.value) {
      edit.value = editState(null, locale.value);
      edit.value.taxId = options.value.taxes[0]?.id ?? null;
      edit.value.mainVariant.number = options.value.numberSuggestion ?? '';
      original.value = null;
      // As the Ext JS module: a new article starts with one price row for the customer groups that need prices
      prices.value = Object.fromEntries(requiredGroups.value.map((key) => [key, addRow([])]));
      originalPrices.value = '[]';
      attributeValues.value = initialValues(attributeFormFields(options.value.attributes.fields, {}));
      errors.value = { article: {}, attributes: {}, prices: {} };
      priceTab.value = groupOrder.value[0] ?? null;
      editorKey.value += 1;
    } else {
      apply(await session.api().get<ArticleDetail>(`/articles/${props.id}`));
      void loadHistory();
    }
  } catch (error) {
    message.value = { type: 'warning', text: problemText(error) };
  } finally {
    loading.value = false;
  }
}

async function save(force = false): Promise<void> {
  conflict.value = false;
  message.value = null;
  if (Object.keys(localPriceErrors.value).length > 0) {
    message.value = { type: 'error', text: t('article.invalidPrices') };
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
    } else {
      message.value = { type: 'error', text: problemText(error) };
    }
  } finally {
    saving.value = false;
  }
}

/** Copies the article (without variants) and opens the copy, as "Duplizieren" in the Ext JS module. */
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
    message.value = { type: 'success', text: t('article.duplicated', { number: copy.mainVariant?.number ?? '' }) };
    void loadHistory();
  } catch (error) {
    const code = error instanceof ApiError ? error.problem.code : undefined;
    message.value = { type: 'error', text: code === 'configurator' ? t('article.duplicateConfigurator') : problemText(error) };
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

function setRows(group: string, rows: PriceRowEdit[]): void {
  const next = { ...prices.value };
  if (rows.length === 0) {
    delete next[group];
  } else {
    next[group] = rows;
  }
  prices.value = next;
}

function updateRow(group: string, index: number, field: keyof PriceRowEdit, value: string): void {
  const rows = (prices.value[group] ?? []).map((row) => ({ ...row }));
  const row = rows[index];
  if (!row) {
    return;
  }
  row[field] = value;
  // As the price grid of the Ext JS module: discount and price of a step follow each other (against the first row)
  if (index > 0 && field === 'price') {
    const percent = percentOf(rows, index);
    row.percent = percent === null || percent === 0 ? '' : amountInput(percent, locale.value);
  } else if (index > 0 && field === 'percent') {
    const percent = Number(value.replace(',', '.'));
    const price = value.trim() !== '' && Number.isFinite(percent) ? priceFromPercent(rows, percent) : null;
    if (price !== null) {
      row.price = amountInput(price, locale.value);
    }
  }
  setRows(group, rows);
}

function amountHint(group: string, value: string): string | undefined {
  const taxInput = groups.value.find((item) => item.key === group)?.taxInput ?? false;
  const other = otherAmount(value, taxInput, taxRate.value);
  if (other === null) {
    return undefined;
  }
  return t(taxInput ? 'article.netHint' : 'article.grossHint', { amount: amountInput(other, locale.value) });
}

function formatAmount(value: number | null): string {
  return value === null ? '–' : new Intl.NumberFormat(locale.value, { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(value);
}

function dateTime(value: string | null): string {
  return value ? new Intl.DateTimeFormat(locale.value, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value)) : '–';
}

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
  <ShellLayout>
    <div class="d-flex align-center flex-wrap ga-2 mb-2">
      <h1 class="text-h4">{{ heading }}</h1>
      <v-chip size="small" color="primary" variant="tonal">{{ t('articles.preview') }}</v-chip>
      <v-spacer />
      <v-btn variant="text" :to="{ name: 'articles' }">{{ t('article.back') }}</v-btn>
      <v-btn v-if="classicLink" variant="text" :to="classicLink">{{ t('article.classic') }}</v-btn>
      <v-btn v-if="article && canSave && !article.configurator" variant="tonal" :loading="duplicating" :disabled="dirty || loading" @click="duplicate">{{ t('article.duplicate') }}</v-btn>
      <v-btn v-if="canSave" color="primary" :loading="saving" :disabled="!dirty || loading || !options" @click="save()">{{ creating ? t('article.create') : t('article.save') }}</v-btn>
    </div>

    <v-alert v-if="message" :type="message.type" variant="tonal" class="mb-4" closable @click:close="message = null">{{ message.text }}</v-alert>
    <v-alert v-if="conflict" type="warning" variant="tonal" class="mb-4">
      {{ t('article.conflict') }}
      <template #append>
        <v-btn variant="text" @click="load()">{{ t('article.reload') }}</v-btn>
        <v-btn variant="text" color="warning" @click="save(true)">{{ t('article.overwrite') }}</v-btn>
      </template>
    </v-alert>
    <v-alert v-if="article?.configurator" type="info" variant="tonal" density="compact" class="mb-4">
      {{ t('article.configuratorHint', { count: article.variantCount }) }}
    </v-alert>
    <v-alert v-if="article && !article.canSave" type="info" variant="tonal" density="compact" class="mb-4">{{ t('article.readOnly') }}</v-alert>
    <v-progress-linear v-if="loading" indeterminate class="mb-4" />

    <v-row v-if="options && (article || creating)">
      <v-col cols="12" lg="8">
        <!-- Without the privilege to save, all fields are read only (Vuetify form); tabs stay usable -->
        <v-form :readonly="!canSave" @submit.prevent>
          <v-card :title="t('article.masterData')" class="mb-4">
            <v-card-text>
              <v-row density="compact">
                <v-col cols="12" md="8">
                  <v-text-field v-model="edit.name" :label="t('article.name')" counter="100" :error-messages="fieldError('name')" />
                </v-col>
                <v-col cols="12" md="4" class="d-flex align-center ga-4">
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

          <v-card :title="t('article.prices')" class="mb-4">
            <v-card-text>
              <p class="text-body-2 mb-2">{{ t('article.pricesIntro') }}</p>
              <v-tabs v-model="priceTab" density="compact" show-arrows>
                <v-tab v-for="group in groups" :key="group.key" :value="group.key">
                  {{ group.name }}
                  <v-icon v-if="shownPriceErrors[group.key] || Object.keys(shownPriceErrors).some((key) => key.startsWith(`${group.key}.`))" color="error" size="small" class="ms-1" icon="$error" :aria-label="t('article.pricesHaveErrors')" />
                </v-tab>
              </v-tabs>
              <v-window v-model="priceTab" class="mt-3">
                <v-window-item v-for="group in groups" :key="group.key" :value="group.key">
                  <p class="text-body-2 mb-2">
                    {{ group.taxInput ? t('article.pricesGross', { rate: taxRate }) : t('article.pricesNet') }}
                  </p>
                  <template v-if="(prices[group.key] ?? []).length > 0">
                    <v-table density="compact" class="price-table">
                      <caption class="d-sr-only">{{ t('article.priceTable', { group: group.name }) }}</caption>
                      <thead>
                        <tr>
                          <th scope="col">{{ t('article.from') }}</th>
                          <th scope="col">{{ t('article.to') }}</th>
                          <th scope="col">{{ t('article.price') }}</th>
                          <th scope="col">{{ t('article.pseudoPrice') }}</th>
                          <th scope="col">{{ t('article.percent') }}</th>
                          <th scope="col">{{ t('article.regulationPrice') }}</th>
                          <th scope="col"><span class="d-sr-only">{{ t('article.actions') }}</span></th>
                        </tr>
                      </thead>
                      <tbody>
                        <tr v-for="(row, index) in prices[group.key]" :key="index">
                          <td>
                            <v-text-field
                              :model-value="row.from"
                              :label="t('article.from')"
                              :readonly="index === 0"
                              inputmode="numeric"
                              density="compact"
                              :error-messages="priceError(group.key, index, 'from')"
                              @update:model-value="updateRow(group.key, index, 'from', $event)"
                            />
                          </td>
                          <td class="text-no-wrap">{{ rowTo(prices[group.key]!, index) ?? t('article.any') }}</td>
                          <td>
                            <v-text-field
                              :model-value="row.price"
                              :label="t('article.price')"
                              inputmode="decimal"
                              density="compact"
                              :hint="amountHint(group.key, row.price)"
                              persistent-hint
                              :error-messages="priceError(group.key, index, 'price')"
                              @update:model-value="updateRow(group.key, index, 'price', $event)"
                            />
                            <!-- Hint as text, not only colour; saving stays possible (decided 19.12.2026) -->
                            <div v-if="shownPriceWarnings[`${group.key}.${index}`] !== undefined" class="text-caption text-warning mt-1">
                              {{ t('article.priceNotLower', { from: shownPriceWarnings[`${group.key}.${index}`] }) }}
                            </div>
                          </td>
                          <td>
                            <v-text-field
                              :model-value="row.pseudoPrice"
                              :label="t('article.pseudoPrice')"
                              inputmode="decimal"
                              density="compact"
                              :error-messages="priceError(group.key, index, 'pseudoPrice')"
                              @update:model-value="updateRow(group.key, index, 'pseudoPrice', $event)"
                            />
                          </td>
                          <td>
                            <v-text-field
                              :model-value="row.percent"
                              :label="t('article.percent')"
                              inputmode="decimal"
                              density="compact"
                              :error-messages="priceError(group.key, index, 'percent')"
                              @update:model-value="updateRow(group.key, index, 'percent', $event)"
                            />
                          </td>
                          <td>
                            <v-text-field
                              :model-value="row.regulationPrice"
                              :label="t('article.regulationPrice')"
                              inputmode="decimal"
                              density="compact"
                              :error-messages="priceError(group.key, index, 'regulationPrice')"
                              @update:model-value="updateRow(group.key, index, 'regulationPrice', $event)"
                            />
                          </td>
                          <td>
                            <v-btn
                              v-if="canSave && (index > 0 || (!group.requiresPrices && prices[group.key]!.length === 1))"
                              :icon="mdiDelete"
                              variant="text"
                              size="small"
                              :aria-label="t('article.removeRow', { from: row.from })"
                              @click="setRows(group.key, removeRow(prices[group.key]!, index))"
                            />
                          </td>
                        </tr>
                      </tbody>
                    </v-table>
                    <v-btn v-if="canSave" variant="tonal" size="small" class="mt-2" :prepend-icon="mdiPlus" @click="setRows(group.key, addRow(prices[group.key]!))">{{ t('article.addRow') }}</v-btn>
                  </template>
                  <template v-else>
                    <v-alert :type="group.requiresPrices ? 'error' : 'info'" variant="tonal" density="compact">
                      {{ group.requiresPrices ? t('article.pricesRequired') : t('article.noOwnPrices', { group: fallbackGroup?.name ?? '' }) }}
                    </v-alert>
                    <v-btn v-if="canSave" variant="tonal" size="small" class="mt-2" :prepend-icon="mdiPlus" @click="setRows(group.key, fallbackGroup && fallbackGroup.key !== group.key && prices[fallbackGroup.key] ? copyRows(prices[fallbackGroup.key]) : addRow([]))">
                      {{ t('article.ownPrices') }}
                    </v-btn>
                  </template>
                  <div v-if="shownPriceErrors[group.key]" class="text-error text-body-2 mt-2" role="alert">{{ errorText(shownPriceErrors[group.key], 'article.priceError')[0] }}</div>
                </v-window-item>
              </v-window>
            </v-card-text>
          </v-card>

          <v-card :title="t('article.descriptions')" class="mb-4">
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

          <v-card :title="t('article.stock')" class="mb-4">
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

          <v-card :title="t('article.basePrice')" class="mb-4">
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

          <v-card v-if="attributeFields.length > 0 || unsupportedAttributes.length > 0" :title="t('article.attributes')" class="mb-4">
            <v-card-text>
              <ConfigForm v-model="attributeValues" :fields="attributeFields" :errors="errors.attributes" :reset="new Set()" :resettable="false" />
              <v-alert v-if="unsupportedAttributes.length > 0" type="info" variant="tonal" density="compact" class="mt-2">
                {{ t('article.unsupportedAttributes', { fields: unsupportedAttributes.map((field) => field.label).join(', ') }) }}
              </v-alert>
            </v-card-text>
          </v-card>
        </v-form>

        <!-- Tabs with their own endpoints and save buttons (C3c7 to C3c9); "changed" stays in step with the article -->
        <template v-if="article && !creating">
          <ArticlePropertiesTab :key="`properties-${article.id}-${tabKey}`" :article-id="article.id" :changed="article.changed" @saved="tabSaved" @reload="load" />
          <ArticleCrossSellingTab :key="`cross-${article.id}-${tabKey}`" :article-id="article.id" :changed="article.changed" @saved="tabSaved" @reload="load" />
          <ArticleLegalTab :key="`legal-${article.id}-${tabKey}`" :article-id="article.id" :changed="article.changed" @saved="tabSaved" @reload="load" />
        </template>
      </v-col>

      <v-col cols="12" lg="4">
        <v-card :title="t('article.classicTitle')" class="mb-4">
          <v-card-text>
            <p class="text-body-2">{{ t('article.classicHint') }}</p>
            <v-btn v-if="classicLink" variant="tonal" size="small" class="mt-2" :to="classicLink">{{ t('article.classic') }}</v-btn>
          </v-card-text>
        </v-card>

        <v-card v-if="article" :title="t('article.history')" class="mb-4">
          <v-card-text>
            <p class="text-body-2 mb-2">{{ t('article.historyHint', { days: history?.periodDays ?? 30 }) }}</p>
            <template v-if="history && history.groups.length > 0">
              <section v-for="group in history.groups" :key="group.customerGroupKey" class="mb-4">
                <h2 class="text-subtitle-1">{{ group.name }} <span class="text-caption">({{ group.taxInput ? t('article.gross') : t('article.net') }})</span></h2>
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
      </v-col>
    </v-row>
  </ShellLayout>
</template>

<style scoped>
:deep(.v-card-title) {
  white-space: normal;
}
.price-table td {
  vertical-align: top;
  padding-top: 8px !important;
  min-width: 110px;
}
</style>

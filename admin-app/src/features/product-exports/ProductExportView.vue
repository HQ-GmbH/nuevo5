<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One product export: address for the portals, format, templates, filters, preview and generating the file in the
// background (docs/backend/product-exports.md).
import { mdiCheck, mdiContentCopy, mdiDeleteOutline, mdiDotsVertical, mdiFileRefreshOutline, mdiKeyChange } from '@mdi/js';
import { computed, nextTick, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError, type FieldError, type TemplateError } from '../../api/client';
import type { AttributeField, Run } from '../../api/types/common';
import type { ProductExport } from '../../api/types/product-exports';
import AttributeForm from '../../components/AttributeForm.vue';
import CodeField from '../../components/CodeField.vue';
import EntityField from '../../components/EntityField.vue';
import PageHeader from '../../components/PageHeader.vue';
import RunProgress from '../../components/RunProgress.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import ShopSelect from '../../components/ShopSelect.vue';
import { useConfirm } from '../../composables/confirm';
import { useDelete } from '../../composables/useDelete';
import { problemKey, useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { formatDateTime, formatNumber } from '../../format';
import { attributeFields, initialValues, INTERVAL_PRESETS } from '../../forms';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';
import ExportField from './ExportField.vue';
import ExportPreview from './ExportPreview.vue';
import ExportProblem from './ExportProblem.vue';
import { durationText, exampleTemplates, type ExportBody, exportBody, type ExportEdit, exportState, fileExtension, FORMATS, LIMITS, LIVE, ONLY_CRON, TEMPLATES, type TemplateName, templateVariables } from './productExports';
import SqlFilter from './SqlFilter.vue';

const props = defineProps<{ id?: string }>();
const { t, te, locale } = useI18n();
const router = useRouter();
const session = useSessionStore();
const noteMissing = useMissingRecord();
const ask = useConfirm();

const data = ref<ProductExport | null>(null);
const edit = ref<ExportEdit>(exportState(null, locale.value));
const stored = ref<ExportEdit>(exportState(null, locale.value));
const loading = ref(false);
const loadError = ref<string | null>(null);
const actionError = ref<string | null>(null);
const actionDone = ref<string | null>(null);
const removed = ref(false);
const copied = ref(false);
/** Last finished run of this page */
const lastRun = ref<Run | null>(null);

const isNew = computed(() => props.id === undefined);
const readonly = computed(() => !session.can('productfeed', isNew.value ? 'create' : 'update'));
const dirty = computed(() => JSON.stringify(edit.value) !== JSON.stringify(stored.value));
const body = computed<ExportBody>(() => exportBody(data.value, stored.value, edit.value));
const classicModule = computed(() => findMenuItemByController(session.menu, 'ProductFeed'));
const mayUseSql = computed(() => session.can('productfeed', 'sqli'));

const formats = computed(() => Object.entries(FORMATS).map(([value, name]) => ({ value: Number(value), title: t(`productExports.format.${name}`) })));
const encodings = [{ value: 2, title: 'UTF-8' }, { value: 1, title: 'ISO-8859-1' }];
const intervals = computed(() => [
  ...INTERVAL_PRESETS.filter((seconds) => seconds > 0).map((seconds) => ({ value: seconds, title: durationText(seconds, locale.value) })),
  { value: 'custom', title: t('productExports.interval.custom') },
  { value: LIVE, title: t('productExports.interval.live') },
  { value: ONLY_CRON, title: t('productExports.interval.cron') },
]);
const variables = computed(() => Object.fromEntries(TEMPLATES.map((name) => [name, templateVariables(name, (key) => t(`productExports.variable.${key}`), (key) => t(`productExports.variableGroup.${key}`))])) as Record<TemplateName, ReturnType<typeof templateVariables>>);
const noTemplates = computed(() => TEMPLATES.every((name) => edit.value[name] === ''));
const fileNamePlaceholder = computed(() => `${t('productExports.fileExample')}.${fileExtension(edit.value.formatId)}`);
const missing = computed(() => (['shopInactive', 'categoryMissing', 'customerGroupMissing', 'currencyMissing'] as const).filter((name) => data.value?.[name] === true));

function apply(answer: ProductExport): void {
  data.value = answer;
  edit.value = exportState(answer, locale.value);
  stored.value = exportState(answer, locale.value);
}

/** Address, last file and run, without touching the input. */
function applyFacts({ url, lastExport, articleCount, runId }: ProductExport): void {
  if (data.value !== null) {
    data.value = { ...data.value, url, lastExport, articleCount, runId };
  }
}

const templateErrors = ref<TemplateError[]>([]);
const ignorable = ref(false);
const { saving, conflict, errors, message, save, fieldErrors, clear } = useSave<ExportBody, ProductExport>({
  get method() {
    return isNew.value ? 'post' as const : 'put' as const;
  },
  path: () => (isNew.value ? '/product-exports' : `/product-exports/${props.id}`),
  changed: () => data.value?.changed ?? null,
  done: (answer) => {
    apply(answer);
    if (isNew.value) {
      void router.replace({ name: 'product-export', params: { id: String(answer.id) } });
    }
  },
  problemKey: (problem) => {
    if (problem.code === 'template_error') {
      templateErrors.value = problem.templateErrors ?? [];
      ignorable.value = problem.ignorable === true;

      return 'productExports.templateError.notSaved';
    }

    return problem.code === 'busy' ? 'productExports.problem.busy' : null;
  },
});
useUnsavedChanges(() => dirty.value && !removed.value);

async function store(force = false): Promise<void> {
  templateErrors.value = [];
  actionDone.value = null;
  actionError.value = null;
  ignorable.value = false;
  if (await save(body.value, force) || templateErrors.value.length === 0 || !ignorable.value) {
    return;
  }
  if (await ask({ title: t('productExports.templateError.saveTitle'), text: t('productExports.templateError.saveText'), confirmLabel: t('productExports.templateError.saveAnyway') })) {
    templateErrors.value = [];
    await save({ ...body.value, ignoreTemplateErrors: true }, force);
  }
}

/** The preview checks the input as well */
function invalid(found: FieldError[]): void {
  errors.value = found;
}

const attributeErrors = computed(() => Object.fromEntries(errors.value.filter((error) => error.field.startsWith('attributes.')).map((error) => [error.field.slice('attributes.'.length), error.code])));

function errorsOf(field: string): string[] {
  const own = errors.value.filter((error) => error.field === field).map(({ code }) => `productExports.error.${code}`).filter((key) => te(key));

  return own.length > 0 ? own.map((key) => t(key)) : fieldErrors(field);
}

/** Errors of single entries come as "blockedArticleIds" or "blockedArticleIds.3" */
function listErrors(field: string): string[] {
  const found = errors.value.filter((error) => error.field === field || error.field.startsWith(`${field}.`));

  return [...new Set(found.flatMap((error) => fieldErrors(error.field)))];
}

/** Defaults of the free text fields for a new export: no input of the user */
function fieldsLoaded(fields: AttributeField[]): void {
  if (isNew.value && data.value === null) {
    const defaults = initialValues(attributeFields(fields, {}));
    edit.value.attributes = { ...defaults, ...edit.value.attributes };
    stored.value.attributes = defaults;
  }
}

function fail(error: unknown): string {
  if (!(error instanceof ApiError)) {
    throw error;
  }
  const { code } = error.problem;
  const key = `productExports.problem.${code}`;

  return t(code !== undefined && te(key) ? key : problemKey(error.problem));
}

async function load(): Promise<void> {
  const { id } = props;
  loadError.value = null;
  actionError.value = null;
  actionDone.value = null;
  templateErrors.value = [];
  lastRun.value = null;
  clear();
  data.value = null;
  edit.value = exportState(null, locale.value);
  stored.value = exportState(null, locale.value);
  if (id === undefined) {
    return;
  }
  loading.value = true;
  try {
    const answer = await session.api().get<ProductExport>(`/product-exports/${id}`);
    if (id === props.id) {
      apply(answer);
    }
  } catch (error) {
    noteMissing(error);
    if (id === props.id) {
      loadError.value = fail(error);
    }
  } finally {
    loading.value = false;
  }
}

async function copyAddress(): Promise<void> {
  // without permission for the clipboard the address can be selected in the field
  await navigator.clipboard?.writeText(data.value?.url ?? '').then(() => { copied.value = true; }, () => undefined);
}

// Generating

const starting = ref(false);
const stopping = ref(false);
const generateHint = computed(() => {
  if (dirty.value) {
    return t('productExports.generate.saveFirst');
  }
  if (!stored.value.active) {
    return t('productExports.problem.inactive');
  }

  return stored.value.interval === LIVE ? t('productExports.problem.live') : null;
});
const runProblem = computed(() => {
  const error = lastRun.value?.result?.error as { reason: string; templateError: TemplateError | null } | null | undefined;

  return error && error.reason !== 'cancelled' ? error : null;
});

async function refreshFacts(): Promise<void> {
  const { id } = props;
  const answer = await session.api().get<ProductExport>(`/product-exports/${id}`);
  if (id === props.id) {
    applyFacts(answer);
  }
}

async function generate(): Promise<void> {
  starting.value = true;
  actionError.value = null;
  actionDone.value = null;
  lastRun.value = null;
  clear();
  try {
    const { id } = await session.api().post<{ id: number }>(`/product-exports/${props.id}/runs`, {});
    if (data.value !== null) {
      data.value = { ...data.value, runId: id };
    }
  } catch (error) {
    actionError.value = fail(error);
  } finally {
    starting.value = false;
  }
}

async function finished(run: Run): Promise<void> {
  lastRun.value = run;
  try {
    await refreshFacts();
    actionDone.value = run.status === 'done' ? t('productExports.generate.done', { n: formatNumber(data.value?.articleCount ?? 0, 0, locale.value) }) : null;
  } catch (error) {
    actionError.value = fail(error);
  }
}

async function cancel(): Promise<void> {
  stopping.value = true;
  try {
    await session.api().post(`/product-exports/${props.id}/runs/${data.value?.runId}/cancel`, {});
    await refreshFacts();
  } catch (error) {
    actionError.value = fail(error);
  } finally {
    stopping.value = false;
  }
}

// Further actions

const acting = ref(false);
async function duplicate(): Promise<void> {
  acting.value = true;
  actionError.value = null;
  try {
    const copy = await session.api().post<ProductExport>(`/product-exports/${props.id}/duplicate`, { name: t('productExports.copyOf', { name: data.value?.name ?? '' }).slice(0, LIMITS.name) });
    await router.push({ name: 'product-export', params: { id: String(copy.id) } });
  } catch (error) {
    actionError.value = fail(error);
  } finally {
    acting.value = false;
  }
}

async function renewKey(): Promise<void> {
  if (!(await ask({ title: t('productExports.renew.title'), text: t('productExports.renew.text'), confirmLabel: t('productExports.renew.confirm'), danger: true }))) {
    return;
  }
  acting.value = true;
  actionError.value = null;
  actionDone.value = null;
  copied.value = false;
  try {
    applyFacts(await session.api().post<ProductExport>(`/product-exports/${props.id}/renew-key`, {}));
    actionDone.value = t('productExports.renew.done');
  } catch (error) {
    actionError.value = fail(error);
  } finally {
    acting.value = false;
  }
}

const { remove, busy, error: deleteError } = useDelete({
  type: 'product-export',
  path: (id) => `/product-exports/${id}`,
  text: () => t('productExports.deleteText'),
  problemKey: (problem) => (problem.code === 'busy' ? 'productExports.problem.busy' : null),
  done: () => {
    removed.value = true;
    void router.push({ name: 'product-exports' });
  },
});

// Templates

function insertExample(): void {
  Object.assign(edit.value, exampleTemplates(edit.value.formatId));
}

type Code = InstanceType<typeof CodeField>;
const codeFields: Partial<Record<TemplateName, Code>> = {};
function setCodeField(name: TemplateName, field: unknown): void {
  codeFields[name] = (field as Code | null) ?? undefined;
}

/** Goes to the place of a mistake. */
async function show(error: TemplateError): Promise<void> {
  await nextTick();
  codeFields[error.field as TemplateName]?.goToLine(error.line ?? 1);
}

// After creating, the address changes to the new record, which is there already
watch(() => props.id, (id) => {
  copied.value = false;
  if (!id || data.value?.id !== Number(id)) {
    void load();
  }
}, { immediate: true });
</script>

<template>
  <PageHeader
    :title="isNew ? t('productExports.new') : (data ? data.name || data.fileName : t('productExports.title'))"
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
  >
    <template v-if="data" #status>
      <v-chip size="small" variant="tonal" :color="data.active ? 'success' : 'secondary'">{{ t(data.active ? 'productExports.active' : 'productExports.inactive') }}</v-chip>
    </template>
    <template #actions>
      <v-btn variant="text" :to="{ name: 'product-exports' }">{{ t('productExports.backToList') }}</v-btn>
      <v-menu v-if="data">
        <template #activator="{ props: activator }">
          <v-btn v-bind="activator" variant="text" :append-icon="mdiDotsVertical" :loading="busy || acting">{{ t('productExports.more') }}</v-btn>
        </template>
        <v-list>
          <v-list-item v-if="session.can('productfeed', 'create')" :prepend-icon="mdiContentCopy" :disabled="dirty" :title="t('productExports.duplicate')" :subtitle="dirty ? t('productExports.saveFirst') : undefined" @click="duplicate" />
          <v-list-item v-if="!readonly" :prepend-icon="mdiKeyChange" :title="t('productExports.renew.open')" @click="renewKey" />
          <v-list-item v-if="session.can('productfeed', 'delete')" :prepend-icon="mdiDeleteOutline" base-color="error" :title="t('productExports.delete')" @click="remove(data.id, data.name || data.fileName)" />
        </v-list>
      </v-menu>
      <v-btn v-if="!readonly" color="primary" variant="flat" :loading="saving" :disabled="!dirty || loading || loadError !== null" @click="store()">{{ t('productExports.save') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-if="loadError" type="warning" variant="tonal" class="mb-4" role="alert">{{ loadError }}</v-alert>
  <v-alert v-if="actionError || deleteError" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ actionError ?? deleteError }}</v-alert>
  <v-alert v-if="actionDone" type="success" variant="tonal" density="compact" class="mb-3" role="status">{{ actionDone }}</v-alert>
  <SaveMessages :message="message" :conflict="conflict" @reload="load" @force="store(true)" />
  <ExportProblem v-for="error in templateErrors" :key="`${error.field}-${error.line}-${error.message}`" reason="template" :template-error="error" @show="show" />
  <v-progress-linear v-if="loading" indeterminate :aria-label="t('productExports.title')" />

  <v-form v-if="(isNew && !loading) || data" :readonly="readonly" @submit.prevent>
    <v-alert v-if="readonly" type="info" variant="tonal" density="compact" class="mb-4">{{ t('productExports.readOnly') }}</v-alert>
    <v-alert v-if="missing.length > 0" type="warning" variant="tonal" density="compact" class="mb-4" role="status">
      <p v-for="name in missing" :key="name">{{ t(`productExports.missing.${name}`) }}</p>
    </v-alert>

    <v-card v-if="data" tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('productExports.section.file') }}</v-card-title>
      <v-card-text>
        <ExportField v-slot="{ label, hintId }" name="url">
          <v-text-field :model-value="data.url" readonly :label="label" :aria-describedby="hintId" hide-details @focus="($event.target as HTMLInputElement).select()">
            <template #append>
              <v-btn variant="tonal" :prepend-icon="copied ? mdiCheck : mdiContentCopy" @click="copyAddress">{{ t(copied ? 'productExports.copied' : 'productExports.copyAddress') }}</v-btn>
            </template>
          </v-text-field>
        </ExportField>
        <v-alert v-if="!data.active" type="info" variant="tonal" density="compact" class="mb-3">{{ t('productExports.addressInactive') }}</v-alert>
        <p class="mb-3">
          {{ data.lastExport === null ? t('productExports.neverGenerated') : t('productExports.generated', { time: formatDateTime(data.lastExport, locale), n: formatNumber(data.articleCount, 0, locale) }) }}
        </p>
        <template v-if="session.can('productfeed', 'generate')">
          <v-btn v-if="data.runId === null" variant="tonal" :prepend-icon="mdiFileRefreshOutline" :loading="starting" :disabled="generateHint !== null" aria-describedby="product-export-generate" @click="generate">{{ t('productExports.generate.open') }}</v-btn>
          <p id="product-export-generate" class="text-body-2 mt-2">{{ generateHint ?? t('productExports.generate.hint') }}</p>
        </template>
        <RunProgress run-type="product_export" :run-id="data.runId" :title="t('productExports.generate.title')" :stoppable="session.can('productfeed', 'generate') && !stopping" @finished="finished" @stop="cancel" />
        <ExportProblem v-if="runProblem" :reason="runProblem.reason" :template-error="runProblem.templateError" @show="show" />
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('productExports.section.base') }}</v-card-title>
      <v-card-text>
        <ExportField v-slot="{ label, hintId }" name="name">
          <v-text-field v-model="edit.name" required aria-required="true" :maxlength="LIMITS.name" :label="label" :aria-describedby="hintId" :error-messages="errorsOf('name')" />
        </ExportField>
        <ExportField v-slot="{ label, hintId }" name="active">
          <v-switch v-model="edit.active" color="primary" :label="label" :aria-describedby="hintId" :error-messages="errorsOf('active')" />
        </ExportField>
        <ExportField v-slot="{ label, hintId }" name="fileName">
          <v-text-field v-model="edit.fileName" required aria-required="true" autocomplete="off" spellcheck="false" :maxlength="LIMITS.fileName" :label="label" :placeholder="fileNamePlaceholder" :aria-describedby="hintId" :error-messages="errorsOf('fileName')" />
        </ExportField>
        <v-alert v-if="data && edit.fileName.trim() !== stored.fileName.trim()" type="info" variant="tonal" density="compact" class="mb-3" role="status">{{ t('productExports.fileNameChange') }}</v-alert>
        <v-row>
          <v-col cols="12" md="6">
            <ExportField v-slot="{ label, hintId }" name="formatId">
              <v-select v-model="edit.formatId" :items="formats" :label="label" :aria-describedby="hintId" :error-messages="errorsOf('formatId')" />
            </ExportField>
          </v-col>
          <v-col cols="12" md="6">
            <ExportField v-slot="{ label, hintId }" name="encodingId">
              <v-select v-model="edit.encodingId" :items="encodings" :label="label" :aria-describedby="hintId" :error-messages="errorsOf('encodingId')" />
            </ExportField>
          </v-col>
        </v-row>
        <ExportField v-slot="{ label, hintId }" name="interval">
          <v-select v-model="edit.interval" :items="intervals" :label="label" :aria-describedby="hintId" :error-messages="edit.interval === 'custom' ? [] : errorsOf('interval')" />
          <v-text-field v-if="edit.interval === 'custom'" v-model="edit.minutes" inputmode="decimal" maxlength="10" class="short mt-2" :label="t('productExports.interval.minutes')" :error-messages="errorsOf('interval')" />
        </ExportField>
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('productExports.section.shop') }}</v-card-title>
      <v-card-text>
        <ExportField v-slot="{ label }" name="shopId">
          <ShopSelect v-model="edit.shopId" allow-all :all-label="t('productExports.defaultShop')" :label="label" :hint="edit.shopId === null ? t('productExports.shopNone') : undefined" :readonly="readonly" :error-messages="errorsOf('shopId')" />
        </ExportField>
        <ExportField v-slot="{ label }" name="customerGroupId">
          <EntityField v-model="edit.customerGroupId" type="customer-group" :label="label" :readonly="readonly" :error-messages="errorsOf('customerGroupId')" />
        </ExportField>
        <ExportField v-slot="{ label }" name="currencyId">
          <EntityField v-model="edit.currencyId" type="currency" :label="label" :readonly="readonly" :error-messages="errorsOf('currencyId')" />
        </ExportField>
        <ExportField v-slot="{ label, hintId }" name="partnerId">
          <v-text-field v-model="edit.partnerId" autocomplete="off" :maxlength="LIMITS.partnerId" :label="label" :aria-describedby="hintId" :error-messages="errorsOf('partnerId')" />
        </ExportField>
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('productExports.section.filter') }}</v-card-title>
      <v-card-text>
        <ExportField v-slot="{ label }" name="categoryId">
          <EntityField v-model="edit.categoryId" type="category" :label="label" :readonly="readonly" :error-messages="errorsOf('categoryId')" />
        </ExportField>
        <ExportField v-for="name in (['activeOnly', 'allVariants', 'withImageOnly', 'aboveMinStock'] as const)" :key="name" v-slot="{ label, hintId }" :name="name">
          <v-switch v-model="edit[name]" color="primary" hide-details="auto" :label="label" :aria-describedby="hintId" :error-messages="errorsOf(name)" />
        </ExportField>
        <v-row>
          <v-col v-for="name in (['minStock', 'minPrice', 'limit'] as const)" :key="name" cols="12" md="4">
            <ExportField v-slot="{ label, hintId }" :name="name">
              <v-text-field v-model="edit[name]" :inputmode="name === 'minPrice' ? 'decimal' : 'numeric'" maxlength="12" :placeholder="t('productExports.noLimit')" :label="label" :aria-describedby="hintId" :error-messages="errorsOf(name)" />
            </ExportField>
          </v-col>
        </v-row>
        <h3 class="mb-3">{{ t('productExports.section.blocked') }}</h3>
        <ExportField v-slot="{ label }" name="blockedCategoryIds">
          <EntityField v-model="edit.blockedCategoryIds" type="category" multiple :max-items="LIMITS.blocked" :label="label" :readonly="readonly" :error-messages="listErrors('blockedCategoryIds')" />
        </ExportField>
        <ExportField v-slot="{ label }" name="blockedManufacturerIds">
          <EntityField v-model="edit.blockedManufacturerIds" type="manufacturer" multiple :max-items="LIMITS.blocked" :label="label" :readonly="readonly" :error-messages="listErrors('blockedManufacturerIds')" />
        </ExportField>
        <ExportField v-slot="{ label }" name="blockedArticleIds">
          <EntityField v-model="edit.blockedArticleIds" type="article" multiple :max-items="LIMITS.blocked" :label="label" :readonly="readonly" :error-messages="listErrors('blockedArticleIds')" />
        </ExportField>
        <template v-if="mayUseSql">
          <h3 class="mb-3">{{ t('productExports.section.ownFilter') }}</h3>
          <SqlFilter v-model="edit.ownFilter" :id="data?.id ?? null" :readonly="readonly" :error-messages="errorsOf('ownFilter')" />
        </template>
        <v-alert v-else-if="data?.hasOwnFilter" type="info" variant="tonal" density="compact">{{ t('productExports.sql.hidden') }}</v-alert>
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('productExports.section.templates') }}</v-card-title>
      <v-card-text>
        <p class="mb-3">{{ t('productExports.templatesIntro') }}</p>
        <v-alert v-if="noTemplates && !readonly" type="info" variant="tonal" density="compact" class="mb-3">
          {{ t('productExports.example.text') }}
          <v-btn size="small" variant="tonal" class="ml-2" @click="insertExample">{{ t('productExports.example.insert') }}</v-btn>
        </v-alert>
        <CodeField
          v-for="name in TEMPLATES"
          :key="name"
          :ref="(field) => setCodeField(name, field)"
          v-model="edit[name]"
          class="mb-4"
          :rows="name === 'body' ? 14 : 5"
          :label="t(`productExports.field.${name}`)"
          :hint="t(`productExports.help.${name}`)"
          :readonly="readonly"
          :variables="variables[name]"
          :error-messages="errorsOf(name)"
        />
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('productExports.preview.title') }}</v-card-title>
      <v-card-text>
        <ExportPreview :id="data?.id ?? null" :body="body" :format-id="edit.formatId" @show="show" @invalid="invalid" />
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('productExports.section.attributes') }}</v-card-title>
      <v-card-text>
        <AttributeForm v-model="edit.attributes" table="s_export_attributes" :errors="attributeErrors" :readonly="readonly" @loaded="fieldsLoaded" />
      </v-card-text>
    </v-card>
  </v-form>
</template>

<style scoped>
.short {
  max-width: 240px;
}
</style>

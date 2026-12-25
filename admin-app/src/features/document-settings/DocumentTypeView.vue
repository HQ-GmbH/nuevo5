<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One document type (docs/backend/document-settings.md): the areas of the page on the left, the preview on the right. The
// default shop edits the type itself, any other shop its translation.
import { mdiContentCopy, mdiDeleteOutline } from '@mdi/js';
import { computed, nextTick, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError, type FieldError, type TemplateError } from '../../api/client';
import type { TranslationData } from '../../api/types/common';
import type { DocumentElement, DocumentPreview as Preview, DocumentType, DocumentTypeOptions } from '../../api/types/document-settings';
import type { CodeVariable } from '../../code';
import PageHeader from '../../components/PageHeader.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import ShopSelect from '../../components/ShopSelect.vue';
import { useConfirm } from '../../composables/confirm';
import { useDelete } from '../../composables/useDelete';
import { problemKey, useSave } from '../../composables/useSave';
import { useShops } from '../../composables/useShops';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';
import CopyElementsDialog from './CopyElementsDialog.vue';
import DocumentPreview from './DocumentPreview.vue';
import {
  type Area, areaOf, AREAS, areasOfErrors, type DocumentTypeBody, type DocumentTypeEdit, elementOfField, foreignRange, LIMITS, MARGINS, previewTranslation, previewValues, sharedWith,
  translationBody, translationErrors, translationState, type TranslationTexts, typeBody, typeState,
} from './documentTypes';
import ElementEditor from './ElementEditor.vue';
import PageMap from './PageMap.vue';
import { useFieldErrors } from './useFieldErrors';

const props = defineProps<{ id: string }>();
const { t, te } = useI18n();
const router = useRouter();
const session = useSessionStore();
const noteMissing = useMissingRecord();
const ask = useConfirm();
const { shops } = useShops();

const data = ref<DocumentType | null>(null);
const options = ref<DocumentTypeOptions | null>(null);
const edit = ref<DocumentTypeEdit>(typeState(null));
const stored = ref<DocumentTypeEdit>(typeState(null));
const translation = ref<TranslationData | null>(null);
const texts = ref<TranslationTexts>({});
const storedTexts = ref<TranslationTexts>({});
const shopId = ref<number | null>(null);
const area = ref<Area>('general');
const advanced = ref(false);
const loading = ref(false);
const loadError = ref<string | null>(null);
const copying = ref(false);
const copied = ref<number | null>(null);
/** Counts what changes the preview besides the input */
const version = ref(0);

const classicModule = computed(() => findMenuItemByController(session.menu, 'Config'));
const shop = computed(() => shops.value.find(({ id }) => id === shopId.value) ?? null);
/** A shop other than the default one: only its texts can be changed */
const translating = computed(() => shop.value !== null && !shop.value.default);
const mayUpdate = computed(() => session.can('config', 'update'));
const readonly = computed(() => !mayUpdate.value || (translating.value && translation.value?.canSave !== true));

const body = computed(() => typeBody(stored.value, edit.value));
const textBody = computed(() => translationBody(storedTexts.value, texts.value));
const dirty = computed(() => Object.keys(translating.value ? textBody.value : body.value).length > 0);
const values = computed(() => (translating.value ? {} : previewValues(body.value)));
const draftTexts = computed(() => (translating.value ? previewTranslation(textBody.value) : {}));

function apply(answer: DocumentType): void {
  data.value = answer;
  edit.value = typeState(answer);
  stored.value = typeState(answer);
  version.value += 1;
}

function applyTexts(answer: TranslationData | null): void {
  translation.value = answer;
  texts.value = translationState(answer);
  storedTexts.value = translationState(answer);
  version.value += 1;
}

const templateErrors = ref<TemplateError[]>([]);
const type = useSave<DocumentTypeBody, DocumentType>({
  path: () => `/document-types/${props.id}`,
  changed: () => data.value?.changed ?? null,
  done: apply,
  problemKey: (problem) => {
    if (problem.code !== 'template_error') {
      return null;
    }
    templateErrors.value = problem.templateErrors ?? [];

    return 'documentTypes.error.notSaved';
  },
});
const shopTexts = useSave<{ values: TranslationTexts }, TranslationData>({
  path: () => `/translations/document-type/${props.id}/${shopId.value}`,
  changed: () => translation.value?.changed ?? null,
  done: applyTexts,
});
const active = computed(() => (translating.value ? shopTexts : type));
const saving = computed(() => checking.value || active.value.saving.value);

/** Errors of a translation have the names of its fields, e.g. "values.Footer_Value" */
const errors = computed<FieldError[]>(() => (translating.value
  ? shopTexts.errors.value.map(({ field, code }) => ({ code, field: field.replace(/^values\.(.+)_(Value|Style)$/, (_all, name: string, part: string) => `elements.${name}.${part.toLowerCase()}`).replace(/^values\./, '') }))
  : type.errors.value));
const errorsOf = useFieldErrors(errors, (field) => errors.value.filter((error) => error.field === field).map(({ code }) => t(te(`form.error.${code}`) ? `form.error.${code}` : 'form.error.invalid')));
const invalidAreas = computed(() => areasOfErrors({ errors: errors.value }));
const changedAreas = computed<Area[]>(() => {
  if (translating.value) {
    return Object.keys(textBody.value).map((name) => (name === 'name' ? 'general' : areaOf(name.replace(/_(?:Value|Style)$/, ''))));
  }
  const { elements = {}, ...fields } = body.value;

  return [...areasOfErrors({ errors: Object.keys(fields).map((field) => ({ field, code: '' })) }), ...Object.keys(elements).map(areaOf)];
});

/** Asks before a text is saved with which the shop cannot create the document. */
function saveAnyway(error: TemplateError | undefined): Promise<boolean> {
  const place = error ? elementOfField(error.field) : null;
  const detail = error && place ? `${t(`documentTypes.area.${areaOf(place.element)}.title`)}${error.line === null ? '' : `, ${t('documentTypes.error.line', { line: error.line })}`}: ${error.message}` : '';

  return ask({ title: t('documentTypes.error.saveTitle'), text: `${t('documentTypes.error.saveText')} ${detail}`.trim(), confirmLabel: t('documentTypes.error.saveAnyway'), danger: true });
}

const checking = ref(false);
/** The translations are saved without a check of the texts, so the preview tells before whether the shop can use them. */
async function mayStoreTexts(): Promise<boolean> {
  if (Object.keys(draftTexts.value).length === 0) {
    return true;
  }
  checking.value = true;
  let error: TemplateError | null = null;
  try {
    ({ error } = await session.api().post<Preview>(`/document-types/${props.id}/preview`, { shopId: shopId.value, translation: draftTexts.value }));
  } catch (e) {
    if (!(e instanceof ApiError)) {
      throw e;
    }
    shopTexts.clear();
    shopTexts.errors.value = translationErrors(e.problem);
    shopTexts.message.value = { type: 'error', text: t(problemKey(e.problem)) };

    return false;
  } finally {
    checking.value = false;
  }

  // "blocked" only applies to the preview; mistakes in other texts are not part of this change
  return error?.code !== 'syntax' || !(`${elementOfField(error.field)?.element}_Value` in draftTexts.value) || saveAnyway(error);
}

async function store(force = false): Promise<void> {
  if (checking.value) {
    return;
  }
  copied.value = null;
  if (translating.value) {
    if (await mayStoreTexts()) {
      await shopTexts.save({ values: textBody.value }, force);
    }
    return;
  }
  templateErrors.value = [];
  if (await type.save(body.value, force) || templateErrors.value.length === 0) {
    return;
  }
  if (await saveAnyway(templateErrors.value[0])) {
    await type.save({ ...body.value, ignoreTemplateErrors: true }, force);
  }
}

function showCopied(count: number): void {
  active.value.clear();
  copied.value = count;
}

const removed = ref(false);
const { confirmLeave } = useUnsavedChanges(() => dirty.value && !removed.value);

function reset(): void {
  edit.value = typeState(data.value);
  texts.value = translationState(translation.value);
  type.clear();
  shopTexts.clear();
}

async function discard(): Promise<void> {
  if (await ask({ title: t('documentTypes.discard.title'), text: t('documentTypes.discard.text'), confirmLabel: t('documentTypes.discard.confirm'), danger: true })) {
    reset();
  }
}

let request = 0;
async function run(action: () => Promise<() => void>): Promise<void> {
  const current = ++request;
  loadError.value = null;
  loading.value = true;
  try {
    const done = await action();
    if (current === request) {
      done();
    }
  } catch (error) {
    noteMissing(error);
    if (!(error instanceof ApiError)) {
      throw error;
    }
    if (current === request) {
      loadError.value = t(problemKey(error.problem));
    }
  } finally {
    if (current === request) {
      loading.value = false;
    }
  }
}

/** Type, choices and, with another shop, its texts. */
function load(): Promise<void> {
  type.clear();
  shopTexts.clear();
  const { id } = props;
  const textsOf = translating.value ? shopId.value : null;

  return run(async () => {
    const api = session.api();
    const [detail, choices, own] = await Promise.all([
      api.get<DocumentType>(`/document-types/${id}`),
      api.get<DocumentTypeOptions>('/document-types/options'),
      textsOf === null ? null : api.get<TranslationData>(`/translations/document-type/${id}/${textsOf}`),
    ]);

    return () => {
      options.value = choices;
      apply(detail);
      applyTexts(own);
    };
  });
}
watch(() => props.id, () => {
  data.value = null;
  area.value = 'general';
  copied.value = null;
  void load();
}, { immediate: true });

// The default shop stands for "no choice"
watch(shops, (list) => {
  shopId.value ??= list.find((item) => item.default)?.id ?? null;
}, { immediate: true });
watch(shopId, (now, before) => {
  if (before !== null && now !== before) {
    // unsaved input was asked about before the change (confirmLeave)
    applyTexts(null);
    void load();
  }
});

const others = computed(() => (data.value?.elements ?? []).filter(({ name }) => areaOf(name) === 'other'));
const elements = computed<DocumentElement[]>(() => {
  const { text, layout } = AREAS[area.value];
  const names = area.value === 'other' ? others.value.map(({ name }) => name) : [...(text === null ? [] : [text]), ...layout];

  return names.flatMap((name) => data.value?.elements.filter((element) => element.name === name) ?? []);
});
const kindOf = (name: string): 'text' | 'logo' | 'layout' => (name === 'Logo' ? 'logo' : AREAS[area.value].layout.includes(name) ? 'layout' : 'text');
const labelOf = (name: string): string => (te(`documentTypes.element.${name}`) ? t(`documentTypes.element.${name}`) : name);
const hasText = computed(() => elements.value.some(({ name }) => kindOf(name) !== 'layout'));
/** Only stored elements have a translation */
const translatable = (name: string): boolean => translation.value?.values[`${name}_Value`] !== undefined;
const originalsOf = (name: string): { value: string; style: string } => ({
  value: String(translation.value?.values[`${name}_Value`]?.original ?? ''),
  style: String(translation.value?.values[`${name}_Style`]?.original ?? ''),
});

const variables = computed<CodeVariable[]>(() => (options.value?.placeholders ?? []).map(({ code, name, example }) => ({
  value: code,
  label: example === '' ? t(`documentTypes.placeholders.${name}`) : `${t(`documentTypes.placeholders.${name}`)}: ${example}`,
  group: t('documentTypes.placeholders.group'),
})));
const ranges = computed(() => {
  const list = (options.value?.numberRanges ?? []).map((range) => ({ value: range.name, title: range.description || range.name }));

  return list.some(({ value }) => value === stored.value.numbers) ? list : [{ value: stored.value.numbers, title: stored.value.numbers }, ...list];
});
const nextNumber = computed(() => options.value?.numberRanges.find(({ name }) => name === edit.value.numbers)?.next ?? null);
const shared = computed(() => sharedWith(options.value?.numberRanges ?? [], edit.value.numbers, data.value?.id ?? null));
const foreign = computed(() => foreignRange(options.value?.numberRanges ?? [], edit.value.numbers));
const templates = computed(() => [...new Set([stored.value.template, ...(options.value?.templates ?? []).map(({ file }) => file)])]);
const missingIn = computed(() => options.value?.templates.find(({ file }) => file === edit.value.template)?.missingIn ?? []);

const editors = new Map<string, InstanceType<typeof ElementEditor>>();
function register(name: string, editor: unknown): void {
  if (editor === null) {
    editors.delete(name);
  } else {
    editors.set(name, editor as InstanceType<typeof ElementEditor>);
  }
}

/** Goes to the place of a mistake. */
async function show(error: TemplateError): Promise<void> {
  const place = elementOfField(error.field);
  if (place) {
    area.value = areaOf(place.element);
    advanced.value = true;
    await nextTick();
    await editors.get(place.element)?.goToLine(error.line ?? 1);
  }
}

const { remove, busy, error: deleteError } = useDelete({
  type: 'document-type',
  path: (id) => `/document-types/${id}`,
  text: () => t('documentTypes.deleteText'),
  problemKey: (problem) => (problem.code === 'not_deletable' || problem.code === 'in_use' ? 'documentTypes.notDeletable' : null),
  done: () => {
    removed.value = true;
    void router.push({ name: 'document-types' });
  },
});
</script>

<template>
  <PageHeader :title="data?.name ?? t('documentTypes.title')" :subtitle="t('documentTypes.unchanged')" preview :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null">
    <template #actions>
      <v-btn variant="text" :to="{ name: 'document-types' }">{{ t('documentTypes.backToList') }}</v-btn>
      <template v-if="data">
        <v-btn v-if="data.deletable && session.can('config', 'delete')" variant="text" color="error" :prepend-icon="mdiDeleteOutline" :loading="busy" @click="remove(data.id, data.name)">{{ t('documentTypes.delete') }}</v-btn>
        <v-btn v-if="mayUpdate" variant="text" :prepend-icon="mdiContentCopy" :disabled="dirty" :title="dirty ? t('documentTypes.copy.saveFirst') : undefined" @click="copying = true">{{ t('documentTypes.copy.open') }}</v-btn>
        <v-btn v-if="!readonly" variant="text" :disabled="!dirty || saving" @click="discard">{{ t('documentTypes.discard.open') }}</v-btn>
        <v-btn v-if="!readonly" color="primary" variant="flat" :loading="saving" :disabled="!dirty" @click="store()">{{ t('documentTypes.save') }}</v-btn>
      </template>
    </template>
  </PageHeader>

  <v-alert v-if="loadError" type="error" variant="tonal" class="mb-4" role="alert">{{ loadError }}</v-alert>
  <v-alert v-if="deleteError" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ deleteError }}</v-alert>
  <v-alert v-if="copied !== null" type="success" variant="tonal" density="compact" class="mb-3" role="status">{{ t('documentTypes.copy.done', copied) }}</v-alert>
  <SaveMessages :message="active.message.value" :conflict="active.conflict.value" @reload="load" @force="store(true)" />
  <v-progress-linear v-if="loading" indeterminate :aria-label="t('documentTypes.loading')" />

  <v-row v-if="data">
    <v-col cols="12" lg="6">
      <v-alert v-if="!mayUpdate" type="info" variant="tonal" density="compact" class="mb-4">{{ t('documentTypes.readOnly') }}</v-alert>
      <ShopSelect v-if="shops.length > 1" v-model="shopId" :label="t('documentTypes.shop.label')" :hint="t('documentTypes.shop.hint')" :confirm-change="confirmLeave" class="mb-4" />
      <v-alert v-if="translating" type="info" variant="tonal" density="compact" class="mb-4">{{ t('documentTypes.shop.translating', { shop: shop?.name ?? '' }) }} {{ t('documentTypes.shop.empty') }}</v-alert>
      <PageMap v-model="area" :has-other="others.length > 0" :changed="changedAreas" :invalid="invalidAreas" controls="document-area" class="mb-4" />

      <v-card id="document-area" tag="section" aria-labelledby="document-area-title">
        <v-card-title id="document-area-title" tag="h2">{{ t(`documentTypes.area.${area}.title`) }}</v-card-title>
        <v-card-text>
          <p>{{ t(`documentTypes.area.${area}.text`) }}</p>

          <template v-if="area === 'general'">
            <template v-if="translating">
              <v-text-field v-if="translation" :model-value="texts.name ?? ''" :label="t('documentTypes.field.name')" :placeholder="data.name" persistent-placeholder :hint="t('documentTypes.field.nameHint')" persistent-hint :readonly="readonly" :maxlength="LIMITS.name" :error-messages="errorsOf('name')" @update:model-value="texts.name = $event" />
              <p class="text-body-2 mt-3">{{ t('documentTypes.shop.onlyDefault') }}</p>
            </template>
            <template v-else>
              <v-text-field v-model="edit.name" required aria-required="true" :label="t('documentTypes.field.name')" :hint="t('documentTypes.field.nameHint')" persistent-hint :readonly="readonly" :maxlength="LIMITS.name" class="mb-3" :error-messages="errorsOf('name')" />
              <v-select v-model="edit.numbers" :items="ranges" :label="t('documentTypes.field.numbers')" :hint="nextNumber === null ? '' : t('documentTypes.field.numbersHint', { next: nextNumber })" persistent-hint :readonly="readonly" class="mb-2" :error-messages="errorsOf('numbers')" />
              <p v-if="data.sharesInvoiceNumber" class="text-body-2">{{ t('documentTypes.field.numbersInvoice') }}</p>
              <v-alert v-if="shared.length > 0" type="info" variant="tonal" density="compact" class="mb-2">{{ t('documentTypes.field.numbersShared', { names: shared.join(', ') }) }}</v-alert>
              <v-alert v-if="foreign !== null" type="warning" variant="tonal" density="compact" class="mb-2" role="status">{{ t(`documentTypes.field.numbersForeign.${foreign}`) }}</v-alert>
              <p><router-link :to="{ name: 'number-ranges' }">{{ t('documentTypes.field.numbersLink') }}</router-link></p>
              <v-select v-model="edit.template" :items="templates" :label="t('documentTypes.field.template')" :hint="t('documentTypes.field.templateHint')" persistent-hint :readonly="readonly" class="mb-3" :error-messages="errorsOf('template')" />
              <v-alert v-if="missingIn.length > 0" type="warning" variant="tonal" density="compact" class="mb-3">{{ t('documentTypes.field.templateMissing', { shops: missingIn.join(', ') }) }}</v-alert>
              <p class="text-body-2">{{ t('documentTypes.field.accessible') }} {{ t('documentTypes.field.accessibleRules') }}</p>
              <v-text-field v-if="data.keyEditable" v-model="edit.key" autocapitalize="none" :label="t('documentTypes.field.key')" :hint="`${t('documentTypes.field.keyOnce')} ${t('documentTypes.field.keyHint')}`" persistent-hint :readonly="readonly" :maxlength="LIMITS.key" class="mb-3" :error-messages="errorsOf('key')" />
              <p v-else class="text-body-2 text-medium-emphasis">{{ t('documentTypes.field.keyFixed', { key: data.key ?? '', mail: `document_${data.key}` }) }}</p>
              <p v-if="!data.deletable" class="text-body-2 text-medium-emphasis mb-0">{{ data.delivered ? t('documentTypes.whyDelivered') : t('documentTypes.whyUsed', data.documentCount) }}</p>
            </template>
          </template>

          <template v-if="area === 'page'">
            <p v-if="translating" class="text-body-2">{{ t('documentTypes.shop.onlyDefault') }}</p>
            <template v-else>
              <v-row>
                <v-col v-for="side in MARGINS" :key="side" cols="12" sm="6">
                  <v-text-field v-model="edit[side]" type="number" min="0" max="100" step="1" :label="t(`documentTypes.field.${side}`)" :readonly="readonly" :error-messages="errorsOf(side)" hide-details="auto" />
                </v-col>
              </v-row>
              <p class="text-body-2 text-medium-emphasis mt-2">{{ t('documentTypes.field.marginHint') }}</p>
              <v-text-field v-model="edit.pageBreak" type="number" min="1" max="999" step="1" :label="t('documentTypes.field.pageBreak')" :hint="t('documentTypes.field.pageBreakHint')" persistent-hint :readonly="readonly" class="mb-3" :error-messages="errorsOf('pageBreak')" />
            </template>
          </template>

          <template v-if="elements.length > 0">
            <p v-if="!hasText && area !== 'page' && !advanced" class="text-body-2">{{ t('documentTypes.automatic') }}</p>
            <template v-for="element in elements" :key="`${shopId}-${element.name}`">
              <template v-if="translating">
                <ElementEditor
                  v-if="translation && translatable(element.name)"
                  :ref="(editor) => register(element.name, editor)"
                  :value="texts[`${element.name}_Value`] ?? null"
                  :css="texts[`${element.name}_Style`] ?? null"
                  :originals="originalsOf(element.name)"
                  :label="labelOf(element.name)"
                  :kind="kindOf(element.name)"
                  :advanced="advanced"
                  :readonly="readonly"
                  :variables="variables"
                  :value-errors="errorsOf(`elements.${element.name}.value`)"
                  :style-errors="errorsOf(`elements.${element.name}.style`)"
                  @update:value="texts[`${element.name}_Value`] = $event"
                  @update:css="texts[`${element.name}_Style`] = $event"
                />
                <p v-else-if="translation && (advanced || kindOf(element.name) !== 'layout')" class="text-body-2">{{ labelOf(element.name) }}: {{ t('documentTypes.shop.missing') }}</p>
              </template>
              <ElementEditor
                v-else-if="edit.elements[element.name]"
                :ref="(editor) => register(element.name, editor)"
                v-model:value="edit.elements[element.name]!.value"
                v-model:css="edit.elements[element.name]!.style"
                :label="labelOf(element.name)"
                :kind="kindOf(element.name)"
                :advanced="advanced"
                :readonly="readonly"
                :variables="variables"
                :value-errors="errorsOf(`elements.${element.name}.value`)"
                :style-errors="errorsOf(`elements.${element.name}.style`)"
              />
            </template>

            <details v-if="options && (advanced || (hasText && area !== 'logo'))" class="mb-3">
              <summary>{{ t('documentTypes.placeholders.title') }}</summary>
              <p class="text-body-2 mt-2">{{ t('documentTypes.placeholders.text') }}</p>
              <v-table density="compact">
                <thead><tr><th scope="col">{{ t('documentTypes.placeholders.code') }}</th><th scope="col">{{ t('documentTypes.placeholders.value') }}</th></tr></thead>
                <tbody>
                  <tr v-for="item in options.placeholders" :key="item.code">
                    <td class="py-1">{{ t(`documentTypes.placeholders.${item.name}`) }}<br /><code>{{ item.code }}</code></td>
                    <td class="py-1">{{ item.example || t('documentTypes.placeholders.empty') }}</td>
                  </tr>
                </tbody>
              </v-table>
            </details>
            <v-switch v-model="advanced" color="primary" :label="t('documentTypes.advanced.label')" :hint="t('documentTypes.advanced.hint')" persistent-hint />
          </template>
        </v-card-text>
      </v-card>
    </v-col>
    <v-col cols="12" lg="6">
      <DocumentPreview :type-id="data.id" :shop-id="shopId" :values="values" :translation="draftTexts" :version="version" :area="area" @show="show" />
    </v-col>
  </v-row>

  <CopyElementsDialog v-if="data && mayUpdate" v-model:open="copying" :type-id="data.id" :elements="data.elements" :area="area" @copied="showCopied" />
</template>

<style scoped>
summary {
  cursor: pointer;
}
</style>

<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One manufacturer: master data, logo, details for product safety (GPSR), search engines and free text fields, with
// translation, preview and deleting (docs/backend/manufacturers.md).
import { mdiDeleteOutline, mdiOpenInNew } from '@mdi/js';
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { AttributeField, Medium } from '../../api/types/common';
import type { Manufacturer } from '../../api/types/manufacturers';
import AttributeForm from '../../components/AttributeForm.vue';
import MediaField from '../../components/MediaField.vue';
import PageHeader from '../../components/PageHeader.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import TranslationButton from '../../components/TranslationButton.vue';
import { useDelete } from '../../composables/useDelete';
import { problemKey, useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { attributeFields, initialValues } from '../../forms';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { cut, GPSR_ATTRIBUTES, gpsrPreview, LIMITS, manufacturerBody, type ManufacturerBody, type ManufacturerEdit, manufacturerState, missingGpsr } from './manufacturers';

const HtmlEditor = defineAsyncComponent(() => import('../../components/HtmlEditor.vue'));

/** Album "Hersteller" of the media manager */
const LOGO_ALBUM = -12;

const props = defineProps<{ id?: string }>();
const { t } = useI18n();
const router = useRouter();
const session = useSessionStore();

const data = ref<Manufacturer | null>(null);
const edit = ref<ManufacturerEdit>(manufacturerState(null));
const stored = ref<ManufacturerEdit>(manufacturerState(null));
const loading = ref(false);
const loadError = ref<string | null>(null);

const isNew = computed(() => props.id === undefined);
const readonly = computed(() => !session.can('supplier', isNew.value ? 'create' : 'update'));
const body = computed<ManufacturerBody>(() => manufacturerBody(stored.value, edit.value));
const dirty = computed(() => Object.keys(body.value).length > 0);
const classicModule = computed(() => findMenuItemByController(session.menu, 'Supplier'));
const logoFiles = computed<Medium[]>(() => (data.value?.logoMedium ? [data.value.logoMedium] : []));
const translation = computed(() => ({ type: 'manufacturer', recordId: data.value?.id ?? 0 }));
const canTranslate = computed(() => session.can('supplier', 'read'));

const missing = computed(() => missingGpsr(edit.value.gpsr).map((key) => t(`manufacturers.gpsr.${key}`)));
const legalPreview = computed(() => gpsrPreview(edit.value.name, edit.value.gpsr));
const seoTitle = computed(() => cut(edit.value.metaTitle || edit.value.name, 60));
const seoDescription = computed(() => cut(edit.value.metaDescription ?? '', 155));

function apply(answer: Manufacturer): void {
  data.value = answer;
  edit.value = manufacturerState(answer);
  stored.value = manufacturerState(answer);
}

const { saving, conflict, errors, message, save, fieldErrors, clear } = useSave<ManufacturerBody, Manufacturer>({
  get method() {
    return isNew.value ? 'post' as const : 'put' as const;
  },
  path: () => (isNew.value ? '/manufacturers' : `/manufacturers/${props.id}`),
  changed: () => data.value?.changed ?? null,
  done: (answer) => {
    apply(answer);
    if (isNew.value) {
      void router.replace({ name: 'manufacturer', params: { id: String(answer.id) } });
    }
  },
});
useUnsavedChanges(() => dirty.value && !removed.value);

const attributeErrors = computed(() => Object.fromEntries(errors.value.filter((error) => error.field.startsWith('attributes.')).map((error) => [error.field.slice('attributes.'.length), error.code])));

function linkErrors(field: string): string[] {
  return errors.value.some((error) => error.field === field && error.code === 'invalid') ? [t('manufacturers.field.linkInvalid')] : fieldErrors(field);
}

/** Defaults of the free text fields for a new manufacturer */
function fieldsLoaded(fields: AttributeField[]): void {
  if (isNew.value && data.value === null) {
    edit.value.attributes = { ...initialValues(attributeFields(fields.filter((field) => !GPSR_ATTRIBUTES.includes(field.name)), {})), ...edit.value.attributes };
  }
}

async function load(): Promise<void> {
  const { id } = props;
  loadError.value = null;
  clear();
  data.value = null;
  edit.value = manufacturerState(null);
  stored.value = manufacturerState(null);
  if (id === undefined) {
    return;
  }
  loading.value = true;
  try {
    const answer = await session.api().get<Manufacturer>(`/manufacturers/${id}`);
    if (id === props.id) {
      apply(answer);
    }
  } catch (error) {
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
  if (id === undefined || data.value?.id !== Number(id)) {
    void load();
  }
}, { immediate: true });

const removed = ref(false);
const { remove, busy, error: deleteError } = useDelete({
  type: 'manufacturer',
  path: (id) => `/manufacturers/${id}`,
  done: () => {
    removed.value = true;
    void router.push({ name: 'manufacturers' });
  },
});
</script>

<template>
  <PageHeader
    :title="isNew ? t('manufacturers.new') : (data?.name ?? t('manufacturers.title'))"
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
  >
    <template #actions>
      <v-btn variant="text" :to="{ name: 'manufacturers' }">{{ t('manufacturers.backToList') }}</v-btn>
      <TranslationButton v-if="canTranslate" type="manufacturer" :record-id="data?.id ?? null" />
      <v-btn v-if="data && session.can('supplier', 'delete')" variant="text" color="error" :prepend-icon="mdiDeleteOutline" :loading="busy" @click="remove(data.id, data.name)">{{ t('manufacturers.delete') }}</v-btn>
      <v-btn v-if="!readonly" color="primary" variant="flat" :loading="saving" :disabled="!dirty || loading || loadError !== null" @click="save(body)">{{ t('manufacturers.save') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-if="loadError" type="warning" variant="tonal" class="mb-4" role="alert">{{ loadError }}</v-alert>
  <v-alert v-if="deleteError" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ deleteError }}</v-alert>
  <SaveMessages :message="message" :conflict="conflict" @reload="load" @force="save(body, true)" />
  <v-progress-linear v-if="loading" indeterminate :aria-label="t('manufacturers.title')" />

  <v-form v-if="isNew || data" :readonly="readonly" @submit.prevent>
    <v-alert v-if="readonly" type="info" variant="tonal" density="compact" class="mb-4">{{ t('manufacturers.readOnly') }}</v-alert>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2" class="text-h6">{{ t('manufacturers.group.base') }}</v-card-title>
      <v-card-text>
        <p v-if="data" class="mb-4">
          <router-link v-if="data.articles > 0 && session.can('article', 'read')" :to="{ name: 'articles', query: { manufacturer: String(data.id) } }">{{ t('manufacturers.articles', data.articles) }}</router-link>
          <template v-else>{{ t('manufacturers.articles', data.articles) }}</template>
        </p>
        <v-text-field v-model="edit.name" :label="t('manufacturers.field.name')" :hint="t('manufacturers.field.nameHint')" persistent-hint required aria-required="true" :maxlength="LIMITS.name" class="mb-3" :error-messages="fieldErrors('name')" />
        <v-text-field v-model="edit.link" type="url" :label="t('manufacturers.field.link')" :hint="t('manufacturers.field.linkHint')" persistent-hint :maxlength="LIMITS.link" class="mb-3" :error-messages="linkErrors('link')" />
        <HtmlEditor v-model="edit.description" :label="t('manufacturers.field.description')" :hint="t('manufacturers.field.descriptionHint')" :disabled="readonly" :error-messages="fieldErrors('description')" />
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2" class="text-h6">{{ t('manufacturers.group.logo') }}</v-card-title>
      <v-card-text>
        <MediaField v-model="edit.logo" store="path" :album-id="LOGO_ALBUM" :initial="logoFiles" :label="t('manufacturers.field.logo')" :hint="t('manufacturers.field.logoHint')" :readonly="readonly" :error-messages="fieldErrors('logo')" />
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2" class="text-h6 text-wrap">{{ t('manufacturers.group.gpsr') }}</v-card-title>
      <v-card-text>
        <p class="mb-2">{{ t('manufacturers.gpsr.intro') }}</p>
        <v-alert v-if="data && !data.gpsrActive" type="info" variant="tonal" density="compact" class="mb-3">{{ t('manufacturers.gpsr.off') }}</v-alert>
        <v-alert :type="missing.length > 0 ? 'warning' : 'success'" variant="tonal" density="compact" class="mb-4">
          {{ missing.length > 0 ? t('manufacturers.gpsr.missing', { fields: missing.join(', ') }) : t('manufacturers.gpsr.complete') }}
        </v-alert>
        <v-row>
          <v-col cols="12" md="7">
            <v-text-field v-model="edit.gpsr.tradeName" :label="t('manufacturers.field.tradeName')" :hint="t('manufacturers.field.tradeNameHint')" persistent-hint :maxlength="LIMITS.text" class="mb-3" :error-messages="fieldErrors('gpsr.tradeName')" />
            <v-textarea v-model="edit.gpsr.address" :label="t('manufacturers.field.address')" :hint="t('manufacturers.field.addressHint')" persistent-hint rows="3" auto-grow :maxlength="LIMITS.address" class="mb-3" :error-messages="fieldErrors('gpsr.address')" />
            <v-text-field v-model="edit.gpsr.email" :label="t('manufacturers.field.email')" :hint="t('manufacturers.field.emailHint')" persistent-hint :maxlength="LIMITS.text" class="mb-3" :error-messages="fieldErrors('gpsr.email')" />
            <v-switch v-model="edit.gpsr.outsideEu" color="primary" :label="t('manufacturers.field.outsideEu')" :hint="t('manufacturers.field.outsideEuHint')" persistent-hint class="mb-3" :error-messages="fieldErrors('gpsr.outsideEu')" />
            <!-- also with stored details, because the shop shows them in any case -->
            <template v-if="edit.gpsr.outsideEu || legalPreview.responsible.length > 0">
              <v-text-field v-model="edit.gpsr.responsibleName" :label="t('manufacturers.field.responsibleName')" :maxlength="LIMITS.text" class="mb-1" :error-messages="fieldErrors('gpsr.responsibleName')" />
              <v-textarea v-model="edit.gpsr.responsibleAddress" :label="t('manufacturers.field.responsibleAddress')" rows="3" auto-grow :maxlength="LIMITS.address" class="mb-1" :error-messages="fieldErrors('gpsr.responsibleAddress')" />
              <v-text-field v-model="edit.gpsr.responsibleEmail" :label="t('manufacturers.field.responsibleEmail')" :maxlength="LIMITS.text" :error-messages="fieldErrors('gpsr.responsibleEmail')" />
            </template>
          </v-col>
          <v-col cols="12" md="5">
            <h3 class="text-subtitle-1 mb-2">{{ t('manufacturers.gpsr.preview') }}</h3>
            <v-sheet border rounded class="pa-4">
              <p v-if="legalPreview.manufacturer.length === 0 && legalPreview.responsible.length === 0">{{ t('manufacturers.gpsr.previewEmpty') }}</p>
              <template v-if="legalPreview.manufacturer.length > 0">
                <p class="font-weight-bold preview-line">{{ t('manufacturers.gpsr.previewManufacturer') }}</p>
                <p v-for="(line, index) in legalPreview.manufacturer" :key="index" class="preview-line">{{ line }}</p>
              </template>
              <template v-if="legalPreview.responsible.length > 0">
                <p class="font-weight-bold preview-line" :class="{ 'mt-3': legalPreview.manufacturer.length > 0 }">{{ t('manufacturers.gpsr.previewResponsible') }}</p>
                <p v-for="(line, index) in legalPreview.responsible" :key="index" class="preview-line">{{ line }}</p>
              </template>
            </v-sheet>
          </v-col>
        </v-row>
        <p class="text-body-2 mt-3">
          {{ t('manufacturers.gpsr.disclaimer') }}
          <router-link v-if="session.can('article', 'read')" :to="{ name: 'gpsr' }">{{ t('manufacturers.gpsr.overview') }}</router-link>
        </p>
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2" class="text-h6">{{ t('manufacturers.group.seo') }}</v-card-title>
      <v-card-text>
        <v-row>
          <v-col cols="12" md="7">
            <v-text-field v-model="edit.metaTitle" :label="t('manufacturers.field.metaTitle')" :hint="t('manufacturers.field.metaTitleHint')" persistent-hint counter :maxlength="LIMITS.metaTitle" class="mb-3" :error-messages="fieldErrors('metaTitle')" />
            <v-textarea v-model="edit.metaDescription" :label="t('manufacturers.field.metaDescription')" :hint="t('manufacturers.field.metaDescriptionHint')" persistent-hint counter rows="3" auto-grow :maxlength="LIMITS.metaDescription" class="mb-3" :error-messages="fieldErrors('metaDescription')" />
            <v-textarea v-model="edit.metaKeywords" :label="t('manufacturers.field.metaKeywords')" :hint="t('manufacturers.field.metaKeywordsHint')" persistent-hint rows="2" auto-grow :maxlength="LIMITS.metaKeywords" :error-messages="fieldErrors('metaKeywords')" />
          </v-col>
          <v-col cols="12" md="5">
            <h3 class="text-subtitle-1 mb-2">{{ t('manufacturers.seo.preview') }}</h3>
            <v-sheet border rounded class="pa-4">
              <p v-if="data?.shopPages[0]" class="text-body-2 text-medium-emphasis preview-line">{{ data.shopPages[0].url }}</p>
              <p class="text-subtitle-1 text-primary preview-line">{{ seoTitle || t('manufacturers.new') }}</p>
              <p class="text-body-2 preview-line">{{ seoDescription || t('manufacturers.seo.noDescription') }}</p>
            </v-sheet>
            <template v-if="data && data.shopPages.length > 0">
              <h3 class="text-subtitle-1 mt-4 mb-1">{{ t('manufacturers.seo.pages') }}</h3>
              <ul class="shop-pages">
                <li v-for="page in data.shopPages" :key="page.shopId">
                  {{ t('manufacturers.seo.pageLine', { shop: page.shop }) }}
                  <a :href="page.url" target="_blank" rel="noopener noreferrer">{{ t('manufacturers.openShop') }}<v-icon :icon="mdiOpenInNew" size="14" class="ms-1" aria-hidden="true" /><span class="d-sr-only">{{ t('manufacturers.newWindow') }}</span></a>
                </li>
              </ul>
            </template>
          </v-col>
        </v-row>
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2" class="text-h6">{{ t('manufacturers.group.attributes') }}</v-card-title>
      <v-card-text>
        <AttributeForm v-model="edit.attributes" table="s_articles_supplier_attributes" :exclude="GPSR_ATTRIBUTES" :errors="attributeErrors" :translation="translation" :readonly="readonly" @loaded="fieldsLoaded" />
      </v-card-text>
    </v-card>
  </v-form>
</template>

<style scoped>
.preview-line {
  margin-block: 0 0.25rem;
  white-space: pre-line;
  overflow-wrap: anywhere;
}
.shop-pages {
  padding-inline-start: 1.25rem;
}
</style>

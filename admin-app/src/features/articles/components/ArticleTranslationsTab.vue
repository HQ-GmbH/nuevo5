<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Translations of an article per shop (C3c10), as the translation windows of the Ext JS article module: name,
// descriptions, keywords, meta title, texts of the main variant, translatable free text fields, link and download
// names, image titles, the texts and free text fields of the other variants, and the names of the configurator groups
// and options (shared by all articles, ConfiguratorTranslations.vue). Each field shows the original below it. Saved
// through the translation component of the core; fields this card does not show stay in the stored translation.
import { computed, defineAsyncComponent, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { ListPage } from '../../../api/types/common';
import {
  META_FIELDS, TEXT_FIELDS, VARIANT_FIELDS, plainText, translationBody, translationState, variantAttributeState, variantState, variantsBody,
  type ArticleTranslation, type ArticleTranslationOverview, type TranslationEdit, type TranslationField, type TranslationFieldSpec,
  type VariantAttributeEdit, type VariantEdit, type VariantTranslation,
} from '../articleTranslations';
import { reportDirtyPart } from '../../../composables/useDirtyParts';
import { shopTitleOf } from '../../../composables/useShops';
import { useDiscardQuestion } from '../../../composables/useUnsavedChanges';
import { useSessionStore } from '../../../stores/session';
import ConfiguratorTranslations from './ConfiguratorTranslations.vue';
import { useTabSave } from './useTabSave';

const HtmlEditor = defineAsyncComponent(() => import('../../../components/HtmlEditor.vue'));
const VARIANT_LIMIT = 25;
const NAME_PARTS = ['links', 'downloads'] as const;

const props = defineProps<{ articleId: number; changed: string | null }>();
const emit = defineEmits<{ saved: [changed: string | null]; reload: [] }>();
const { t } = useI18n();
const session = useSessionStore();

const overview = ref<ArticleTranslationOverview | null>(null);
const shopId = ref<number | null>(null);
const pendingShop = ref<number | null>(null);
const data = ref<ArticleTranslation | null>(null);
const edit = ref<TranslationEdit>({ values: {}, attributes: {}, links: {}, downloads: {}, images: {} });
const loadError = ref<string | null>(null);
const loading = ref(false);

const variants = ref<VariantTranslation[]>([]);
const variantEdit = ref<VariantEdit>({});
const variantAttributeEdit = ref<VariantAttributeEdit>({});
const configuratorDirty = ref(false);
const variantTotal = ref(0);
const variantPage = ref(1);
// null after clearing the field
const variantSearch = ref<string | null>('');
const variantError = ref<string | null>(null);

const canSave = computed(() => (overview.value?.canSave ?? false) && (data.value?.canSave ?? false));
const shop = computed(() => overview.value?.shops.find((item) => item.id === shopId.value) ?? null);
const shopName = computed(() => (shop.value ? shopTitleOf(shop.value, true) : ''));
const shopItems = computed(() => (overview.value?.shops ?? []).map((item) => ({
  value: item.id,
  title: [
    shopTitleOf(item),
    item.translated ? `(${t('articleTranslations.translations.translated')})` : '',
    item.active ? '' : `(${t('articleTranslations.translations.inactiveShop')})`,
  ].filter((part) => part !== '').join(' '),
})));
const textFields = computed(() => TEXT_FIELDS.filter((field) => !field.configuratorOnly || overview.value?.configurator));
const body = computed(() => (data.value ? translationBody(edit.value, data.value) : {}));
const dirty = computed(() => Object.keys(body.value).length > 0);
const variantChanges = computed(() => variantsBody(variantEdit.value, variants.value, variantAttributeEdit.value));
const variantsDirty = computed(() => variantChanges.value.length > 0);
// Three parts with their own button: reloading after the conflict of one drops the input of the others
reportDirtyPart(() => dirty.value);
reportDirtyPart(() => variantsDirty.value);
reportDirtyPart(() => configuratorDirty.value);
const confirmVariants = useDiscardQuestion(() => variantsDirty.value);
const variantPages = computed(() => Math.max(1, Math.ceil(variantTotal.value / VARIANT_LIMIT)));

const { saving, conflict, message, save, fieldError, problemText } = useTabSave<ArticleTranslation>(
  () => `/articles/${props.articleId}/translations/${shopId.value}`,
  () => props.changed,
  (result) => {
    apply(result);
    void loadOverview(false);
  },
  (changed) => emit('saved', changed),
);

const variantSave = useTabSave<{ changed: string | null; saved: number }>(
  () => `/articles/${props.articleId}/translations/${shopId.value}/variants`,
  () => props.changed,
  () => void loadVariants(),
  (changed) => emit('saved', changed),
);

function apply(result: ArticleTranslation): void {
  data.value = result;
  edit.value = translationState(result);
}

async function loadOverview(selectFirst: boolean): Promise<void> {
  loadError.value = null;
  try {
    overview.value = await session.api().get<ArticleTranslationOverview>(`/articles/${props.articleId}/translations`);
    if (selectFirst && overview.value.shops.length > 0) {
      await selectShop(overview.value.shops[0]!.id);
    }
  } catch (error) {
    loadError.value = problemText(error);
  }
}

async function selectShop(id: number): Promise<void> {
  shopId.value = id;
  pendingShop.value = null;
  configuratorDirty.value = false;
  message.value = null;
  variantSave.message.value = null;
  loading.value = true;
  try {
    apply(await session.api().get<ArticleTranslation>(`/articles/${props.articleId}/translations/${id}`));
    if (variantPage.value !== 1) {
      // The watcher loads the variants of the first page
      variantPage.value = 1;
    } else if ((overview.value?.variants ?? 0) > 0) {
      await loadVariants();
    }
  } catch (error) {
    loadError.value = problemText(error);
  } finally {
    loading.value = false;
  }
}

function switchShop(): void {
  if (pendingShop.value !== null) {
    void selectShop(pendingShop.value);
  }
}

function requestShop(id: number | null): void {
  if (id === null || id === shopId.value) {
    return;
  }
  if (dirty.value || variantsDirty.value || configuratorDirty.value) {
    pendingShop.value = id;
    return;
  }
  void selectShop(id);
}

async function loadVariants(): Promise<void> {
  if (shopId.value === null) {
    return;
  }
  variantError.value = null;
  const query = new URLSearchParams({ limit: String(VARIANT_LIMIT), page: String(variantPage.value), sort: 'number' });
  const search = (variantSearch.value ?? '').trim();
  if (search !== '') {
    query.set('q', search.slice(0, 100));
  }
  try {
    const result = await session.api().get<ListPage<VariantTranslation>>(`/articles/${props.articleId}/translations/${shopId.value}/variants?${query}`);
    variants.value = result.data;
    variantEdit.value = variantState(result.data);
    variantAttributeEdit.value = variantAttributeState(result.data);
    variantTotal.value = result.meta.total;
  } catch (error) {
    variantError.value = problemText(error);
  }
}

function original(field: TranslationField | undefined, html = false): string {
  const text = html ? plainText(field?.original ?? null) : (field?.original ?? '');
  if (text.trim() === '') {
    return t('articleTranslations.translations.originalEmpty');
  }
  return t(html ? 'articleTranslations.translations.originalHtml' : 'articleTranslations.translations.original', { text });
}

function label(field: TranslationFieldSpec): string {
  return t(`articleTranslations.translations.field.${field.name}`);
}

function submit(force = false): void {
  void save(body.value, force);
}

/** Index of a link, download or image in the request body (only changed rows are sent), for field errors. */
function nameIndex(part: 'links' | 'downloads' | 'images', id: number): number {
  const rows = (body.value[part] ?? []) as { id: number }[];
  return rows.findIndex((row) => row.id === id);
}

/** Index of a variant in the request body, for the field errors of a 422 answer. */
function variantIndex(id: number): number {
  return variantChanges.value.findIndex((change) => change.id === id);
}

function submitVariants(force = false): void {
  void variantSave.save({ variants: variantChanges.value }, force);
}

function reset(): void {
  if (data.value) {
    apply(data.value);
  }
  variantEdit.value = variantState(variants.value);
  variantAttributeEdit.value = variantAttributeState(variants.value);
  message.value = null;
}

async function showVariantPage(page: number): Promise<void> {
  if (await confirmVariants()) {
    variantPage.value = page;
  }
}

watch(variantPage, () => void loadVariants());
let searchTimer: ReturnType<typeof setTimeout> | undefined;
let searched = '';
watch(variantSearch, () => {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(async () => {
    if ((variantSearch.value ?? '') === searched) {
      return;
    }
    if (!await confirmVariants()) {
      // the field shows what the table was searched for
      variantSearch.value = searched;
      return;
    }
    searched = variantSearch.value ?? '';
    if (variantPage.value !== 1) {
      // The watcher loads the variants of the first page
      variantPage.value = 1;
    } else {
      void loadVariants();
    }
  }, 300);
});

onMounted(() => loadOverview(true));
</script>

<template>
  <v-card class="mb-4">
    <v-card-title tag="h2">{{ t('articleTranslations.translations.title') }}</v-card-title>
    <v-card-text>
      <p class="text-body-2 mb-3">{{ t('articleTranslations.translations.intro') }}</p>
      <v-alert v-if="loadError" type="warning" variant="tonal" density="compact">{{ t('articleTabs.common.loadFailed') }} {{ loadError }}</v-alert>
      <template v-else-if="overview">
        <p v-if="overview.shops.length === 0" class="text-body-2">{{ t('articleTranslations.translations.noShops') }}</p>
        <template v-else>
          <v-select
            :model-value="shopId"
            :items="shopItems"
            :label="t('articleTranslations.translations.shop')"
            density="compact"
            class="shop mb-2"
            @update:model-value="requestShop"
          />
          <v-alert v-if="pendingShop !== null" type="warning" variant="tonal" density="compact" class="mb-3" role="alert">
            {{ t('articleTranslations.translations.unsavedShop') }}
            <div class="mt-2 d-flex ga-2">
              <v-btn size="small" variant="tonal" @click="switchShop">{{ t('articleTranslations.translations.discardAndSwitch') }}</v-btn>
              <v-btn size="small" variant="text" @click="pendingShop = null">{{ t('articleTranslations.translations.stay') }}</v-btn>
            </div>
          </v-alert>
          <p v-if="shop?.fallbackName" class="text-caption mb-3">{{ t('articleTranslations.translations.fallback', { name: shop.fallbackName }) }}</p>

          <v-progress-linear v-if="loading" indeterminate :aria-label="t('articleTranslations.translations.title')" class="mb-3" />
          <template v-else-if="data">
            <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="mb-3" role="status">{{ message.text }}</v-alert>
            <v-alert v-if="conflict" type="warning" variant="tonal" density="compact" class="mb-3">
              {{ t('articleTabs.common.conflict') }}
              <div class="mt-2 d-flex ga-2">
                <v-btn size="small" variant="tonal" @click="emit('reload')">{{ t('articleTabs.common.reload') }}</v-btn>
                <v-btn size="small" variant="tonal" @click="submit(true)">{{ t('articleTabs.common.overwrite') }}</v-btn>
              </div>
            </v-alert>

            <v-form :readonly="!canSave" @submit.prevent>
              <section class="mb-4">
                <h3 class="mb-2">{{ t('articleTranslations.translations.texts') }}</h3>
                <template v-for="field in textFields" :key="field.name">
                  <div v-if="field.type === 'html'" class="mb-4">
                    <HtmlEditor
                      v-model="edit.values[field.name]!"
                      :label="label(field)"
                      :hint="original(data.values[field.name], true)"
                      :maxlength="field.maxLength"
                      :disabled="!canSave"
                      :error-messages="fieldError(`values.${field.name}`, 'translations')"
                    />
                  </div>
                  <v-text-field
                    v-else
                    v-model="edit.values[field.name]"
                    :label="label(field)"
                    :hint="original(data.values[field.name])"
                    persistent-hint
                    :maxlength="field.maxLength"
                    class="mb-3"
                    :error-messages="fieldError(`values.${field.name}`, 'translations')"
                  />
                </template>
              </section>

              <section class="mb-4">
                <h3 class="mb-2">{{ t('articleTranslations.translations.meta') }}</h3>
                <template v-for="field in META_FIELDS" :key="field.name">
                  <v-text-field
                    v-if="field.type === 'text'"
                    v-model="edit.values[field.name]"
                    :label="label(field)"
                    :hint="original(data.values[field.name])"
                    persistent-hint
                    :maxlength="field.maxLength"
                    class="mb-3"
                    :error-messages="fieldError(`values.${field.name}`, 'translations')"
                  />
                  <v-textarea
                    v-else
                    v-model="edit.values[field.name]"
                    :label="label(field)"
                    :hint="original(data.values[field.name])"
                    persistent-hint
                    :maxlength="field.maxLength"
                    rows="2"
                    auto-grow
                    class="mb-3"
                    :error-messages="fieldError(`values.${field.name}`, 'translations')"
                  />
                </template>
              </section>

              <section v-if="overview.attributes.length > 0" class="mb-4">
                <h3 class="mb-2">{{ t('articleTranslations.translations.attributes') }}</h3>
                <template v-for="field in overview.attributes" :key="field.name">
                  <div v-if="field.type === 'html'" class="mb-4">
                    <HtmlEditor
                      v-model="edit.attributes[field.name]!"
                      :label="field.label"
                      :hint="original(data.attributes[field.name], true)"
                      :maxlength="field.maxLength"
                      :disabled="!canSave"
                      :error-messages="fieldError(`attributes.${field.name}`, 'translations')"
                    />
                  </div>
                  <v-textarea
                    v-else-if="field.type === 'textarea'"
                    v-model="edit.attributes[field.name]"
                    :label="field.label"
                    :hint="original(data.attributes[field.name])"
                    persistent-hint
                    :maxlength="field.maxLength"
                    rows="2"
                    auto-grow
                    class="mb-3"
                    :error-messages="fieldError(`attributes.${field.name}`, 'translations')"
                  />
                  <v-text-field
                    v-else
                    v-model="edit.attributes[field.name]"
                    :label="field.label"
                    :hint="original(data.attributes[field.name])"
                    persistent-hint
                    :maxlength="field.maxLength"
                    class="mb-3"
                    :error-messages="fieldError(`attributes.${field.name}`, 'translations')"
                  />
                </template>
              </section>

              <section v-for="part in NAME_PARTS" v-show="data[part].length > 0" :key="part" class="mb-4">
                <h3 class="mb-2">{{ t(`articleTranslations.translations.${part}`) }}</h3>
                <v-text-field
                  v-for="row in data[part]"
                  :key="row.id"
                  v-model="edit[part][row.id]"
                  :label="row.original"
                  :hint="original({ original: row.original, value: row.value })"
                  persistent-hint
                  maxlength="255"
                  class="mb-3"
                  :error-messages="fieldError(`${part}.${nameIndex(part, row.id)}.value`, 'translations')"
                />
              </section>

              <section v-if="data.images.length > 0" class="mb-4">
                <h3 class="mb-2">{{ t('articleTranslations.translations.images') }}</h3>
                <v-text-field
                  v-for="image in data.images"
                  :key="image.id"
                  v-model="edit.images[image.id]"
                  :label="t(image.main ? 'articleTranslations.translations.imageMain' : 'articleTranslations.translations.image', { file: image.file })"
                  :hint="original({ original: image.original, value: image.value })"
                  persistent-hint
                  maxlength="255"
                  class="mb-3"
                  :error-messages="fieldError(`images.${nameIndex('images', image.id)}.value`, 'translations')"
                />
              </section>
            </v-form>

            <div v-if="canSave" class="d-flex ga-2 mt-2 mb-4 align-center">
              <v-btn color="primary" :loading="saving" :disabled="!dirty" @click="submit()">{{ t('articleTabs.common.save') }}</v-btn>
              <v-btn variant="text" :disabled="(!dirty && !variantsDirty) || saving" @click="reset">{{ t('articleTabs.common.reset') }}</v-btn>
              <span v-if="dirty" class="text-caption">{{ t('articleTabs.common.unsaved') }}</span>
            </div>
            <p v-else class="text-caption mt-2 mb-4">{{ t('articleTabs.common.readOnly') }}</p>

            <section v-if="overview.variants > 0">
              <h3>{{ t('articleTranslations.translations.variants') }}</h3>
              <p class="text-body-2 mb-2">{{ t('articleTranslations.translations.variantsIntro') }}</p>
              <v-text-field v-model="variantSearch" :label="t('articleTranslations.translations.variantsSearch')" density="compact" clearable class="search mb-2" maxlength="100" />
              <v-alert v-if="variantError" type="warning" variant="tonal" density="compact" class="mb-2">{{ t('articleTabs.common.loadFailed') }} {{ variantError }}</v-alert>
              <v-alert v-if="variantSave.message.value" :type="variantSave.message.value.type" variant="tonal" density="compact" class="mb-2" role="status">
                {{ variantSave.message.value.type === 'success' ? t('articleTranslations.translations.variantsSaved') : variantSave.message.value.text }}
              </v-alert>
              <v-alert v-if="variantSave.conflict.value" type="warning" variant="tonal" density="compact" class="mb-2">
                {{ t('articleTabs.common.conflict') }}
                <div class="mt-2 d-flex ga-2">
                  <v-btn size="small" variant="tonal" @click="emit('reload')">{{ t('articleTabs.common.reload') }}</v-btn>
                  <v-btn size="small" variant="tonal" @click="submitVariants(true)">{{ t('articleTabs.common.overwrite') }}</v-btn>
                </div>
              </v-alert>
              <v-table density="compact">
                <caption class="d-sr-only">{{ t('articleTranslations.translations.variantsTable', { shop: shopName }) }}</caption>
                <thead>
                  <tr>
                    <th scope="col">{{ t('articleTranslations.translations.number') }}</th>
                    <th v-for="name in VARIANT_FIELDS" :key="name" scope="col">{{ t(`articleTranslations.translations.variantField.${name}`) }}</th>
                    <th v-for="field in overview.attributes" :key="`attribute-${field.name}`" scope="col">{{ field.label }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="row in variants" :key="row.id">
                    <th scope="row" class="font-weight-regular">
                      {{ row.number }}
                      <div v-if="row.optionText" class="text-caption">{{ row.optionText }}</div>
                    </th>
                    <td v-for="name in VARIANT_FIELDS" :key="name">
                      <v-text-field
                        v-model="variantEdit[row.id]![name]"
                        :readonly="!canSave"
                        :aria-label="`${t(`articleTranslations.translations.variantField.${name}`)} ${row.number}`"
                        :hint="original(row.fields[name])"
                        persistent-hint
                        density="compact"
                        maxlength="255"
                        :error-messages="variantSave.fieldError(`variants.${variantIndex(row.id)}.values.${name}`, 'translations')"
                      />
                    </td>
                    <td v-for="field in overview.attributes" :key="`attribute-${field.name}`">
                      <v-text-field
                        v-if="field.type === 'text'"
                        v-model="variantAttributeEdit[row.id]![field.name]"
                        :readonly="!canSave"
                        :aria-label="`${field.label} ${row.number}`"
                        :hint="original(row.attributes[field.name])"
                        persistent-hint
                        density="compact"
                        :maxlength="field.maxLength"
                        :error-messages="variantSave.fieldError(`variants.${variantIndex(row.id)}.attributes.${field.name}`, 'translations')"
                      />
                      <v-textarea
                        v-else
                        v-model="variantAttributeEdit[row.id]![field.name]"
                        :readonly="!canSave"
                        :aria-label="`${field.label} ${row.number}`"
                        :hint="original(row.attributes[field.name], field.type === 'html')"
                        persistent-hint
                        density="compact"
                        rows="1"
                        auto-grow
                        :maxlength="field.maxLength"
                        :error-messages="variantSave.fieldError(`variants.${variantIndex(row.id)}.attributes.${field.name}`, 'translations')"
                      />
                    </td>
                  </tr>
                </tbody>
              </v-table>
              <v-pagination v-if="variantPages > 1" :model-value="variantPage" :length="variantPages" density="compact" class="mt-2" @update:model-value="showVariantPage" />
              <div v-if="canSave" class="d-flex ga-2 mt-2 align-center">
                <v-btn color="primary" :loading="variantSave.saving.value" :disabled="!variantsDirty" @click="submitVariants()">{{ t('articleTranslations.translations.saveVariants') }}</v-btn>
                <span v-if="variantsDirty" class="text-caption">{{ t('articleTabs.common.unsaved') }}</span>
              </div>
            </section>

            <ConfiguratorTranslations
              v-if="overview.configurator && shopId !== null"
              :article-id="articleId"
              :shop-id="shopId"
              :changed="changed"
              :shop-name="shopName"
              :can-save="overview.canSave"
              class="mt-6"
              @saved="(value) => emit('saved', value)"
              @reload="emit('reload')"
              @dirty="(value) => (configuratorDirty = value)"
            />
          </template>
        </template>
      </template>
      <v-progress-linear v-else indeterminate :aria-label="t('articleTranslations.translations.title')" />
    </v-card-text>
  </v-card>
</template>

<style scoped>
.shop {
  max-width: 420px;
}
.search {
  max-width: 360px;
}
</style>

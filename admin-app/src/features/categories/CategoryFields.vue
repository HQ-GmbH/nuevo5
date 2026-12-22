<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Fields of a category in groups, each with an explanation. Texts: i18n.ts.
import { computed, defineAsyncComponent } from 'vue';
import { useI18n } from 'vue-i18n';
import type { Category, CategoryFormOptions } from '../../api/types/categories';
import type { AttributeField, FieldValue } from '../../api/types/common';
import AttributeForm from '../../components/AttributeForm.vue';
import EntityField from '../../components/EntityField.vue';
import MediaField from '../../components/MediaField.vue';
import ShopSelect from '../../components/ShopSelect.vue';
import TranslationButton from '../../components/TranslationButton.vue';
import { type CategoryForm, DESCRIPTION_LENGTH, ROOT, shownLayout, TITLE_LENGTH } from './categories';

const HtmlEditor = defineAsyncComponent(() => import('../../components/HtmlEditor.vue'));

const props = defineProps<{
  /** null: a new category */
  category: Category | null;
  options: CategoryFormOptions;
  readonly: boolean;
  errorsOf: (field: string) => string[];
  attributeErrors: Record<string, string>;
}>();
const form = defineModel<CategoryForm>({ required: true });
const attributes = defineModel<Record<string, FieldValue>>('attributes', { required: true });
const parentId = defineModel<number | null>('parentId', { required: true });
const emit = defineEmits<{ attributesLoaded: [fields: AttributeField[]] }>();
const { t, te } = useI18n();

const main = computed(() => (props.category === null ? parentId.value === null : props.category.parentId === ROOT));
const layouts = computed(() => {
  const known = props.options.boxLayouts.map((value) => ({ value, title: t(`categories.layout.${value}`) }));
  const stored = form.value.productBoxLayout;

  return stored === '' || known.some((item) => item.value === stored) ? known : [...known, { value: stored, title: stored }];
});
const templates = computed(() => props.options.templates.map((item) => ({ value: item.file, title: item.name === item.file ? item.file : `${item.name} (${item.file})` })));
/** As in the classic module: main categories have no template of their own, and with only one there is nothing to choose. */
const showTemplate = computed(() => form.value.template !== '' || (!main.value && props.options.templates.length > 1));
const unknownTemplate = computed(() => form.value.template !== '' && !props.options.templates.some((item) => item.file === form.value.template));
const targets = computed(() => [
  { value: '', title: t('categories.target.same') },
  { value: '_blank', title: t('categories.target.blank') },
  { value: '_parent', title: t('categories.target.parent') },
  ...(['', '_blank', '_parent'].includes(form.value.externalTarget) ? [] : [{ value: form.value.externalTarget, title: form.value.externalTarget }]),
]);
const groups = computed(() => props.options.customerGroups.map((group) => ({ value: group.id, title: `${group.name} (${group.key})` })));

/** Label with the hint how long the text is, for the two fields search engines cut off */
function length(text: string, max: number): string {
  return t(text.length > max ? 'categories.tooLongForSearch' : 'categories.lengthOf', { count: text.length, max });
}

function help(field: string): string {
  return te(`categories.help.${field}`) ? t(`categories.help.${field}`) : '';
}
const id = computed(() => props.category?.id ?? null);
/** A cleared field gives null; the form keeps texts as "" */
function clean(field: 'template' | 'external', value: unknown): void {
  form.value[field] = typeof value === 'string' ? value : '';
}
</script>

<template>
  <v-card variant="outlined" class="mb-4">
    <v-card-title tag="h2" class="text-wrap">{{ t('categories.group.general') }}</v-card-title>
    <v-card-text>
      <EntityField v-if="!category" v-model="parentId" type="category" :label="t('categories.field.parent')" :hint="help('parent')" :error-messages="errorsOf('parentId')" class="mb-3" />
      <div class="field-row">
        <v-text-field v-model="form.name" :label="`${t('categories.field.name')} *`" :hint="help('name')" persistent-hint maxlength="255" :readonly="readonly" :error-messages="errorsOf('name')" />
        <TranslationButton v-if="category" type="category" :record-id="id" field="name" :label="t('categories.field.name')" />
      </div>
      <v-switch v-model="form.active" color="primary" :label="t('categories.field.active')" :hint="help('active')" persistent-hint :disabled="readonly" class="mt-2" />
      <v-switch v-model="form.hideTop" color="primary" :label="t('categories.field.hideTop')" :hint="help('hideTop')" persistent-hint :disabled="readonly" class="mt-2" />
      <v-switch v-model="form.blog" color="primary" :label="t('categories.field.blog')" :hint="help('blog')" persistent-hint :disabled="readonly" class="mt-2" />
      <ShopSelect v-if="form.blog || form.shopIds.length > 0" v-model="form.shopIds" multiple :label="t('categories.field.shops')" :hint="help('shops')" :readonly="readonly" :error-messages="errorsOf('shopIds')" class="mt-4" />
    </v-card-text>
  </v-card>

  <v-card variant="outlined" class="mb-4">
    <v-card-title tag="h2" class="text-wrap">{{ t('categories.group.content') }}</v-card-title>
    <v-card-text>
      <p class="text-body-2 text-medium-emphasis mb-4">{{ t('categories.groupHelp.content') }}</p>
      <MediaField v-model="form.mediaId" accept="image" :label="t('categories.field.image')" :hint="help('image')" :readonly="readonly" :error-messages="errorsOf('mediaId')" class="mb-4" />
      <div class="field-row mt-4">
        <v-text-field v-model="form.cmsHeadline" :label="t('categories.field.cmsHeadline')" :hint="help('cmsHeadline')" persistent-hint maxlength="255" :readonly="readonly" :error-messages="errorsOf('cmsHeadline')" />
        <TranslationButton v-if="category" type="category" :record-id="id" field="cmsHeadline" :label="t('categories.field.cmsHeadline')" />
      </div>
      <div class="mt-4">
        <HtmlEditor v-model="form.cmsText" :label="t('categories.field.cmsText')" :hint="help('cmsText')" :disabled="readonly" :error-messages="errorsOf('cmsText')" />
      </div>
    </v-card-text>
  </v-card>

  <v-card variant="outlined" class="mb-4">
    <v-card-title tag="h2" class="text-wrap">{{ t('categories.group.seo') }}</v-card-title>
    <v-card-text>
      <p class="text-body-2 text-medium-emphasis mb-4">{{ t('categories.groupHelp.seo') }}</p>
      <div class="field-row">
        <v-text-field v-model="form.metaTitle" :label="t('categories.field.metaTitle')" :hint="`${help('metaTitle')} ${length(form.metaTitle, TITLE_LENGTH)}`" persistent-hint maxlength="255" :readonly="readonly" :error-messages="errorsOf('metaTitle')" />
        <TranslationButton v-if="category" type="category" :record-id="id" field="metaTitle" :label="t('categories.field.metaTitle')" />
      </div>
      <div class="field-row mt-4">
        <v-textarea v-model="form.metaDescription" :label="t('categories.field.metaDescription')" :hint="`${help('metaDescription')} ${length(form.metaDescription, DESCRIPTION_LENGTH)}`" persistent-hint rows="3" auto-grow :readonly="readonly" :error-messages="errorsOf('metaDescription')" />
        <TranslationButton v-if="category" type="category" :record-id="id" field="metaDescription" :label="t('categories.field.metaDescription')" />
      </div>
      <v-text-field v-model="form.metaKeywords" :label="t('categories.field.metaKeywords')" :hint="help('metaKeywords')" persistent-hint :readonly="readonly" :error-messages="errorsOf('metaKeywords')" class="mt-4" />
    </v-card-text>
  </v-card>

  <v-card variant="outlined" class="mb-4">
    <v-card-title tag="h2" class="text-wrap">{{ t('categories.group.display') }}</v-card-title>
    <v-card-text>
      <EntityField v-if="!form.blog || form.streamId !== null" v-model="form.streamId" type="product-stream" :label="t('categories.field.stream')" :hint="help('stream')" :readonly="readonly" :error-messages="errorsOf('streamId')" class="mb-4" />
      <v-alert v-if="form.streamId !== null && category && category.articleCount > 0" type="info" color="primary" variant="tonal" density="compact" class="mb-4">{{ t('categories.streamHides', { count: category.articleCount }) }}</v-alert>
      <v-select :model-value="shownLayout(form)" :items="layouts" :label="t('categories.field.layout')" :hint="t(`categories.${main ? 'layoutMain' : 'layoutHelp'}`)" persistent-hint :readonly="readonly" :error-messages="errorsOf('productBoxLayout')" @update:model-value="(value: string) => { form.productBoxLayout = value; }" />
      <template v-if="showTemplate">
        <v-combobox :model-value="form.template" :items="templates" :return-object="false" :label="t('categories.field.template')" :hint="t(unknownTemplate ? 'categories.templateUnknown' : 'categories.help.template')" persistent-hint clearable :readonly="readonly" :error-messages="errorsOf('template')" class="mt-4" @update:model-value="(value: unknown) => clean('template', value)" />
        <v-alert v-if="category?.emotions.some((item) => item.limited)" type="info" color="primary" variant="tonal" density="compact" class="mt-2">{{ t('categories.templateStream') }}</v-alert>
      </template>
    </v-card-text>
  </v-card>

  <v-card variant="outlined" class="mb-4">
    <v-card-title tag="h2" class="text-wrap">{{ t('categories.group.link') }}</v-card-title>
    <v-card-text>
      <v-text-field v-model="form.external" type="url" :label="t('categories.field.external')" :hint="help('external')" persistent-hint placeholder="https://" maxlength="255" :readonly="readonly" :error-messages="errorsOf('external')" />
      <v-select v-if="form.external !== '' || form.externalTarget !== ''" v-model="form.externalTarget" :items="targets" :label="t('categories.field.externalTarget')" :readonly="readonly" :error-messages="errorsOf('externalTarget')" class="mt-4" />
    </v-card-text>
  </v-card>

  <v-card variant="outlined" class="mb-4">
    <v-card-title tag="h2" class="text-wrap">{{ t('categories.group.visibility') }}</v-card-title>
    <v-card-text>
      <v-select v-model="form.blockedCustomerGroupIds" :items="groups" multiple chips closable-chips :label="t('categories.field.blockedGroups')" :hint="help('blockedGroups')" persistent-hint :readonly="readonly" :error-messages="errorsOf('blockedCustomerGroupIds')" />
    </v-card-text>
  </v-card>

  <v-card variant="outlined" class="mb-4">
    <v-card-title tag="h2" class="text-wrap">{{ t('categories.group.attributes') }}</v-card-title>
    <v-card-text>
      <AttributeForm v-model="attributes" table="s_categories_attributes" :errors="attributeErrors" :readonly="readonly" :translation="category ? { type: 'category', recordId: category.id } : undefined" @loaded="(list) => emit('attributesLoaded', list)" />
    </v-card-text>
  </v-card>
</template>

<style scoped>
.field-row {
  display: flex;
  align-items: flex-start;
  gap: 4px;
}
.field-row > :first-child {
  flex: 1 1 auto;
}
</style>

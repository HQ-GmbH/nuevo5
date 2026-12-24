<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One blog article: content with preview, publication, pictures, assigned articles, search engines, free text fields and
// comments (docs/backend/blog.md). Only what someone changed is sent.
import { mdiContentCopy, mdiDeleteOutline, mdiOpenInNew } from '@mdi/js';
import { computed, defineAsyncComponent, inject, ref, shallowRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { BlogArticle, BlogFormOptions } from '../../api/types/blog';
import type { AttributeField, Medium } from '../../api/types/common';
import AttributeForm from '../../components/AttributeForm.vue';
import EntityField from '../../components/EntityField.vue';
import MediaField from '../../components/MediaField.vue';
import MediaPreview from '../../components/MediaPreview.vue';
import PageHeader from '../../components/PageHeader.vue';
import SandboxPreview from '../../components/SandboxPreview.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import ShopSelect from '../../components/ShopSelect.vue';
import TranslationButton from '../../components/TranslationButton.vue';
import { useDelete } from '../../composables/useDelete';
import { problemKey, useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import type { AdminConfig } from '../../config';
import { formatDateTime } from '../../format';
import { attributeFields, initialValues } from '../../forms';
import { mediaSrc, resolveMedia } from '../../media';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';
import { cut, mediaPaths, previewHtml } from '../shop-pages/shopPages';
import { blogBody, type BlogBody, type BlogEdit, blogState, blogStatus, cleanTags, copyTitle, escapeHtml, LIMITS, previewOf } from './blog';
import BlogComments from './BlogComments.vue';

const HtmlEditor = defineAsyncComponent(() => import('../../components/HtmlEditor.vue'));

const TABLE = 's_blog_attributes';
/** Album "Blog" of the media manager, where the picker starts */
const ALBUM = -11;

const props = defineProps<{ id?: string }>();
const { t, te } = useI18n();
const route = useRoute();
const router = useRouter();
const session = useSessionStore();
const noteMissing = useMissingRecord();
const config = inject<AdminConfig | null>('config', null);

const data = ref<BlogArticle | null>(null);
const edit = ref<BlogEdit>(blogState(null));
const stored = ref<BlogEdit>(blogState(null));
const options = shallowRef<BlogFormOptions>({ categories: [], authors: [], templates: [], metaDescriptionLength: LIMITS.metaDescription });
const loading = ref(false);
const loadError = ref<string | null>(null);
const removed = ref(false);

const isNew = computed(() => props.id === undefined);
const readonly = computed(() => !session.can('blog', isNew.value ? 'create' : 'update'));
const body = computed(() => blogBody(stored.value, edit.value));
const dirty = computed(() => Object.keys(body.value).length > 0);
const translation = computed(() => ({ type: 'blog-article', recordId: data.value?.id ?? 0 }));

const categories = computed(() => {
  const items = options.value.categories.filter((item) => item.blog).map((item) => ({ value: item.id, title: item.active ? item.path : `${item.path} (${t('blog.status.inactive')})` }));
  const { categoryId } = edit.value;

  // a stored category that is no blog category any more, or that was deleted
  return categoryId === null || items.some((item) => item.value === categoryId) ? items : [...items, { value: categoryId, title: data.value?.category ?? t('blog.categoryMissing') }];
});
const authors = computed(() => options.value.authors.map((author) => ({ value: author.id, title: author.name })));
const templates = computed(() => {
  const items = options.value.templates.map((template) => ({ value: template.id, title: template.name }));
  const { template } = edit.value;

  return items.some((item) => item.value === template) ? items : [...items, { value: template, title: template || t('blog.templateDefault') }];
});

// Pictures: exactly one is the preview

const media = shallowRef(new Map<number, Medium>());
function learn(items: readonly Medium[]): void {
  media.value = new Map([...media.value, ...items.map((item) => [item.mediaId, item] as const)]);
}
const pictures = computed(() => edit.value.mediaIds.map((id) => ({ id, medium: media.value.get(id) ?? null })));
watch(() => edit.value.mediaIds, (ids) => {
  edit.value.previewMediaId = previewOf(ids, edit.value.previewMediaId);
});

// Preview

const showPreview = ref(false);
const sources = shallowRef<ReadonlyMap<string, string>>(new Map());
const preview = computed(() => [
  `<h1>${escapeHtml(edit.value.title ?? '')}</h1>`,
  edit.value.date ? `<p><small>${escapeHtml(formatDateTime(`${edit.value.date} ${edit.value.time || '00:00'}`))}</small></p>` : '',
  previewHtml(edit.value.description ?? '', sources.value),
].join(''));
watch([showPreview, () => mediaPaths(edit.value.description ?? '').join('\n')], async ([shown, joined]) => {
  const paths = joined === '' ? [] : joined.split('\n').filter((path) => !sources.value.has(path));
  if (!shown || paths.length === 0 || config === null) {
    return;
  }
  const found = new Map(sources.value);
  let files: Awaited<ReturnType<typeof resolveMedia>> | null = null;
  try {
    files = await resolveMedia(session.api(), paths, 'path');
  } catch {
    // without the right for media: the stored path is right for files on this server
  }
  for (const path of paths) {
    const source = mediaSrc(config.baseUrl, files?.get(path)?.path ?? path);
    if (source !== null) {
      found.set(path, new URL(source, window.location.origin).href);
    }
  }
  sources.value = found;
});

const seoTitle = computed(() => cut(edit.value.metaTitle || edit.value.title || '', 60));
const seoDescription = computed(() => cut(edit.value.metaDescription ?? '', options.value.metaDescriptionLength));

const tagText = ref('');
const tags = computed({
  get: () => edit.value.tags,
  set: (value: string[]) => {
    edit.value.tags = cleanTags(value);
  },
});
/** A comma ends a tag, as in the classic module; also for pasted lists. */
function typeTag(text: string | null): void {
  tagText.value = text ?? '';
  if (tagText.value.includes(',')) {
    const parts = tagText.value.split(',');
    const rest = parts.pop() ?? '';
    edit.value.tags = cleanTags([...edit.value.tags, ...parts]);
    tagText.value = rest.trimStart();
  }
}
/** Text left in the input counts when the user goes on. */
function finishTag(): void {
  if (tagText.value.trim() !== '') {
    edit.value.tags = cleanTags([...edit.value.tags, tagText.value]);
  }
  tagText.value = '';
}

// Saving

function apply(answer: BlogArticle): void {
  data.value = answer;
  edit.value = blogState(answer);
  stored.value = blogState(answer);
  learn(answer.media);
}

const { saving, conflict, errors, message, save, fieldErrors, clear } = useSave<BlogBody, BlogArticle>({
  get method() {
    return isNew.value ? 'post' as const : 'put' as const;
  },
  path: () => (isNew.value ? '/blog/articles' : `/blog/articles/${props.id}`),
  changed: () => data.value?.changed ?? null,
  done: (answer) => {
    const created = isNew.value;
    apply(answer);
    if (created) {
      void router.replace({ name: 'blog-article', params: { id: String(answer.id) } });
    }
  },
});
/** What a new article has before anyone typed something: category and defaults of the free text fields */
const untouched = ref('{}');
useUnsavedChanges(() => dirty.value && !removed.value && !(isNew.value && JSON.stringify(body.value) === untouched.value));

const attributeErrors = computed(() => Object.fromEntries(errors.value.filter((error) => error.field.startsWith('attributes.')).map((error) => [error.field.slice('attributes.'.length), error.code])));

function fieldTexts(field: string): string[] {
  const own = errors.value.find((error) => error.field === field);
  const key = own ? `blog.error.${field}_${own.code}` : '';

  return own && te(key) ? [t(key)] : fieldErrors(field);
}

async function submit(force = false): Promise<void> {
  finishTag();
  await save(body.value, force);
}

/** Defaults of the free text fields for a new article */
function fieldsLoaded(fields: AttributeField[]): void {
  if (isNew.value && data.value === null) {
    const typed = JSON.stringify(body.value) !== untouched.value;
    edit.value.attributes = { ...initialValues(attributeFields(fields, {})), ...edit.value.attributes };
    if (!typed) {
      untouched.value = JSON.stringify(body.value);
    }
  }
}

async function load(): Promise<void> {
  const { id } = props;
  loadError.value = null;
  clear();
  data.value = null;
  edit.value = blogState(null);
  stored.value = blogState(null);
  loading.value = true;
  try {
    const [choices, article] = await Promise.all([
      session.api().get<BlogFormOptions>('/blog/form-options'),
      id === undefined ? Promise.resolve(null) : session.api().get<BlogArticle>(`/blog/articles/${id}`),
    ]);
    if (id !== props.id) {
      return;
    }
    options.value = choices;
    if (article === null) {
      // From the list: the category chosen there; if there is only one, nobody has to choose
      const blogs = choices.categories.filter((category) => category.blog);
      const wanted = Number(route.query.category);
      edit.value.categoryId = blogs.find((category) => category.id === wanted)?.id ?? (blogs.length === 1 ? blogs[0]!.id : null);
      untouched.value = JSON.stringify(body.value);
    } else {
      apply(article);
    }
  } catch (error) {
    noteMissing(error);
    if (!(error instanceof ApiError)) {
      throw error;
    }
    if (id === props.id) {
      loadError.value = t(problemKey(error.problem));
    }
  } finally {
    // another article may be loading by now
    if (id === props.id) {
      loading.value = false;
    }
  }
}
// After creating, the address changes to the new article, which is there already
watch(() => props.id, (id) => {
  if (id === undefined || data.value?.id !== Number(id)) {
    void load();
  }
}, { immediate: true });

/** Comments are saved at once; the form stays as it is. */
async function commentsChanged(): Promise<void> {
  const id = data.value?.id;
  try {
    const answer = await session.api().get<BlogArticle>(`/blog/articles/${id}`);
    if (data.value?.id === answer.id) {
      data.value = { ...data.value, comments: answer.comments, pendingComments: answer.pendingComments };
    }
  } catch {
    // only the numbers in the title of the card
  }
}

const copying = ref(false);
async function duplicate(): Promise<void> {
  if (data.value === null || copying.value) {
    return;
  }
  copying.value = true;
  loadError.value = null;
  try {
    const copy = await session.api().post<BlogArticle>(`/blog/articles/${data.value.id}/duplicate`, { title: copyTitle(t('blog.copyOf', { title: data.value.title })) });
    await router.push({ name: 'blog-article', params: { id: String(copy.id) } });
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    loadError.value = t(problemKey(error.problem));
  } finally {
    copying.value = false;
  }
}

const { remove, busy, error: deleteError } = useDelete({
  type: 'blog-article',
  path: (id) => `/blog/articles/${id}`,
  text: () => [t('blog.delete.text'), data.value && data.value.comments > 0 ? t('blog.delete.comments', data.value.comments) : ''].join(' ').trim(),
  done: () => {
    removed.value = true;
    void router.push({ name: 'blog' });
  },
});
</script>

<template>
  <PageHeader :title="isNew ? t('blog.new') : (data?.title ?? t('blog.title'))">
    <template #actions>
      <v-btn variant="text" :to="{ name: 'blog' }">{{ t('blog.back') }}</v-btn>
      <v-btn v-if="data && session.can('blog', 'create')" variant="text" :prepend-icon="mdiContentCopy" :loading="copying" :disabled="dirty || tagText !== ''" @click="duplicate">{{ t('blog.duplicate') }}</v-btn>
      <TranslationButton v-if="session.can('blog', 'read')" type="blog-article" :record-id="data?.id ?? null" />
      <v-btn v-if="data && session.can('blog', 'delete')" variant="text" color="error" :prepend-icon="mdiDeleteOutline" :loading="busy" @click="remove(data.id, data.title)">{{ t('blog.delete.action') }}</v-btn>
      <v-btn v-if="!readonly" color="primary" variant="flat" :loading="saving" :disabled="(!dirty && tagText === '') || loading || (data === null && !isNew)" @click="submit()">{{ t('blog.save') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-if="loadError" type="warning" variant="tonal" class="mb-4" role="alert">{{ loadError }}</v-alert>
  <v-alert v-if="deleteError" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ deleteError }}</v-alert>
  <SaveMessages :message="message" :conflict="conflict" @reload="load" @force="submit(true)" />
  <v-progress-linear v-if="loading" indeterminate :aria-label="t('blog.title')" />

  <v-form v-if="data || (isNew && !loading && !loadError)" :readonly="readonly" @submit.prevent>
    <v-alert v-if="readonly" type="info" variant="tonal" density="compact" class="mb-4">{{ t('blog.readOnly') }}</v-alert>
    <v-alert v-if="isNew && categories.length === 0" type="warning" variant="tonal" class="mb-4">
      {{ t('blog.noCategories') }}
      <router-link v-if="session.can('category', 'read')" :to="{ name: 'categories' }">{{ t('blog.toCategories') }}</router-link>
    </v-alert>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('blog.section.content') }}</v-card-title>
      <v-card-text>
        <v-text-field v-model="edit.title" :label="t('blog.field.title')" :hint="t('blog.field.titleHint')" persistent-hint required aria-required="true" :maxlength="LIMITS.title" class="mb-3" :error-messages="fieldTexts('title')" />
        <v-textarea v-model="edit.shortDescription" :label="t('blog.field.shortDescription')" :hint="t('blog.field.shortDescriptionHint')" persistent-hint required aria-required="true" rows="3" auto-grow :maxlength="LIMITS.shortDescription" class="mb-4" :error-messages="fieldTexts('shortDescription')" />
        <HtmlEditor v-model="edit.description" :label="t('blog.field.description')" :hint="t('blog.field.descriptionHint')" :disabled="readonly" :error-messages="fieldTexts('description')" />
        <v-btn variant="tonal" size="small" class="mt-3" :aria-expanded="showPreview" @click="showPreview = !showPreview">{{ t(showPreview ? 'blog.preview.hide' : 'blog.preview.show') }}</v-btn>
        <div v-if="showPreview" class="mt-3">
          <p class="text-body-2 mb-2">{{ t('blog.preview.hint') }}</p>
          <SandboxPreview :html="preview" :title="t('blog.preview.title')" />
        </div>
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2" class="d-flex flex-wrap align-center ga-2">
        {{ t('blog.section.publish') }}
        <v-chip v-if="data" size="small" variant="tonal" label>{{ t(`blog.status.${blogStatus(data)}`) }}</v-chip>
      </v-card-title>
      <v-card-text>
        <v-switch v-model="edit.active" color="primary" :label="t('blog.field.active')" :hint="t('blog.field.activeHint')" persistent-hint class="mb-4" :readonly="readonly" :error-messages="fieldTexts('active')" />
        <fieldset class="date-fields mb-3">
          <legend class="font-weight-medium mb-1">{{ t('blog.field.displayDate') }}</legend>
          <v-row dense>
            <v-col cols="12" sm="4"><v-text-field v-model="edit.date" type="date" :label="t('blog.field.date')" required aria-required="true" hide-details="auto" :error-messages="fieldTexts('displayDate')" /></v-col>
            <v-col cols="12" sm="3"><v-text-field v-model="edit.time" type="time" :label="t('blog.field.time')" required aria-required="true" hide-details="auto" /></v-col>
          </v-row>
          <p class="text-caption text-medium-emphasis mt-1 mb-0">{{ t('blog.field.displayDateHint') }}</p>
        </fieldset>
        <v-alert v-if="data?.planned" type="info" variant="tonal" density="compact" class="mb-3">{{ t('blog.plannedHint', { date: formatDateTime(data.displayDate) }) }}</v-alert>
        <v-autocomplete v-model="edit.categoryId" :items="categories" :label="t('blog.field.category')" :hint="t('blog.field.categoryHint')" persistent-hint required aria-required="true" class="mb-3" :error-messages="fieldTexts('categoryId')" />
        <v-alert v-if="data && !data.categoryActive && edit.categoryId === data.categoryId" type="warning" variant="tonal" density="compact" class="mb-3">{{ t('blog.categoryInactive') }}</v-alert>
        <ShopSelect v-model="edit.shopIds" multiple :label="t('blog.field.shops')" :hint="t(edit.shopIds.length === 0 ? 'blog.field.shopsHintAll' : 'blog.field.shopsHint')" :readonly="readonly" class="mb-3" :error-messages="fieldTexts('shopIds')" />
        <v-autocomplete v-model="edit.authorId" :items="authors" :label="t('blog.field.author')" :hint="t('blog.field.authorHint')" persistent-hint :clearable="!readonly" class="mb-3" :error-messages="fieldTexts('authorId')" />
        <v-combobox
          v-model="tags"
          :search="tagText"
          :label="t('blog.field.tags')"
          :hint="t('blog.field.tagsHint')"
          persistent-hint
          multiple
          chips
          :closable-chips="!readonly"
          hide-no-data
          class="mb-3"
          :error-messages="fieldTexts('tags')"
          @update:search="typeTag"
          @blur="finishTag"
        />
        <v-select v-if="templates.length > 1" v-model="edit.template" :items="templates" :label="t('blog.field.template')" :hint="t('blog.field.templateHint')" persistent-hint :error-messages="fieldTexts('template')" />
        <template v-if="data && data.addresses.length > 0">
          <h3 class="mt-4 mb-1">{{ t('blog.addresses') }}</h3>
          <ul class="plain-list">
            <li v-for="address in data.addresses" :key="address.shopId">
              <a :href="address.url" target="_blank" rel="noopener noreferrer">{{ t('blog.open', { shop: address.shop }) }}<v-icon :icon="mdiOpenInNew" size="14" class="ms-1" aria-hidden="true" /><span class="d-sr-only">{{ t('blog.newWindow') }}</span></a>
            </li>
          </ul>
        </template>
        <p v-if="data" class="text-body-2 text-medium-emphasis mt-3 mb-0">{{ t('blog.viewed', data.views) }}</p>
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('blog.section.pictures') }}</v-card-title>
      <v-card-text>
        <MediaField v-model="edit.mediaIds" multiple :album-id="ALBUM" :max-items="200" :label="t('blog.field.pictures')" :hint="t('blog.field.picturesHint')" :initial="data?.media" :readonly="readonly" :error-messages="fieldTexts('mediaIds')" @picked="learn" />
        <v-radio-group v-if="pictures.length > 1" v-model="edit.previewMediaId" :label="t('blog.field.preview')" :hint="t('blog.field.previewHint')" persistent-hint class="mt-4" :readonly="readonly" :error-messages="fieldTexts('previewMediaId')">
          <v-radio v-for="(picture, index) in pictures" :key="picture.id" :value="picture.id" class="mb-1">
            <template #label>
              <MediaPreview v-if="picture.medium" :medium="picture.medium" :size="40" class="me-3" />
              <span class="picture-name">{{ picture.medium?.name ?? t('blog.picture', { n: index + 1 }) }}</span>
            </template>
          </v-radio>
        </v-radio-group>
        <p v-else-if="pictures.length === 1" class="text-body-2 text-medium-emphasis mt-2 mb-0">{{ t('blog.onlyPicture') }}</p>
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('blog.section.articles') }}</v-card-title>
      <v-card-text>
        <p class="mb-3">{{ t('blog.articlesText') }}</p>
        <EntityField v-model="edit.articleIds" type="article" multiple :max-items="200" :label="t('blog.field.articles')" :readonly="readonly" :error-messages="fieldTexts('articleIds')" />
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('blog.section.seo') }}</v-card-title>
      <v-card-text>
        <v-row>
          <v-col cols="12" md="7">
            <v-text-field v-model="edit.metaTitle" :label="t('blog.field.metaTitle')" :hint="t('blog.field.metaTitleHint')" persistent-hint counter :maxlength="LIMITS.metaTitle" class="mb-3" :error-messages="fieldTexts('metaTitle')" />
            <v-textarea v-model="edit.metaDescription" :label="t('blog.field.metaDescription')" :hint="t('blog.field.metaDescriptionHint', { max: options.metaDescriptionLength })" persistent-hint :counter="options.metaDescriptionLength" rows="3" auto-grow :maxlength="LIMITS.metaDescription" class="mb-3" :error-messages="fieldTexts('metaDescription')" />
            <v-textarea v-model="edit.metaKeywords" :label="t('blog.field.metaKeywords')" :hint="t('blog.field.metaKeywordsHint')" persistent-hint rows="2" auto-grow :maxlength="LIMITS.metaKeywords" :error-messages="fieldTexts('metaKeywords')" />
          </v-col>
          <v-col cols="12" md="5">
            <h3 class="mb-2">{{ t('blog.seo.preview') }}</h3>
            <v-sheet border rounded class="pa-4">
              <p v-if="data?.addresses[0]" class="text-body-2 text-medium-emphasis preview-line">{{ data.addresses[0].url }}</p>
              <p class="text-primary preview-line">{{ seoTitle || t('blog.new') }}</p>
              <p class="text-body-2 preview-line">{{ seoDescription || t('blog.seo.noDescription') }}</p>
            </v-sheet>
            <p class="text-caption text-medium-emphasis mt-2">{{ t('blog.seo.hint') }}</p>
          </v-col>
        </v-row>
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('blog.section.attributes') }}</v-card-title>
      <v-card-text>
        <AttributeForm v-model="edit.attributes" :table="TABLE" :errors="attributeErrors" :translation="translation" :readonly="readonly" @loaded="fieldsLoaded" />
      </v-card-text>
    </v-card>
  </v-form>

  <v-card v-if="data" tag="section" class="mb-4">
    <v-card-title tag="h2">{{ t('blog.section.comments') }}</v-card-title>
    <v-card-text>
      <p class="mb-3">{{ data.comments === 0 ? t('blog.comments.none') : t('blog.comments.count', { total: data.comments, open: data.pendingComments }) }}</p>
      <BlogComments v-if="session.can('blog', 'comments')" :key="data.id" :blog-id="data.id" @changed="commentsChanged" />
      <p v-else class="text-medium-emphasis mb-0">{{ t('blog.comments.forbidden') }}</p>
    </v-card-text>
  </v-card>
</template>

<style scoped>
.date-fields {
  border: 0;
  padding: 0;
}
.plain-list {
  padding-inline-start: 1.25rem;
}
.picture-name {
  overflow-wrap: anywhere;
}
.preview-line {
  margin-block: 0 0.25rem;
  overflow-wrap: anywhere;
}
</style>

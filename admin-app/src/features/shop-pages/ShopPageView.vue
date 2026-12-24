<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One shop page: content with preview, place in the menus, link, search engines, free text fields and what only few
// shops need (docs/backend/shop-pages.md). The content is only sent if someone changed it.
import { mdiContentCopy, mdiDeleteOutline, mdiOpenInNew } from '@mdi/js';
import { computed, defineAsyncComponent, inject, ref, shallowRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { AttributeField, Usage, UsagePreview } from '../../api/types/common';
import type { ShopPage, ShopPageTree } from '../../api/types/shop-pages';
import AttributeForm from '../../components/AttributeForm.vue';
import PageHeader from '../../components/PageHeader.vue';
import SandboxPreview from '../../components/SandboxPreview.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import ShopSelect from '../../components/ShopSelect.vue';
import TranslationButton from '../../components/TranslationButton.vue';
import { useConfirm } from '../../composables/confirm';
import { useDelete } from '../../composables/useDelete';
import { problemKey, useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import type { AdminConfig } from '../../config';
import { attributeFields, initialValues } from '../../forms';
import { mediaSrc, resolveMedia } from '../../media';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';
import { realUsages } from '../../usages';
import {
  cut, embedCode, groupState, groupsWithoutParent, LIMITS, mediaPaths, pageBody, type PageBody, type PageEdit, pageState, possibleParents, previewHtml,
} from './shopPages';

const HtmlEditor = defineAsyncComponent(() => import('../../components/HtmlEditor.vue'));

const TABLE = 's_cms_static_attributes';
const TARGETS = ['', '_blank', '_parent', '_self'];

const props = defineProps<{ id?: string }>();
const { t, te } = useI18n();
const route = useRoute();
const router = useRouter();
const session = useSessionStore();
const noteMissing = useMissingRecord();
const ask = useConfirm();
const config = inject<AdminConfig | null>('config', null);

const data = ref<ShopPage | null>(null);
const edit = ref<PageEdit>(pageState(null));
const stored = ref<PageEdit>(pageState(null));
const tree = shallowRef<ShopPageTree>({ groups: [], pages: [] });
const usages = ref<Usage[]>([]);
const loading = ref(false);
const loadError = ref<string | null>(null);
const removed = ref(false);

const isNew = computed(() => props.id === undefined);
const readonly = computed(() => !session.can('site', isNew.value ? 'createSite' : 'updateSite'));
const body = computed(() => pageBody(stored.value, edit.value));
const dirty = computed(() => Object.keys(body.value).length > 0);
const translation = computed(() => ({ type: 'shop-page', recordId: data.value?.id ?? 0 }));

// Place in the menus

const groups = computed(() => tree.value.groups);
const parents = computed(() => [
  { value: null, title: t('shopPages.noParent') },
  ...possibleParents(tree.value.pages, data.value?.id ?? null).map(({ page, depth }) => ({ value: page.id, title: `${'– '.repeat(depth)}${page.name}` })),
]);
const parent = computed(() => tree.value.pages.find((page) => page.id === edit.value.parentId) ?? null);
const lostIn = computed(() => groupsWithoutParent(groups.value, edit.value.groupIds, parent.value).map((group) => group.name).join(', '));

/** A new subpage stands where its parent stands, as long as no group was chosen. */
function parentChosen(): void {
  if (parent.value !== null && edit.value.groupIds.length === 0) {
    edit.value.groupIds = [...parent.value.groupIds];
  }
}

// Link instead of content

const ownTarget = ref(false);
const targetChoice = computed({
  get: () => (ownTarget.value || !TARGETS.includes(edit.value.target ?? '') ? 'own' : edit.value.target ?? ''),
  set: (value: string) => {
    ownTarget.value = value === 'own';
    edit.value.target = value === 'own' ? '' : value;
  },
});
const targets = computed(() => [
  ...TARGETS.filter((value) => value !== '_self' || stored.value.target === '_self').map((value) => ({ value, title: t(`shopPages.target.${value === '' ? 'same' : value.slice(1)}`) })),
  { value: 'own', title: t('shopPages.target.own') },
]);

// Preview

const showPreview = ref(false);
const sources = shallowRef<ReadonlyMap<string, string>>(new Map());
const preview = computed(() => previewHtml(edit.value.html, sources.value));
watch([showPreview, () => mediaPaths(edit.value.html).join('\n')], async ([shown, joined]) => {
  const paths = joined === '' ? [] : joined.split('\n').filter((path) => !sources.value.has(path));
  if (!shown || paths.length === 0 || config === null) {
    return;
  }
  const found = new Map(sources.value);
  let media: Awaited<ReturnType<typeof resolveMedia>> | null = null;
  try {
    media = await resolveMedia(session.api(), paths, 'path');
  } catch {
    // without the right for media: the stored path is right for files on this server
  }
  for (const path of paths) {
    const source = mediaSrc(config.baseUrl, media?.get(path)?.path ?? path);
    if (source !== null) {
      found.set(path, new URL(source, window.location.origin).href);
    }
  }
  sources.value = found;
});

const seoTitle = computed(() => cut(edit.value.pageTitle || edit.value.name || '', 60));
const seoDescription = computed(() => cut(edit.value.metaDescription ?? '', 155));

// What only few shops need; open if a field in there has an error

const showExpert = ref(false);
const expert = computed(() => showExpert.value || errors.value.some((error) => error.field === 'position' || error.field.startsWith('templates')));

const copied = ref(false);
const code = computed(() => (data.value ? embedCode(data.value.id, data.value.name) : ''));
async function copyCode(): Promise<void> {
  await navigator.clipboard.writeText(code.value).then(() => { copied.value = true; }, () => undefined);
}

// Saving

function apply(answer: ShopPage): void {
  data.value = answer;
  edit.value = pageState(answer);
  stored.value = pageState(answer);
  ownTarget.value = false;
  copied.value = false;
}

const { saving, conflict, errors, message, save, fieldErrors, clear } = useSave<PageBody, ShopPage>({
  get method() {
    return isNew.value ? 'post' as const : 'put' as const;
  },
  path: () => (isNew.value ? '/shop-pages' : `/shop-pages/${props.id}`),
  changed: () => data.value?.changed ?? null,
  done: (answer) => {
    const created = isNew.value;
    apply(answer);
    void loadUsages(answer.id);
    if (created) {
      void router.replace({ name: 'shop-page', params: { id: String(answer.id) } });
    }
  },
});
/** What a new page has before anyone typed something: group, parent page and defaults of the free text fields */
const untouched = ref('{}');
useUnsavedChanges(() => dirty.value && !removed.value && !(isNew.value && JSON.stringify(body.value) === untouched.value));

const attributeErrors = computed(() => Object.fromEntries(errors.value.filter((error) => error.field.startsWith('attributes.')).map((error) => [error.field.slice('attributes.'.length), error.code])));

function fieldTexts(field: string): string[] {
  const own = errors.value.find((error) => error.field === field);
  const key = own ? `shopPages.error.${field.replace(/^templates\.\d\./, 'template_')}_${own.code}` : '';

  return own && te(key) ? [t(key)] : fieldErrors(field);
}

/** Links in legal texts must not lead nowhere by accident, and subpages leave the menus together with their parent. */
async function submit(force = false): Promise<void> {
  const children = data.value?.children.map((child) => child.name) ?? [];
  if (body.value.active === false && (usages.value.length > 0 || children.length > 0) && !(await ask({
    title: t('shopPages.deactivate.title', { name: stored.value.name }),
    text: [
      t('shopPages.deactivate.text'),
      ...(usages.value.length > 0 ? [t('shopPages.deactivate.links')] : []),
      ...(children.length > 0 ? [t('shopPages.deactivate.children', { names: children.join(', ') })] : []),
    ].join(' '),
    confirmLabel: t('shopPages.deactivate.confirm'),
    usages: usages.value,
  }))) {
    return;
  }
  await save(body.value, force);
}

/** Defaults of the free text fields for a new page */
function fieldsLoaded(fields: AttributeField[]): void {
  if (isNew.value && data.value === null) {
    const typed = JSON.stringify(body.value) !== untouched.value;
    edit.value.attributes = { ...initialValues(attributeFields(fields, {})), ...edit.value.attributes };
    if (!typed) {
      untouched.value = JSON.stringify(body.value);
    }
  }
}

async function loadUsages(id: number): Promise<void> {
  try {
    const answer = await session.api().get<UsagePreview>(`/usages/shop-page?${new URLSearchParams({ 'ids[]': String(id) })}`);
    if (data.value?.id === id) {
      usages.value = realUsages(answer.data.find((item) => item.id === id)?.usages ?? []);
    }
  } catch {
    // only a hint: deleting checks again on the server
  }
}

/** New page from the button of a group or page: ?group=1&parent=3 */
function takeQuery(): void {
  const parentId = Number(route.query.parent);
  const groupId = Number(route.query.group);
  const above = tree.value.pages.find((page) => page.id === parentId);
  if (above) {
    edit.value.parentId = above.id;
    edit.value.groupIds = [...above.groupIds];
  } else if (tree.value.groups.some((group) => group.id === groupId)) {
    edit.value.groupIds = [groupId];
  }
}

async function load(): Promise<void> {
  const { id } = props;
  loadError.value = null;
  clear();
  data.value = null;
  usages.value = [];
  edit.value = pageState(null);
  stored.value = pageState(null);
  loading.value = true;
  try {
    const [answer, page] = await Promise.all([
      session.api().get<ShopPageTree>('/shop-pages/tree'),
      id === undefined ? Promise.resolve(null) : session.api().get<ShopPage>(`/shop-pages/${id}`),
    ]);
    if (id !== props.id) {
      return;
    }
    tree.value = answer;
    if (page === null) {
      takeQuery();
      untouched.value = JSON.stringify(body.value);
    } else {
      apply(page);
      void loadUsages(page.id);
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
// After creating, the address changes to the new page, which is there already
watch(() => props.id, (id) => {
  if (id === undefined || data.value?.id !== Number(id)) {
    void load();
  }
}, { immediate: true });

const { remove, busy, error: deleteError } = useDelete({
  type: 'shop-page',
  path: (id) => `/shop-pages/${id}`,
  text: () => {
    const children = data.value?.children.map((child) => child.name) ?? [];

    return children.length > 0 ? t('shopPages.delete.children', { names: children.join(', ') }) : t('shopPages.delete.text');
  },
  done: () => {
    removed.value = true;
    void router.push({ name: 'shop-pages' });
  },
});
</script>

<template>
  <PageHeader :title="isNew ? t('shopPages.new') : (data?.name ?? t('shopPages.title'))">
    <template #actions>
      <v-btn variant="text" :to="{ name: 'shop-pages' }">{{ t('shopPages.back') }}</v-btn>
      <v-btn v-if="data && session.can('site', 'createSite')" variant="text" :to="{ name: 'shop-page-new', query: { parent: data.id } }">{{ t('shopPages.createChild') }}</v-btn>
      <TranslationButton v-if="session.can('site', 'read')" type="shop-page" :record-id="data?.id ?? null" />
      <v-btn v-if="data && session.can('site', 'deleteSite')" variant="text" color="error" :prepend-icon="mdiDeleteOutline" :loading="busy" @click="remove(data.id, data.name)">{{ t('shopPages.delete.action') }}</v-btn>
      <v-btn v-if="!readonly" color="primary" variant="flat" :loading="saving" :disabled="!dirty || loading || loadError !== null" @click="submit()">{{ t('shopPages.save') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-if="loadError" type="warning" variant="tonal" class="mb-4" role="alert">{{ loadError }}</v-alert>
  <v-alert v-if="deleteError" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ deleteError }}</v-alert>
  <SaveMessages :message="message" :conflict="conflict" @reload="load" @force="submit(true)" />
  <v-progress-linear v-if="loading" indeterminate :aria-label="t('shopPages.title')" />

  <v-form v-if="data || (isNew && !loading && !loadError)" :readonly="readonly" @submit.prevent>
    <v-alert v-if="readonly" type="info" variant="tonal" density="compact" class="mb-4">{{ t('shopPages.readOnly') }}</v-alert>
    <v-alert v-if="usages.length > 0" type="info" variant="tonal" class="mb-4">
      <p class="mb-1">{{ t('shopPages.used.text') }}</p>
      <ul class="page-list">
        <li v-for="usage in usages" :key="usage.type">
          {{ t('usage.count', { type: usage.label ?? (te(`usage.type.${usage.type}`) ? t(`usage.type.${usage.type}`) : usage.type), count: usage.count }) }}<template v-if="usage.examples.length > 0"> ({{ usage.examples.map((example) => example.label).join(', ') }})</template>
        </li>
      </ul>
    </v-alert>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('shopPages.section.content') }}</v-card-title>
      <v-card-text>
        <v-text-field v-model="edit.name" :label="t('shopPages.field.name')" :hint="t('shopPages.field.nameHint')" persistent-hint required aria-required="true" :maxlength="LIMITS.name" class="mb-3" :error-messages="fieldTexts('name')" />
        <v-switch v-model="edit.active" color="primary" :label="t('shopPages.field.active')" :hint="t('shopPages.field.activeHint')" persistent-hint class="mb-4" :error-messages="fieldTexts('active')" />
        <v-alert v-if="edit.link" type="info" variant="tonal" density="compact" class="mb-3">{{ t('shopPages.contentUnused') }}</v-alert>
        <HtmlEditor v-model="edit.html" :label="t('shopPages.field.html')" :hint="t('shopPages.field.htmlHint')" :disabled="readonly" :error-messages="fieldTexts('html')" />
        <v-btn variant="tonal" size="small" class="mt-3" :aria-expanded="showPreview" @click="showPreview = !showPreview">{{ t(showPreview ? 'shopPages.preview.hide' : 'shopPages.preview.show') }}</v-btn>
        <div v-if="showPreview" class="mt-3">
          <p class="text-body-2 mb-2">{{ t('shopPages.preview.hint') }}</p>
          <SandboxPreview :html="`<h1>${cut(edit.name ?? '', 255).replace(/&/g, '&amp;').replace(/</g, '&lt;')}</h1>${preview}`" :title="t('shopPages.preview.title')" />
        </div>
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('shopPages.section.place') }}</v-card-title>
      <v-card-text>
        <fieldset class="group-choice mb-4">
          <legend class="font-weight-medium">{{ t('shopPages.field.groups') }}</legend>
          <p class="text-body-2 text-medium-emphasis mb-1">{{ t('shopPages.field.groupsHint') }}</p>
          <div v-for="group in groups" :key="group.id" class="group-choice__item">
            <v-checkbox v-model="edit.groupIds" :value="group.id" :label="group.name" density="compact" hide-details :readonly="readonly" />
            <span class="text-body-2 text-medium-emphasis group-choice__hint">{{ group.protected ? t('shopPages.group.draft') : groupState(group, groups) === 'shown' ? '' : t(`shopPages.group.${groupState(group, groups)}`) }}</span>
          </div>
          <p v-for="text in fieldTexts('groupIds')" :key="text" class="text-error text-body-2 mt-1 mb-0" role="alert">{{ text }}</p>
        </fieldset>
        <v-autocomplete v-model="edit.parentId" :items="parents" :label="t('shopPages.field.parent')" :hint="t('shopPages.field.parentHint')" persistent-hint class="mb-3" :error-messages="fieldTexts('parentId')" @update:model-value="parentChosen" />
        <v-alert v-if="lostIn" type="warning" variant="tonal" density="compact" class="mb-3" role="status">{{ t('shopPages.lostIn', { parent: parent?.name ?? '', groups: lostIn }) }}</v-alert>
        <ShopSelect v-model="edit.shopIds" multiple :label="t('shopPages.field.shops')" :hint="t(edit.shopIds.length === 0 ? 'shopPages.field.shopsHintAll' : 'shopPages.field.shopsHint')" :readonly="readonly" :error-messages="fieldTexts('shopIds')" />
        <template v-if="data && data.children.length > 0">
          <h3 class="mt-4">{{ t('shopPages.children') }}</h3>
          <ul class="page-list">
            <li v-for="child in data.children" :key="child.id"><router-link :to="{ name: 'shop-page', params: { id: String(child.id) } }">{{ child.name }}</router-link></li>
          </ul>
        </template>
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('shopPages.section.link') }}</v-card-title>
      <v-card-text>
        <p class="mb-3">{{ t('shopPages.linkIntro') }}</p>
        <v-text-field v-model="edit.link" :label="t('shopPages.field.link')" :hint="t('shopPages.field.linkHint')" persistent-hint :maxlength="LIMITS.link" class="mb-3" :error-messages="fieldTexts('link')" />
        <template v-if="edit.link || edit.target">
          <v-select v-model="targetChoice" :items="targets" :label="t('shopPages.field.target')" class="mb-1" :error-messages="targetChoice === 'own' ? [] : fieldTexts('target')" />
          <v-text-field v-if="targetChoice === 'own'" v-model="edit.target" :label="t('shopPages.field.targetName')" :hint="t('shopPages.field.targetNameHint')" persistent-hint :maxlength="LIMITS.target" :error-messages="fieldTexts('target')" />
        </template>
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('shopPages.section.seo') }}</v-card-title>
      <v-card-text>
        <v-row>
          <v-col cols="12" md="7">
            <v-text-field v-model="edit.pageTitle" :label="t('shopPages.field.pageTitle')" :hint="t('shopPages.field.pageTitleHint')" persistent-hint counter :maxlength="LIMITS.pageTitle" class="mb-3" :error-messages="fieldTexts('pageTitle')" />
            <v-textarea v-model="edit.metaDescription" :label="t('shopPages.field.metaDescription')" :hint="t('shopPages.field.metaDescriptionHint')" persistent-hint counter rows="3" auto-grow :maxlength="LIMITS.metaDescription" class="mb-3" :error-messages="fieldTexts('metaDescription')" />
            <v-textarea v-model="edit.metaKeywords" :label="t('shopPages.field.metaKeywords')" :hint="t('shopPages.field.metaKeywordsHint')" persistent-hint rows="2" auto-grow :maxlength="LIMITS.metaKeywords" :error-messages="fieldTexts('metaKeywords')" />
          </v-col>
          <v-col cols="12" md="5">
            <h3 class="mb-2">{{ t('shopPages.seo.preview') }}</h3>
            <v-sheet border rounded class="pa-4">
              <p v-if="data?.addresses[0]" class="text-body-2 text-medium-emphasis preview-line">{{ data.addresses[0].url }}</p>
              <p class="text-primary preview-line">{{ seoTitle || t('shopPages.new') }}</p>
              <p class="text-body-2 preview-line">{{ seoDescription || t('shopPages.seo.noDescription') }}</p>
            </v-sheet>
            <template v-if="data && data.addresses.length > 0">
              <h3 class="mt-4 mb-1">{{ t('shopPages.seo.addresses') }}</h3>
              <ul class="page-list">
                <li v-for="address in data.addresses" :key="address.shopId">
                  <a :href="address.url" target="_blank" rel="noopener noreferrer">{{ t('shopPages.seo.open', { shop: address.shop }) }}<v-icon :icon="mdiOpenInNew" size="14" class="ms-1" aria-hidden="true" /><span class="d-sr-only">{{ t('shopPages.newWindow') }}</span></a>
                </li>
              </ul>
            </template>
          </v-col>
        </v-row>
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('shopPages.section.attributes') }}</v-card-title>
      <v-card-text>
        <AttributeForm v-model="edit.attributes" :table="TABLE" :errors="attributeErrors" :translation="translation" :readonly="readonly" @loaded="fieldsLoaded" />
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2" class="d-flex flex-wrap align-center ga-2">
        {{ t('shopPages.section.expert') }}
        <v-btn variant="text" size="small" :aria-expanded="expert" @click="showExpert = !expert">{{ t(expert ? 'shopPages.expert.hide' : 'shopPages.expert.show') }}</v-btn>
      </v-card-title>
      <v-card-text>
        <p class="mb-3">{{ t('shopPages.expert.text') }}</p>
        <div v-if="expert">
          <v-text-field v-model.number="edit.position" type="number" min="0" max="1000000" :label="t('shopPages.field.position')" :hint="t('shopPages.field.positionHint')" persistent-hint class="mb-4 position-input" :error-messages="fieldTexts('position')" />
          <template v-if="data">
            <h3 class="mb-1">{{ t('shopPages.embed.title') }}</h3>
            <p class="mb-2">{{ t('shopPages.embed.text') }}</p>
            <div class="d-flex align-center ga-2 mb-4">
              <code class="embed-code">{{ code }}</code>
              <v-btn size="small" variant="tonal" :prepend-icon="mdiContentCopy" @click="copyCode">{{ t(copied ? 'shopPages.embed.copied' : 'shopPages.embed.copy') }}</v-btn>
            </div>
          </template>
          <h3 class="mb-1">{{ t('shopPages.templates.title') }}</h3>
          <p class="mb-3">{{ t('shopPages.templates.text') }}</p>
          <v-row v-for="(pair, index) in edit.templates" :key="index" dense>
            <v-col cols="12" sm="5"><v-text-field v-model="pair.variable" :label="t('shopPages.templates.variable', { n: index + 1 })" :maxlength="LIMITS.template" :error-messages="fieldTexts(`templates.${index}.variable`)" /></v-col>
            <v-col cols="12" sm="7"><v-text-field v-model="pair.path" :label="t('shopPages.templates.path', { n: index + 1 })" placeholder="frontend/custom/example.tpl" :maxlength="LIMITS.template" :error-messages="fieldTexts(`templates.${index}.path`)" /></v-col>
          </v-row>
        </div>
      </v-card-text>
    </v-card>
  </v-form>
</template>

<style scoped>
.page-list {
  padding-inline-start: 1.25rem;
}
.group-choice {
  border: 0;
  padding: 0;
}
.group-choice__item {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  column-gap: 12px;
}
.group-choice__item :deep(.v-checkbox) {
  flex: none;
}
.group-choice__hint {
  flex: 1 1 240px;
}
.position-input {
  max-width: 320px;
}
.embed-code {
  overflow-wrap: anywhere;
}
.preview-line {
  margin-block: 0 0.25rem;
  overflow-wrap: anywhere;
}
</style>

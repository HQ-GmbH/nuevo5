<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Page of a category: master data and the tabs other modules (categoryTabs.ts) and plugins (extensions/) add. Also creates
// a category, with "?parent=42" below that one. Texts: i18n.ts.
import { computed, defineAsyncComponent, ref, shallowRef, useId, watch, type Component } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { mdiDotsVertical, mdiOpenInNew } from '@mdi/js';
import { ApiError } from '../../api/client';
import type { Category, CategoryFormOptions } from '../../api/types/categories';
import type { AttributeField, FieldValue } from '../../api/types/common';
import PageHeader from '../../components/PageHeader.vue';
import RunProgress from '../../components/RunProgress.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import TranslationButton from '../../components/TranslationButton.vue';
import { useConfirm } from '../../composables/confirm';
import { useDelete } from '../../composables/useDelete';
import { problemKey, useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { useExtensionActions } from '../../extensions/actions';
import ExtensionActionItems from '../../extensions/ExtensionActionItems.vue';
import ExtensionActionMessage from '../../extensions/ExtensionActionMessage.vue';
import ExtensionPart from '../../extensions/ExtensionPart.vue';
import { useRecordRefresh } from '../../extensions/recordParts';
import { actionsFor, tabsFor } from '../../extensions/registry';
import { attributeFields, changedValues, initialValues } from '../../forms';
import { loadModuleMessages } from '../../i18n';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';
import DuplicateCategory from '../category-articles/DuplicateCategory.vue';
import { categoryChanges, categoryForm, type CategoryForm, pathText, ROOT } from './categories';
import CategoryFields from './CategoryFields.vue';
import CategoryOverview from './CategoryOverview.vue';
import { CATEGORY_TABS, type RegisteredCategoryTab } from './categoryTabs';
import { useClassicCategories } from './classicCategories';

const props = defineProps<{ id?: string }>();
const { t } = useI18n();
const route = useRoute();
const router = useRouter();
const session = useSessionStore();
const noteMissing = useMissingRecord();
const ask = useConfirm();
const { classicTo } = useClassicCategories();

const category = shallowRef<Category | null>(null);
const options = shallowRef<CategoryFormOptions | null>(null);
const form = ref<CategoryForm>(categoryForm(null));
const saved = ref<CategoryForm>(categoryForm(null));
const parentId = ref<number | null>(null);
const fields = shallowRef<AttributeField[]>([]);
const attributes = ref<Record<string, FieldValue>>({});
const loading = ref(false);
const loadError = ref<string | null>(null);
const tab = ref('master');
const tabId = useId();
const duplicate = ref<{ open: (id: number) => Promise<void> } | null>(null);

const creating = computed(() => props.id === undefined);
const readonly = computed(() => !session.can('category', creating.value ? 'create' : 'update'));
const storedAttributes = computed(() => attributeFields(fields.value, category.value === null ? defaults(fields.value) : category.value.attributes));
const attributeChanges = computed(() => changedValues(storedAttributes.value, attributes.value));
const changes = computed(() => categoryChanges(form.value, saved.value));
const dirty = computed(() => !readonly.value && (Object.keys(changes.value).length > 0 || Object.keys(attributeChanges.value).length > 0));
/** Tabs with unsaved input; vue-router ignores the guards of a tab that is not shown, so the page asks for all */
const dirtyTabs = ref<Record<string, boolean>>({});
useUnsavedChanges(() => dirty.value || Object.values(dirtyTabs.value).includes(true));
watch(() => category.value?.id, () => {
  dirtyTabs.value = {};
});

const title = computed(() => (creating.value ? t('categories.newTitle') : category.value?.name ?? t('categories.title')));
const subtitle = computed(() => {
  if (category.value === null) {
    return undefined;
  }
  const path = pathText(category.value);

  return path === '' ? t('categories.systemId', { id: category.value.id }) : `${path} · ${t('categories.systemId', { id: category.value.id })}`;
});

function defaults(list: readonly AttributeField[]): Record<string, FieldValue> {
  return Object.fromEntries(list.map((field) => [field.name, (field as { defaultValue?: FieldValue }).defaultValue ?? null]));
}

function fillAttributes(): void {
  attributes.value = initialValues(storedAttributes.value);
}

function show(answer: Category): void {
  category.value = answer;
  saved.value = categoryForm(answer);
  form.value = categoryForm(answer);
  fillAttributes();
}

/** The free text fields come with their own request (AttributeForm.vue), maybe after the category. */
function attributesLoaded(list: AttributeField[]): void {
  fields.value = list;
  fillAttributes();
}

/** Counts the loads: a slow answer for the category left in the meantime must not fill the form of the current one */
let turn = 0;
async function load(): Promise<void> {
  const current = ++turn;
  loading.value = true;
  loadError.value = null;
  clear();
  creation.clear();
  try {
    options.value ??= await session.api().get<CategoryFormOptions>('/categories/form-options');
    if (current !== turn) {
      return;
    }
    if (creating.value) {
      const wanted = Number(route.query.parent);
      parentId.value = Number.isInteger(wanted) && wanted > ROOT ? wanted : null;
      category.value = null;
      saved.value = categoryForm(null);
      form.value = categoryForm(null);
      fillAttributes();
    } else {
      const answer = await session.api().get<Category>(`/categories/${props.id}`);
      if (current === turn) {
        show(answer);
      }
    }
  } catch (error) {
    noteMissing(error);
    if (!(error instanceof ApiError)) {
      throw error;
    }
    if (current !== turn) {
      return;
    }
    loadError.value = t(error.status === 404 ? 'categories.notFound' : error.status === 403 ? 'categories.forbidden' : problemKey(error.problem));
  } finally {
    if (current === turn) {
      loading.value = false;
    }
  }
}

const { save, saving, message, conflict, errors, fieldErrors, clear } = useSave<object, Category>({
  path: () => `/categories/${props.id}`,
  changed: () => category.value?.changed ?? null,
  done: show,
});
const creation = useSave<object, Category>({
  method: 'post',
  path: () => '/categories',
  changed: () => null,
  done: (answer) => {
    show(answer);
    void router.replace({ name: 'category', params: { id: answer.id } });
  },
});
const messages = computed(() => message.value ?? creation.message.value);
const busy = computed(() => saving.value || creation.saving.value);
const allErrors = computed(() => (creating.value ? creation.errors.value : errors.value));
const attributeErrors = computed(() => Object.fromEntries(
  allErrors.value.filter(({ field }) => field.startsWith('attributes.')).map(({ field, code }) => [field.slice('attributes.'.length), code]),
));
const errorsOf = (field: string): string[] => (creating.value ? creation.fieldErrors(field) : fieldErrors(field));

function body(): object {
  return { ...changes.value, ...(Object.keys(attributeChanges.value).length > 0 ? { attributes: attributeChanges.value } : {}) };
}

/** The first subcategory takes over the articles of its parent: asks before, with their number. */
async function mayTakeOver(): Promise<boolean | null> {
  // without a name the server answers with the error at the field
  if (parentId.value === null || form.value.name.trim() === '') {
    return false;
  }
  const parent = await session.api().get<Category>(`/categories/${parentId.value}`);
  if (parent.childCount > 0 || parent.articleCount === 0) {
    return false;
  }

  return (await ask({
    title: t('categories.takeOver.title', { name: parent.name }),
    text: t('categories.takeOver.text', { parent: parent.name, count: parent.articleCount, name: form.value.name }),
    confirmLabel: t('categories.takeOver.confirm'),
  })) ? true : null;
}

async function submit(force = false): Promise<void> {
  if (!creating.value) {
    await save(body(), force);
    if (errors.value.length > 0 && pluginTab.value !== null) {
      selected.value = 'master';
    }
    return;
  }
  let takeOverArticles: boolean | null;
  try {
    takeOverArticles = await mayTakeOver();
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    creation.message.value = { type: 'error', text: t(problemKey(error.problem)) };
    return;
  }
  if (takeOverArticles !== null) {
    await creation.save({ ...body(), name: form.value.name, parentId: parentId.value ?? ROOT, takeOverArticles });
  }
}

const { remove, error: deleteError } = useDelete({
  type: 'category',
  path: (id) => `/categories/${id}`,
  text: () => t('categories.deleteText'),
  done: () => {
    const parent = category.value?.parentId ?? ROOT;
    saved.value = categoryForm(form.value);
    dirtyTabs.value = {};
    fields.value = [];
    void router.push({ name: 'categories', query: parent > ROOT ? { open: parent } : {} });
  },
});

async function rebuild(): Promise<void> {
  const current = category.value;
  if (current === null || !(await ask({ title: t('categories.rebuild.titleOne', { name: current.name }), text: t('categories.rebuild.text'), confirmLabel: t('categories.rebuild.confirm') }))) {
    return;
  }
  try {
    const { runId } = await session.api().post<{ runId: number }>(`/categories/${current.id}/rebuild`, {});
    category.value = { ...current, runId };
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    message.value = { type: 'error', text: t(problemKey(error.problem)) };
  }
}

/** Counts and links again, without touching what is typed */
async function refreshFacts(): Promise<void> {
  const current = category.value;
  if (current === null) {
    return;
  }
  try {
    const fresh = await session.api().get<Category>(`/categories/${current.id}`);
    if (category.value?.id === fresh.id) {
      // "changed" stays the one of the fields shown, so that a change by somebody else is still noticed
      category.value = { ...fresh, changed: category.value.changed, attributes: category.value.attributes };
    }
  } catch {
    // the counts stay as they were
  }
}

const copyRun = computed(() => (category.value !== null && category.value.copyRunId !== null ? { categoryId: category.value.id, runId: category.value.copyRunId } : null));
/** The end of the run may have activated the copy shown: the form follows unless something was typed */
function copied(id: number): void {
  void (id === category.value?.id && !dirty.value ? load() : refreshFacts());
}

/** A tab saved something; if it changed the category itself, the time of change of this form follows, as nobody else saved. */
function tabSaved(saved?: { from: string | null; to: string | null }): void {
  if (saved !== undefined && category.value?.changed === saved.from) {
    category.value = { ...category.value, changed: saved.to };
  }
  void refreshFacts();
}

/** Bound to the tab: it may still be saving when another one is shown already. */
function tabDirty(key: string): (value: boolean) => void {
  return (value) => {
    dirtyTabs.value = { ...dirtyTabs.value, [key]: value };
  };
}

// Tabs and actions of plugins (docs/backend/plugin-sdk-ui.md)

const pluginTabs = computed(() => (category.value === null ? [] : tabsFor('category', category.value.id, session.canAny)));
/** In the address: "?tab=<prefix>.<name>" */
const pluginTab = computed(() => pluginTabs.value.find((item) => item.key === route.query.tab) ?? null);
/** Keys of plugins always have a dot, those of the core never */
const selected = computed<string>({
  get: () => pluginTab.value?.key ?? tab.value,
  set: (key) => {
    const { tab: opened, ...query } = route.query;
    const ofPlugin = pluginTabs.value.some((item) => item.key === key);
    if (!ofPlugin) {
      tab.value = key;
    }
    if (ofPlugin || opened !== undefined) {
      void router.replace({ query: ofPlugin ? { ...query, tab: key } : query, hash: route.hash });
    }
  },
});
const refreshRecord = useRecordRefresh({
  record: category,
  path: (id) => `/categories/${id}`,
  dirty: () => dirty.value,
  saving: () => busy.value,
  show,
  setChanged: (changed) => { category.value = category.value && { ...category.value, changed }; },
});
const extensionActions = useExtensionActions({ reload: refreshRecord, scope: () => category.value?.id });
const pluginActions = computed(() => (category.value === null ? [] : actionsFor('record', 'category', session.canAny, category.value.id)));

// Tabs of other modules

const tabs = computed(() => (category.value === null ? [] : CATEGORY_TABS.filter((item) => item.visible?.(category.value!) ?? !category.value!.blog)));
const tabItem = computed(() => tabs.value.find((item) => item.key === selected.value));
const components = new Map<string, Component>();
function tabComponent(item: RegisteredCategoryTab): Component {
  let component = components.get(item.key);
  if (component === undefined) {
    component = defineAsyncComponent(item.component);
    components.set(item.key, component);
  }

  return component;
}
const textsReady = ref(CATEGORY_TABS.length === 0);
void Promise.all([...new Set(CATEGORY_TABS.map((item) => item.module))].map(loadModuleMessages)).then(() => {
  textsReady.value = true;
});

watch(() => [props.id, route.query.parent], ([id]) => {
  if (route.name !== 'category' && route.name !== 'category-new') {
    return;
  }
  // after creating, the route changes to the category that is shown already
  if (id === undefined || category.value?.id !== Number(id)) {
    tab.value = 'master';
    void load();
  }
}, { immediate: true });
</script>

<template>
  <PageHeader :title="title" :subtitle="subtitle" :classic-to="classicTo">
    <template #actions>
      <v-btn variant="text" :to="{ name: 'categories', query: category ? { open: category.id } : {} }">{{ t('categories.toTree') }}</v-btn>
      <TranslationButton v-if="category" type="category" :record-id="category.id" />
      <v-btn v-if="!readonly && !loadError" color="primary" :loading="busy" :disabled="loading || (!dirty && !creating)" @click="submit()">{{ t(creating ? 'categories.createNow' : 'categories.save') }}</v-btn>
      <v-menu v-if="category">
        <template #activator="{ props: activator }">
          <v-btn v-bind="activator" :icon="mdiDotsVertical" variant="text" :aria-label="t('categories.more')" />
        </template>
        <v-list>
          <!-- An entry with an address has the role "link", which a list may only contain inside a list item -->
          <div v-for="link in category.links" :key="link.shopId" role="listitem">
            <v-list-item :title="t('categories.openIn', { shop: link.shopName })" :append-icon="mdiOpenInNew" :href="link.url" target="_blank" rel="noopener" />
          </div>
          <div v-if="session.can('category', 'create')" role="listitem">
            <v-list-item :title="t('categories.createSub')" :to="{ name: 'category-new', query: { parent: category.id } }" />
          </div>
          <v-list-item v-if="session.can('category', 'create')" :title="t('categoryArticles.duplicate.menu')" @click="duplicate?.open(category.id)" />
          <v-list-item v-if="!readonly" :title="t('categories.rebuild.menuOne')" @click="rebuild" />
          <v-list-item v-if="session.can('category', 'delete')" :title="t('categories.delete')" base-color="error" @click="remove(category.id, category.name)" />
          <template v-if="pluginActions.length > 0">
            <v-divider class="my-1" aria-hidden="true" />
            <ExtensionActionItems :actions="pluginActions" :runner="extensionActions" :target="{ id: category.id }" />
          </template>
        </v-list>
      </v-menu>
    </template>
  </PageHeader>

  <ExtensionActionMessage :runner="extensionActions" />
  <SaveMessages :message="messages" :conflict="conflict" @reload="load" @force="submit(true)" />
  <v-alert v-if="message?.type === 'success' && category && category.descendantCount > 0 && category.runId" type="info" color="primary" variant="tonal" density="compact" class="mb-3">{{ t('categories.renameRun') }}</v-alert>
  <v-alert v-if="deleteError" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ deleteError }}</v-alert>
  <v-alert v-if="loadError" type="warning" variant="tonal" role="alert">{{ loadError }}</v-alert>
  <v-progress-linear v-if="loading" indeterminate class="mb-4" :aria-label="t('categories.loading')" />
  <RunProgress v-if="category" run-type="category_tree" :run-id="category.runId" :title="t('categories.run')" :stopped-hint="readonly ? undefined : t('categories.rebuild.resumeOne')" class="mb-4" @finished="refreshFacts" />

  <DuplicateCategory ref="duplicate" :open-run="copyRun" @done="copied" />

  <template v-if="options && !loadError && (creating || category)">
    <v-tabs v-if="tabs.length + pluginTabs.length > 0 && textsReady" v-model="selected" class="mb-4">
      <v-tab value="master">{{ t('categories.master') }}</v-tab>
      <v-tab v-for="item in tabs" :key="item.key" :value="item.key">{{ t(item.title) }}</v-tab>
      <v-tab v-for="item in pluginTabs" :id="`${tabId}-${item.key}`" :key="item.key" :value="item.key" :aria-controls="`${tabId}-${item.key}-panel`">
        {{ t(item.title.key, item.title.values) }}<template v-if="dirtyTabs[item.key]">&nbsp;({{ t('extensions.record.unsaved') }})</template>
      </v-tab>
    </v-tabs>
    <v-row v-show="selected === 'master'">
      <v-col cols="12" lg="8">
        <CategoryFields
          v-model="form"
          v-model:attributes="attributes"
          v-model:parent-id="parentId"
          :category="category"
          :options="options"
          :readonly="readonly"
          :errors-of="errorsOf"
          :attribute-errors="attributeErrors"
          @attributes-loaded="attributesLoaded"
        />
      </v-col>
      <v-col cols="12" lg="4">
        <CategoryOverview :category="category" :form="form" />
      </v-col>
    </v-row>
    <!-- Tabs stay in memory, so that changing the tab does not lose what is typed -->
    <KeepAlive :key="category?.id">
      <component :is="tabComponent(tabItem)" v-if="category && textsReady && tabItem" :key="tabItem.key" :category="category" @changed="tabSaved" v-on="{ dirty: tabDirty(tabItem.key) }" />
      <ExtensionPart
        v-else-if="category && pluginTab"
        :key="pluginTab.key"
        :part="pluginTab"
        :record-id="category.id"
        :changed="category.changed"
        :readonly="readonly"
        :tab-id="`${tabId}-${pluginTab.key}`"
        @dirty="(key, value) => tabDirty(key)(value)"
        @refresh="refreshRecord"
      />
    </KeepAlive>
  </template>
</template>

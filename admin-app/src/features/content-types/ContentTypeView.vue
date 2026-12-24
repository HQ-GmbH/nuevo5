<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One content type: name, fields, then how the shop shows it. Saving first shows what happens to the table and to the
// stored values (ChangeDialog); a table that does not fit can be repaired here.
import { mdiDeleteOutline, mdiPencilOutline, mdiPlus } from '@mdi/js';
import { computed, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError, type FieldError, type Problem } from '../../api/client';
import type { FieldValue } from '../../api/types/common';
import type { ContentTypeDetail, ContentTypeImpact, ContentTypeNotices, ContentTypeOptions, ContentTypePreview, ContentTypeSettings } from '../../api/types/content-types';
import CodeField from '../../components/CodeField.vue';
import ConfigForm from '../../components/ConfigForm.vue';
import PageHeader from '../../components/PageHeader.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import SortableList from '../../components/SortableList.vue';
import { useConfirm } from '../../composables/confirm';
import { problemKey, type ProblemText, useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { formatNumber } from '../../format';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';
import { entryRight } from '../content-entries/rights';
import ChangeDialog from './ChangeDialog.vue';
import {
  editField, type EditField, emptyField, emptyType, fieldBody, freeName, isLink, kindOf, nameError, needsQuestion, previewField, settingsOf, suggestedViews, suits,
  TYPE_NAME_LENGTH, VIEW_FIELDS, type ViewField,
} from './contentTypes';
import FieldDialog from './FieldDialog.vue';
import MenuIconField from './MenuIconField.vue';
import { useContentTypeTexts } from './useContentTypeTexts';
import { useDeleteTypes } from './useDeleteTypes';

const props = defineProps<{ name?: string }>();
const { t, te, locale } = useI18n();
const router = useRouter();
const session = useSessionStore();
const noteMissing = useMissingRecord();
const ask = useConfirm();

const options = shallowRef<ContentTypeOptions | null>(null);
const record = shallowRef<ContentTypeDetail | null>(null);
const usedNames = ref<string[]>([]);
const ready = ref(false);
const loadError = ref<string | null>(null);
const { kindLabel, errorText } = useContentTypeTexts(() => options.value);

type Form = Omit<ContentTypeSettings, 'fields'>;
const form = ref<Form>({
  name: '', label: '', showInFrontend: false, menuIcon: '', menuPosition: 0, menuParent: '', titleField: null, descriptionField: null, imageField: null,
  metaTitleField: null, metaDescriptionField: null, urlTemplate: '', robots: '',
});
const position = ref('');
const fields = ref<EditField[]>([]);
const nameTyped = ref(false);
const saved = ref('');

const creating = computed(() => props.name === undefined);
/** The page that rebuilds the SEO URLs */
const maySeeRuns = computed(() => session.can('performance', 'read'));
const mayEdit = computed(() => session.can('contenttypemanager', 'edit'));
const canEdit = computed(() => mayEdit.value && record.value?.origin !== 'plugin');
const canDelete = computed(() => record.value?.origin === 'own' && session.can('contenttypemanager', 'delete'));
const number = (value: number): string => formatNumber(value, undefined, locale.value);

const body = computed(() => ({
  ...form.value,
  name: form.value.name.trim(),
  label: form.value.label.trim(),
  menuPosition: /^-?\d{1,6}$/.test(position.value.trim()) ? Number(position.value) : position.value,
  fields: fields.value.map((field) => fieldBody(field, kindOf(field.type, options.value))),
}));
const dirty = computed(() => ready.value && canEdit.value && JSON.stringify(body.value) !== saved.value);

function take(next: ContentTypeDetail | null, choices: ContentTypeOptions): void {
  const { fields: list, ...settings } = next !== null ? settingsOf(next) : emptyType(choices);
  record.value = next;
  form.value = settings;
  position.value = String(settings.menuPosition);
  fields.value = list.map((field, index) => editField(field, index + 1));
  nameTyped.value = next !== null;
  saved.value = JSON.stringify(body.value);
  ready.value = true;
}

async function load(): Promise<void> {
  const { name } = props;
  loadError.value = null;
  clearMessages();
  try {
    const api = session.api();
    const [nextOptions, detail, all] = await Promise.all([
      api.get<ContentTypeOptions>('/content-type-options'),
      name === undefined ? null : api.get<ContentTypeDetail>(`/content-types/${encodeURIComponent(name)}`),
      name === undefined ? api.get<{ types: Array<{ name: string }> }>('/content-types') : null,
    ]);
    if (name !== props.name) {
      return;
    }
    options.value = nextOptions;
    usedNames.value = (all?.types ?? []).map((type) => type.name);
    take(detail, nextOptions);
    schedulePreview();
  } catch (error) {
    noteMissing(error);
    ready.value = false;
    loadError.value = t(error instanceof ApiError && error.status === 404 ? 'save.notFound' : 'contentTypes.loadFailed');
  }
}

// Name

function setLabel(label: string): void {
  form.value.label = label;
  if (creating.value && !nameTyped.value) {
    form.value.name = freeName(label, TYPE_NAME_LENGTH, options.value?.reservedNames ?? [], usedNames.value);
  }
}

// Fields

const dialog = ref(false);
const edited = shallowRef<EditField>(emptyField(0));
const editedNew = ref(false);
const editedIndex = computed(() => fields.value.findIndex((field) => field.key === edited.value.key));
const others = computed(() => fields.value.filter((field) => field.key !== edited.value.key).map(({ name, label }) => ({ name, label })));

function openField(field: EditField | null): void {
  editedNew.value = field === null;
  edited.value = field ?? emptyField(Math.max(0, ...fields.value.map((entry) => entry.key)) + 1);
  dialog.value = true;
}

function applyField(field: EditField): void {
  const before = fields.value.find((entry) => entry.key === field.key);
  fields.value = before === undefined ? [...fields.value, field] : fields.value.map((entry) => (entry.key === field.key ? field : entry));
  dropFieldErrors();
  for (const view of VIEW_FIELDS) {
    if (before !== undefined && form.value[view] === before.name) {
      // The name of a new field can still change; another kind may no longer suit
      form.value[view] = suits(view, kindOf(field.type, options.value)) ? field.name : null;
    }
  }
  suggest();
}

async function removeField(field: EditField): Promise<void> {
  if (field.stored && (record.value?.entries ?? 0) > 0 && !(await ask({
    title: t('contentTypes.fields.removeTitle', { name: field.label }),
    text: t('contentTypes.fields.removeText'),
    confirmLabel: t('contentTypes.fields.removeConfirm'),
  }))) {
    return;
  }
  fields.value = fields.value.filter((entry) => entry.key !== field.key);
  dropFieldErrors();
  for (const view of VIEW_FIELDS) {
    if (form.value[view] === field.name) {
      form.value[view] = null;
    }
  }
}

/** Errors name fields by their place, which has just changed */
function dropFieldErrors(): void {
  saver.value.errors.value = saver.value.errors.value.filter((error) => !error.field.startsWith('fields'));
}

function fieldFacts(field: EditField): string {
  const kind = kindOf(field.type, options.value);
  return [
    kindLabel(field.type),
    ...(field.required ? [t('contentTypes.fields.required')] : []),
    ...(field.translatable ? [t('contentTypes.fields.translatable')] : []),
    ...(field.showListing && !isLink(kind) ? [t('contentTypes.fields.listed')] : []),
  ].join(' · ');
}

// Storefront

function setShown(shown: boolean | null): void {
  form.value.showInFrontend = shown === true;
  suggest();
}

/** Fills the fields the shop needs as soon as there is one that suits */
function suggest(): void {
  if (form.value.showInFrontend) {
    Object.assign(form.value, suggestedViews(form.value, body.value.fields, options.value));
  }
}

function viewItems(view: ViewField): Array<{ value: string; title: string }> {
  return fields.value
    .filter((field) => field.name !== '' && (suits(view, kindOf(field.type, options.value)) || field.name === record.value?.[view]))
    .map((field) => ({ value: field.name, title: field.label || field.name }));
}
const missingMedia = computed(() => form.value.showInFrontend && viewItems('imageField').length === 0);

const parentItems = computed(() => {
  const items = (options.value?.menuParents ?? []).map(({ controller, label }) => ({ value: controller, title: label }));
  return items.some((item) => item.value === form.value.menuParent) ? items : [{ value: form.value.menuParent, title: form.value.menuParent }, ...items];
});
const robotItems = computed(() => (options.value?.robots ?? []).map((value) => ({ value, title: t(`contentTypes.robots.${value.replace(',', '_')}`) })));
const variables = computed(() => [
  { value: '{$type.name}', label: t('contentTypes.seo.variableType'), group: t('contentTypes.seo.groupType') },
  { value: '{$item[$type.viewTitleFieldName]}', label: t('contentTypes.seo.variableTitle'), group: t('contentTypes.seo.groupEntry') },
  { value: '{$item.id}', label: t('contentTypes.seo.variableId'), group: t('contentTypes.seo.groupEntry') },
  ...fields.value.filter((field) => field.name !== '' && !isLink(kindOf(field.type, options.value))).map((field) => ({ value: `{$item.${field.name}}`, label: field.label, group: t('contentTypes.seo.groupFields') })),
]);

/** Example of an address, made by the server from the settings as they are typed */
const example = shallowRef<Pick<ContentTypePreview, 'urlExample' | 'warnings'> | null>(null);
const exampleErrors = ref<string[]>([]);
let exampleRun = 0;
let exampleTimer: ReturnType<typeof setTimeout> | undefined;

function schedulePreview(): void {
  clearTimeout(exampleTimer);
  exampleRun += 1;
  if (!canEdit.value || !form.value.showInFrontend) {
    example.value = null;
    exampleErrors.value = [];
    return;
  }
  const run = exampleRun;
  exampleTimer = setTimeout(() => {
    fetchPreview().then((preview) => {
      if (run === exampleRun) {
        example.value = preview;
        exampleErrors.value = [];
      }
    }, (error: unknown) => {
      if (run === exampleRun) {
        example.value = null;
        exampleErrors.value = error instanceof ApiError ? (error.problem.errors ?? []).filter((entry) => entry.field === 'urlTemplate').map((entry) => errorText(entry.field, entry.code)) : [];
      }
    });
  }, 800);
}
watch(() => [form.value.showInFrontend, form.value.urlTemplate, form.value.label, form.value.titleField], () => {
  if (ready.value) {
    schedulePreview();
  }
});
onBeforeUnmount(() => clearTimeout(exampleTimer));

// Preview of the form

const previewFields = computed(() => body.value.fields
  .map((field) => ({ field, config: previewField(field, kindOf(field.type, options.value), field.label) })));
const shownFields = computed(() => previewFields.value.flatMap(({ config }) => (config === null || config.name === '' ? [] : [config])));
const hiddenFields = computed(() => previewFields.value.filter(({ config }) => config === null).map(({ field }) => field.label));
const previewValues = ref<Record<string, FieldValue>>({});
/** Another kind of input cannot show the value typed before */
const previewKey = computed(() => shownFields.value.map((field) => `${field.name}:${field.type}:${field.entity?.type ?? ''}:${String(field.multiple ?? false)}`).join('|'));
watch(previewKey, () => {
  previewValues.value = Object.fromEntries(shownFields.value.map((field) => [field.name, field.type === 'boolean' ? false : null]));
}, { immediate: true });

// Saving

const notices = shallowRef<ContentTypeNotices | null>(null);
const createdNow = ref(false);
const impact = shallowRef<ContentTypeImpact | null>(null);
const question = ref(false);
const mode = ref<'create' | 'change' | 'repair'>('change');
const checking = ref(false);
let force = false;

function ownProblem(problem: Problem): ProblemText | null {
  const key = `contentTypes.problem.${problem.code ?? ''}`;
  return te(key) ? key : null;
}

const path = (rest = ''): string => `/content-types/${encodeURIComponent(record.value?.name ?? '')}${rest}`;
const done = (answer: ContentTypeDetail): void => {
  if (options.value !== null) {
    take(answer, options.value);
  }
  notices.value = answer.notices ?? null;
  schedulePreview();
};
const update = useSave<object, ContentTypeDetail>({ path: () => path(), changed: () => record.value?.changed ?? null, done, problemKey: ownProblem });
const create = useSave<object, ContentTypeDetail>({ method: 'post', path: () => '/content-types', changed: () => null, done, problemKey: ownProblem });
const repair = useSave<object, ContentTypeDetail>({ method: 'post', path: () => path('/repair'), changed: () => null, done, problemKey: ownProblem });
const saver = computed(() => (creating.value ? create : update));
const { deleting, message: deleteMessage, remove: removeTypes } = useDeleteTypes();

function clearMessages(): void {
  [create, update, repair].forEach((entry) => entry.clear());
  deleteMessage.value = null;
  notices.value = null;
  createdNow.value = false;
}

function fetchPreview(): Promise<ContentTypePreview> {
  return session.api().post<ContentTypePreview>(record.value === null ? '/content-type-preview' : path('/change-preview'), body.value);
}

function errors(field: string): string[] {
  return saver.value.errors.value.filter((error) => error.field === field).map(({ code }) => errorText(field, code));
}
const nameMessages = computed(() => {
  if (creating.value && form.value.name !== '') {
    const code = nameError(form.value.name.trim(), TYPE_NAME_LENGTH, options.value?.reservedNames ?? [], usedNames.value);
    if (code !== null) {
      return [errorText('name', code)];
    }
  }
  return errors('name');
});
function errorsOfField(index: number): FieldError[] {
  return saver.value.errors.value.filter((error) => error.field.startsWith(`fields.${index}.`));
}
const dialogErrors = computed(() => Object.fromEntries(errorsOfField(editedIndex.value).map(({ field, code }) => [field.split('.').slice(2).join('.'), code])));

async function save(overwrite = false): Promise<void> {
  if (checking.value || saver.value.saving.value || !canEdit.value) {
    return;
  }
  clearMessages();
  force = overwrite;
  checking.value = true;
  try {
    const preview = await fetchPreview();
    mode.value = record.value === null ? 'create' : 'change';
    impact.value = preview;
    if (needsQuestion(preview)) {
      question.value = true;
      return;
    }
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    const text = ownProblem(error.problem) ?? problemKey(error.problem);
    saver.value.errors.value = error.problem.errors ?? [];
    saver.value.message.value = { type: 'error', text: typeof text === 'string' ? t(text) : t(...text) };
    return;
  } finally {
    checking.value = false;
  }
  await confirmed();
}

async function confirmed(): Promise<void> {
  if (mode.value === 'repair') {
    await runRepair(impact.value?.confirm ?? null);
    return;
  }
  const isNew = creating.value;
  const confirm = impact.value?.confirm ?? null;
  if (!(await saver.value.save({ ...body.value, ...(isNew ? {} : { confirm }) }, force))) {
    return;
  }
  void session.refresh().catch(() => undefined);
  if (isNew && record.value !== null) {
    const answer = notices.value;
    await router.replace({ name: 'content-type', params: { name: record.value.name } });
    notices.value = answer;
    createdNow.value = true;
    update.message.value = { type: 'success', text: t('contentTypes.created') };
  }
}

// Repairing

/** Asks only if values would get lost: the server answers with the numbers then */
async function runRepair(confirm: string | null = null): Promise<void> {
  if (dirty.value || repair.saving.value) {
    return;
  }
  clearMessages();
  checking.value = true;
  try {
    done(await session.api().post<ContentTypeDetail>(path('/repair'), { confirm }));
    repair.message.value = { type: 'success', text: t('contentTypes.table.repaired') };
    void session.refresh().catch(() => undefined);
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    const { problem } = error;
    const found = (problem as Problem & { impact?: ContentTypeImpact }).impact;
    if (problem.code === 'confirmation_required' && found !== undefined) {
      mode.value = 'repair';
      impact.value = found;
      question.value = true;
      return;
    }
    const text = ownProblem(problem) ?? problemKey(problem);
    repair.message.value = { type: 'error', text: typeof text === 'string' ? t(text) : t(...text) };
  } finally {
    checking.value = false;
  }
}

async function removeType(): Promise<void> {
  const stored = record.value;
  if (stored === null) {
    return;
  }
  if ((await removeTypes([stored.name])).length > 0) {
    ready.value = false;
    await router.push({ name: 'content-types' });
  }
}

const entriesRoute = computed(() => {
  const type = record.value;
  return type !== null && type.table.state !== 'missing' && session.can(entryRight(type.name), 'read') ? { name: 'content-entries', params: { name: type.name } } : null;
});
const message = computed(() => deleteMessage.value ?? repair.message.value ?? saver.value.message.value);

onMounted(load);
watch(() => props.name, () => {
  // After creating, the page already has the type
  if (props.name === undefined || props.name !== record.value?.name) {
    void load();
  }
});
useUnsavedChanges(() => dirty.value);
</script>

<template>
  <p class="mb-2"><router-link :to="{ name: 'content-types' }">{{ t('contentTypes.back') }}</router-link></p>
  <PageHeader :title="creating ? t('contentTypes.new') : t('contentTypes.edit', { name: record?.label ?? name ?? '' })" preview>
    <template #actions>
      <v-btn v-if="entriesRoute" :to="entriesRoute" variant="tonal">{{ t('contentTypes.list.openEntries') }}</v-btn>
      <v-btn v-if="ready && canEdit" color="primary" type="submit" form="content-type" :loading="checking || saver.saving.value" :disabled="!dirty">{{ creating ? t('contentTypes.create') : t('contentTypes.save') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-if="loadError" type="warning" variant="tonal" role="alert">{{ loadError }} <v-btn size="small" variant="text" @click="load">{{ t('contentTypes.retry') }}</v-btn></v-alert>
  <v-progress-linear v-else-if="!ready" indeterminate :aria-label="t('contentTypes.loading')" />
  <template v-else>
    <SaveMessages :message="message" :conflict="saver.conflict.value" @reload="load" @force="save(true)" />
    <v-alert v-if="createdNow" type="info" variant="tonal" density="compact" class="mb-3" role="status">
      {{ t('contentTypes.notice.rights') }}
      <router-link v-if="session.can('usermanager', 'read')" :to="{ name: 'roles' }">{{ t('contentTypes.notice.rightsLink') }}</router-link>
    </v-alert>
    <v-alert v-if="notices && !notices.cachesCleared" type="warning" variant="tonal" density="compact" class="mb-3" role="alert">{{ t('contentTypes.notice.caches') }} <router-link :to="{ name: 'caches' }">{{ t('contentTypes.notice.cachesLink') }}</router-link></v-alert>
    <v-alert v-if="notices && !notices.addressesWritten" type="warning" variant="tonal" density="compact" class="mb-3" role="alert">{{ t('contentTypes.notice.addresses') }} <router-link v-if="maySeeRuns" :to="{ name: 'maintenance-runs' }">{{ t('contentTypes.notice.toRuns') }}</router-link></v-alert>
    <v-alert v-if="notices?.addressRunNeeded" type="info" variant="tonal" density="compact" class="mb-3" role="status">{{ t('contentTypes.notice.addressRun') }} <router-link v-if="maySeeRuns" :to="{ name: 'maintenance-runs' }">{{ t('contentTypes.notice.toRuns') }}</router-link></v-alert>
    <v-alert v-if="notices && !notices.cleanedUp" type="warning" variant="tonal" density="compact" class="mb-3" role="alert">{{ t('contentTypes.notice.leftovers') }}</v-alert>

    <v-alert v-if="record?.origin === 'plugin'" type="info" variant="tonal" density="compact" class="mb-3">{{ t('contentTypes.pluginLocked', { name: record.plugin }) }}</v-alert>
    <v-alert v-else-if="!mayEdit" type="info" variant="tonal" density="compact" class="mb-3">{{ t('contentTypes.readOnlyRight') }}</v-alert>

    <v-alert v-if="record && record.table.state !== 'ok'" type="error" variant="tonal" class="mb-4" role="alert" :title="t(`contentTypes.table.${record.table.state}`)">
      <p>{{ t(record.table.state === 'differs' ? 'contentTypes.table.differsText' : record.table.restorable ? 'contentTypes.table.restorableText' : 'contentTypes.table.missingText') }}</p>
      <ul v-if="record.table.differences.length > 0" class="ps-5 mt-2">
        <li v-for="difference in record.table.differences" :key="difference.column"><code>{{ difference.column }}</code>: {{ t(`contentTypes.table.problem_${difference.problem}`) }}</li>
      </ul>
      <template v-if="canEdit">
        <v-btn size="small" variant="flat" color="primary" class="mt-3" :loading="checking" :disabled="dirty" @click="runRepair()">{{ t('contentTypes.table.repair') }}</v-btn>
        <p v-if="dirty" class="text-body-2 mt-2">{{ t('contentTypes.table.repairDirty') }}</p>
      </template>
    </v-alert>

    <div class="layout">
      <form id="content-type" class="layout__main" novalidate @submit.prevent="save()">
        <v-card class="mb-4">
          <v-card-title tag="h2">{{ t('contentTypes.general.title') }}</v-card-title>
          <v-card-text class="fields">
            <v-text-field :model-value="form.label" :label="`${t('contentTypes.general.label')} *`" maxlength="100" :hint="t('contentTypes.general.labelHint')" persistent-hint :readonly="!canEdit" :error-messages="errors('label')" @update:model-value="setLabel" />
            <v-text-field
              v-model="form.name" :label="`${t('contentTypes.general.name')} *`" :maxlength="creating ? TYPE_NAME_LENGTH : undefined" spellcheck="false" autocapitalize="off" :readonly="!creating || !canEdit"
              :hint="t(creating ? 'contentTypes.general.nameHint' : 'contentTypes.general.nameFixed')" persistent-hint :error-messages="nameMessages" @update:model-value="nameTyped = $event !== ''"
            />
            <div class="pair">
              <v-select v-model="form.menuParent" :items="parentItems" :label="t('contentTypes.menu.parent')" :hint="t('contentTypes.menu.parentHint')" persistent-hint :readonly="!canEdit" :error-messages="errors('menuParent')" />
              <MenuIconField v-model="form.menuIcon" :readonly="!canEdit" :error-messages="errors('menuIcon')" />
              <v-text-field v-model="position" inputmode="numeric" :label="t('contentTypes.menu.position')" :hint="t('contentTypes.menu.positionHint')" persistent-hint :readonly="!canEdit" :error-messages="errors('menuPosition')" />
            </div>
          </v-card-text>
        </v-card>

        <v-card class="mb-4">
          <v-card-title tag="h2">{{ t('contentTypes.fields.title') }}</v-card-title>
          <v-card-text>
            <p class="text-body-2 text-medium-emphasis">{{ t('contentTypes.fields.text') }}</p>
            <v-alert v-if="errors('fields').length > 0" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ errors('fields').join(' ') }}</v-alert>
            <p v-if="fields.length === 0">{{ t('contentTypes.fields.none') }}</p>
            <SortableList v-else v-model:items="fields" item-key="key" :item-label="(field) => field.label || field.name" :label="t('contentTypes.fields.title')" :disabled="!canEdit" @reorder="dropFieldErrors">
              <template #item="{ item, index }">
                <span class="font-weight-medium">{{ item.label || item.name }}</span>
                <span class="d-block text-body-2 text-medium-emphasis">{{ fieldFacts(item) }} · <code>{{ item.name }}</code></span>
                <span v-for="error in errorsOfField(index)" :key="error.field" class="d-block text-body-2 text-error" role="alert">{{ errorText(error.field, error.code) }}</span>
              </template>
              <template v-if="canEdit" #actions="{ item }">
                <v-btn :icon="mdiPencilOutline" size="small" variant="text" :aria-label="t('contentTypes.fields.edit', { name: item.label })" @click="openField(item)" />
                <v-btn :icon="mdiDeleteOutline" size="small" variant="text" :aria-label="t('contentTypes.fields.remove', { name: item.label })" @click="removeField(item)" />
              </template>
            </SortableList>
            <v-btn v-if="canEdit" variant="tonal" size="small" class="mt-3" :prepend-icon="mdiPlus" @click="openField(null)">{{ t('contentTypes.fields.add') }}</v-btn>
          </v-card-text>
        </v-card>

        <v-card class="mb-4">
          <v-card-title tag="h2">{{ t('contentTypes.shop.title') }}</v-card-title>
          <v-card-text class="fields">
            <v-switch :model-value="form.showInFrontend" color="primary" :label="t('contentTypes.shop.show')" :hint="t('contentTypes.shop.showHint')" persistent-hint :readonly="!canEdit" @update:model-value="setShown" />
            <template v-if="form.showInFrontend">
              <v-alert v-if="missingMedia" type="info" variant="tonal" density="compact">{{ t('contentTypes.shop.needsMedia') }}</v-alert>
              <v-select v-model="form.titleField" :items="viewItems('titleField')" :label="`${t('contentTypes.shop.titleField')} *`" :hint="t('contentTypes.shop.titleFieldHint')" persistent-hint :no-data-text="t('contentTypes.shop.noField')" :readonly="!canEdit" :error-messages="errors('titleField')" />
              <v-select v-model="form.descriptionField" :items="viewItems('descriptionField')" :label="`${t('contentTypes.shop.descriptionField')} *`" :hint="t('contentTypes.shop.descriptionFieldHint')" persistent-hint :no-data-text="t('contentTypes.shop.noField')" :readonly="!canEdit" :error-messages="errors('descriptionField')" />
              <v-select v-model="form.imageField" :items="viewItems('imageField')" :label="`${t('contentTypes.shop.imageField')} *`" :hint="t('contentTypes.shop.imageFieldHint')" persistent-hint :no-data-text="t('contentTypes.shop.noField')" :readonly="!canEdit" :error-messages="errors('imageField')" />
            </template>
          </v-card-text>
        </v-card>

        <v-card v-if="form.showInFrontend" class="mb-4">
          <v-card-title tag="h2">{{ t('contentTypes.seo.title') }}</v-card-title>
          <v-card-text class="fields">
            <v-select v-model="form.metaTitleField" :items="viewItems('metaTitleField')" :label="t('contentTypes.seo.metaTitle')" :hint="t('contentTypes.seo.metaTitleHint')" persistent-hint :clearable="canEdit" :readonly="!canEdit" :error-messages="errors('metaTitleField')" />
            <v-select v-model="form.metaDescriptionField" :items="viewItems('metaDescriptionField')" :label="t('contentTypes.seo.metaDescription')" :hint="t('contentTypes.seo.metaDescriptionHint')" persistent-hint :clearable="canEdit" :readonly="!canEdit" :error-messages="errors('metaDescriptionField')" />
            <v-select v-model="form.robots" :items="robotItems" :label="t('contentTypes.seo.robots')" :hint="t('contentTypes.seo.robotsHint')" persistent-hint :readonly="!canEdit" :error-messages="errors('robots')" />
            <CodeField v-model="form.urlTemplate" :rows="2" :maxlength="1000" :label="t('contentTypes.seo.urlTemplate')" :hint="t('contentTypes.seo.urlTemplateHint')" :variables="variables" :readonly="!canEdit" :error-messages="exampleErrors.length > 0 ? exampleErrors : errors('urlTemplate')" />
            <div aria-live="polite">
              <p v-if="example?.urlExample" class="mb-0">{{ t('contentTypes.seo.example') }} <code class="address">/{{ example.urlExample }}</code></p>
              <v-alert v-for="warning in example?.warnings ?? []" :key="warning" type="warning" variant="tonal" density="compact" class="mt-2">{{ t(`contentTypes.warning.${warning}`) }}</v-alert>
            </div>
          </v-card-text>
        </v-card>
      </form>

      <div class="layout__side">
        <v-card class="mb-4">
          <v-card-title tag="h2">{{ t('contentTypes.preview.title') }}</v-card-title>
          <v-card-text>
            <p class="text-body-2 text-medium-emphasis">{{ t('contentTypes.preview.text') }}</p>
            <p v-if="fields.length === 0">{{ t('contentTypes.preview.empty') }}</p>
            <ConfigForm v-if="shownFields.length > 0" :key="previewKey" v-model="previewValues" :fields="shownFields" :errors="{}" :reset="new Set()" :resettable="false" />
            <p v-if="hiddenFields.length > 0" class="text-body-2">{{ t('contentTypes.preview.plugin', { names: hiddenFields.join(', ') }) }}</p>
          </v-card-text>
        </v-card>

        <v-card v-if="record && record.addresses.length > 0" class="mb-4">
          <v-card-title tag="h2" class="text-wrap">{{ t('contentTypes.addresses.title') }}</v-card-title>
          <v-card-text>
            <p class="text-body-2 text-medium-emphasis">{{ t('contentTypes.addresses.text') }}</p>
            <ul class="addresses">
              <li v-for="address in record.addresses" :key="address.shopId">
                <span>{{ address.shop }}</span>
                <a :href="address.url" target="_blank" rel="noopener noreferrer" class="address">{{ address.url }}</a>
                <span v-if="!address.seo" class="text-body-2 text-medium-emphasis">{{ t('contentTypes.addresses.technical') }}</span>
              </li>
            </ul>
            <p v-if="maySeeRuns && record.addresses.some((address) => !address.seo)" class="mt-2 mb-0"><router-link :to="{ name: 'maintenance-runs' }">{{ t('contentTypes.notice.toRuns') }}</router-link></p>
          </v-card-text>
        </v-card>

        <v-card v-if="record && canDelete">
          <v-card-title tag="h2">{{ t('contentTypes.delete.section') }}</v-card-title>
          <v-card-text>
            <p class="text-body-2">{{ t('contentTypes.delete.text') }} {{ record.entries !== null ? t('contentTypes.delete.entries', { count: number(record.entries) }, record.entries) : '' }}</p>
            <v-btn variant="tonal" color="error" size="small" class="mt-2" :loading="deleting" :disabled="checking || saver.saving.value" @click="removeType">{{ t('contentTypes.delete.confirm') }}</v-btn>
          </v-card-text>
        </v-card>
      </div>
    </div>

    <FieldDialog v-if="options" v-model:open="dialog" :field="edited" :creating="editedNew" :options="options" :others="others" :errors="dialogErrors" @apply="applyField" />
    <ChangeDialog v-if="impact" v-model:open="question" :mode="mode" :label="record?.label ?? form.label" :impact="impact" :kind-label="kindLabel" @confirm="confirmed" />
  </template>
</template>

<style scoped>
.layout {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 0 16px;
}
@media (min-width: 1100px) {
  .layout {
    grid-template-columns: minmax(0, 2fr) minmax(300px, 1fr);
    align-items: start;
  }
}
.fields {
  display: flex;
  flex-direction: column;
  gap: 16px;
}
.pair {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(200px, 100%), 1fr));
  gap: 16px;
}
.address {
  overflow-wrap: anywhere;
}
.addresses {
  margin: 0;
  padding: 0;
  list-style: none;
}
.addresses li {
  display: flex;
  flex-direction: column;
  padding: 6px 0;
}
</style>

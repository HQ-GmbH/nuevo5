<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One free text field: label and kind of input first, then help, behaviour, texts in other languages and a preview.
// Everything that loses values asks first and names the numbers of the server.
import { computed, onMounted, ref, shallowRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError, type Problem } from '../../api/client';
import type { FreeTextDetail, FreeTextImpact, FreeTextList, FreeTextNotices, FreeTextOptions, FreeTextSettings, FreeTextTranslation, FreeTextType } from '../../api/types/attributes';
import type { FieldValue } from '../../api/types/common';
import ConfigForm from '../../components/ConfigForm.vue';
import PageHeader from '../../components/PageHeader.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import { useConfirm } from '../../composables/confirm';
import { problemKey, type ProblemText, type SaveMessage, useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { formatNumber } from '../../format';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';
import FieldOptions from './FieldOptions.vue';
import { defaultField, droppedOptions, filledTranslations, freeName, isSelection, nameError, type OptionRow, previewField } from './fields';
import FieldTranslations from './FieldTranslations.vue';
import { useFreeTextLabels } from './useFreeTextLabels';

const props = defineProps<{ table: string; name?: string }>();
const { t, te, locale } = useI18n();
const router = useRouter();
const session = useSessionStore();
const noteMissing = useMissingRecord();
const ask = useConfirm();
const { tableLabel, tableLabels } = useFreeTextLabels();

const options = shallowRef<FreeTextOptions | null>(null);
const list = shallowRef<FreeTextList | null>(null);
const record = shallowRef<FreeTextDetail | null>(null);
const ready = ref(false);
const loadError = ref<string | null>(null);

const EMPTY: FreeTextSettings = {
  name: '', type: 'string', entity: null, options: [], label: '', helpText: '', supportText: '', position: 1,
  displayInBackend: true, translatable: false, readOnly: false, defaultValue: null,
};
const form = ref<FreeTextSettings>({ ...EMPTY });
const position = ref('');
const rows = ref<OptionRow[]>([]);
const translations = ref<FreeTextTranslation[]>([]);
const nameTyped = ref(false);
const saved = ref('');
/** Languages in the order of the last request, to find the field of an error */
let sentLocales: number[] = [];

const creating = computed(() => props.name === undefined);
const title = computed(() => tableLabel(props.table, list.value?.label));
const mayUpdate = computed(() => session.can('attributes', 'update'));
const canEdit = computed(() => mayUpdate.value && (record.value?.permissions.edit ?? true));
const canRename = computed(() => canEdit.value && (record.value?.permissions.rename ?? true));

const currentOptions = computed(() => (form.value.type === 'combobox' ? rows.value.map((row) => ({ value: row.value.trim(), label: row.label.trim() })) : []));
const settings = computed<FreeTextSettings>(() => ({ ...form.value, options: currentOptions.value }));
const entity = computed(() => options.value?.entities.find((entry) => entry.name === form.value.entity));

const body = computed(() => ({
  ...settings.value,
  name: form.value.name.trim(),
  entity: isSelection(form.value.type) ? form.value.entity : null,
  position: /^\d+$/.test(position.value.trim()) ? Number(position.value) : null,
  defaultValue: defaultInput.value !== null ? form.value.defaultValue : null,
  translations: filledTranslations(translations.value, currentOptions.value),
}));
const dirty = computed(() => ready.value && JSON.stringify(body.value) !== saved.value);

function take(next: FreeTextDetail | null): void {
  record.value = next;
  form.value = next === null
    ? { ...EMPTY, position: list.value?.nextPosition ?? 1 }
    : {
      name: next.name, type: next.type, entity: next.entity, options: next.options, label: next.label, helpText: next.helpText, supportText: next.supportText,
      position: next.position, displayInBackend: next.displayInBackend, translatable: next.translatable, readOnly: next.readOnly, defaultValue: next.defaultValue,
    };
  position.value = String(form.value.position);
  rows.value = form.value.options.map((option, index) => ({ ...option, key: index + 1, stored: option.value }));
  translations.value = (options.value?.locales ?? []).map(({ id }) => next?.translations.find((entry) => entry.localeId === id)
    ?? { localeId: id, label: null, helpText: null, supportText: null, options: [] });
  nameTyped.value = next !== null;
  saved.value = JSON.stringify(body.value);
  ready.value = true;
}

async function load(): Promise<void> {
  const { table, name } = props;
  loadError.value = null;
  update.clear();
  create.clear();
  notice.value = null;
  impact.value = null;
  try {
    const api = session.api();
    const [nextOptions, nextList, detail] = await Promise.all([
      options.value ?? api.get<FreeTextOptions>('/attribute-options'),
      api.get<FreeTextList>(`/attribute-tables/${table}/fields`),
      name === undefined ? null : api.get<FreeTextDetail>(`/attribute-tables/${table}/fields/${encodeURIComponent(name)}`),
    ]);
    if (table !== props.table || name !== props.name) {
      return;
    }
    options.value = nextOptions;
    list.value = nextList;
    take(detail);
    void loadImpact();
  } catch (error) {
    noteMissing(error);
    ready.value = false;
    loadError.value = t(error instanceof ApiError && error.status === 404 ? 'save.notFound' : 'freeTextFields.loadFailed');
  }
}

// Name

const usedNames = computed(() => (list.value?.fields ?? []).map((field) => field.name).filter((name) => name !== record.value?.name));
watch(() => form.value.label, (label) => {
  if (creating.value && !nameTyped.value) {
    form.value.name = freeName(label, options.value?.reservedNames ?? [], usedNames.value);
  }
});

const OWN_ERRORS: Record<string, readonly string[]> = { name: ['invalid', 'reserved', 'taken', 'similar'] };
const active = computed(() => (creating.value ? create : update));

function errorTexts(field: string): string[] {
  return active.value.errors.value.filter((error) => error.field === field).map(({ code }) => {
    const own = OWN_ERRORS[field]?.includes(code) || code === 'characters' || (code === 'duplicate' && field.startsWith('options.'));
    if (field === 'options' && code === 'required') {
      return t('freeTextFields.error.optionsRequired');
    }
    return own ? t(`freeTextFields.error.${code}`) : active.value.fieldErrors(field)[0] ?? '';
  });
}

const nameMessages = computed(() => {
  if (form.value.name !== '' && form.value.name !== record.value?.name) {
    const code = nameError(form.value.name.trim(), options.value?.reservedNames ?? [], usedNames.value);
    if (code !== null) {
      return [t(code === 'too_long' || code === 'required' ? `form.error.${code}` : `freeTextFields.error.${code}`)];
    }
  }
  return errorTexts('name');
});
const nameHint = computed(() => {
  if (!creating.value && !canRename.value) {
    return t('freeTextFields.form.nameFixed');
  }
  const hint = t(creating.value ? 'freeTextFields.form.nameHintNew' : 'freeTextFields.form.nameHint');
  return props.table === 's_articles_attributes' && form.value.name !== '' ? `${hint} ${t('freeTextFields.form.template', { code: `{$sArticle.${form.value.name}}` })}` : hint;
});

function translationErrors(field: string): string[] {
  const [, index, rest] = /^translations\.(\d+)\.(.+)$/.exec(field) ?? [];
  const sent = sentLocales.indexOf(translations.value[Number(index)]?.localeId ?? 0);
  if (sent >= 0 && rest?.startsWith('options.')) {
    // The page names the choice by its value, the server by its place in the request
    const place = body.value.translations[sent]?.options.findIndex((option) => option.value === rest.slice('options.'.length)) ?? -1;
    return place < 0 ? [] : errorTexts(`translations.${sent}.options.${place}`);
  }
  return sent < 0 ? [] : errorTexts(`translations.${sent}.${rest ?? ''}`);
}

// Type and default value

const typeItems = computed(() => (options.value?.types ?? []).map(({ name }) => ({ value: name, title: t(`freeTextFields.type.${name}`), props: { subtitle: t(`freeTextFields.typeText.${name}`) } })));
const entityItems = computed(() => (options.value?.entities ?? []).map((entry) => {
  const key = `usage.type.${entry.type ?? ''}`;
  const label = entry.type !== null && te(key) ? t(key) : entry.label;
  return { value: entry.name, title: entry.type === null ? `${label} (${t('freeTextFields.form.entityClassic')})` : label };
}).sort((a, b) => a.title.localeCompare(b.title, locale.value)));

function setType(type: FreeTextType): void {
  form.value = { ...form.value, type, defaultValue: type === record.value?.type ? record.value.defaultValue : type === 'boolean' ? false : null };
  if (type === 'combobox' && rows.value.length === 0) {
    rows.value = [1, 2].map((key) => ({ key, value: '', label: '', stored: null }));
  }
}

const defaultInput = computed(() => {
  const field = defaultField(form.value.type, t('freeTextFields.form.default'), t(creating.value ? 'freeTextFields.form.defaultHintNew' : 'freeTextFields.form.defaultHint'));
  return field === null ? null : { ...field, value: form.value.defaultValue, readOnly: !canEdit.value };
});
const defaultValues = computed<Record<string, FieldValue>>({
  get: () => ({ defaultValue: form.value.defaultValue }),
  set: (values) => {
    form.value.defaultValue = values.defaultValue ?? null;
  },
});
const defaultErrors = computed((): Record<string, string> => {
  const code = active.value.errors.value.find((error) => error.field === 'defaultValue')?.code;
  return code === undefined ? {} : { defaultValue: code };
});

// Preview

const preview = computed(() => previewField(settings.value, entity.value, form.value.label.trim() || t('freeTextFields.form.previewLabel')));
const previewValues = ref<Record<string, FieldValue>>({ preview: null });
watch(() => [form.value.type, form.value.entity, form.value.defaultValue], () => {
  previewValues.value = { preview: preview.value?.value ?? null };
});

// Effects

const impact = shallowRef<FreeTextImpact | null>(null);
const impactState = ref<'idle' | 'loading' | 'failed'>('idle');
const typeChanged = computed(() => record.value !== null && (form.value.type !== record.value.type || (isSelection(form.value.type) && form.value.entity !== record.value.entity)));
const number = (value: number): string => formatNumber(value, undefined, locale.value);
let impactRun = 0;
let impactFor = '';
const impactKey = (): string => JSON.stringify([props.table, record.value?.name, form.value.type, form.value.entity]);

/** With the type also if it is the stored one: a table that shares the field can have another type */
async function fetchImpact(withType: boolean): Promise<FreeTextImpact> {
  const query = new URLSearchParams();
  if (withType) {
    query.set('type', form.value.type);
    if (isSelection(form.value.type) && form.value.entity !== null) {
      query.set('entity', form.value.entity);
    }
  }
  return session.api().get<FreeTextImpact>(`/attribute-tables/${props.table}/fields/${encodeURIComponent(record.value?.name ?? '')}/impact${withType ? `?${query.toString()}` : ''}`);
}

/** Numbers for the chosen type, also how often each choice is used */
async function loadImpact(): Promise<void> {
  impactRun += 1;
  const run = impactRun;
  impactFor = impactKey();
  if (record.value === null || !canEdit.value) {
    impactState.value = 'idle';
    return;
  }
  impactState.value = 'loading';
  try {
    const answer = await fetchImpact(true);
    if (run === impactRun) {
      impact.value = answer;
      impactState.value = 'idle';
    }
  } catch {
    if (run === impactRun) {
      impact.value = null;
      impactState.value = 'failed';
    }
  }
}
watch(() => [form.value.type, form.value.entity], () => {
  // Opening a field changes both as well, its numbers are already on the way
  if (ready.value && impactKey() !== impactFor) {
    void loadImpact();
  }
});

const loss = computed(() => (impact.value !== null ? impact.value.lost + impact.value.shortened : 0));
const impactTexts = computed(() => {
  const numbers = impact.value;
  if (numbers === null) {
    return [];
  }
  if (numbers.values === 0 && loss.value === 0) {
    return [t('freeTextFields.impact.noValues')];
  }
  const texts: string[] = [];
  if (numbers.lost > 0) {
    texts.push(t('freeTextFields.impact.lost', { count: number(numbers.lost) }, numbers.lost));
  }
  if (numbers.shortened > 0) {
    texts.push(t('freeTextFields.impact.shortened', { count: number(numbers.shortened) }, numbers.shortened));
  }
  if (numbers.unfit > 0) {
    texts.push(t(form.value.type === 'combobox' ? 'freeTextFields.impact.unfitCombobox' : 'freeTextFields.impact.unfitEntity', { count: number(numbers.unfit) }, numbers.unfit));
  }
  texts.push(t(texts.length === 0 ? 'freeTextFields.impact.allFit' : 'freeTextFields.impact.ofTotal', { values: number(numbers.values) }));
  if (numbers.translatedValues > 0) {
    texts.push(t('freeTextFields.impact.translated', { count: number(numbers.translatedValues) }));
  }
  return texts;
});

// Saving

const notice = shallowRef<FreeTextNotices | null>(null);

function ownProblem(problem: Problem): ProblemText | null {
  const key = `freeTextFields.problem.${problem.code ?? ''}`;
  const usages = (problem.usages ?? []).map((usage) => {
    const type = `usage.type.${usage.type}`;
    return `${te(type) ? t(type) : usage.type} (${number(usage.count)})`;
  }).join(', ');
  return te(key) ? [key, { usages }] : null;
}

const path = computed(() => `/attribute-tables/${props.table}/fields`);
const done = (answer: FreeTextDetail): void => {
  take(answer);
  notice.value = answer.notices ?? null;
};
const update = useSave<object, FreeTextDetail>({ path: () => `${path.value}/${encodeURIComponent(record.value?.name ?? '')}`, changed: () => record.value?.changed ?? null, done, problemKey: ownProblem });
const create = useSave<object, FreeTextDetail>({ method: 'post', path: () => path.value, changed: () => null, done, problemKey: ownProblem });

/** Questions before saving; the answer has the confirmation for the server, null: cancelled */
async function questions(): Promise<{ confirm?: string } | null> {
  const stored = record.value;
  if (stored === null) {
    return {};
  }
  if (body.value.name !== stored.name && !(await ask({
    title: t('freeTextFields.confirm.renameTitle'),
    text: t('freeTextFields.confirm.renameText', { from: stored.name, to: body.value.name }),
    confirmLabel: t('freeTextFields.confirm.renameConfirm'),
  }))) {
    return null;
  }
  if (loss.value > 0) {
    return await ask({
      title: t('freeTextFields.confirm.typeTitle'),
      text: [...impactTexts.value, t('freeTextFields.danger.final')].join(' '),
      confirmLabel: t('freeTextFields.confirm.typeConfirm'),
      danger: true,
      requireText: stored.name,
    }) ? { confirm: stored.name } : null;
  }
  const dropped = stored.type === 'combobox' && form.value.type === 'combobox' ? droppedOptions(stored.options, currentOptions.value, impact.value?.options ?? null) : [];
  if (dropped.length > 0 && !(await ask({
    title: t('freeTextFields.confirm.optionsTitle'),
    text: t('freeTextFields.confirm.optionsText', { options: dropped.map((option) => (option.count === null ? option.label : `${option.label} (${number(option.count)})`)).join(', ') }),
    confirmLabel: t('freeTextFields.confirm.optionsConfirm'),
  }))) {
    return null;
  }
  return {};
}

const asking = ref(false);
async function save(force = false): Promise<void> {
  if (asking.value || !canEdit.value) {
    return;
  }
  asking.value = true;
  actionMessage.value = null;
  // Empty rows are no choices
  rows.value = rows.value.filter((row) => row.label.trim() !== '' || row.value.trim() !== '');
  try {
    const answer = await questions();
    if (answer === null) {
      return;
    }
    const isNew = creating.value;
    const oldName = props.name;
    sentLocales = body.value.translations.map((entry) => entry.localeId);
    if (!(await active.value.save({ ...body.value, ...answer }, force))) {
      void loadImpact();
      return;
    }
    const message = active.value.message.value;
    if (record.value !== null && record.value.name !== oldName) {
      await router.replace({ name: 'free-text-field', params: { table: props.table, name: record.value.name } });
      update.message.value = isNew ? { type: 'success', text: t('freeTextFields.form.created') } : message;
    }
    void loadImpact();
  } finally {
    asking.value = false;
  }
}

// Emptying and deleting

const actionMessage = ref<SaveMessage | null>(null);
const working = ref<'reset' | 'delete' | null>(null);

function lossTexts(numbers: FreeTextImpact, values: number): string[] {
  const texts = [t('freeTextFields.danger.values', { count: number(values) }, values)];
  if (numbers.translatedValues > 0) {
    texts.push(t('freeTextFields.danger.translated', { count: number(numbers.translatedValues) }, numbers.translatedValues));
  }
  return texts;
}

async function remove(kind: 'reset' | 'delete'): Promise<void> {
  const stored = record.value;
  if (stored === null || working.value !== null) {
    return;
  }
  working.value = kind;
  actionMessage.value = null;
  const url = `${path.value}/${encodeURIComponent(stored.name)}`;
  const shared = tableLabels(list.value?.sharedWith ?? []);
  const label = stored.label || stored.name;
  try {
    const numbers = await fetchImpact(false);
    if (kind === 'delete' && numbers.usages.length > 0) {
      await ask({ title: t('freeTextFields.danger.deleteBlocked', { name: label }), text: t('freeTextFields.danger.deleteBlockedText'), confirmLabel: '', usages: numbers.usages, blocked: true });
      return;
    }
    const texts = kind === 'delete'
      ? [...lossTexts(numbers, numbers.values), ...(shared !== '' ? [t('freeTextFields.danger.deleteShared', { tables: shared })] : []), t('freeTextFields.danger.theme')]
      : [...lossTexts(numbers, numbers.tables.find((entry) => entry.table === props.table)?.values ?? 0), ...(shared !== '' ? [t('freeTextFields.danger.resetShared', { tables: shared })] : [])];
    if (!(await ask({
      title: t(kind === 'delete' ? 'freeTextFields.danger.deleteTitle' : 'freeTextFields.danger.resetTitle', { name: label }),
      text: [...texts, t('freeTextFields.danger.final')].join(' '),
      confirmLabel: t(kind === 'delete' ? 'freeTextFields.danger.deleteConfirm' : 'freeTextFields.danger.resetConfirm'),
      danger: true,
      requireText: stored.name,
    }))) {
      return;
    }
    const api = session.api();
    const answer = kind === 'delete'
      ? await api.delete<{ notices: FreeTextNotices }>(`${url}?confirm=${encodeURIComponent(stored.name)}`)
      : await api.post<{ notices: FreeTextNotices }>(`${url}/reset`, { confirm: stored.name });
    if (kind === 'delete' && answer.notices.modelsGenerated && !answer.notices.searchIndexRebuild) {
      ready.value = false;
      await router.push({ name: 'free-text-fields', params: { table: props.table } });
      return;
    }
    notice.value = answer.notices;
    if (kind === 'delete') {
      // The page stays for the hint, but the field is gone
      ready.value = false;
      deleted.value = true;
    } else {
      actionMessage.value = { type: 'success', text: t('freeTextFields.danger.resetDone') };
      void loadImpact();
    }
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    const text = ownProblem(error.problem) ?? problemKey(error.problem);
    actionMessage.value = { type: 'error', text: typeof text === 'string' ? t(text) : t(...text) };
  } finally {
    working.value = null;
  }
}
const deleted = ref(false);

onMounted(load);
watch(() => [props.table, props.name], () => {
  // after creating and renaming, the page already has the field
  if (props.name === undefined || props.name !== record.value?.name) {
    void load();
  }
});
useUnsavedChanges(() => dirty.value);
</script>

<template>
  <p class="mb-2"><router-link :to="{ name: 'free-text-fields', params: { table } }">{{ t('freeTextFields.form.back', { table: title }) }}</router-link></p>
  <PageHeader :title="creating ? t('freeTextFields.form.new', { table: title }) : t('freeTextFields.form.edit', { name: record?.label || name || '' })" preview>
    <template #actions>
      <v-btn v-if="ready && canEdit" color="primary" type="submit" form="free-text-field" :loading="active.saving.value || asking" :disabled="!dirty">{{ creating ? t('freeTextFields.create') : t('freeTextFields.save') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-if="notice && !notice.modelsGenerated" type="warning" variant="tonal" density="compact" class="mb-3" role="alert">{{ t('freeTextFields.notice.models') }}</v-alert>
  <v-alert v-if="notice?.searchIndexRebuild" type="info" variant="tonal" density="compact" class="mb-3" role="status">{{ t('freeTextFields.notice.searchIndex') }}</v-alert>

  <v-alert v-if="loadError" type="warning" variant="tonal" role="alert">{{ loadError }} <v-btn size="small" variant="text" @click="load">{{ t('freeTextFields.retry') }}</v-btn></v-alert>
  <v-progress-linear v-else-if="!ready && !deleted" indeterminate :aria-label="t('freeTextFields.loading')" />
  <template v-else-if="ready">
    <SaveMessages :message="actionMessage ?? active.message.value" :conflict="active.conflict.value" @reload="load" @force="save(true)" />
    <v-alert v-if="!mayUpdate" type="info" variant="tonal" density="compact" class="mb-3">{{ t('freeTextFields.readOnlyRight') }}</v-alert>
    <v-alert v-else-if="record?.kind === 'system'" type="info" variant="tonal" density="compact" class="mb-3">{{ t('freeTextFields.form.locked') }}</v-alert>
    <v-alert v-else-if="record?.kind === 'core'" type="info" variant="tonal" density="compact" class="mb-3">{{ t('freeTextFields.form.prepared') }}</v-alert>
    <v-alert v-if="canEdit && (list?.sharedWith.length ?? 0) > 0" type="info" variant="tonal" density="compact" class="mb-3">{{ t('freeTextFields.list.shared', { tables: tableLabels(list?.sharedWith ?? []) }) }}</v-alert>

    <div class="layout">
      <form id="free-text-field" class="layout__main" novalidate @submit.prevent="save()">
        <v-card class="mb-4">
          <v-card-title tag="h2">{{ t('freeTextFields.form.general') }}</v-card-title>
          <v-card-text class="fields">
            <v-text-field v-model="form.label" :label="`${t('freeTextFields.form.label')} *`" maxlength="255" :hint="t('freeTextFields.form.labelHint')" persistent-hint :readonly="!canEdit" :error-messages="errorTexts('label')" />
            <v-text-field v-model="form.name" :label="`${t('freeTextFields.form.name')} *`" maxlength="64" spellcheck="false" autocapitalize="off" :hint="nameHint" persistent-hint :readonly="!canRename" :error-messages="nameMessages" @update:model-value="nameTyped = $event !== ''" />
            <v-select :model-value="form.type" :items="typeItems" :label="t('freeTextFields.form.type')" :hint="t(`freeTextFields.typeText.${form.type}`)" persistent-hint :readonly="!canEdit" :error-messages="errorTexts('type')" @update:model-value="setType" />
            <v-autocomplete v-if="isSelection(form.type)" v-model="form.entity" :items="entityItems" :label="`${t('freeTextFields.form.entity')} *`" :hint="t('freeTextFields.form.entityHint')" persistent-hint :readonly="!canEdit" :error-messages="errorTexts('entity')" />

            <div v-if="typeChanged || loss > 0" aria-live="polite">
              <v-progress-linear v-if="impactState === 'loading'" indeterminate :aria-label="t('freeTextFields.impact.loading')" />
              <v-alert v-else-if="impactState === 'failed'" type="warning" variant="tonal" density="compact">{{ t('freeTextFields.impact.failed') }} <v-btn size="small" variant="text" @click="loadImpact">{{ t('freeTextFields.retry') }}</v-btn></v-alert>
              <v-alert v-else-if="impact" :type="loss > 0 ? 'warning' : 'info'" variant="tonal" density="compact" :title="t('freeTextFields.impact.changeTitle')">
                <ul class="ps-4"><li v-for="text in impactTexts" :key="text">{{ text }}</li></ul>
              </v-alert>
            </div>

            <FieldOptions v-if="form.type === 'combobox'" v-model:rows="rows" :errors="errorTexts" :counts="impact?.options ?? null" :readonly="!canEdit" />
            <ConfigForm v-if="defaultInput" v-model="defaultValues" :fields="[defaultInput]" :errors="defaultErrors" :reset="new Set()" :resettable="false" />
            <p v-else-if="!isSelection(form.type) && form.type !== 'combobox'" class="text-body-2 text-medium-emphasis mb-0">{{ t('freeTextFields.form.noDefault') }}</p>
          </v-card-text>
        </v-card>

        <v-card class="mb-4">
          <v-card-title tag="h2">{{ t('freeTextFields.form.help') }}</v-card-title>
          <v-card-text class="fields">
            <v-text-field v-model="form.supportText" :label="t('freeTextFields.form.supportText')" maxlength="500" :hint="t('freeTextFields.form.supportTextHint')" persistent-hint :readonly="!canEdit" :error-messages="errorTexts('supportText')" />
            <v-textarea v-model="form.helpText" :label="t('freeTextFields.form.helpText')" rows="2" auto-grow maxlength="10000" :hint="t('freeTextFields.form.helpTextHint')" persistent-hint :readonly="!canEdit" :error-messages="errorTexts('helpText')" />
          </v-card-text>
        </v-card>

        <v-card class="mb-4">
          <v-card-title tag="h2">{{ t('freeTextFields.form.display') }}</v-card-title>
          <v-card-text class="fields">
            <v-switch v-model="form.displayInBackend" color="primary" :label="t('freeTextFields.form.visible')" :hint="t('freeTextFields.form.visibleHint')" persistent-hint :readonly="!canEdit" />
            <v-switch v-model="form.readOnly" color="primary" :label="t('freeTextFields.form.readOnly')" :hint="t('freeTextFields.form.readOnlyHint')" persistent-hint :readonly="!canEdit" />
            <v-switch v-model="form.translatable" color="primary" :label="t('freeTextFields.form.translatable')" :hint="t('freeTextFields.form.translatableHint')" persistent-hint :readonly="!canEdit" />
            <v-text-field v-model="position" type="number" min="0" max="1000000" :label="t('freeTextFields.form.position')" :hint="t('freeTextFields.form.positionHint')" persistent-hint :readonly="!canEdit" :error-messages="errorTexts('position')" class="position" />
          </v-card-text>
        </v-card>

        <FieldTranslations v-if="(options?.locales.length ?? 0) > 1" v-model="translations" :locales="options?.locales ?? []" :base="settings" :errors="translationErrors" :readonly="!canEdit" />
      </form>

      <div class="layout__side">
        <v-card class="mb-4">
          <v-card-title tag="h2">{{ t('freeTextFields.form.preview') }}</v-card-title>
          <v-card-text>
            <p class="text-body-2 text-medium-emphasis">{{ t('freeTextFields.form.previewText') }}</p>
            <v-alert v-if="!form.displayInBackend" type="info" variant="tonal" density="compact" class="mb-3">{{ t('freeTextFields.form.previewHidden') }}</v-alert>
            <ConfigForm v-if="preview" :key="`${form.type}-${form.entity ?? ''}`" v-model="previewValues" :fields="[preview]" :errors="{}" :reset="new Set()" :resettable="false" />
            <v-alert v-else type="info" variant="tonal" density="compact">{{ t(form.entity === null ? 'freeTextFields.form.previewEntity' : 'freeTextFields.form.previewClassic') }}</v-alert>
          </v-card-text>
        </v-card>

        <v-card v-if="record && canEdit">
          <v-card-title tag="h2">{{ t('freeTextFields.danger.title') }}</v-card-title>
          <v-card-text class="fields">
            <div>
              <p class="text-body-2">{{ t('freeTextFields.danger.resetText') }}</p>
              <v-btn variant="tonal" size="small" :loading="working === 'reset'" :disabled="working !== null || active.saving.value" @click="remove('reset')">{{ t('freeTextFields.danger.reset') }}</v-btn>
            </div>
            <div v-if="record.permissions.delete">
              <p class="text-body-2">{{ t('freeTextFields.danger.deleteText') }}</p>
              <v-btn variant="tonal" color="error" size="small" :loading="working === 'delete'" :disabled="working !== null || active.saving.value" @click="remove('delete')">{{ t('freeTextFields.danger.delete') }}</v-btn>
            </div>
          </v-card-text>
        </v-card>
      </div>
    </div>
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
.position {
  max-width: 220px;
}
</style>

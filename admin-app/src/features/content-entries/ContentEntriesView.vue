<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Entries of one content type (docs/backend/content-entries.md): the description of the type decides on columns and
// filters.
import { mdiDeleteOutline, mdiPlus } from '@mdi/js';
import { computed, ref, shallowRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { UsagePreview } from '../../api/types/common';
import type { ContentEntryDeleteResult, ContentEntryForm, ContentEntryListItem } from '../../api/types/content-entries';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { useConfirm } from '../../composables/confirm';
import { useDelete } from '../../composables/useDelete';
import { problemKey } from '../../composables/useSave';
import { findMenuItem } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { pluginChecks } from '../../usages';
import { chunks, sendParts } from '../manufacturers/manufacturers';
import { entryColumns, entryFilters, hiddenColumns, titleColumn } from './contentEntries';
import EntryProblem from './EntryProblem.vue';
import { entryRight } from './rights';
import { useEntryTexts } from './useEntryTexts';

const props = defineProps<{ name: string }>();
const { t } = useI18n();
const session = useSessionStore();
const ask = useConfirm();
const texts = useEntryTexts();

const form = shallowRef<ContentEntryForm | null>(null);
const problem = shallowRef<ApiError | null>(null);
const list = ref<{ reload: () => Promise<void> } | null>(null);
const selected = ref<unknown[]>([]);
const working = ref(false);
const messages = ref<Array<{ type: 'success' | 'warning' | 'error'; text: string }>>([]);
const row = (item: unknown): ContentEntryListItem => item as ContentEntryListItem;

const mayCreate = computed(() => session.can(entryRight(props.name), 'create'));
const mayDelete = computed(() => session.can(entryRight(props.name), 'delete'));
/** Not for a type that does not exist: the link would lead nowhere */
const mayManage = computed(() => session.can('contenttypemanager', 'read') && problem.value?.status !== 404);
const path = computed(() => `/content-entries/${encodeURIComponent(props.name)}`);
const classicTo = computed(() => {
  const id = form.value?.menuId ?? null;
  return id !== null && findMenuItem(session.menu, id) !== null ? { name: 'legacy', params: { id: String(id) } } : null;
});

const title = computed(() => (form.value ? titleColumn(form.value) : 'id'));
const columns = computed(() => (form.value === null ? [] : [
  ...entryColumns(form.value, texts.value),
  ...(mayDelete.value ? [{ key: 'actions', title: t('contentEntries.actions'), align: 'end' as const, exportColumns: [] }] : []),
]));
const hidden = computed(() => (form.value ? hiddenColumns(form.value) : []));
const filters = computed(() => (form.value ? entryFilters(form.value) : []));

async function load(): Promise<void> {
  const { name } = props;
  form.value = null;
  problem.value = null;
  selected.value = [];
  messages.value = [];
  try {
    const answer = await session.api().get<ContentEntryForm>(`${path.value}/form`);
    if (name === props.name) {
      form.value = answer;
    }
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    if (name === props.name) {
      problem.value = error;
    }
  }
}
watch(() => props.name, load, { immediate: true });

const remover = computed(() => form.value?.recordType ?? '');
const { remove, busy, error } = useDelete({
  type: () => remover.value,
  path: (id) => `${path.value}/${id}`,
  text: () => t('contentEntries.delete.text'),
  done: () => void list.value?.reload(),
});

async function deleteSelected(): Promise<void> {
  if (working.value || selected.value.length === 0) {
    return;
  }
  messages.value = [];
  working.value = true;
  try {
    await deleteIds(selected.value.map(Number));
  } catch (e) {
    if (!(e instanceof ApiError)) {
      throw e;
    }
    messages.value.push({ type: 'error', text: t(problemKey(e.problem)) });
  } finally {
    working.value = false;
  }
}

async function deleteIds(ids: number[]): Promise<void> {
  const usages: UsagePreview['data'] = [];
  for (const part of chunks(ids)) {
    usages.push(...(await session.api().get<UsagePreview>(`/usages/${remover.value}?${new URLSearchParams(part.map((id) => ['ids[]', String(id)]))}`)).data);
  }
  const linked = usages.filter((item) => item.usages.length > 0);
  const linkedIds = linked.map((item) => item.id);
  const checks = pluginChecks(usages);
  const confirmed = await ask({
    title: t('contentEntries.confirm.title', ids.length),
    text: [t('contentEntries.confirm.text'), ...(linked.length > 0 ? [t('contentEntries.confirm.linked', linked.length)] : [])].join(' '),
    confirmLabel: t('contentEntries.delete.action'),
    danger: true,
    usages: checks.length > 0 ? checks : linked.flatMap((item) => item.usages),
    blocked: checks.length > 0,
  });
  if (!confirmed) {
    return;
  }
  const answers: ContentEntryDeleteResult[] = [];
  try {
    // Separately: only for the linked ones the user has agreed that they disappear elsewhere too
    await sendParts(
      [
        ...chunks(ids.filter((id) => !linkedIds.includes(id))).map((part) => ({ ids: part, force: false })),
        ...chunks(linkedIds).map((part) => ({ ids: part, force: true })),
      ],
      (part) => session.api().post<ContentEntryDeleteResult>(`${path.value}/delete`, part),
      answers,
    );
  } finally {
    const deleted = answers.flatMap((answer) => answer.deleted).length;
    const kept = answers.flatMap((answer) => answer.inUse).map((item) => item.name);
    if (deleted > 0) {
      messages.value.push({ type: 'success', text: t('contentEntries.deleted', deleted) });
    }
    if (kept.length > 0) {
      messages.value.push({ type: 'warning', text: t('contentEntries.kept', { names: kept.join(', ') }) });
    }
    selected.value = [];
    await list.value?.reload();
  }
}
</script>

<template>
  <PageHeader :title="form?.label ?? name" :subtitle="form ? t(form.showInFrontend ? 'contentEntries.intro' : 'contentEntries.introHidden') : undefined" preview :classic-to="classicTo">
    <template #actions>
      <v-btn v-if="mayManage" variant="text" :to="{ name: 'content-type', params: { name } }">{{ t('contentEntries.manage') }}</v-btn>
      <v-btn v-if="form && mayCreate" color="primary" variant="flat" :prepend-icon="mdiPlus" :to="{ name: 'content-entry-new', params: { name } }">{{ t('contentEntries.create') }}</v-btn>
    </template>
  </PageHeader>

  <EntryProblem v-if="problem" :error="problem" @retry="load" />
  <v-progress-linear v-else-if="form === null" indeterminate :aria-label="t('contentEntries.loading')" />

  <template v-else>
    <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ error }}</v-alert>
    <v-alert v-for="message in messages" :key="message.text" :type="message.type" variant="tonal" density="compact" class="mb-2" :role="message.type === 'success' ? 'status' : 'alert'">{{ message.text }}</v-alert>

    <ResourceList :key="form.name" ref="list" v-model:selected="selected" :resource="path" item-key="id" :columns="columns" :hidden-columns="hidden" :filters="filters" :search-label="t('contentEntries.search')" :empty-text="t('contentEntries.empty')" column-chooser exportable views :selectable="mayDelete">
      <template #bulk>
        <v-btn variant="tonal" color="error" size="small" :prepend-icon="mdiDeleteOutline" :loading="working" @click="deleteSelected">{{ t('contentEntries.deleteSelected') }}</v-btn>
      </template>
      <template #[`item.${title}`]="{ item }">
        <router-link :to="{ name: 'content-entry', params: { name, id: String(row(item).id) } }">{{ title === 'id' ? row(item).id : row(item).label }}</router-link>
      </template>
      <template #[`item.actions`]="{ item }">
        <v-btn :icon="mdiDeleteOutline" size="small" variant="text" :disabled="busy || working" :aria-label="t('contentEntries.removeNamed', { name: row(item).label })" :title="t('contentEntries.delete.action')" @click="remove(row(item).id, row(item).label)" />
      </template>
    </ResourceList>
  </template>
</template>

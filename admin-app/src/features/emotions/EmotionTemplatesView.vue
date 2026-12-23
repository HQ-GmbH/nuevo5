<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Templates of the shopping worlds: a name for a file of the theme (docs/backend/emotions.md). A shop has a handful, so
// there are no pages.
import { mdiContentCopy, mdiDeleteOutline, mdiPencilOutline, mdiPlus } from '@mdi/js';
import { computed, onMounted, ref, shallowRef } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { EmotionTemplate } from '../../api/types/emotions';
import PageHeader from '../../components/PageHeader.vue';
import { useConfirm } from '../../composables/confirm';
import { useDelete } from '../../composables/useDelete';
import { problemKey } from '../../composables/useSave';
import { useRemovalFocus } from '../../focus';
import { useSessionStore } from '../../stores/session';
import { chunks, sendParts } from '../manufacturers/manufacturers';
import EmotionTemplateDialog from './EmotionTemplateDialog.vue';
import { nameList } from './hints';

const { t } = useI18n();
const session = useSessionStore();
const ask = useConfirm();

const templates = shallowRef<EmotionTemplate[]>([]);
const loading = ref(false);
const loadError = ref<string | null>(null);
const messages = ref<Array<{ type: 'success' | 'warning' | 'error'; text: string }>>([]);
const selected = ref<number[]>([]);
const mayCreate = computed(() => session.can('emotion', 'create'));
const mayUpdate = computed(() => session.can('emotion', 'update'));
const mayDelete = computed(() => session.can('emotion', 'delete'));
const deletable = (template: EmotionTemplate): boolean => mayDelete.value && !template.protected && template.usageCount === 0;

async function load(): Promise<void> {
  loading.value = true;
  loadError.value = null;
  try {
    templates.value = (await session.api().get<{ data: EmotionTemplate[] }>('/emotion-templates')).data;
    selected.value = selected.value.filter((id) => templates.value.some((template) => template.id === id && deletable(template)));
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    loadError.value = t(problemKey(error.problem));
  } finally {
    loading.value = false;
  }
}
onMounted(() => void load());

// Create, change, copy

const editing = ref(false);
const current = shallowRef<EmotionTemplate | null>(null);
function edit(template: EmotionTemplate | null): void {
  current.value = template;
  editing.value = true;
}
async function saved(template: EmotionTemplate): Promise<void> {
  messages.value = [{ type: 'success', text: t(current.value === null ? 'emotions.template.created' : 'emotions.template.saved', { name: template.name }) }];
  await load();
}

const copying = ref(false);
async function copy(template: EmotionTemplate): Promise<void> {
  if (copying.value) {
    return;
  }
  copying.value = true;
  messages.value = [];
  try {
    const answer = await session.api().post<EmotionTemplate>(`/emotion-templates/${template.id}/duplicate`, {});
    await load();
    messages.value = [{ type: 'success', text: t('emotions.template.copied', { name: answer.name }) }];
    if (mayUpdate.value) {
      edit(answer);
    }
  } catch (error) {
    report(error);
  } finally {
    copying.value = false;
  }
}

function report(error: unknown): void {
  if (!(error instanceof ApiError)) {
    throw error;
  }
  messages.value.push({ type: 'error', text: t(error.problem.code === 'protected' ? 'emotions.template.protected' : problemKey(error.problem)) });
}

// Delete

const rows = ref<HTMLElement | null>(null);
const { remember, restore } = useRemovalFocus(() => rows.value);

const { remove, busy, error: deleteError } = useDelete({
  type: 'emotion-template',
  path: (id) => `/emotion-templates/${id}`,
  text: () => t('emotions.template.deleteText'),
  done: () => {
    messages.value = [{ type: 'success', text: t('emotions.template.deleted', 1) }];
    void load().then(restore);
  },
  problemKey: (problem) => (problem.code === 'protected' ? 'emotions.template.protected' : null),
});

const deleting = ref(false);
async function removeSelected(): Promise<void> {
  const ids = [...selected.value];
  messages.value = [];
  if (deleting.value || !await ask({ title: t('emotions.template.deleteTitle', ids.length), text: t('emotions.template.deleteText'), confirmLabel: t('emotions.delete'), danger: true })) {
    return;
  }
  deleting.value = true;
  const answers: Array<{ results: Array<{ id: number; status: 'deleted' | 'blocked' | 'protected' | 'not_found' }> }> = [];
  try {
    await sendParts(chunks(ids), (part) => session.api().post<(typeof answers)[number]>('/emotion-templates/batch-delete', { ids: part }), answers);
  } catch (error) {
    report(error);
  } finally {
    const results = answers.flatMap((answer) => answer.results);
    const gone = results.filter(({ status }) => status === 'deleted' || status === 'not_found').length;
    const kept = results.filter(({ status }) => status === 'blocked' || status === 'protected').map(({ id }) => templates.value.find((template) => template.id === id)?.name ?? String(id));
    if (gone > 0) {
      messages.value.push({ type: 'success', text: t('emotions.template.deleted', gone) });
    }
    if (kept.length > 0) {
      messages.value.push({ type: 'warning', text: t('emotions.template.kept', { names: nameList(kept, t) }) });
    }
    selected.value = [];
    deleting.value = false;
    await load();
    await restore();
  }
}
</script>

<template>
  <PageHeader :title="t('emotions.template.title')" :subtitle="t('emotions.template.subtitle')" preview :preview-label="t('page.newView')">
    <template #actions>
      <v-btn variant="text" :to="{ name: 'emotions' }">{{ t('emotions.settings.all') }}</v-btn>
      <v-btn v-if="mayCreate" color="primary" variant="flat" :prepend-icon="mdiPlus" @click="edit(null)">{{ t('emotions.template.create') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-if="loadError" type="warning" variant="tonal" class="mb-3" role="alert">
    {{ loadError }}
    <v-btn size="small" variant="text" @click="load">{{ t('emotions.template.retry') }}</v-btn>
  </v-alert>
  <v-alert v-if="deleteError" type="error" variant="tonal" density="compact" class="mb-2" role="alert">{{ deleteError }}</v-alert>
  <v-alert v-for="message in messages" :key="message.text" :type="message.type" variant="tonal" density="compact" class="mb-2" :role="message.type === 'success' ? 'status' : 'alert'">{{ message.text }}</v-alert>
  <v-progress-linear v-if="loading" indeterminate :aria-label="t('emotions.template.loading')" />

  <div ref="rows">
    <v-card v-if="templates.length > 0">
      <div v-if="selected.length > 0" class="d-flex flex-wrap align-center ga-3 pa-3">
        <span aria-live="polite">{{ t('emotions.template.selected', selected.length) }}</span>
        <v-btn variant="tonal" color="error" size="small" :prepend-icon="mdiDeleteOutline" :loading="deleting" @click="removeSelected">{{ t('emotions.delete') }}</v-btn>
      </div>
      <v-table density="comfortable">
        <thead>
          <tr>
            <th v-if="mayDelete" scope="col"><span class="d-sr-only">{{ t('emotions.template.choice') }}</span></th>
            <th scope="col">{{ t('emotions.template.name') }}</th>
            <th scope="col">{{ t('emotions.template.file') }}</th>
            <th scope="col">{{ t('emotions.template.usage') }}</th>
            <th scope="col" class="text-end">{{ t('emotions.template.actions') }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="template in templates" :key="template.id">
            <td v-if="mayDelete">
              <v-checkbox-btn v-if="deletable(template)" v-model="selected" :value="template.id" :aria-label="t('emotions.template.select', { name: template.name })" />
            </td>
            <td class="name">{{ template.name }}</td>
            <td class="name">
              {{ template.file }}
              <span v-if="template.missingIn.length > 0" class="d-block text-body-2 text-warning">{{ t('emotions.template.missing', { themes: template.missingIn.join(', ') }) }}</span>
            </td>
            <td>
              <router-link v-if="template.usageCount > 0" :to="{ name: 'emotions', query: { 'f.templateId': String(template.id) } }" :aria-label="t('emotions.template.usageOf', { count: template.usageCount, name: template.name })">{{ template.usageCount }}</router-link>
              <template v-else>0</template>
            </td>
            <td class="text-end actions">
              <v-btn v-if="mayUpdate" :icon="mdiPencilOutline" variant="text" size="small" :aria-label="t('emotions.template.editOf', { name: template.name })" @click="edit(template)" />
              <v-btn v-if="mayCreate" :icon="mdiContentCopy" variant="text" size="small" :disabled="copying" :aria-label="t('emotions.template.copyOf', { name: template.name })" @click="copy(template)" />
              <v-btn v-if="deletable(template)" data-action="remove" :icon="mdiDeleteOutline" variant="text" size="small" color="error" :disabled="busy" :aria-label="t('emotions.template.deleteOf', { name: template.name })" @click="(event: MouseEvent) => { remember(event); messages = []; void remove(template.id, template.name); }" />
            </td>
          </tr>
        </tbody>
      </v-table>
    </v-card>
  </div>
  <p v-if="templates.length > 0" class="text-body-2 text-medium-emphasis mt-3">{{ t('emotions.template.note') }} {{ t('emotions.template.standard') }}</p>

  <EmotionTemplateDialog v-model:open="editing" :template="current" @saved="saved" @reload="load" />
</template>

<style scoped>
.name {
  min-width: 140px;
  overflow-wrap: anywhere;
}
.actions {
  white-space: nowrap;
}
</style>

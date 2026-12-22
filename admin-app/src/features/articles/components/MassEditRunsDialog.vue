<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Runs of the mass editing (C3c12), in place of the backups of the Ext JS module: continue, restore or delete.
import { mdiDelete } from '@mdi/js';
import { ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../../api/client';
import { runProgress, type MassEditFieldsResponse, type MassEditRun } from '../articleMassEdit';
import { formatDateTime } from '../../integration-tokens/integrationTokens';
import { useSessionStore } from '../../../stores/session';

const open = defineModel<boolean>({ default: false });
const emit = defineEmits<{ resume: [run: MassEditRun] }>();
const { t, locale } = useI18n();
const session = useSessionStore();

const runs = ref<MassEditRun[]>([]);
const canDelete = ref(false);
const loading = ref(false);
const error = ref<string | null>(null);
const confirm = ref<MassEditRun | null>(null);

watch(open, async (value) => {
  if (value) {
    await load();
  }
}, { immediate: true });

async function load(): Promise<void> {
  loading.value = true;
  error.value = null;
  try {
    const [result, fields] = await Promise.all([
      session.api().get<{ items: MassEditRun[] }>('/articles/mass-edit/runs'),
      session.api().get<MassEditFieldsResponse>('/articles/mass-edit/fields'),
    ]);
    runs.value = result.items;
    canDelete.value = fields.canDelete;
  } catch {
    error.value = t('massEdit.runs.loadFailed');
  } finally {
    loading.value = false;
  }
}

async function remove(run: MassEditRun): Promise<void> {
  try {
    await session.api().delete(`/articles/mass-edit/runs/${run.id}`);
    confirm.value = null;
    await load();
  } catch (e) {
    confirm.value = null;
    error.value = e instanceof ApiError && e.problem.status === 409 ? t('massEdit.conflict.busy') : t('massEdit.runs.deleteFailed');
  }
}
</script>

<template>
  <v-dialog v-model="open" max-width="900" scrollable>
    <v-card>
      <v-card-title tag="h2">{{ t('massEdit.runs.title') }}</v-card-title>
      <v-card-text>
        <p class="mb-2">{{ t('massEdit.runs.intro') }}</p>
        <v-alert v-if="error" type="warning" variant="tonal" class="mb-2" role="alert">{{ error }}</v-alert>
        <v-progress-linear v-if="loading" indeterminate class="mb-2" :aria-label="t('massEdit.runs.loading')" />
        <p v-if="!loading && runs.length === 0">{{ t('massEdit.runs.none') }}</p>
        <v-table v-else density="compact">
          <thead>
            <tr>
              <th scope="col">{{ t('massEdit.runs.created') }}</th>
              <th scope="col">{{ t('massEdit.runs.user') }}</th>
              <th scope="col">{{ t('massEdit.runs.changes') }}</th>
              <th scope="col">{{ t('massEdit.runs.state') }}</th>
              <th scope="col"><span class="d-sr-only">{{ t('massEdit.runs.actions') }}</span></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="run in runs" :key="run.id">
              <td>{{ formatDateTime(run.createdAt, locale) }}</td>
              <td>{{ run.userName }}</td>
              <td>{{ t('massEdit.runs.summary', { operations: run.operations.length, rows: run.total }) }}</td>
              <td>
                {{ t(`massEdit.runs.status.${run.status}`) }} ({{ runProgress(run) }} %)
                <span v-if="run.counts.failed > 0" class="text-error">· {{ t('massEdit.runs.failed', run.counts.failed) }}</span>
              </td>
              <td class="text-no-wrap">
                <v-btn size="small" variant="text" @click="emit('resume', run); open = false">{{ t('massEdit.runs.open') }}</v-btn>
                <v-btn v-if="canDelete" :icon="mdiDelete" size="small" variant="text" :aria-label="t('massEdit.runs.delete', { id: run.id })" :title="t('massEdit.runs.delete', { id: run.id })" @click="confirm = run" />
              </td>
            </tr>
          </tbody>
        </v-table>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn @click="open = false">{{ t('massEdit.close') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>

  <v-dialog :model-value="confirm !== null" max-width="480" @update:model-value="confirm = $event ? confirm : null">
    <v-card>
      <v-card-title tag="h2">{{ t('massEdit.runs.deleteTitle') }}</v-card-title>
      <v-card-text>{{ t('massEdit.runs.deleteText') }}</v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn @click="confirm = null">{{ t('massEdit.cancel') }}</v-btn>
        <v-btn color="error" @click="confirm && remove(confirm)">{{ t('massEdit.runs.deleteConfirm') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

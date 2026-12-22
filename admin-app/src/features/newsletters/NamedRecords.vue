<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Short list of records with one or two texts, edited in a dialog: groups of recipients, senders.
import { mdiDeleteOutline, mdiPencilOutline, mdiPlus } from '@mdi/js';
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import { useDelete } from '../../composables/useDelete';
import { problemKey } from '../../composables/useSave';
import { useSessionStore } from '../../stores/session';

type NamedRecord = { id: number; name: string } & Record<string, unknown>;

const props = defineProps<{
  path: string;
  /** Section of the texts below "newsletters" */
  kind: 'groups' | 'senders';
  usageType: string;
  columns: Array<{ key: string; title: string; text?: (value: unknown) => string }>;
  fields: Array<'name' | 'email'>;
}>();
const { t, te } = useI18n();
const session = useSessionStore();

const records = ref<NamedRecord[]>([]);
const loaded = ref(false);
const problem = ref<string | null>(null);
const canWrite = computed(() => session.can('newslettermanager', 'write'));
const canDelete = computed(() => session.can('newslettermanager', 'delete'));

async function load(): Promise<void> {
  problem.value = null;
  try {
    records.value = (await session.api().get<{ data: NamedRecord[] }>(props.path)).data;
    loaded.value = true;
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    problem.value = t(problemKey(error.problem));
  }
}
onMounted(load);

const open = ref(false);
const saving = ref(false);
const id = ref<number | null>(null);
const edit = ref<Record<string, string>>({});
const errors = ref<Record<string, string>>({});

function start(record: NamedRecord | null): void {
  id.value = record?.id ?? null;
  edit.value = Object.fromEntries(props.fields.map((field) => [field, String(record?.[field] ?? '')]));
  errors.value = {};
  open.value = true;
}

async function save(): Promise<void> {
  saving.value = true;
  errors.value = {};
  const body = Object.fromEntries(props.fields.map((field) => [field, (edit.value[field] ?? '').trim()]));
  try {
    await (id.value === null ? session.api().post(props.path, body) : session.api().put(`${props.path}/${id.value}`, body));
    open.value = false;
    await load();
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    errors.value = error.problem.status === 422 && error.problem.errors
      ? Object.fromEntries(error.problem.errors.map(({ field, code }) => [field, field === 'email' && code === 'invalid' ? t('newsletters.invalidMail') : t(te(`form.error.${code}`) ? `form.error.${code}` : 'form.error.invalid')]))
      : { general: t(problemKey(error.problem)) };
  } finally {
    saving.value = false;
  }
}

const { remove, busy, error: deleteError } = useDelete({
  type: props.usageType,
  path: (record) => `${props.path}/${record}`,
  text: () => t(`newsletters.${props.kind}.deleteText`),
  done: () => void load(),
});
</script>

<template>
  <v-card tag="section" class="mb-4">
    <v-card-title tag="h2">{{ t(`newsletters.${kind}.heading`) }}</v-card-title>
    <v-card-text>
      <p class="mb-3">{{ t(`newsletters.${kind}.text`) }}</p>
      <v-alert v-if="problem ?? deleteError" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ problem ?? deleteError }}</v-alert>
      <v-btn v-if="canWrite" variant="tonal" size="small" class="mb-3" :prepend-icon="mdiPlus" @click="start(null)">{{ t(`newsletters.${kind}.add`) }}</v-btn>
      <p v-if="loaded && records.length === 0">{{ t(`newsletters.${kind}.empty`) }}</p>
      <v-table v-else-if="loaded" density="comfortable">
        <thead>
          <tr>
            <th v-for="column in columns" :key="column.key" scope="col">{{ column.title }}</th>
            <th v-if="canWrite || canDelete" scope="col"><span class="d-sr-only">{{ t('newsletters.more') }}</span></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="record in records" :key="record.id">
            <td v-for="column in columns" :key="column.key" class="value">{{ column.text ? column.text(record[column.key]) : record[column.key] }}</td>
            <td v-if="canWrite || canDelete" class="text-end text-no-wrap">
              <v-btn v-if="canWrite" :icon="mdiPencilOutline" variant="text" size="small" :aria-label="t('newsletters.editRecord', { name: record.name })" @click="start(record)" />
              <v-btn v-if="canDelete" :icon="mdiDeleteOutline" variant="text" size="small" :disabled="busy" :aria-label="t('newsletters.deleteRecord', { name: record.name })" @click="remove(record.id, record.name)" />
            </td>
          </tr>
        </tbody>
      </v-table>
    </v-card-text>
  </v-card>

  <v-dialog v-model="open" max-width="520">
    <v-card>
      <v-card-title tag="h2">{{ t(id === null ? `newsletters.${kind}.add` : `newsletters.${kind}.edit`) }}</v-card-title>
      <v-form @submit.prevent="save">
        <v-card-text>
          <v-alert v-if="errors.general" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ errors.general }}</v-alert>
          <v-text-field v-for="(field, index) in fields" :key="field" v-model="edit[field]" :type="field === 'email' ? 'email' : 'text'" :autofocus="index === 0" required aria-required="true" maxlength="255" autocomplete="off" :label="t(`newsletters.${kind}.${field}`)" :hint="t(`newsletters.${kind}.${field}Hint`)" persistent-hint class="mb-3" :error-messages="errors[field]" />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="open = false">{{ t('newsletters.close') }}</v-btn>
          <v-btn type="submit" color="primary" variant="flat" :loading="saving">{{ t('newsletters.save') }}</v-btn>
        </v-card-actions>
      </v-form>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.value {
  overflow-wrap: anywhere;
}
</style>

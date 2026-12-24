<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Downloads (ESD) of an article (C3c11), as the tab "ESD" of the Ext JS article module: one download per variant,
// a file of the ESD folder of the core (choose or upload), serial numbers (add, show free and assigned ones, delete
// free ones). Every action saves at once, as there. Serial numbers are confidential: the list loads only on request.
import { computed, inject, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../../api/client';
import {
  MAX_SERIALS, formatSize, parseSerials, variantLabel, type ArticleEsd, type ArticleEsdEntry, type EsdFile, type EsdSerialPage, type SerialCounts,
} from '../articleEsd';
import { apiUrl, type AdminConfig } from '../../../config';
import { formatDate } from '../../customers/customers';
import { reportDirtyPart } from '../../../composables/useDirtyParts';
import { useDiscardQuestion } from '../../../composables/useUnsavedChanges';
import { useSessionStore } from '../../../stores/session';

const props = defineProps<{ articleId: number }>();
const { t, te, locale } = useI18n();
const session = useSessionStore();
const config = inject<AdminConfig>('config')!;

const data = ref<ArticleEsd | null>(null);
const loadError = ref<string | null>(null);
const message = ref<{ type: 'success' | 'error' | 'warning' | 'info'; text: string } | null>(null);
const busy = ref(false);

// creating
const candidateId = ref<number | null>(null);
const candidateSearch = ref('');

// editing one ESD
const selectedId = ref<number | null>(null);
const files = ref<EsdFile[] | null>(null);
const edit = ref<{ file: string | null; hasSerials: boolean }>({ file: null, hasSerials: false });
const upload = ref<File | null>(null);
const uploading = ref(false);
const existing = ref<string | null>(null);

// serial numbers
const serialText = ref('');
const showSerials = ref(false);
const serialPage = ref<EsdSerialPage | null>(null);
const counts = ref<SerialCounts | null>(null);
const serialState = ref<'all' | 'free' | 'used'>('all');
const serialSearch = ref('');
const page = ref(1);
const chosen = ref<number[]>([]);

// confirmation
const confirm = ref<{ kind: 'remove' | 'unused'; esd: ArticleEsdEntry } | null>(null);

const canSave = computed(() => data.value?.canSave ?? false);
const selected = computed(() => data.value?.esds.find((esd) => esd.id === selectedId.value) ?? null);
const dirty = computed(() => selected.value !== null && (edit.value.file !== selected.value.file || edit.value.hasSerials !== selected.value.hasSerials));
const parsedSerials = computed(() => parseSerials(serialText.value));
// Typed serial numbers and a chosen file count too: opening another entry or leaving the page would drop them
const unsaved = (): boolean => dirty.value || (selected.value !== null && (serialText.value.trim() !== '' || upload.value !== null));
reportDirtyPart(unsaved);
const confirmDiscard = useDiscardQuestion(unsaved);
const fileItems = computed(() => {
  const names = (files.value ?? []).map((file) => ({ title: `${file.name}${file.size !== null ? ` (${formatSize(file.size, locale.value)})` : ''}`, value: file.name }));
  // The stored file stays selectable also if it is missing in the folder
  if (selected.value?.file && !names.some((item) => item.value === selected.value?.file)) {
    names.unshift({ title: `${selected.value.file} – ${t('articleEsd.fileMissing')}`, value: selected.value.file });
  }
  return names;
});
const candidateItems = computed(() => (data.value?.candidates ?? []).map((variant) => ({ title: variantLabel(variant), value: variant.id })));

function problemText(error: unknown): string {
  if (error instanceof ApiError) {
    if (error.problem.status === 403) {
      return t('articleEsd.error.forbidden');
    }
    if (error.problem.status === 413) {
      return t('articleEsd.error.tooLarge');
    }
    if (error.problem.code === 'esd_folder_missing') {
      return t('articleEsd.error.folder');
    }
    const code = error.problem.errors?.[0]?.code;
    if (code && te(`articleEsd.error.${code}`)) {
      return t(`articleEsd.error.${code}`);
    }
    if (error.problem.detail) {
      return error.problem.detail;
    }
  }
  return t('error.generic');
}

/** Unsaved input of the open entry stays, e.g. while searching for another variant; $saved: it is in the answer. */
function apply(result: ArticleEsd, saved = false): void {
  const keep = !saved && dirty.value;
  data.value = result;
  if (selected.value) {
    if (!keep) {
      edit.value = { file: selected.value.file, hasSerials: selected.value.hasSerials };
    }
    counts.value = selected.value.serials;
  } else {
    selectedId.value = null;
  }
}

async function load(): Promise<void> {
  loadError.value = null;
  try {
    const query = candidateSearch.value.trim() !== '' ? `?q=${encodeURIComponent(candidateSearch.value.trim())}` : '';
    apply(await session.api().get<ArticleEsd>(`/articles/${props.articleId}/esd${query}`));
  } catch (error) {
    loadError.value = problemText(error);
  }
}

async function run(work: () => Promise<void>): Promise<void> {
  busy.value = true;
  message.value = null;
  try {
    await work();
  } catch (error) {
    message.value = { type: 'error', text: problemText(error) };
  } finally {
    busy.value = false;
  }
}

async function create(): Promise<void> {
  if (!await confirmDiscard()) {
    return;
  }
  upload.value = null;
  await run(async () => {
    if (candidateId.value === null) {
      return;
    }
    const result = await session.api().post<ArticleEsd & { esdId: number }>(`/articles/${props.articleId}/esd`, { variantId: candidateId.value });
    candidateId.value = null;
    apply(result);
    message.value = { type: 'success', text: t('articleEsd.created') };
    await open(result.esdId);
  });
}

/** Opens an entry or closes the open one. */
async function toggle(id: number): Promise<void> {
  if (!await confirmDiscard()) {
    return;
  }
  upload.value = null;
  if (id === selectedId.value) {
    selectedId.value = null;
  } else {
    await open(id);
  }
}

async function open(id: number): Promise<void> {
  selectedId.value = id;
  showSerials.value = false;
  serialPage.value = null;
  serialText.value = '';
  chosen.value = [];
  existing.value = null;
  if (selected.value) {
    edit.value = { file: selected.value.file, hasSerials: selected.value.hasSerials };
    counts.value = selected.value.serials;
  }
  if (files.value === null) {
    await loadFiles();
  }
}

async function loadFiles(): Promise<void> {
  try {
    files.value = (await session.api().get<{ files: EsdFile[] }>('/articles/esd-files')).files;
  } catch (error) {
    files.value = [];
    message.value = { type: 'warning', text: problemText(error) };
  }
}

function save(): Promise<void> {
  return run(async () => {
    if (!selected.value) {
      return;
    }
    apply(await session.api().put<ArticleEsd>(`/articles/${props.articleId}/esd/${selected.value.id}`, { file: edit.value.file, hasSerials: edit.value.hasSerials }), true);
    message.value = { type: 'success', text: t('articleEsd.saved') };
  });
}

async function send(mode: 'fail' | 'rename' | 'overwrite'): Promise<void> {
  const file = upload.value;
  if (!file) {
    return;
  }
  uploading.value = true;
  message.value = null;
  existing.value = null;
  try {
    const form = new FormData();
    form.append('file', file, file.name);
    form.append('mode', mode);
    const result = await session.api().post<{ name: string; renamed: boolean }>('/articles/esd-files', form);
    upload.value = null;
    await loadFiles();
    edit.value.file = result.name;
    message.value = { type: 'success', text: t(result.renamed ? 'articleEsd.uploadedRenamed' : 'articleEsd.uploaded', { name: result.name }) };
  } catch (error) {
    if (error instanceof ApiError && error.problem.status === 409 && error.problem.code === 'exists') {
      existing.value = file.name;
    } else {
      message.value = { type: 'error', text: problemText(error) };
    }
  } finally {
    uploading.value = false;
  }
}

function downloadUrl(name: string): string {
  return apiUrl(config, `/articles/esd-files/download?name=${encodeURIComponent(name)}`);
}

function askRemove(esd: ArticleEsdEntry): void {
  confirm.value = { kind: 'remove', esd };
}

function confirmed(): Promise<void> {
  const current = confirm.value;
  confirm.value = null;
  if (!current) {
    return Promise.resolve();
  }
  return run(async () => {
    if (current.kind === 'remove') {
      const force = current.esd.orders > 0 ? '?force=1' : '';
      apply(await session.api().delete<ArticleEsd>(`/articles/${props.articleId}/esd/${current.esd.id}${force}`));
      if (selectedId.value === current.esd.id) {
        selectedId.value = null;
      }
      message.value = { type: 'success', text: t('articleEsd.removed') };
    } else {
      const result = await session.api().post<{ removed: number; counts: SerialCounts }>(`/articles/${props.articleId}/esd/${current.esd.id}/serials/delete`, { unused: true });
      await serialsChanged(result.counts);
      message.value = { type: 'success', text: t('articleEsd.deleted', { count: result.removed }) };
    }
  });
}

function addSerials(): Promise<void> {
  return run(async () => {
    if (!selected.value || parsedSerials.value.length === 0) {
      return;
    }
    if (parsedSerials.value.length > MAX_SERIALS) {
      message.value = { type: 'error', text: t('articleEsd.tooMany', { max: MAX_SERIALS }) };
      return;
    }
    const result = await session.api().post<{ added: number; skipped: number; counts: SerialCounts }>(
      `/articles/${props.articleId}/esd/${selected.value.id}/serials`,
      { serials: parsedSerials.value },
    );
    serialText.value = '';
    await serialsChanged(result.counts);
    message.value = { type: 'success', text: t('articleEsd.addedResult', { added: result.added, skipped: result.skipped }) };
  });
}

function deleteChosen(): Promise<void> {
  return run(async () => {
    if (!selected.value || chosen.value.length === 0) {
      return;
    }
    const result = await session.api().post<{ removed: number; counts: SerialCounts }>(
      `/articles/${props.articleId}/esd/${selected.value.id}/serials/delete`,
      { ids: chosen.value },
    );
    chosen.value = [];
    await serialsChanged(result.counts);
    message.value = { type: 'success', text: t('articleEsd.deleted', { count: result.removed }) };
  });
}

/** After adding or deleting: new counts, the list and the ESD overview (stock, hint on few serial numbers). */
async function serialsChanged(newCounts: SerialCounts): Promise<void> {
  counts.value = newCounts;
  if (showSerials.value) {
    await loadSerials();
  }
  await load();
}

async function loadSerials(): Promise<void> {
  if (!selected.value) {
    return;
  }
  const query = new URLSearchParams({ page: String(page.value), limit: '25' });
  if (serialState.value !== 'all') query.set('state', serialState.value);
  if (serialSearch.value.trim() !== '') query.set('q', serialSearch.value.trim());
  try {
    serialPage.value = await session.api().get<EsdSerialPage>(`/articles/${props.articleId}/esd/${selected.value.id}/serials?${query}`);
    counts.value = serialPage.value.counts;
    chosen.value = chosen.value.filter((id) => serialPage.value?.items.some((item) => item.id === id && !item.used));
  } catch (error) {
    message.value = { type: 'error', text: problemText(error) };
  }
}

function toggleSerials(): void {
  showSerials.value = !showSerials.value;
  if (showSerials.value) {
    void loadSerials();
  } else {
    // Do not keep the secrets in the page longer than needed
    serialPage.value = null;
    chosen.value = [];
  }
}

function toggleChosen(id: number, value: boolean | null): void {
  chosen.value = value ? [...chosen.value, id] : chosen.value.filter((item) => item !== id);
}

const pages = computed(() => (serialPage.value ? Math.max(1, Math.ceil(serialPage.value.total / serialPage.value.limit)) : 1));

let searchTimer: ReturnType<typeof setTimeout> | undefined;
watch([serialState, serialSearch], () => {
  page.value = 1;
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => {
    if (showSerials.value) {
      void loadSerials();
    }
  }, 300);
});
watch(page, () => {
  if (showSerials.value) {
    void loadSerials();
  }
});
let candidateTimer: ReturnType<typeof setTimeout> | undefined;
watch(candidateSearch, () => {
  clearTimeout(candidateTimer);
  candidateTimer = setTimeout(() => void load(), 300);
});

onMounted(load);
</script>

<template>
  <v-card class="mb-4">
    <v-card-title tag="h2">{{ t('articleEsd.title') }}</v-card-title>
    <v-card-text>
      <p class="text-body-2 mb-3">{{ t('articleEsd.intro') }}</p>
      <v-alert v-if="loadError" type="warning" variant="tonal" density="compact">{{ t('articleEsd.loadFailed') }} {{ loadError }}</v-alert>
      <template v-else-if="data">
        <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="mb-3" role="status">{{ message.text }}</v-alert>

        <p v-if="data.esds.length === 0" class="text-body-2 mb-3">{{ t('articleEsd.none') }}</p>
        <v-table v-else density="compact" class="mb-3">
          <thead>
            <tr>
              <th scope="col">{{ t('articleEsd.variant') }}</th>
              <th scope="col">{{ t('articleEsd.file') }}</th>
              <th scope="col">{{ t('articleEsd.serials') }}</th>
              <th scope="col" class="text-end">{{ t('articleEsd.orders') }}</th>
              <th scope="col"><span class="d-sr-only">{{ t('articleEsd.actions') }}</span></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="esd in data.esds" :key="esd.id" :class="{ 'esd-selected': esd.id === selectedId }">
              <td>
                {{ variantLabel(esd.variant) }}
                <span v-if="esd.variant.main" class="text-caption text-medium-emphasis">({{ t('articleEsd.main') }})</span>
              </td>
              <td>
                <span v-if="!esd.file" class="text-medium-emphasis">{{ t('articleEsd.noFile') }}</span>
                <template v-else>
                  {{ esd.file }}
                  <div v-if="!esd.fileExists" class="text-warning text-caption">{{ t('articleEsd.fileMissing') }}</div>
                </template>
              </td>
              <td>
                <template v-if="esd.hasSerials">
                  {{ t('articleEsd.serialsCount', { free: esd.serials.free, total: esd.serials.total }) }}
                  <div v-if="esd.lowSerials" class="text-warning text-caption">{{ t('articleEsd.lowSerials', { free: esd.serials.free, min: data.settings.minSerials }) }}</div>
                </template>
                <span v-else class="text-medium-emphasis">{{ t('articleEsd.serialsOff') }}</span>
              </td>
              <td class="text-end">{{ esd.orders }}</td>
              <td class="text-end text-no-wrap">
                <v-btn size="small" variant="tonal" :aria-label="`${t('articleEsd.edit')}: ${variantLabel(esd.variant)}`" @click="toggle(esd.id)">
                  {{ esd.id === selectedId ? t('articleEsd.close') : t('articleEsd.edit') }}
                </v-btn>
                <v-btn v-if="canSave" size="small" variant="text" color="error" class="ml-1" :disabled="busy" :aria-label="`${t('articleEsd.remove')}: ${variantLabel(esd.variant)}`" @click="askRemove(esd)">
                  {{ t('articleEsd.remove') }}
                </v-btn>
              </td>
            </tr>
          </tbody>
        </v-table>

        <section v-if="canSave" class="mb-4">
          <h3>{{ t('articleEsd.create') }}</h3>
          <p v-if="data.candidatesTotal === 0 && candidateSearch === ''" class="text-body-2">{{ t('articleEsd.noCandidates') }}</p>
          <template v-else>
            <div class="d-flex flex-wrap ga-2 align-center">
              <v-autocomplete
                v-model="candidateId"
                v-model:search="candidateSearch"
                :items="candidateItems"
                :label="t('articleEsd.createVariant')"
                density="compact"
                hide-details
                no-filter
                clearable
                class="candidate"
              />
              <v-btn color="primary" :disabled="candidateId === null || busy" :loading="busy" @click="create">{{ t('articleEsd.createButton') }}</v-btn>
            </div>
            <p v-if="data.candidatesTotal > data.candidates.length" class="text-caption mt-1">{{ t('articleEsd.moreCandidates', { shown: data.candidates.length, total: data.candidatesTotal }) }}</p>
          </template>
        </section>
        <p v-else class="text-caption mb-3">{{ t('articleEsd.readOnly') }}</p>

        <section v-if="selected" class="esd-edit pa-3" :aria-label="t('articleEsd.editTitle', { variant: variantLabel(selected.variant) })">
          <h3 class="mb-2">{{ t('articleEsd.editTitle', { variant: variantLabel(selected.variant) }) }}</h3>
          <div class="d-flex flex-wrap ga-2 align-center mb-2">
            <v-select
              v-model="edit.file"
              :items="fileItems"
              :label="t('articleEsd.chooseFile')"
              :no-data-text="t('articleEsd.filesEmpty')"
              :readonly="!canSave"
              density="compact"
              hide-details
              clearable
              class="file"
            />
            <v-btn v-if="selected.file && selected.fileExists" size="small" variant="tonal" :href="downloadUrl(selected.file)" download>{{ t('articleEsd.download') }}</v-btn>
          </div>
          <template v-if="canSave">
            <div class="d-flex flex-wrap ga-2 align-center">
              <v-file-input v-model="upload" :label="t('articleEsd.upload')" prepend-icon="" density="compact" hide-details class="file" />
              <v-btn variant="tonal" :loading="uploading" :disabled="!upload" @click="send('fail')">{{ uploading ? t('articleEsd.uploading') : t('articleEsd.upload') }}</v-btn>
            </div>
            <p class="text-caption mt-1">{{ t('articleEsd.uploadHint') }}</p>
            <v-alert v-if="existing" type="warning" variant="tonal" density="compact" class="mt-2" role="alert">
              {{ t('articleEsd.exists', { name: existing }) }}
              <div class="mt-2 d-flex ga-2">
                <v-btn size="small" variant="tonal" @click="send('overwrite')">{{ t('articleEsd.overwrite') }}</v-btn>
                <v-btn size="small" variant="tonal" @click="send('rename')">{{ t('articleEsd.rename') }}</v-btn>
                <v-btn size="small" variant="text" @click="existing = null">{{ t('articleEsd.cancel') }}</v-btn>
              </div>
            </v-alert>
          </template>

          <v-switch
            v-model="edit.hasSerials"
            :label="t('articleEsd.hasSerials')"
            :hint="t('articleEsd.hasSerialsHint')"
            :readonly="!canSave"
            persistent-hint
            color="primary"
            density="compact"
            class="mt-3"
          />
          <div v-if="canSave" class="d-flex ga-2 mt-3 align-center">
            <v-btn color="primary" :loading="busy" :disabled="!dirty" @click="save">{{ t('articleEsd.save') }}</v-btn>
          </div>

          <div v-if="selected.hasSerials" class="mt-5">
            <h4>{{ t('articleEsd.serialsTitle') }}</h4>
            <p v-if="counts" class="text-body-2" aria-live="polite">{{ t('articleEsd.counts', { total: counts.total, used: counts.used, free: counts.free }) }}</p>
            <v-alert v-if="selected.lowSerials" type="warning" variant="tonal" density="compact" class="my-2">
              {{ t('articleEsd.lowSerials', { free: selected.serials.free, min: data.settings.minSerials }) }}
            </v-alert>
            <p class="text-caption">{{ t('articleEsd.minSerialsInfo', { min: data.settings.minSerials }) }}</p>

            <template v-if="canSave">
              <v-textarea
                v-model="serialText"
                :label="t('articleEsd.addSerials')"
                :hint="t('articleEsd.addSerialsHint', { max: MAX_SERIALS })"
                persistent-hint
                rows="4"
                auto-grow
                autocomplete="off"
                spellcheck="false"
                class="mt-3"
              />
              <div class="d-flex ga-2 mt-2 align-center">
                <v-btn color="primary" :loading="busy" :disabled="parsedSerials.length === 0" @click="addSerials">{{ t('articleEsd.addButton') }}</v-btn>
                <span class="text-caption">{{ t('articleEsd.addCount', { count: parsedSerials.length }, parsedSerials.length) }}</span>
              </div>
            </template>

            <div class="mt-4">
              <v-btn variant="tonal" size="small" :aria-expanded="showSerials" @click="toggleSerials">{{ showSerials ? t('articleEsd.hide') : t('articleEsd.show') }}</v-btn>
              <span v-if="!showSerials" class="text-caption ml-2">{{ t('articleEsd.secretHint') }}</span>
            </div>
            <template v-if="showSerials">
              <div class="d-flex flex-wrap ga-2 align-center mt-3">
                <v-btn-toggle v-model="serialState" mandatory density="compact" variant="outlined" :aria-label="t('articleEsd.filter')">
                  <v-btn value="all">{{ t('articleEsd.filterAll') }}</v-btn>
                  <v-btn value="free">{{ t('articleEsd.filterFree') }}</v-btn>
                  <v-btn value="used">{{ t('articleEsd.filterUsed') }}</v-btn>
                </v-btn-toggle>
                <v-text-field v-model="serialSearch" :label="t('articleEsd.search')" density="compact" hide-details clearable class="search" />
              </div>
              <p v-if="serialPage && serialPage.items.length === 0" class="text-body-2 mt-2">{{ t('articleEsd.noSerials') }}</p>
              <v-table v-else-if="serialPage" density="compact" class="mt-2">
                <thead>
                  <tr>
                    <th v-if="canSave" scope="col"><span class="d-sr-only">{{ t('articleEsd.actions') }}</span></th>
                    <th scope="col">{{ t('articleEsd.serialNumber') }}</th>
                    <th scope="col">{{ t('articleEsd.state') }}</th>
                    <th scope="col">{{ t('articleEsd.order') }}</th>
                    <th scope="col">{{ t('articleEsd.assignedAt') }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="serial in serialPage.items" :key="serial.id">
                    <td v-if="canSave">
                      <v-checkbox-btn
                        v-if="!serial.used"
                        :model-value="chosen.includes(serial.id)"
                        :aria-label="t('articleEsd.select', { serial: serial.serialNumber })"
                        @update:model-value="toggleChosen(serial.id, $event)"
                      />
                    </td>
                    <td class="serial">{{ serial.serialNumber }}</td>
                    <td>{{ serial.used ? t('articleEsd.stateUsed') : t('articleEsd.stateFree') }}</td>
                    <td>
                      <template v-if="serial.order">
                        <router-link v-if="serialPage.canOpenOrders" :to="{ name: 'order', params: { id: String(serial.order.id) } }">{{ serial.order.number }}</router-link>
                        <span v-else>{{ serial.order.number }}</span>
                      </template>
                    </td>
                    <td>{{ serial.assignedAt ? formatDate(serial.assignedAt.slice(0, 10), locale) : '' }}</td>
                  </tr>
                </tbody>
              </v-table>
              <v-pagination v-if="pages > 1" v-model="page" :length="pages" density="compact" total-visible="7" class="mt-2" />
              <div v-if="canSave" class="d-flex flex-wrap ga-2 mt-2">
                <v-btn size="small" variant="tonal" color="error" :disabled="chosen.length === 0 || busy" @click="deleteChosen">{{ t('articleEsd.deleteSelected', { count: chosen.length }) }}</v-btn>
                <v-btn size="small" variant="text" color="error" :disabled="!counts || counts.free === 0 || busy" @click="confirm = { kind: 'unused', esd: selected }">{{ t('articleEsd.deleteUnused') }}</v-btn>
              </div>
            </template>
          </div>
        </section>
      </template>
      <v-progress-linear v-else indeterminate :aria-label="t('articleEsd.title')" />
    </v-card-text>

    <v-dialog :model-value="confirm !== null" max-width="520" @update:model-value="!$event && (confirm = null)">
      <v-card v-if="confirm">
        <v-card-title tag="h2">{{ t(confirm.kind === 'remove' ? 'articleEsd.remove' : 'articleEsd.deleteUnused') }}</v-card-title>
        <v-card-text>
          <template v-if="confirm.kind === 'remove'">
            <p>{{ t('articleEsd.removeConfirm', { variant: variantLabel(confirm.esd.variant) }) }}</p>
            <v-alert v-if="confirm.esd.orders > 0" type="warning" variant="tonal" density="compact" class="mt-2">{{ t('articleEsd.removeOrders', { count: confirm.esd.orders }) }}</v-alert>
          </template>
          <p v-else>{{ t('articleEsd.deleteUnusedConfirm', { count: counts?.free ?? 0 }) }}</p>
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn @click="confirm = null">{{ t('articleEsd.cancel') }}</v-btn>
          <v-btn color="error" @click="confirmed">{{ t('articleEsd.confirm') }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </v-card>
</template>

<style scoped>
.esd-edit {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.12);
  border-radius: 4px;
}
.esd-selected {
  background: rgba(var(--v-theme-primary), 0.06);
}
.file {
  min-width: 260px;
  max-width: 460px;
}
.candidate {
  min-width: 280px;
  max-width: 460px;
}
.search {
  max-width: 340px;
}
.serial {
  font-family: monospace;
}
</style>

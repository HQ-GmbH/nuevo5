<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Dialog to choose files of the media manager: albums, search, tiles or table, pages, several files in the order they
// were chosen, and upload of several files. Texts: i18n/shared.ts.
import { mdiCheck, mdiClose, mdiFormatListBulleted, mdiUploadOutline, mdiViewGridOutline } from '@mdi/js';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../api/client';
import type { ListPage, MediaAccept, Medium } from '../api/types/common';
import { returnFocus } from '../focus';
import { formatDate, formatFileSize } from '../format';
import { mediaPath } from '../media';
import { useSessionStore } from '../stores/session';
import { type AlbumNode, loadAlbums } from '../trees';
import MediaPreview from './MediaPreview.vue';
import TreeView from './TreeView.vue';

const props = withDefaults(defineProps<{
  accept?: MediaAccept;
  /** Album shown first; null: all files */
  albumId?: number | null;
  multiple?: boolean;
  /** Most files with multiple */
  maxItems?: number;
  title?: string;
}>(), { accept: 'any', albumId: null, maxItems: 100 });
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ chosen: [items: Medium[]] }>();
const { t, te, locale } = useI18n();
returnFocus(open);
const session = useSessionStore();

const LIMIT = 24;
/** Album "Unsortiert", where the API puts files without an album */
const UNSORTED = -10;

const album = ref<number[]>([]);
const search = ref('');
const page = ref(1);
const items = ref<Medium[]>([]);
const total = ref(0);
const loading = ref(false);
const error = ref<string | null>(null);
const view = ref<'grid' | 'table'>('grid');
const chosen = ref<Medium[]>([]);
const treeKey = ref(0);

const pages = computed(() => Math.max(1, Math.ceil(total.value / LIMIT)));
const albumLoader = computed(() => {
  // a new loader per opening, so the number of files is current
  void treeKey.value;
  return loadAlbums(() => session.api());
});

let request = 0;
async function load(): Promise<void> {
  const current = ++request;
  loading.value = true;
  error.value = null;
  try {
    const answer = await session.api().get<ListPage<Medium>>(mediaPath({ page: page.value, limit: LIMIT, search: search.value, albumId: album.value[0] ?? null, accept: props.accept }));
    if (current === request) {
      items.value = answer.data;
      total.value = answer.meta.total;
    }
  } catch (e) {
    if (current === request) {
      items.value = [];
      total.value = 0;
      error.value = t(e instanceof ApiError && e.status === 403 ? 'media.listForbidden' : 'media.listFailed');
    }
  } finally {
    if (current === request) {
      loading.value = false;
    }
  }
}

function first(): void {
  page.value = 1;
  void load();
}

let timer: ReturnType<typeof setTimeout> | undefined;
watch(search, () => {
  clearTimeout(timer);
  if (open.value) {
    timer = setTimeout(first, 300);
  }
});
onBeforeUnmount(() => clearTimeout(timer));

function selectAlbum(ids: number[]): void {
  album.value = ids;
  first();
}

function position(medium: Medium): number {
  return chosen.value.findIndex((item) => item.mediaId === medium.mediaId) + 1;
}

function toggle(medium: Medium): void {
  if (position(medium) > 0) {
    chosen.value = chosen.value.filter((item) => item.mediaId !== medium.mediaId);
  } else if (!props.multiple) {
    chosen.value = [medium];
  } else if (chosen.value.length < props.maxItems) {
    chosen.value = [...chosen.value, medium];
  }
}

function apply(): void {
  if (chosen.value.length > 0) {
    emit('chosen', [...chosen.value]);
    open.value = false;
  }
}

/** Double click: its two clicks have chosen the file and taken it back again. */
function chooseNow(medium: Medium): void {
  if (!props.multiple) {
    chosen.value = [medium];
    apply();
  }
}

function details(medium: Medium): string {
  return [
    medium.extension.toUpperCase(),
    medium.width && medium.height ? `${medium.width} × ${medium.height}` : null,
    medium.fileSize === null ? null : formatFileSize(medium.fileSize, locale.value),
  ].filter(Boolean).join(' · ');
}

// Upload: one request per file, so every file has its own result

interface Upload {
  name: string;
  state: 'waiting' | 'running' | 'done' | 'failed';
  message: string | null;
}

const canUpload = computed(() => session.can('mediamanager', 'upload'));
const files = ref<File[]>([]);
const uploads = ref<Upload[]>([]);
const uploading = ref(false);
const uploaded = computed(() => uploads.value.filter((item) => item.state === 'done' || item.state === 'failed').length);

function uploadError(e: unknown): string {
  if (e instanceof ApiError) {
    const code = e.status === 413 ? 'too_large' : e.problem.errors?.[0]?.code ?? e.problem.code ?? '';
    if (te(`media.uploadError.${code}`)) {
      return t(`media.uploadError.${code}`);
    }
    if (e.status === 403) {
      return t('media.uploadError.forbidden');
    }
  }

  return t('media.uploadError.failed');
}

async function upload(): Promise<void> {
  const list = files.value;
  if (list.length === 0 || uploading.value) {
    return;
  }
  uploading.value = true;
  // the user may look at another album while the files are sent
  const target = album.value[0] ?? UNSORTED;
  uploads.value = list.map((file) => ({ name: file.name, state: 'waiting', message: null }));
  files.value = [];
  for (const [index, file] of list.entries()) {
    const state = uploads.value[index]!;
    state.state = 'running';
    try {
      const form = new FormData();
      form.append('file', file, file.name);
      form.append('albumId', String(target));
      form.append('accept', props.accept === 'image' ? 'image' : 'any');
      const medium = await session.api().post<Medium>('/media', form);
      state.state = 'done';
      // a file of another kind than the field takes was stored, but cannot be chosen
      if (props.accept === 'any' || medium.type === props.accept.toUpperCase()) {
        toggle(medium);
      } else {
        state.message = t('media.wrongType');
      }
    } catch (e) {
      state.state = 'failed';
      state.message = uploadError(e);
    }
  }
  uploading.value = false;
  first();
}

// last, because it runs at once if the dialog is opened with the component
watch(open, (value) => {
  if (!value) {
    clearTimeout(timer);
    return;
  }
  chosen.value = [];
  uploads.value = [];
  search.value = '';
  album.value = props.albumId === null ? [] : [props.albumId];
  treeKey.value += 1;
  first();
}, { immediate: true });
</script>

<template>
  <v-dialog v-model="open" max-width="1080" scrollable :aria-label="title ?? t(multiple ? 'media.pickSeveral' : 'media.pickOne')" :persistent="uploading">
    <v-card class="media-picker">
      <v-card-title tag="h2" class="d-flex align-center">
        <span class="flex-grow-1 text-wrap">{{ title ?? t(multiple ? 'media.pickSeveral' : 'media.pickOne') }}</span>
        <v-btn :icon="mdiClose" variant="text" size="small" :aria-label="t('media.close')" :disabled="uploading" @click="open = false" />
      </v-card-title>
      <v-divider />
      <v-card-text class="media-picker__body">
        <nav class="media-picker__albums" :aria-label="t('media.albums')">
          <v-btn block variant="text" size="small" class="justify-start" :active="album.length === 0" :aria-pressed="album.length === 0" @click="selectAlbum([])">{{ t('media.allAlbums') }}</v-btn>
          <TreeView :key="treeKey" :load="albumLoader" selection="single" :selected="album" :label="t('media.albums')" @update:selected="selectAlbum">
            <template #label="{ node }">{{ (node as AlbumNode).name }} <span class="text-caption text-medium-emphasis">({{ (node as AlbumNode).mediaCount }})</span></template>
          </TreeView>
        </nav>
        <div class="media-picker__main">
          <div class="d-flex flex-wrap align-center ga-2 mb-3">
            <v-text-field v-model="search" type="search" :label="t('media.search')" maxlength="100" density="compact" hide-details clearable class="media-picker__search" />
            <v-btn-toggle v-model="view" mandatory density="compact" variant="outlined" :aria-label="t('media.view')">
              <v-btn value="grid" :icon="mdiViewGridOutline" :aria-label="t('media.viewGrid')" :title="t('media.viewGrid')" />
              <v-btn value="table" :icon="mdiFormatListBulleted" :aria-label="t('media.viewTable')" :title="t('media.viewTable')" />
            </v-btn-toggle>
          </div>
          <v-alert v-if="error" type="warning" variant="tonal" density="compact" role="alert" class="mb-3">{{ error }}</v-alert>
          <v-progress-linear v-if="loading" indeterminate :aria-label="t('media.loadingList')" class="mb-2" />
          <p v-if="!loading && !error && items.length === 0" class="my-6 text-center">{{ t(search ? 'media.noHits' : 'media.emptyAlbum') }}</p>

          <ul v-if="view === 'grid'" class="media-picker__grid" :aria-label="t('media.files')">
            <li v-for="medium in items" :key="medium.mediaId">
              <button type="button" class="media-picker__tile" :class="{ 'media-picker__tile--on': position(medium) > 0 }" :aria-pressed="position(medium) > 0" :title="`${medium.name}.${medium.extension}`" @click="toggle(medium)" @dblclick="chooseNow(medium)">
                <span v-if="position(medium) > 0" class="media-picker__mark" aria-hidden="true"><template v-if="multiple">{{ position(medium) }}</template><v-icon v-else :icon="mdiCheck" size="16" /></span>
                <MediaPreview :medium="medium" :size="104" />
                <span class="media-picker__name">{{ medium.name }}</span>
                <span class="text-caption text-medium-emphasis">{{ details(medium) }}</span>
              </button>
            </li>
          </ul>
          <v-table v-else-if="items.length > 0" density="compact">
            <caption class="d-sr-only">{{ t('media.files') }}</caption>
            <thead>
              <tr>
                <th scope="col">{{ t('media.file') }}</th>
                <th scope="col">{{ t('media.album') }}</th>
                <th scope="col">{{ t('media.details') }}</th>
                <th scope="col">{{ t('media.created') }}</th>
                <th scope="col"><span class="d-sr-only">{{ t('media.choose') }}</span></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="medium in items" :key="medium.mediaId">
                <td><div class="d-flex align-center ga-2"><MediaPreview :medium="medium" :size="36" />{{ medium.name }}</div></td>
                <td>{{ medium.album ?? '' }}</td>
                <td>{{ details(medium) }}</td>
                <td>{{ formatDate(medium.created, locale) }}</td>
                <td class="text-end">
                  <v-btn size="small" :variant="position(medium) > 0 ? 'flat' : 'tonal'" :color="position(medium) > 0 ? 'primary' : undefined" :aria-pressed="position(medium) > 0" :aria-label="t('media.chooseNamed', { name: medium.name })" @click="toggle(medium)">
                    {{ position(medium) > 0 ? t('media.isChosen') : t('media.choose') }}
                  </v-btn>
                </td>
              </tr>
            </tbody>
          </v-table>
          <v-pagination v-if="pages > 1" v-model="page" :length="pages" :total-visible="6" density="comfortable" class="mt-3" @update:model-value="load" />

          <section v-if="canUpload" class="mt-4" :aria-label="t('media.upload')">
            <h3 class="text-subtitle-1">{{ t('media.upload') }}</h3>
            <p class="text-body-2 mb-2">{{ t(album.length > 0 ? 'media.uploadHere' : 'media.uploadUnsorted') }}</p>
            <div class="d-flex flex-wrap align-center ga-2">
              <v-file-input v-model="files" multiple :accept="accept === 'any' ? undefined : `${accept}/*`" :label="t('media.uploadFiles')" :disabled="uploading" prepend-icon="" density="compact" hide-details class="media-picker__files" />
              <v-btn variant="tonal" :prepend-icon="mdiUploadOutline" :loading="uploading" :disabled="files.length === 0" @click="upload">{{ t('media.uploadStart') }}</v-btn>
            </div>
            <template v-if="uploads.length > 0">
              <v-progress-linear v-if="uploading" :model-value="(uploaded / uploads.length) * 100" class="mt-2" :aria-label="t('media.upload')" />
              <p class="text-body-2 mt-2" role="status">{{ t('media.uploadProgress', { done: uploaded, total: uploads.length }) }}</p>
              <ul class="ps-5">
                <li v-for="(item, index) in uploads" :key="index" :class="{ 'text-error': item.state === 'failed' }">{{ item.name }}: {{ t(`media.uploadState.${item.state}`) }}<template v-if="item.message"> – {{ item.message }}</template></li>
              </ul>
            </template>
          </section>
        </div>
      </v-card-text>
      <v-divider />
      <v-card-actions>
        <span class="text-body-2 ms-2" aria-live="polite">{{ chosen.length === 0 ? t('media.nothingChosen') : multiple ? t('media.count', chosen.length) : `${chosen[0]!.name}.${chosen[0]!.extension}` }}<template v-if="open && multiple && chosen.length >= maxItems"> · {{ t('media.full', { max: maxItems }) }}</template></span>
        <v-spacer />
        <v-btn :disabled="uploading" @click="open = false">{{ t('media.cancel') }}</v-btn>
        <v-btn color="primary" variant="flat" :disabled="chosen.length === 0 || uploading" @click="apply">{{ t('media.apply') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.media-picker__body {
  display: flex;
  gap: 16px;
  min-height: 420px;
}
.media-picker__albums {
  flex: 0 0 230px;
  overflow: auto;
}
.media-picker__main {
  flex: 1 1 auto;
  min-width: 0;
}
.media-picker__search {
  flex: 1 1 240px;
  max-width: 420px;
}
.media-picker__files {
  flex: 1 1 260px;
  max-width: 420px;
}
.media-picker__grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
  gap: 8px;
  list-style: none;
  padding: 0;
}
.media-picker__tile {
  position: relative;
  display: flex;
  flex-direction: column;
  align-items: center;
  width: 100%;
  padding: 8px;
  border: 2px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 6px;
  background: none;
  color: inherit;
  font: inherit;
  text-align: center;
  cursor: pointer;
}
.media-picker__tile:focus-visible {
  outline: 2px solid rgb(var(--v-theme-primary));
  outline-offset: 2px;
}
.media-picker__tile--on {
  border-color: rgb(var(--v-theme-primary));
  background: rgba(var(--v-theme-primary), 0.08);
}
.media-picker__mark {
  position: absolute;
  top: 6px;
  inset-inline-end: 6px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 24px;
  height: 24px;
  border-radius: 12px;
  background: rgb(var(--v-theme-primary));
  color: rgb(var(--v-theme-on-primary));
  font-size: 0.8rem;
}
.media-picker__name {
  width: 100%;
  margin-top: 4px;
  overflow-wrap: anywhere;
}
@media (max-width: 799.98px) {
  .media-picker__body {
    flex-direction: column;
  }
  .media-picker__albums {
    flex: none;
    max-height: 180px;
  }
}
</style>

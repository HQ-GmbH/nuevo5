<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Media manager: albums, files as tiles or table, upload, details, moving and the trash. Album, search, type, order and
// page are in the address, so "back" and a link lead to the same list.
import { mdiBroom, mdiCogOutline, mdiDeleteForeverOutline, mdiFolderMoveOutline, mdiFolderPlusOutline, mdiFormatListBulleted, mdiSwapVertical, mdiTrashCanOutline, mdiUploadOutline, mdiViewGridOutline } from '@mdi/js';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import type { ListPage, MediaAlbum, Medium } from '../../api/types/common';
import type { MediaAlbumDetail, MediaOptions, MediaRun, MediaTrashed } from '../../api/types/media';
import ListExportButton from '../../components/ListExportButton.vue';
import MediaPreview from '../../components/MediaPreview.vue';
import PageHeader from '../../components/PageHeader.vue';
import TreeView from '../../components/TreeView.vue';
import { formatDate, formatFileSize, formatNumber } from '../../format';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { useUserSettings } from '../../stores/userSettings';
import { type AlbumNode, loadAlbums, type TreeMove } from '../../trees';
import MediaAlbumDialog from './MediaAlbumDialog.vue';
import MediaDetailDialog from './MediaDetailDialog.vue';
import MediaUpload from './MediaUpload.vue';
import MediaUsageDialog from './MediaUsageDialog.vue';
import { pluginCheckText } from '../../usages';
import { albumOptions, albumPath, errorCode, findAlbum, LIMITS, mediaListQuery, moveMedia, openRunId, searchAlbums, type MediaViewKind, TRASH_ALBUM } from './media';

const { t, te, locale } = useI18n();
const session = useSessionStore();
const route = useRoute();
const router = useRouter();

const TYPES = ['IMAGE', 'VECTOR', 'VIDEO', 'MUSIC', 'PDF', 'ARCHIVE', 'MODEL', 'UNKNOWN'];
const SORTS = ['-created', 'created', 'name', '-name', '-fileSize', 'fileSize'];
/** As many as one request to the trash takes, so the question about used media comes before anything is moved */
const MAX_SELECTION = 100;

const query = (name: string): string => (typeof route.query[name] === 'string' ? route.query[name] : '');
const albumId = ref<number | null>(/^-?\d+$/.test(query('album')) ? Number(query('album')) : null);
const search = ref(query('q'));
const type = ref<string | null>(TYPES.includes(query('type')) ? query('type') : null);
const sort = ref(SORTS.includes(query('sort')) ? query('sort') : '-created');
const page = ref(Math.max(1, Number.parseInt(query('page'), 10) || 1));
// view and files per page, stored for the user
const display = useUserSettings<{ view: MediaViewKind; limit: number }>('nuevo5.media', { view: 'grid', limit: 48 });
const limit = computed<number>({ get: () => display.value.value.limit, set: (value) => display.update({ limit: value }) });
const view = computed<MediaViewKind>({ get: () => display.value.value.view, set: (value) => display.update({ view: value }) });

const albums = ref<MediaAlbum[]>([]);
const albumsLoaded = ref(false);
const items = ref<Medium[]>([]);
const total = ref(0);
const loading = ref(false);
const error = ref<string | null>(null);
const notice = ref<string | null>(null);
const options = ref<MediaOptions | null>(null);
const selection = ref(new Map<number, Medium>());
const tree = ref<{ reload: () => Promise<void> } | null>(null);

const can = (privilege: string): boolean => session.can('mediamanager', privilege);
const classicModule = computed(() => findMenuItemByController(session.menu, 'MediaManager'));
const album = computed(() => findAlbum(albums.value, albumId.value));
const albumSearch = ref('');
/** null: no search, the tree is shown */
const albumHits = computed(() => ((albumSearch.value ?? '').trim() === '' ? null : searchAlbums(albums.value, albumSearch.value)));
const inTrash = computed(() => albumId.value === TRASH_ALBUM);
const targets = computed(() => albumOptions(albums.value));
const pages = computed(() => Math.max(1, Math.ceil(total.value / limit.value)));
const allChosen = computed(() => items.value.length > 0 && items.value.every((item) => selection.value.has(item.mediaId)));
const filtered = computed(() => search.value.trim() !== '' || type.value !== null);
const exportColumns = computed(() => ['name', 'extension', 'description', 'type', 'album', 'fileSize', 'width', 'height', 'created', 'url'].map((key) => ({ key, title: t(`mediaManager.column.${key}`) })));
const listState = computed(() => ({ page: page.value, limit: limit.value, sort: sort.value, search: search.value, albumId: albumId.value, type: type.value }));

function errorText(failure: unknown): string {
  const check = pluginCheckText(failure);
  if (check !== null) {
    return check;
  }
  const code = errorCode(failure);

  return t(te(`mediaManager.error.${code}`) ? `mediaManager.error.${code}` : 'mediaManager.error.failed');
}

async function fetchAlbums(): Promise<{ data: MediaAlbum[] }> {
  const answer = await session.api().get<{ data: MediaAlbum[] }>('/media/albums');
  albums.value = answer.data;

  return answer;
}
// the tree and the list of targets share one request
const loader = loadAlbums(() => ({ get: <T,>() => fetchAlbums() as Promise<T> }));

let request = 0;
async function load(): Promise<void> {
  const current = ++request;
  loading.value = true;
  error.value = null;
  void router.replace({
    query: {
      ...(albumId.value !== null ? { album: String(albumId.value) } : {}),
      ...(search.value ? { q: search.value } : {}),
      ...(type.value !== null ? { type: type.value } : {}),
      ...(sort.value !== '-created' ? { sort: sort.value } : {}),
      ...(page.value > 1 ? { page: String(page.value) } : {}),
    },
  });
  try {
    const answer = await session.api().get<ListPage<Medium>>(`/media?${mediaListQuery(listState.value)}`);
    if (current !== request) {
      return;
    }
    items.value = answer.data;
    total.value = answer.meta.total;
    // the last page can be empty after moving
    if (answer.data.length === 0 && page.value > 1 && answer.meta.total > 0) {
      page.value = pages.value;
      void load();
    }
  } catch (failure) {
    if (current === request) {
      items.value = [];
      total.value = 0;
      error.value = errorText(failure);
    }
  } finally {
    if (current === request) {
      loading.value = false;
    }
  }
}

/** Another list: the selection would contain files the user no longer sees. */
function first(): void {
  page.value = 1;
  selection.value = new Map();
  void load();
}

async function refresh(): Promise<void> {
  await Promise.all([load(), tree.value?.reload()]);
}

let timer: ReturnType<typeof setTimeout> | undefined;
watch(search, () => {
  clearTimeout(timer);
  timer = setTimeout(first, 300);
});
watch([type, sort, limit], first);
onBeforeUnmount(() => clearTimeout(timer));

onMounted(async () => {
  void display.load().then(load);
  void session.api().get<MediaOptions>('/media/options').then((answer) => {
    options.value = answer;
  }).catch(() => undefined);
  try {
    await fetchAlbums();
  } catch {
    // the tree shows the error and offers to try again
  }
  albumsLoaded.value = true;
});

function openAlbum(id: number | null): void {
  notice.value = null;
  albumId.value = id;
  first();
}

function toggle(medium: Medium): void {
  const next = new Map(selection.value);
  if (next.has(medium.mediaId)) {
    next.delete(medium.mediaId);
  } else if (next.size < MAX_SELECTION) {
    next.set(medium.mediaId, medium);
  } else {
    notice.value = t('mediaManager.selectionFull', { max: MAX_SELECTION });
  }
  selection.value = next;
}

function togglePage(): void {
  const next = new Map(selection.value);
  const remove = allChosen.value;
  for (const item of items.value) {
    if (remove) {
      next.delete(item.mediaId);
    } else if (next.size < MAX_SELECTION) {
      next.set(item.mediaId, item);
    } else {
      notice.value = t('mediaManager.selectionFull', { max: MAX_SELECTION });
    }
  }
  selection.value = next;
}

function details(medium: Medium): string {
  return [
    medium.extension.toUpperCase(),
    medium.width && medium.height ? `${medium.width} × ${medium.height}` : null,
    medium.fileSize === null ? null : formatFileSize(medium.fileSize, locale.value),
  ].filter(Boolean).join(' · ');
}

// Details

const detailId = ref<number | null>(null);
const detailOpen = ref(false);
function openDetail(medium: Medium): void {
  detailId.value = medium.mediaId;
  detailOpen.value = true;
}

// Albums

const albumDialog = ref<{ id: number | null; parent: MediaAlbum | null }>({ id: null, parent: null });
const albumOpen = ref(false);
const sorting = ref(false);
function newAlbum(): void {
  albumDialog.value = { id: null, parent: inTrash.value ? null : album.value };
  albumOpen.value = true;
}
function editAlbum(): void {
  albumDialog.value = { id: albumId.value, parent: null };
  albumOpen.value = true;
}
async function albumSaved(saved: MediaAlbumDetail): Promise<void> {
  if (albumDialog.value.id === null) {
    openAlbum(saved.id);
  }
  await tree.value?.reload();
}
function albumDeleted(deleted: MediaAlbumDetail): void {
  openAlbum(deleted.parentId);
  notice.value = t('mediaManager.album.deleted', { name: deleted.name });
  void tree.value?.reload();
}
const canDrop = (_node: AlbumNode, parent: AlbumNode | null): boolean => parent?.trash !== true;
async function moveAlbum(move: TreeMove<AlbumNode>): Promise<void> {
  try {
    await session.api().put(`/media/albums/${move.node.id}/position`, { parentId: move.parentId, previousId: move.previousId });
    await fetchAlbums();
  } catch (failure) {
    error.value = errorText(failure);
    await tree.value?.reload();
  }
}

// Moving, trash and deleting

const busy = ref(false);
const moving = ref<number[]>([]);
const moveOpen = ref(false);
const target = ref<number | null>(null);
function askMove(ids: number[]): void {
  moving.value = ids;
  target.value = null;
  moveOpen.value = true;
}

async function work(action: () => Promise<void>): Promise<void> {
  busy.value = true;
  error.value = null;
  notice.value = null;
  let failed: string | null = null;
  try {
    await action();
  } catch (failure) {
    failed = errorText(failure);
  }
  busy.value = false;
  await refresh();
  error.value ??= failed;
}

function deselect(ids: readonly number[]): void {
  const next = new Map(selection.value);
  ids.forEach((id) => next.delete(id));
  selection.value = next;
}

function move(): Promise<void> {
  const albumTarget = target.value;
  moveOpen.value = false;
  if (albumTarget === null) {
    return Promise.resolve();
  }
  return work(async () => {
    const outcome = await moveMedia(session.api(), moving.value, albumTarget, options.value?.maxMove ?? 20);
    deselect(outcome.moved);
    notice.value = [
      t('mediaManager.moved', { n: outcome.moved.length, album: targets.value.find(({ id }) => id === albumTarget)?.title ?? '' }, outcome.moved.length),
      outcome.failed > 0 ? t('mediaManager.moveFailed', { n: outcome.failed }, outcome.failed) : '',
    ].filter(Boolean).join(' ');
  });
}

const trashing = ref<number[]>([]);
const used = ref<MediaTrashed['used']>([]);
const usedOpen = ref(false);
function trash(ids: number[], mode: 'ask' | 'skip' | 'include' = 'ask'): Promise<void> {
  trashing.value = ids;
  return work(async () => {
    const answer = await session.api().post<MediaTrashed>('/media/trash', { mediaIds: ids, used: mode });
    if (mode === 'ask' && answer.used.length > 0) {
      used.value = answer.used;
      usedOpen.value = true;
      return;
    }
    deselect(answer.moved);
    notice.value = t('mediaManager.trashed', { n: answer.moved.length }, answer.moved.length);
  });
}
const usedChoices = computed(() => [
  ...(trashing.value.length > used.value.length ? [{ value: 'skip', label: t('mediaManager.trash.skip', { n: trashing.value.length - used.value.length }, trashing.value.length - used.value.length) }] : []),
  { value: 'include', label: t('mediaManager.trash.include', { n: trashing.value.length }, trashing.value.length), danger: true },
]);

/** Deleting for good is a run: it searches the database first and shows what it found before anything is deleted. */
async function deleteForGood(ids: number[] | null): Promise<void> {
  busy.value = true;
  error.value = null;
  try {
    const run = await session.api().post<MediaRun>('/media/cleanup-runs', { type: 'trash', ...(ids === null ? {} : { mediaIds: ids }) });
    await router.push({ name: 'media-cleanup', query: { run: String(run.id) } });
  } catch (failure) {
    const running = openRunId(failure);
    if (running !== null) {
      await router.push({ name: 'media-cleanup', query: { run: String(running) } });
      return;
    }
    error.value = errorText(failure);
  } finally {
    busy.value = false;
  }
}

const uploadOpen = ref(false);
</script>

<template>
  <div class="pa-4">
    <PageHeader
      :title="t('mediaManager.title')"
      :subtitle="t('mediaManager.intro')"
      :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
      :classic-label="t('mediaManager.classic')"
    >
      <template #actions>
        <ListExportButton resource="/media" :columns="exportColumns" :query="() => mediaListQuery(listState)" />
        <v-btn variant="text" :prepend-icon="mdiBroom" :to="{ name: 'media-cleanup' }">{{ t('mediaManager.cleanup.link') }}</v-btn>
        <v-btn v-if="can('upload')" color="primary" variant="flat" :prepend-icon="mdiUploadOutline" :aria-expanded="uploadOpen ? 'true' : 'false'" :disabled="inTrash" @click="uploadOpen = !uploadOpen">{{ t('media.upload') }}</v-btn>
      </template>
    </PageHeader>

    <v-alert v-if="error" type="error" variant="tonal" density="compact" role="alert" class="mb-3">{{ error }}</v-alert>
    <div aria-live="polite">
      <v-alert v-if="notice" type="info" variant="tonal" density="compact" class="mb-3" closable :close-label="t('mediaManager.close')" @click:close="notice = null">{{ notice }}</v-alert>
    </div>

    <div class="media-page">
      <nav class="media-page__albums" :aria-label="t('media.albums')">
        <div class="d-flex flex-wrap ga-1 mb-2">
          <v-btn v-if="can('create')" size="small" variant="tonal" :prepend-icon="mdiFolderPlusOutline" @click="newAlbum">{{ t('mediaManager.album.new') }}</v-btn>
          <v-btn v-if="can('update')" size="small" variant="text" :prepend-icon="mdiSwapVertical" :aria-pressed="sorting ? 'true' : 'false'" @click="sorting = !sorting">{{ t(sorting ? 'mediaManager.album.sortDone' : 'mediaManager.album.sort') }}</v-btn>
        </div>
        <v-text-field v-model="albumSearch" type="search" :label="t('mediaManager.album.search')" maxlength="100" density="compact" hide-details clearable class="mb-2" />
        <div v-if="albumHits !== null">
          <p class="text-body-2" role="status">{{ t('mediaManager.album.hits', { n: albumHits.length }, albumHits.length) }}</p>
          <ul class="media-page__hits" :aria-label="t('media.albums')">
            <li v-for="hit in albumHits" :key="hit.id">
              <v-btn block variant="text" size="small" class="justify-start media-page__hit" :active="albumId === hit.id" :aria-pressed="albumId === hit.id ? 'true' : 'false'" @click="openAlbum(hit.id)">{{ hit.title }}</v-btn>
            </li>
          </ul>
        </div>
        <v-btn v-show="albumHits === null" block variant="text" size="small" class="justify-start" :active="albumId === null" :aria-pressed="albumId === null ? 'true' : 'false'" @click="openAlbum(null)">{{ t('media.allAlbums') }}</v-btn>
        <TreeView
          v-if="albumsLoaded"
          v-show="albumHits === null"
          ref="tree"
          :load="loader"
          selection="single"
          :selected="albumId === null ? [] : [albumId]"
          :open-path="albumId === null ? [] : albumPath(albums, albumId)"
          :label="t('media.albums')"
          :movable="sorting"
          :can-drop="canDrop"
          @update:selected="(ids: number[]) => openAlbum(ids[0] ?? null)"
          @move="moveAlbum"
        >
          <template #label="{ node }">
            <v-icon v-if="(node as AlbumNode).trash" :icon="mdiTrashCanOutline" size="16" aria-hidden="true" />
            {{ (node as AlbumNode).name }} <span class="text-caption text-medium-emphasis">({{ formatNumber((node as AlbumNode).mediaCount, undefined, locale) }})</span>
          </template>
        </TreeView>
      </nav>

      <section class="media-page__main" :aria-label="t('media.files')">
        <MediaUpload v-if="uploadOpen && !inTrash" :album-id="albumId" :album-name="album?.name ?? null" :max-bytes="options?.maxUploadBytes ?? null" @uploaded="refresh" />

        <div class="d-flex flex-wrap align-center ga-2 mb-2">
          <h2 class="flex-grow-1 my-0">{{ album?.name ?? t('media.allAlbums') }}</h2>
          <v-btn v-if="album" size="small" variant="text" :prepend-icon="mdiCogOutline" @click="editAlbum">{{ t('mediaManager.album.settings') }}</v-btn>
        </div>
        <v-alert v-if="inTrash" type="info" variant="tonal" density="compact" class="mb-3">
          <p>{{ t('mediaManager.trash.hint') }}</p>
          <v-btn v-if="can('delete')" class="mt-2" size="small" color="error" variant="tonal" :prepend-icon="mdiDeleteForeverOutline" :disabled="total === 0 || busy" @click="deleteForGood(null)">{{ t('mediaManager.trash.empty') }}</v-btn>
        </v-alert>

        <div class="d-flex flex-wrap align-center ga-2 mb-3">
          <v-text-field v-model="search" type="search" :label="t('mediaManager.search')" maxlength="100" density="compact" hide-details clearable class="media-page__search" @click:clear="search = ''" />
          <v-select v-model="type" :items="TYPES.map((value) => ({ value, title: t(`mediaManager.type.${value}`) }))" :label="t('mediaManager.kind')" density="compact" hide-details clearable class="media-page__choice" />
          <v-select v-model="sort" :items="SORTS.map((value) => ({ value, title: t(`mediaManager.sort.${value}`) }))" :label="t('mediaManager.sortLabel')" density="compact" hide-details class="media-page__choice" />
          <v-btn-toggle v-model="view" mandatory density="compact" variant="outlined" :aria-label="t('media.view')">
            <v-btn value="grid" :icon="mdiViewGridOutline" :aria-label="t('media.viewGrid')" :title="t('media.viewGrid')" />
            <v-btn value="table" :icon="mdiFormatListBulleted" :aria-label="t('media.viewTable')" :title="t('media.viewTable')" />
          </v-btn-toggle>
        </div>

        <v-sheet v-if="can('update') || can('delete')" class="media-page__bulk" :class="{ 'media-page__bulk--on': selection.size > 0 }" role="group" :aria-label="t('mediaManager.selection')">
          <v-checkbox-btn :model-value="allChosen" :indeterminate="selection.size > 0 && !allChosen" :label="t('mediaManager.wholePage')" :disabled="items.length === 0" density="compact" class="media-page__all" @update:model-value="togglePage" />
          <span class="text-body-2" aria-live="polite">{{ selection.size > 0 ? t('mediaManager.chosen', { n: selection.size }, selection.size) : '' }}</span>
          <template v-if="selection.size > 0">
            <v-btn v-if="can('update')" size="small" variant="tonal" :prepend-icon="mdiFolderMoveOutline" :disabled="busy" @click="askMove([...selection.keys()])">{{ t(inTrash ? 'mediaManager.restore' : 'mediaManager.move') }}</v-btn>
            <v-btn v-if="can('delete') && !inTrash" size="small" variant="tonal" color="error" :prepend-icon="mdiTrashCanOutline" :disabled="busy" @click="trash([...selection.keys()])">{{ t('mediaManager.toTrash') }}</v-btn>
            <v-btn v-if="can('delete') && inTrash" size="small" variant="tonal" color="error" :prepend-icon="mdiDeleteForeverOutline" :disabled="busy" @click="deleteForGood([...selection.keys()])">{{ t('mediaManager.trash.delete') }}</v-btn>
            <v-btn size="small" variant="text" @click="selection = new Map()">{{ t('mediaManager.clear') }}</v-btn>
          </template>
        </v-sheet>
        <v-progress-linear v-if="loading || busy" indeterminate :aria-label="t('media.loadingList')" class="mb-2" />
        <div v-if="!loading && !error && items.length === 0" class="my-8 text-center">
          <p>{{ t(filtered ? 'media.noHits' : inTrash ? 'mediaManager.trash.none' : 'media.emptyAlbum') }}</p>
          <v-btn v-if="filtered" variant="text" @click="search = ''; type = null">{{ t('mediaManager.resetFilter') }}</v-btn>
          <v-btn v-else-if="!inTrash && can('upload') && !uploadOpen" variant="text" @click="uploadOpen = true">{{ t('media.upload') }}</v-btn>
        </div>

        <ul v-if="view === 'grid'" class="media-page__grid" :aria-label="t('media.files')">
          <li v-for="medium in items" :key="medium.mediaId" class="media-page__tile" :class="{ 'media-page__tile--on': selection.has(medium.mediaId) }">
            <v-checkbox-btn v-if="can('update') || can('delete')" :model-value="selection.has(medium.mediaId)" :aria-label="t('media.chooseNamed', { name: medium.name })" density="compact" class="media-page__check" @update:model-value="toggle(medium)" />
            <button type="button" class="media-page__open" :title="`${medium.name}.${medium.extension}`" @click="openDetail(medium)">
              <MediaPreview :medium="medium" :size="120" />
              <span class="media-page__name">{{ medium.name }}</span>
              <span class="text-caption text-medium-emphasis">{{ details(medium) }}</span>
            </button>
          </li>
        </ul>
        <v-table v-else-if="items.length > 0" density="compact">
          <caption class="d-sr-only">{{ t('media.files') }}</caption>
          <thead>
            <tr>
              <th scope="col"><span class="d-sr-only">{{ t('media.choose') }}</span></th>
              <th scope="col">{{ t('media.file') }}</th>
              <th scope="col">{{ t('mediaManager.column.description') }}</th>
              <th scope="col">{{ t('media.album') }}</th>
              <th scope="col">{{ t('media.details') }}</th>
              <th scope="col">{{ t('media.created') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="medium in items" :key="medium.mediaId">
              <td><v-checkbox-btn v-if="can('update') || can('delete')" :model-value="selection.has(medium.mediaId)" :aria-label="t('media.chooseNamed', { name: medium.name })" density="compact" @update:model-value="toggle(medium)" /></td>
              <td><button type="button" class="media-page__row" @click="openDetail(medium)"><MediaPreview :medium="medium" :size="36" />{{ medium.name }}</button></td>
              <td>{{ medium.description }}</td>
              <td>{{ medium.album ?? '' }}</td>
              <td>{{ details(medium) }}</td>
              <td>{{ formatDate(medium.created, locale) }}</td>
            </tr>
          </tbody>
        </v-table>
        <div v-if="total > 0" class="d-flex flex-wrap align-center justify-space-between ga-2 mt-3">
          <span class="text-body-2" role="status">{{ t('mediaManager.total', { n: formatNumber(total, undefined, locale) }, total) }}</span>
          <v-pagination v-if="pages > 1" v-model="page" :length="pages" :total-visible="6" density="comfortable" @update:model-value="load" />
          <v-select v-model="limit" :items="LIMITS" :label="t('mediaManager.perPage')" density="compact" hide-details class="media-page__limit" />
        </div>
      </section>
    </div>

    <MediaDetailDialog v-model:open="detailOpen" :media-id="detailId" :options="options" @changed="load" @move="(id) => askMove([id])" @trash="(id) => trash([id])" />
    <MediaAlbumDialog v-model:open="albumOpen" :album-id="albumDialog.id" :parent-id="albumDialog.parent?.id ?? null" :parent-name="albumDialog.parent?.name ?? null" @saved="albumSaved" @deleted="albumDeleted" />
    <MediaUsageDialog v-model:open="usedOpen" :title="t('mediaManager.trash.usedTitle')" :text="t('mediaManager.trash.usedText')" :items="used" :choices="usedChoices" @choose="(mode: string) => trash(trashing, mode === 'include' ? 'include' : 'skip')" />
    <v-dialog v-model="moveOpen" max-width="520" :aria-label="t('mediaManager.moveTitle', { n: moving.length }, moving.length)">
      <v-card>
        <v-card-title tag="h2" class="text-wrap">{{ t('mediaManager.moveTitle', { n: moving.length }, moving.length) }}</v-card-title>
        <v-card-text>
          <p class="text-body-2 mb-3">{{ t('mediaManager.moveText') }}</p>
          <v-autocomplete v-model="target" :items="targets" item-value="id" item-title="title" :label="t('media.album')" density="comfortable" hide-details />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn @click="moveOpen = false">{{ t('mediaManager.cancel') }}</v-btn>
          <v-btn color="primary" variant="flat" :disabled="target === null" @click="move">{{ t('mediaManager.moveNow') }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<style scoped>
.media-page {
  display: flex;
  gap: 24px;
}
.media-page__albums {
  flex: 0 0 280px;
}
.media-page__hits {
  padding: 0;
  list-style: none;
}
.media-page__hit {
  height: auto;
  min-height: 28px;
  white-space: normal;
  text-align: start;
}
.media-page__main {
  flex: 1 1 auto;
  min-width: 0;
}
.media-page__search {
  flex: 1 1 240px;
}
.media-page__choice {
  flex: 0 1 200px;
}
.media-page__limit {
  flex: 0 0 130px;
}
.media-page__all {
  flex: none;
  width: auto;
}
.media-page__all :deep(.v-label) {
  white-space: nowrap;
}
.media-page__bulk {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  min-height: 44px;
  margin-bottom: 8px;
  padding: 0 8px;
}
.media-page__bulk--on {
  position: sticky;
  top: calc(var(--v-layout-top, 56px) + var(--shell-tabs, 0px) + 8px);
  z-index: 2;
  border: 1px solid rgb(var(--v-theme-primary));
  border-radius: 6px;
}
.media-page__grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
  gap: 12px;
  padding: 0;
  list-style: none;
}
.media-page__tile {
  position: relative;
  border: 2px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 6px;
}
.media-page__tile--on {
  border-color: rgb(var(--v-theme-primary));
  background: rgba(var(--v-theme-primary), 0.08);
}
.media-page__check {
  position: absolute;
  top: 2px;
  inset-inline-start: 2px;
  z-index: 1;
  border-radius: 4px;
  background: rgba(var(--v-theme-surface), 0.85);
}
.media-page__open {
  display: flex;
  flex-direction: column;
  align-items: center;
  width: 100%;
  height: 100%;
  padding: 12px 8px 8px;
  border: 0;
  background: none;
  color: inherit;
  font: inherit;
  text-align: center;
  cursor: pointer;
}
.media-page__row {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 4px 0;
  border: 0;
  background: none;
  color: rgb(var(--v-theme-primary));
  font: inherit;
  text-align: start;
  overflow-wrap: anywhere;
  cursor: pointer;
}
.media-page__open:focus-visible,
.media-page__row:focus-visible {
  outline: 2px solid rgb(var(--v-theme-primary));
  outline-offset: 2px;
}
.media-page__name {
  width: 100%;
  margin-top: 6px;
  overflow-wrap: anywhere;
}
@media (max-width: 959.98px) {
  .media-page {
    flex-direction: column;
    gap: 12px;
  }
  .media-page__albums {
    flex: none;
    max-height: 260px;
    overflow: auto;
  }
}
</style>

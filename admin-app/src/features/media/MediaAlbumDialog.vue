<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Settings of an album: name, clean-up and thumbnails. A new album starts with the settings of the album above it.
// Thumbnails of files that are already there change only with "create again", which runs in the background.
import { mdiClose, mdiPlus, mdiRefresh } from '@mdi/js';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { MediaAlbumDetail, MediaRun, ThumbnailSize } from '../../api/types/media';
import InfoHint from '../../components/InfoHint.vue';
import RunProgress from '../../components/RunProgress.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import { useConfirm } from '../../composables/confirm';
import { useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { returnFocus } from '../../focus';
import { useSessionStore } from '../../stores/session';
import { errorCode, openRunId, parseSize, sameSize } from './media';

const props = defineProps<{
  /** null: a new album */
  albumId: number | null;
  /** Album above a new one */
  parentId: number | null;
  parentName: string | null;
}>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ saved: [album: MediaAlbumDetail]; deleted: [album: MediaAlbumDetail] }>();
const { t, te } = useI18n();
const session = useSessionStore();
const ask = useConfirm();
returnFocus(open);

const ICONS = [
  'sprite-blue-folder', 'sprite-inbox-document-folder', 'sprite-inbox-document-text', 'sprite-inbox-document-music', 'sprite-inbox-film',
  'sprite-inbox-document-image', 'sprite-images-stack', 'sprite-pictures', 'sprite-films', 'sprite-music-beam', 'sprite-blue-document-pdf-text',
  'sprite-box', 'sprite-target', 'sprite-globe-green', 'sprite-inbox', 'sprite-leaf', 'sprite-store', 'sprite-hard-hat', 'sprite-sd-memory-card',
];
const MAX_SIZES = 20;

type Form = Pick<MediaAlbumDetail, 'name' | 'garbageCollectable' | 'createThumbnails' | 'thumbnailSizes' | 'thumbnailHighDpi' | 'thumbnailQuality' | 'thumbnailHighDpiQuality' | 'icon'>;
const EMPTY: Form = { name: '', garbageCollectable: true, createThumbnails: false, thumbnailSizes: [], thumbnailHighDpi: false, thumbnailQuality: 90, thumbnailHighDpiQuality: 70, icon: 'sprite-blue-folder' };

const album = ref<MediaAlbumDetail | null>(null);
const form = ref<Form>({ ...EMPTY });
const start = ref('');
const loading = ref(false);
const failure = ref<string | null>(null);
const newSize = ref('');
const sizeError = ref<string | null>(null);
const runId = ref<number | null>(null);
const runDone = ref(false);
const runFailed = ref(0);
const busy = ref(false);

const icons = computed(() => [...new Set([...ICONS, form.value.icon])].map((value) => ({ value, title: te(`mediaManager.icon.${value}`) ? t(`mediaManager.icon.${value}`) : value })));
const dirty = computed(() => JSON.stringify(form.value) !== start.value);
const canSave = computed(() => session.can('mediamanager', props.albumId === null ? 'create' : 'update'));

const saveOptions = {
  path: () => (props.albumId === null ? '/media/albums' : `/media/albums/${props.albumId}`),
  changed: () => album.value?.changed ?? null,
  done: (answer: MediaAlbumDetail) => {
    emit('saved', answer);
    show(answer);
  },
};
const create = useSave<Form & { parentId: number | null }, MediaAlbumDetail>({ ...saveOptions, method: 'post' });
const update = useSave<Form, MediaAlbumDetail>(saveOptions);
const current = computed(() => (props.albumId === null ? create : update));
const { confirmLeave } = useUnsavedChanges(() => open.value && !loading.value && dirty.value);

function toForm(source: MediaAlbumDetail): Form {
  const { name, garbageCollectable, createThumbnails, thumbnailSizes, thumbnailHighDpi, thumbnailQuality, thumbnailHighDpiQuality, icon } = source;

  return { name, garbageCollectable, createThumbnails, thumbnailSizes: thumbnailSizes.map(({ width, height }) => ({ width, height })), thumbnailHighDpi, thumbnailQuality, thumbnailHighDpiQuality, icon };
}

function show(source: MediaAlbumDetail): void {
  album.value = source;
  form.value = toForm(source);
  start.value = JSON.stringify(form.value);
}

function errorText(error: unknown): string {
  const code = errorCode(error);

  return t(te(`mediaManager.error.${code}`) ? `mediaManager.error.${code}` : 'mediaManager.error.failed');
}

async function load(): Promise<void> {
  loading.value = true;
  failure.value = null;
  album.value = null;
  form.value = { ...EMPTY, thumbnailSizes: [] };
  newSize.value = '';
  sizeError.value = null;
  runId.value = null;
  runDone.value = false;
  create.clear();
  update.clear();
  const source = props.albumId ?? props.parentId;
  try {
    if (source !== null) {
      const answer = await session.api().get<MediaAlbumDetail>(`/media/albums/${source}`);
      if (props.albumId === null) {
        form.value = { ...toForm(answer), name: '' };
      } else {
        show(answer);
      }
    }
  } catch (error) {
    failure.value = errorText(error);
  } finally {
    start.value = JSON.stringify(form.value);
    loading.value = false;
  }
}
watch(open, (value) => {
  if (value) {
    void load();
  }
}, { immediate: true });

function addSize(): void {
  const size = parseSize(newSize.value);
  sizeError.value = size === null ? t('mediaManager.album.sizeInvalid') : form.value.thumbnailSizes.length >= MAX_SIZES ? t('mediaManager.album.sizesFull', { max: MAX_SIZES }) : null;
  if (size === null || sizeError.value !== null) {
    return;
  }
  if (!form.value.thumbnailSizes.some((item) => sameSize(item, size))) {
    form.value.thumbnailSizes.push(size);
  }
  newSize.value = '';
}

function removeSize(size: ThumbnailSize): void {
  form.value.thumbnailSizes = form.value.thumbnailSizes.filter((item) => !sameSize(item, size));
}

async function save(force = false): Promise<void> {
  // a typed size that was not added yet would be lost without a word
  if (newSize.value.trim() !== '') {
    addSize();
    if (sizeError.value !== null) {
      return;
    }
  }
  const body = { ...form.value, thumbnailQuality: Number(form.value.thumbnailQuality), thumbnailHighDpiQuality: Number(form.value.thumbnailHighDpiQuality) };
  if (props.albumId !== null) {
    await update.save(body, force);
  } else if (await create.save({ ...body, parentId: props.parentId })) {
    open.value = false;
  }
}

async function createThumbnails(): Promise<void> {
  if (!await ask({ title: t('mediaManager.album.recreateTitle'), text: t('mediaManager.album.recreateText'), confirmLabel: t('mediaManager.album.recreate') })) {
    return;
  }
  busy.value = true;
  failure.value = null;
  runDone.value = false;
  try {
    runId.value = (await session.api().post<MediaRun>('/media/thumbnail-runs', { albumId: props.albumId })).id;
  } catch (error) {
    runId.value = openRunId(error);
    failure.value = errorText(error);
  } finally {
    busy.value = false;
  }
}

async function finished(): Promise<void> {
  const run = (await session.api().get<{ data: MediaRun[] }>('/media/thumbnail-runs?limit=50')).data.find((item) => item.id === runId.value);
  runFailed.value = run?.counts.results.failed ?? 0;
  runDone.value = run?.status === 'done';
}

async function stopRun(): Promise<void> {
  try {
    await session.api().post(`/media/thumbnail-runs/${runId.value}/cancel`);
  } catch (error) {
    failure.value = errorText(error);
  }
}

async function remove(): Promise<void> {
  const target = album.value;
  if (target === null || !await ask({
    title: t('mediaManager.album.deleteTitle', { name: target.name }),
    text: target.mediaCount > 0 ? t('mediaManager.album.deleteMedia', { n: target.mediaCount }, target.mediaCount) : t('mediaManager.album.deleteEmpty'),
    confirmLabel: t('mediaManager.album.delete'),
    danger: true,
  })) {
    return;
  }
  busy.value = true;
  failure.value = null;
  try {
    await session.api().delete(`/media/albums/${target.id}${target.mediaCount > 0 ? '?force=1' : ''}`);
    start.value = JSON.stringify(form.value);
    open.value = false;
    emit('deleted', target);
  } catch (error) {
    failure.value = errorText(error);
  } finally {
    busy.value = false;
  }
}

async function close(): Promise<void> {
  if (!current.value.saving.value && await confirmLeave()) {
    open.value = false;
  }
}
</script>

<template>
  <v-dialog :model-value="open" max-width="680" scrollable :aria-label="t(albumId === null ? 'mediaManager.album.new' : 'mediaManager.album.settings')" @update:model-value="close">
    <v-card>
      <v-card-title tag="h2" class="d-flex align-center">
        <span class="flex-grow-1 text-wrap">{{ albumId === null ? t('mediaManager.album.new') : t('mediaManager.album.settingsOf', { name: album?.name ?? '' }) }}</span>
        <v-btn :icon="mdiClose" variant="text" size="small" :aria-label="t('mediaManager.close')" @click="close" />
      </v-card-title>
      <v-divider />
      <v-card-text>
        <v-alert v-if="failure" type="error" variant="tonal" density="compact" role="alert" class="mb-3">{{ failure }}</v-alert>
        <SaveMessages :message="current.message.value" :conflict="current.conflict.value" @reload="load" @force="save(true)" />
        <v-progress-linear v-if="loading" indeterminate :aria-label="t('tree.loading')" />
        <v-form v-else @submit.prevent="save()">
          <p v-if="albumId === null" class="text-body-2 mb-3">{{ parentName === null ? t('mediaManager.album.newTop') : t('mediaManager.album.newBelow', { name: parentName }) }}</p>
          <v-text-field v-model="form.name" :label="`${t('mediaManager.album.name')} *`" maxlength="255" :readonly="!canSave" :error-messages="current.fieldErrors('name')" density="comfortable" />

          <h3 class="text-subtitle-1 mt-2 mb-1">{{ t('mediaManager.album.cleanup') }}</h3>
          <div class="d-flex align-center ga-1">
            <v-switch v-model="form.garbageCollectable" :label="t('mediaManager.album.collectable')" :disabled="!canSave" color="primary" density="compact" hide-details aria-describedby="album-collectable-hint" />
            <InfoHint id="album-collectable-hint" :label="t('mediaManager.album.collectable')" :text="t('mediaManager.album.collectableHint')" />
          </div>

          <h3 class="text-subtitle-1 mt-4 mb-1">{{ t('mediaManager.album.thumbnails') }}</h3>
          <div class="d-flex align-center ga-1">
            <v-switch v-model="form.createThumbnails" :label="t('mediaManager.album.create')" :disabled="!canSave" color="primary" density="compact" hide-details aria-describedby="album-create-hint" />
            <InfoHint id="album-create-hint" :label="t('mediaManager.album.create')" :text="t('mediaManager.album.createHint')" />
          </div>
          <template v-if="form.createThumbnails">
            <p class="text-body-2 mt-2 mb-1">{{ t('mediaManager.album.sizes') }}</p>
            <p v-if="form.thumbnailSizes.length === 0" class="text-body-2">{{ t('mediaManager.album.noSizes') }}</p>
            <ul class="album-sizes" :aria-label="t('mediaManager.album.sizes')">
              <li v-for="size in form.thumbnailSizes" :key="`${size.width}x${size.height}`">
                {{ size.width }} × {{ size.height }} px
                <v-btn v-if="canSave" :icon="mdiClose" size="x-small" variant="text" :aria-label="t('mediaManager.album.removeSize', { size: `${size.width} × ${size.height}` })" @click="removeSize(size)" />
              </li>
            </ul>
            <p v-if="current.fieldErrors('thumbnailSizes').length > 0" class="text-error text-body-2" role="alert">{{ current.fieldErrors('thumbnailSizes').join(' ') }}</p>
            <div v-if="canSave" class="d-flex align-start ga-2 mt-2">
              <v-text-field v-model="newSize" :label="t('mediaManager.album.newSize')" :hint="t('mediaManager.album.newSizeHint')" persistent-hint :error-messages="sizeError ?? undefined" density="compact" class="album-new-size" @keydown.enter.prevent="addSize" />
              <v-btn variant="tonal" :prepend-icon="mdiPlus" @click="addSize">{{ t('mediaManager.album.addSize') }}</v-btn>
            </div>
            <div class="d-flex align-start ga-1 mt-4">
              <v-text-field v-model.number="form.thumbnailQuality" type="number" min="1" max="100" :label="t('mediaManager.album.quality')" :readonly="!canSave" :error-messages="current.fieldErrors('thumbnailQuality')" aria-describedby="album-quality-hint" density="compact" />
              <InfoHint id="album-quality-hint" :label="t('mediaManager.album.quality')" :text="t('mediaManager.album.qualityHint')" />
            </div>
            <div class="d-flex align-center ga-1">
              <v-switch v-model="form.thumbnailHighDpi" :label="t('mediaManager.album.highDpi')" :disabled="!canSave" color="primary" density="compact" hide-details aria-describedby="album-dpi-hint" />
              <InfoHint id="album-dpi-hint" :label="t('mediaManager.album.highDpi')" :text="t('mediaManager.album.highDpiHint')" />
            </div>
            <v-text-field v-if="form.thumbnailHighDpi" v-model.number="form.thumbnailHighDpiQuality" type="number" min="1" max="100" :label="t('mediaManager.album.highDpiQuality')" :readonly="!canSave" :error-messages="current.fieldErrors('thumbnailHighDpiQuality')" density="compact" class="mt-2" />
          </template>
          <template v-if="albumId !== null && album && album.createThumbnails && album.thumbnailSizes.length > 0 && canSave">
            <p class="text-body-2 mt-3 mb-2">{{ t('mediaManager.album.recreateHint') }}</p>
            <v-btn variant="tonal" size="small" :prepend-icon="mdiRefresh" :loading="busy" :disabled="dirty" @click="createThumbnails">{{ t('mediaManager.album.recreate') }}</v-btn>
            <p v-if="dirty" class="text-body-2 mt-1">{{ t('mediaManager.album.saveFirst') }}</p>
            <RunProgress class="mt-3" run-type="media" :run-id="runId" :title="t('mediaManager.album.recreating')" stoppable @stop="stopRun" @finished="finished" />
            <p v-if="runDone" class="text-body-2 mt-1" role="status">{{ t(runFailed > 0 ? 'mediaManager.album.recreatedPartly' : 'mediaManager.album.recreated', { n: runFailed }) }}</p>
          </template>

          <h3 class="text-subtitle-1 mt-4 mb-2">{{ t('mediaManager.album.display') }}</h3>
          <v-select v-model="form.icon" :items="icons" :label="t('mediaManager.album.icon')" :hint="t('mediaManager.album.iconHint')" persistent-hint :readonly="!canSave" density="compact" />
          <button type="submit" hidden />
        </v-form>
        <template v-if="album && !album.system && session.can('mediamanager', 'delete')">
          <v-divider class="my-4" />
          <p v-if="album.childCount > 0" class="text-body-2">{{ t('mediaManager.error.has_children') }}</p>
          <v-btn v-else color="error" variant="tonal" size="small" :disabled="busy" @click="remove">{{ t('mediaManager.album.delete') }}</v-btn>
        </template>
        <p v-else-if="album?.system" class="text-body-2 text-medium-emphasis mt-4">{{ t('mediaManager.album.system') }}</p>
      </v-card-text>
      <v-divider />
      <v-card-actions>
        <v-spacer />
        <v-btn @click="close">{{ t('mediaManager.close') }}</v-btn>
        <v-btn v-if="canSave" color="primary" variant="flat" :loading="current.saving.value" :disabled="loading || (!dirty && newSize.trim() === '')" @click="save()">{{ t('mediaManager.save') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.album-sizes {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 8px;
  padding: 0;
  list-style: none;
}
.album-sizes li {
  display: inline-flex;
  align-items: center;
  padding-inline-start: 10px;
  border: 1px solid rgba(var(--v-border-color), 0.4);
  border-radius: 16px;
}
.album-new-size {
  max-width: 260px;
}
</style>

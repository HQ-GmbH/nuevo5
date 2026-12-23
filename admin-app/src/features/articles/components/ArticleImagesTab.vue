<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Images of the article page (C3c5), as the tab "Bilder" of the Ext JS article module: upload into the album
// "Artikel" (media manager of the core with its checks), choose media, order by dragging or with the buttons "up" and
// "down" (keyboard), main image, description as alternative text, remove (only the assignment), rules for variants.
// A missing alternative text is shown as a hint (text, not only colour) and counted in the heading; saving stays
// possible (decided 19.12.2026, R5). Saved on its own with PUT /v1/articles/{id}/images.
import { mdiAlertOutline, mdiArrowDown, mdiArrowUp, mdiClose, mdiDragVertical, mdiImageMultipleOutline, mdiStar, mdiStarOutline, mdiUpload } from '@mdi/js';
import { computed, inject, nextTick, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../../api/client';
import {
  addMedia, addRule, imagesBody, imagesSignature, imageState, mediaSrc, missingAlt, missingAltCount, moveImage, removeImage, ruleLabel, setMain,
  type ArticleImages, type ArticleMedia, type ImageEdit,
} from '../articleImages';
import type { AdminConfig } from '../../../config';
import { reportDirtyPart } from '../../../composables/useDirtyParts';
import { useSessionStore } from '../../../stores/session';

const props = defineProps<{ articleId: number; changed: string | null }>();
const emit = defineEmits<{ saved: [changed: string | null]; reload: []; dirty: [dirty: boolean]; hints: [count: number] }>();
const { t, te } = useI18n();
const session = useSessionStore();
const config = inject<AdminConfig>('config')!;

const data = ref<ArticleImages | null>(null);
const images = ref<ImageEdit[]>([]);
const original = ref('');
const loading = ref(false);
const saving = ref(false);
const uploading = ref<string | null>(null);
const conflict = ref(false);
const errors = ref<Record<string, string>>({});
const message = ref<{ type: 'success' | 'error' | 'warning' | 'info'; text: string } | null>(null);
const announcement = ref('');
/** Addresses that could not be loaded: a missing thumbnail or a missing file */
const failedPreviews = ref(new Set<string>());
const fileInput = ref<HTMLInputElement | null>(null);
const dragIndex = ref<number | null>(null);
const dropTarget = ref<number | null>(null);
const fileOver = ref(false);

const canSave = computed(() => data.value?.canSave ?? false);
const dirty = computed(() => data.value !== null && imagesSignature(images.value) !== original.value);
reportDirtyPart(() => dirty.value);
const hintCount = computed(() => missingAltCount(images.value));
watch(dirty, (value) => emit('dirty', value));
watch(hintCount, (value) => emit('hints', value), { immediate: true });

function apply(result: ArticleImages): void {
  data.value = result;
  images.value = imageState(result.images);
  original.value = imagesSignature(images.value);
  errors.value = {};
  failedPreviews.value = new Set();
}

function problemText(error: unknown): string {
  return error instanceof ApiError && error.problem.detail ? error.problem.detail : t('error.generic');
}

async function load(): Promise<void> {
  loading.value = true;
  message.value = null;
  conflict.value = false;
  try {
    apply(await session.api().get<ArticleImages>(`/articles/${props.articleId}/images`));
  } catch {
    message.value = { type: 'error', text: t('articleImages.loadError') };
  } finally {
    loading.value = false;
  }
}

function previewOf(image: Pick<ImageEdit, 'previewPath' | 'path'>): string | null {
  // The thumbnail may be missing (e.g. imported images), then the original file; without both a text
  return [image.previewPath, image.path].map((path) => mediaSrc(config.baseUrl, path)).find((address) => address !== null && !failedPreviews.value.has(address)) ?? null;
}

function previewFailed(image: Pick<ImageEdit, 'previewPath' | 'path'>): void {
  const address = previewOf(image);
  if (address !== null) {
    failedPreviews.value = new Set([...failedPreviews.value, address]);
  }
}

function label(image: ImageEdit): string {
  return image.extension ? `${image.name}.${image.extension}` : image.name;
}

// Order: buttons for keyboard and screen readers, dragging for the mouse; the new position is announced
async function move(from: number, to: number, focus: 'up' | 'down' | null = null): Promise<void> {
  const image = images.value[from];
  if (!image || to < 0 || to >= images.value.length) {
    return;
  }
  images.value = moveImage(images.value, from, to);
  announcement.value = t('articleImages.moved', { name: label(image), position: to + 1, count: images.value.length });
  if (focus) {
    await nextTick();
    // Keep the focus on the moved image; at the edge the other button
    const atEdge = (focus === 'up' && to === 0) || (focus === 'down' && to === images.value.length - 1);
    document.getElementById(`image-${atEdge ? (focus === 'up' ? 'down' : 'up') : focus}-${image.key}`)?.focus();
  }
}

function onDragStart(index: number, event: DragEvent): void {
  dragIndex.value = index;
  event.dataTransfer?.setData('text/plain', String(index));
  if (event.dataTransfer) {
    event.dataTransfer.effectAllowed = 'move';
  }
}

function onDragOver(index: number, event: DragEvent): void {
  if (dragIndex.value !== null) {
    event.preventDefault();
    dropTarget.value = index;
  }
}

function onDrop(index: number, event: DragEvent): void {
  if (dragIndex.value !== null) {
    event.preventDefault();
    event.stopPropagation();
    void move(dragIndex.value, index);
  }
  dragIndex.value = null;
  dropTarget.value = null;
}

function onDragEnd(): void {
  dragIndex.value = null;
  dropTarget.value = null;
}

function updateDescription(index: number, value: string | null): void {
  images.value = images.value.map((image, position) => (position === index ? { ...image, description: value ?? '' } : image));
}

function makeMain(index: number): void {
  images.value = setMain(images.value, index);
}

function remove(index: number): void {
  const image = images.value[index];
  images.value = removeImage(images.value, index);
  if (image) {
    announcement.value = t('articleImages.removeNamed', { name: label(image) });
  }
}

// Upload through the media manager of the core (album "Artikel"); the files are assigned when the images are saved
function uploadReason(error: unknown): string {
  if (error instanceof ApiError) {
    const code = error.problem.errors?.[0]?.code;
    if (code === 'extension') {
      return t('articleImages.uploadExtension');
    }
    if (code === 'not_image') {
      return t('articleImages.uploadNotImage');
    }
    if (code === 'content_type') {
      return t('articleImages.uploadContentType');
    }
    if (error.problem.status === 413) {
      return t('articleImages.uploadTooLarge');
    }
  }
  return problemText(error);
}

async function upload(files: FileList | File[] | null): Promise<void> {
  const list = files ? Array.from(files) : [];
  if (list.length === 0 || !data.value?.canUpload) {
    return;
  }
  message.value = null;
  const failures: string[] = [];
  let count = 0;
  for (const file of list) {
    uploading.value = file.name;
    const form = new FormData();
    form.append('file', file);
    try {
      const media = await session.api().post<ArticleMedia>('/articles/media', form);
      images.value = addMedia(images.value, media);
      count += 1;
    } catch (error) {
      failures.push(t('articleImages.uploadFailed', { name: file.name, reason: uploadReason(error) }));
    }
  }
  uploading.value = null;
  if (fileInput.value) {
    fileInput.value.value = '';
  }
  if (failures.length > 0) {
    message.value = { type: 'error', text: failures.join(' ') };
  } else {
    message.value = { type: 'info', text: t('articleImages.uploaded', { count }, count) };
  }
}

function onFileDragOver(event: DragEvent): void {
  if (dragIndex.value === null && canSave.value && data.value?.canUpload && event.dataTransfer?.types.includes('Files')) {
    event.preventDefault();
    fileOver.value = true;
  }
}

function onFileDrop(event: DragEvent): void {
  fileOver.value = false;
  if (dragIndex.value === null && event.dataTransfer && event.dataTransfer.files.length > 0) {
    event.preventDefault();
    void upload(event.dataTransfer.files);
  }
}

// Choosing media of the media manager
const mediaOpen = ref(false);
const mediaItems = ref<ArticleMedia[]>([]);
const mediaTotal = ref(0);
const mediaPage = ref(1);
const mediaSearch = ref('');
const mediaAlbum = ref<number | null>(-1);
const mediaAlbums = ref<Array<{ id: number; name: string }>>([]);
const mediaSelected = ref<number[]>([]);
const mediaLoading = ref(false);
const assignedMedia = computed(() => new Set(images.value.map((image) => image.mediaId)));
const albumItems = computed(() => [{ title: t('articleImages.mediaAllAlbums'), value: null as number | null }, ...mediaAlbums.value.map((album) => ({ title: album.name, value: album.id as number | null }))]);

async function loadMedia(append = false): Promise<void> {
  mediaLoading.value = true;
  const page = append ? mediaPage.value + 1 : 1;
  const query = new URLSearchParams({ page: String(page), limit: '48' });
  if (mediaSearch.value.trim() !== '') {
    query.set('q', mediaSearch.value.trim());
  }
  if (mediaAlbum.value !== null) {
    query.set('albumId', String(mediaAlbum.value));
  }
  try {
    const result = await session.api().get<{ data: ArticleMedia[]; meta: { total: number; page: number }; albums: Array<{ id: number; name: string }> }>(`/articles/media?${query.toString()}`);
    mediaItems.value = append ? [...mediaItems.value, ...result.data] : result.data;
    mediaTotal.value = result.meta.total;
    mediaPage.value = result.meta.page;
    mediaAlbums.value = result.albums;
  } catch (error) {
    message.value = { type: 'error', text: problemText(error) };
  } finally {
    mediaLoading.value = false;
  }
}

function openMedia(): void {
  mediaSelected.value = [];
  mediaOpen.value = true;
  void loadMedia();
}

let mediaTimer: ReturnType<typeof setTimeout> | undefined;
watch([mediaSearch, mediaAlbum], () => {
  clearTimeout(mediaTimer);
  if (mediaOpen.value) {
    mediaTimer = setTimeout(() => void loadMedia(), 300);
  }
});

function toggleMedia(id: number, checked: boolean | null): void {
  mediaSelected.value = checked ? [...mediaSelected.value, id] : mediaSelected.value.filter((item) => item !== id);
}

function addSelected(): void {
  for (const id of mediaSelected.value) {
    const media = mediaItems.value.find((item) => item.mediaId === id);
    if (media) {
      images.value = addMedia(images.value, media);
    }
  }
  mediaOpen.value = false;
}

// Rules for variants (articles with a configurator)
const rulesIndex = ref<number | null>(null);
const rulesDraft = ref<number[][]>([]);
const ruleSelection = ref<Record<number, number | null>>({});
const ruleError = ref<string | null>(null);
const groups = computed(() => data.value?.configuratorGroups ?? []);
const rulesImage = computed(() => (rulesIndex.value === null ? null : images.value[rulesIndex.value] ?? null));

function openRules(index: number): void {
  rulesIndex.value = index;
  rulesDraft.value = (images.value[index]?.mappings ?? []).map((rule) => [...rule]);
  ruleSelection.value = {};
  ruleError.value = null;
}

function addDraftRule(): void {
  const options = Object.values(ruleSelection.value).filter((value): value is number => value !== null);
  const result = addRule(rulesDraft.value, options, groups.value);
  if (typeof result === 'string') {
    ruleError.value = t(result === 'empty' ? 'articleImages.ruleEmpty' : result === 'duplicate' ? 'articleImages.ruleDuplicate' : 'articleImages.error.same_group');
    return;
  }
  rulesDraft.value = result;
  ruleSelection.value = {};
  ruleError.value = null;
}

function applyRules(): void {
  const index = rulesIndex.value;
  if (index !== null) {
    images.value = images.value.map((image, position) => (position === index ? { ...image, mappings: rulesDraft.value, mappingsChanged: true } : image));
  }
  rulesIndex.value = null;
}

function rulesText(image: ImageEdit): string {
  if (image.mappings.length === 0) {
    return t('articleImages.allVariants');
  }
  return t('articleImages.rules', { rules: image.mappings.map((rule) => ruleLabel(rule, groups.value, t('articleImages.and'))).join(` ${t('articleImages.or')} `) });
}

function errorFor(index: number, field: string): string[] {
  const code = errors.value[`images.${index}.${field}`];
  if (!code) {
    return [];
  }
  return [te(`articleImages.error.${code}`) ? t(`articleImages.error.${code}`) : te(`form.error.${code}`) ? t(`form.error.${code}`) : t('form.error.invalid')];
}

async function save(force = false): Promise<void> {
  saving.value = true;
  message.value = null;
  conflict.value = false;
  errors.value = {};
  try {
    const result = await session.api().put<ArticleImages>(`/articles/${props.articleId}/images`, {
      ...imagesBody(images.value),
      changed: props.changed,
      ...(force ? { force: true } : {}),
    });
    apply(result);
    emit('saved', result.changed);
    message.value = { type: 'success', text: t('articleImages.saved') };
  } catch (error) {
    if (error instanceof ApiError && error.problem.status === 409 && error.problem.code === 'changed') {
      conflict.value = true;
    } else if (error instanceof ApiError && error.problem.status === 422 && error.problem.errors) {
      errors.value = Object.fromEntries(error.problem.errors.map((item) => [item.field, item.code]));
      const general = errors.value.images;
      message.value = { type: 'error', text: general && te(`articleImages.error.${general}`) ? t(`articleImages.error.${general}`) : t('articleImages.invalid') };
    } else {
      message.value = { type: 'error', text: problemText(error) };
    }
  } finally {
    saving.value = false;
  }
}

function discard(): void {
  if (data.value) {
    apply(data.value);
  }
  message.value = null;
}

watch(() => props.articleId, () => void load());
onMounted(load);
</script>

<template>
  <v-card
    class="mb-4"
    :class="{ 'file-over': fileOver }"
    @dragover="onFileDragOver"
    @dragleave="fileOver = false"
    @drop="onFileDrop"
  >
    <v-card-item>
      <v-card-title class="d-flex align-center flex-wrap ga-2">
        <h2>{{ t('articleImages.title') }}</h2>
        <!-- Counter as text, not only colour (R5) -->
        <v-chip v-if="hintCount > 0" size="small" color="warning" variant="tonal" :prepend-icon="mdiAlertOutline">
          {{ t('articleImages.missingAltCount', { count: hintCount }, hintCount) }}
        </v-chip>
      </v-card-title>
      <v-card-subtitle class="text-wrap">{{ t('articleImages.intro') }}</v-card-subtitle>
    </v-card-item>
    <v-card-text>
      <v-progress-linear v-if="loading" indeterminate class="mb-2" />
      <div class="d-sr-only" aria-live="polite">{{ announcement }}</div>
      <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="mb-3" closable @click:close="message = null">{{ message.text }}</v-alert>
      <v-alert v-if="conflict" type="warning" variant="tonal" density="compact" class="mb-3">
        {{ t('articleImages.conflict') }}
        <template #append>
          <v-btn variant="text" @click="emit('reload')">{{ t('articleImages.reload') }}</v-btn>
          <v-btn variant="text" color="warning" @click="save(true)">{{ t('articleImages.overwrite') }}</v-btn>
        </template>
      </v-alert>
      <v-alert v-if="data && !canSave" type="info" variant="tonal" density="compact" class="mb-3">{{ t('articleImages.readOnly') }}</v-alert>

      <template v-if="data">
        <div v-if="canSave" class="d-flex align-center flex-wrap ga-2 mb-2">
          <template v-if="data.canUpload">
            <input ref="fileInput" type="file" accept="image/*" multiple class="d-sr-only" tabindex="-1" aria-hidden="true" @change="upload(($event.target as HTMLInputElement).files)" />
            <v-btn variant="tonal" :prepend-icon="mdiUpload" :loading="uploading !== null" @click="fileInput?.click()">{{ t('articleImages.upload') }}</v-btn>
          </template>
          <v-btn v-if="data.canSelectMedia" variant="tonal" :prepend-icon="mdiImageMultipleOutline" @click="openMedia">{{ t('articleImages.select') }}</v-btn>
        </div>
        <p v-if="canSave && data.canUpload" class="text-caption mb-1">{{ t('articleImages.uploadHint') }}</p>
        <p v-if="uploading" class="text-body-2 mb-2" role="status">{{ t('articleImages.uploading', { name: uploading }) }}</p>
        <p v-if="canSave && images.length > 1" class="text-caption mb-2">{{ t('articleImages.dragHint') }}</p>

        <p v-if="images.length === 0" class="text-body-2 mb-2">{{ t('articleImages.none') }}</p>
        <ol v-else class="image-list">
          <li
            v-for="(image, index) in images"
            :key="image.key"
            class="image-row"
            :class="{ 'drop-target': dropTarget === index && dragIndex !== index, dragging: dragIndex === index }"
            :draggable="canSave ? 'true' : 'false'"
            :aria-label="t('articleImages.position', { position: index + 1, count: images.length })"
            @dragstart="onDragStart(index, $event)"
            @dragover="onDragOver(index, $event)"
            @drop="onDrop(index, $event)"
            @dragend="onDragEnd"
          >
            <div class="d-flex ga-3 flex-wrap">
              <div class="d-flex align-start ga-1">
                <v-icon v-if="canSave" :icon="mdiDragVertical" class="drag-handle mt-6" aria-hidden="true" />
                <div class="preview">
                  <img
                    v-if="previewOf(image)"
                    :src="previewOf(image)!"
                    :alt="t('articleImages.preview', { name: label(image) })"
                    loading="lazy"
                    @error="previewFailed(image)"
                  />
                  <span v-else class="text-caption">{{ t('articleImages.noPreview') }}</span>
                </div>
              </div>
              <div class="flex-grow-1 image-fields">
                <div class="d-flex align-center flex-wrap ga-2 mb-1">
                  <strong class="text-body-2 text-break">{{ label(image) }}</strong>
                  <span v-if="image.width && image.height" class="text-caption">{{ t('articleImages.size', { width: image.width, height: image.height }) }}</span>
                  <v-chip v-if="image.main" size="small" color="primary" variant="tonal" :prepend-icon="mdiStar">{{ t('articleImages.main') }}</v-chip>
                  <span v-if="image.id === null" class="text-caption">({{ t('articleImages.notSaved') }})</span>
                </div>
                <v-text-field
                  :model-value="image.description"
                  :label="t('articleImages.description')"
                  :hint="t('articleImages.descriptionHint')"
                  :readonly="!canSave"
                  counter="255"
                  maxlength="255"
                  density="compact"
                  :error-messages="errorFor(index, 'description')"
                  @update:model-value="updateDescription(index, $event)"
                />
                <!-- Hint as text with icon, not only colour; saving stays possible (decided 19.12.2026) -->
                <p v-if="missingAlt(image)" class="text-body-2 text-warning d-flex align-center ga-1 mb-1">
                  <v-icon :icon="mdiAlertOutline" size="small" aria-hidden="true" />{{ t('articleImages.missingAlt') }}
                </p>
                <p v-for="field in ['id', 'mediaId', 'mappings']" :key="field" class="text-error text-body-2 mb-1" role="alert">{{ errorFor(index, field)[0] }}</p>
                <p v-if="data.configurator" class="text-body-2 mb-1">
                  {{ rulesText(image) }}
                  <span v-if="image.variantImages > 0 && !image.mappingsChanged" class="text-caption">({{ t('articleImages.variantImages', { count: image.variantImages }) }})</span>
                </p>
                <div v-if="canSave" class="d-flex align-center flex-wrap ga-1">
                  <v-btn
                    :id="`image-up-${image.key}`"
                    variant="text"
                    size="small"
                    :prepend-icon="mdiArrowUp"
                    :disabled="index === 0"
                    :aria-label="t('articleImages.moveUpNamed', { name: label(image) })"
                    @click="move(index, index - 1, 'up')"
                  >
                    {{ t('articleImages.moveUp') }}
                  </v-btn>
                  <v-btn
                    :id="`image-down-${image.key}`"
                    variant="text"
                    size="small"
                    :prepend-icon="mdiArrowDown"
                    :disabled="index === images.length - 1"
                    :aria-label="t('articleImages.moveDownNamed', { name: label(image) })"
                    @click="move(index, index + 1, 'down')"
                  >
                    {{ t('articleImages.moveDown') }}
                  </v-btn>
                  <v-btn
                    v-if="!image.main"
                    variant="text"
                    size="small"
                    :prepend-icon="mdiStarOutline"
                    :aria-label="t('articleImages.setMainNamed', { name: label(image) })"
                    @click="makeMain(index)"
                  >
                    {{ t('articleImages.setMain') }}
                  </v-btn>
                  <v-btn
                    v-if="data.configurator"
                    variant="text"
                    size="small"
                    :aria-label="t('articleImages.variantsNamed', { name: label(image) })"
                    @click="openRules(index)"
                  >
                    {{ t('articleImages.variants') }}
                  </v-btn>
                  <v-btn
                    variant="text"
                    size="small"
                    color="error"
                    :prepend-icon="mdiClose"
                    :aria-label="t('articleImages.removeNamed', { name: label(image) })"
                    :title="t('articleImages.removeHint')"
                    @click="remove(index)"
                  >
                    {{ t('articleImages.remove') }}
                  </v-btn>
                </div>
              </div>
            </div>
          </li>
        </ol>
        <p v-if="canSave && images.length > 0" class="text-caption mt-1">{{ t('articleImages.removeHint') }}</p>

        <div v-if="canSave" class="d-flex align-center flex-wrap ga-2 mt-3">
          <span v-if="dirty" class="text-body-2 text-warning">{{ t('articleImages.unsaved') }}</span>
          <v-spacer />
          <v-btn variant="text" :disabled="!dirty || saving" @click="discard">{{ t('articleImages.discard') }}</v-btn>
          <v-btn color="primary" :loading="saving" :disabled="!dirty || uploading !== null" @click="save()">{{ t('articleImages.save') }}</v-btn>
        </div>
      </template>
    </v-card-text>

    <v-dialog v-model="mediaOpen" max-width="900" scrollable>
      <v-card>
        <v-card-title tag="h2">{{ t('articleImages.mediaTitle') }}</v-card-title>
        <v-card-text>
          <v-row density="compact">
            <v-col cols="12" md="7">
              <v-text-field v-model="mediaSearch" :label="t('articleImages.mediaSearch')" clearable density="compact" autocomplete="off" />
            </v-col>
            <v-col cols="12" md="5">
              <v-select v-model="mediaAlbum" :items="albumItems" :label="t('articleImages.mediaAlbum')" density="compact" />
            </v-col>
          </v-row>
          <v-progress-linear v-if="mediaLoading" indeterminate class="mb-2" />
          <p v-if="!mediaLoading && mediaItems.length === 0" class="text-body-2">{{ t('articleImages.mediaNone') }}</p>
          <ul class="media-grid">
            <li v-for="media in mediaItems" :key="media.mediaId" class="media-item">
              <div class="preview">
                <img
                  v-if="previewOf(media)"
                  :src="previewOf(media)!"
                  :alt="t('articleImages.preview', { name: `${media.name}.${media.extension}` })"
                  loading="lazy"
                  @error="previewFailed(media)"
                />
                <span v-else class="text-caption">{{ t('articleImages.noPreview') }}</span>
              </div>
              <span v-if="assignedMedia.has(media.mediaId)" class="text-caption">{{ media.name }} – {{ t('articleImages.mediaAssigned') }}</span>
              <v-checkbox
                v-else
                :model-value="mediaSelected.includes(media.mediaId)"
                :label="`${media.name}.${media.extension}`"
                :aria-label="t('articleImages.mediaChoose', { name: `${media.name}.${media.extension}` })"
                density="compact"
                hide-details
                @update:model-value="toggleMedia(media.mediaId, $event)"
              />
            </li>
          </ul>
          <v-btn v-if="mediaItems.length < mediaTotal" variant="text" size="small" :loading="mediaLoading" @click="loadMedia(true)">
            {{ t('articleImages.mediaMore', { shown: mediaItems.length, total: mediaTotal }) }}
          </v-btn>
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="mediaOpen = false">{{ t('articleImages.cancel') }}</v-btn>
          <v-btn color="primary" :disabled="mediaSelected.length === 0" @click="addSelected">{{ t('articleImages.mediaAdd', { count: mediaSelected.length }) }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <v-dialog :model-value="rulesIndex !== null" max-width="700" scrollable @update:model-value="!$event && (rulesIndex = null)">
      <v-card v-if="rulesImage">
        <v-card-title tag="h2">{{ t('articleImages.rulesTitle', { name: label(rulesImage) }) }}</v-card-title>
        <v-card-text>
          <p class="text-body-2 mb-2">{{ t('articleImages.rulesIntro') }}</p>
          <p v-if="rulesDraft.length === 0" class="text-body-2 mb-2">{{ t('articleImages.rulesNone') }}</p>
          <ul v-else class="rule-list mb-3">
            <li v-for="(rule, index) in rulesDraft" :key="rule.join('-')" class="d-flex align-center ga-2">
              <span class="flex-grow-1">{{ ruleLabel(rule, groups, t('articleImages.and')) }}</span>
              <v-btn
                :icon="mdiClose"
                variant="text"
                size="small"
                :aria-label="t('articleImages.ruleRemove', { rule: ruleLabel(rule, groups, t('articleImages.and')) })"
                @click="rulesDraft = rulesDraft.filter((_, position) => position !== index)"
              />
            </li>
          </ul>
          <h3 class="mb-1">{{ t('articleImages.ruleNew') }}</h3>
          <v-row density="compact">
            <v-col v-for="group in groups" :key="group.id" cols="12" md="6">
              <v-select
                :model-value="ruleSelection[group.id] ?? null"
                :items="[{ title: t('articleImages.ruleAny'), value: null }, ...group.options.map((option) => ({ title: option.name, value: option.id }))]"
                :label="t('articleImages.ruleGroup', { group: group.name })"
                density="compact"
                hide-details
                @update:model-value="ruleSelection = { ...ruleSelection, [group.id]: $event }"
              />
            </v-col>
          </v-row>
          <p v-if="ruleError" class="text-error text-body-2 mt-2" role="alert">{{ ruleError }}</p>
          <v-btn variant="tonal" size="small" class="mt-2" @click="addDraftRule">{{ t('articleImages.ruleAdd') }}</v-btn>
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="rulesIndex = null">{{ t('articleImages.cancel') }}</v-btn>
          <v-btn color="primary" @click="applyRules">{{ t('articleImages.apply') }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </v-card>
</template>

<style scoped>
.image-list,
.media-grid,
.rule-list {
  list-style: none;
  padding-left: 0;
}
.image-row {
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 4px;
  padding: 8px;
  margin-bottom: 8px;
}
.image-row.drop-target {
  outline: 2px dashed rgb(var(--v-theme-primary));
}
.image-row.dragging {
  opacity: 0.5;
}
.drag-handle {
  cursor: grab;
}
.preview {
  width: 96px;
  height: 96px;
  display: flex;
  align-items: center;
  justify-content: center;
  background: rgba(var(--v-theme-on-surface), 0.04);
  flex: none;
}
.preview img {
  max-width: 96px;
  max-height: 96px;
  object-fit: contain;
}
.image-fields {
  min-width: 220px;
}
.media-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
  gap: 12px;
}
.media-item {
  overflow-wrap: anywhere;
}
.file-over {
  outline: 2px dashed rgb(var(--v-theme-primary));
}
</style>

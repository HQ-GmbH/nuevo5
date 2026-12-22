<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Upload of several files into an album, by choosing or dropping them. One request per file, so every file has its own
// result and one that is refused does not stop the others.
import { mdiUploadOutline } from '@mdi/js';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { Medium } from '../../api/types/common';
import { formatFileSize } from '../../format';
import { useSessionStore } from '../../stores/session';
import { errorCode, UNSORTED_ALBUM } from './media';

const props = defineProps<{
  albumId: number | null;
  albumName: string | null;
  maxBytes: number | null;
}>();
const emit = defineEmits<{ uploaded: [] }>();
const { t, te, locale } = useI18n();
const session = useSessionStore();

interface Upload {
  name: string;
  state: 'waiting' | 'running' | 'done' | 'failed';
  message: string | null;
}

const files = ref<File[]>([]);
const uploads = ref<Upload[]>([]);
const uploading = ref(false);
const over = ref(false);
const finished = computed(() => uploads.value.filter((item) => item.state === 'done' || item.state === 'failed').length);

function text(code: string): string {
  const key = [`mediaManager.error.${code}`, `media.uploadError.${code}`].find((name) => te(name));

  return t(key ?? 'media.uploadError.failed');
}

async function upload(list: readonly File[]): Promise<void> {
  if (list.length === 0 || uploading.value) {
    return;
  }
  uploading.value = true;
  // the user may open another album while the files are sent
  const albumId = props.albumId ?? UNSORTED_ALBUM;
  uploads.value = list.map((file) => ({ name: file.name, state: 'waiting', message: null }));
  files.value = [];
  for (const [index, file] of list.entries()) {
    const item = uploads.value[index]!;
    if (props.maxBytes !== null && file.size > props.maxBytes) {
      item.state = 'failed';
      item.message = text('too_large');
      continue;
    }
    item.state = 'running';
    try {
      const form = new FormData();
      form.append('file', file, file.name);
      form.append('albumId', String(albumId));
      form.append('accept', 'any');
      await session.api().post<Medium>('/media', form);
      item.state = 'done';
    } catch (error) {
      item.state = 'failed';
      item.message = text(errorCode(error));
    }
  }
  uploading.value = false;
  emit('uploaded');
}

function drop(event: DragEvent): void {
  over.value = false;
  void upload([...(event.dataTransfer?.files ?? [])]);
}
</script>

<template>
  <section class="media-upload mb-4" :class="{ 'media-upload--over': over }" :aria-label="t('media.upload')" @dragover.prevent="over = true" @dragleave="over = false" @drop.prevent="drop">
    <h2 class="text-subtitle-1 mb-1 mt-0">{{ t('mediaManager.upload.title') }}</h2>
    <p class="text-body-2 mb-2">
      {{ albumName === null ? t('mediaManager.upload.unsorted') : t('mediaManager.upload.into', { album: albumName }) }}
      <template v-if="maxBytes !== null">{{ t('mediaManager.upload.limit', { size: formatFileSize(maxBytes, locale) }) }}</template>
    </p>
    <div class="d-flex flex-wrap align-center ga-2">
      <v-file-input v-model="files" multiple :label="t('media.uploadFiles')" :disabled="uploading" prepend-icon="" density="compact" hide-details class="media-upload__files" />
      <v-btn color="primary" variant="flat" :prepend-icon="mdiUploadOutline" :loading="uploading" :disabled="files.length === 0" @click="upload(files)">{{ t('media.uploadStart') }}</v-btn>
    </div>
    <template v-if="uploads.length > 0">
      <v-progress-linear v-if="uploading" :model-value="(finished / uploads.length) * 100" class="mt-2" :aria-label="t('media.upload')" />
      <p class="text-body-2 mt-2" role="status">{{ t('media.uploadProgress', { done: finished, total: uploads.length }) }}</p>
      <ul class="ps-5 text-body-2">
        <li v-for="(item, index) in uploads" :key="index" :class="{ 'text-error': item.state === 'failed' }">{{ item.name }}: {{ t(`media.uploadState.${item.state}`) }}<template v-if="item.message"> – {{ item.message }}</template></li>
      </ul>
    </template>
  </section>
</template>

<style scoped>
.media-upload {
  padding: 16px;
  border: 2px dashed rgba(var(--v-border-color), 0.4);
  border-radius: 6px;
}
.media-upload--over {
  border-color: rgb(var(--v-theme-primary));
  background: rgba(var(--v-theme-primary), 0.08);
}
.media-upload__files {
  flex: 1 1 260px;
  max-width: 480px;
}
</style>

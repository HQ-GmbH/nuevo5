<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Choose a file of the media manager or upload a new one (downloads C3c8, guarantee label C3c9), with the endpoints
// of the images (C3c5): GET /v1/articles/media (type=any for downloads) and POST /v1/articles/media (purpose=download
// stores into the album "Dateien"). Upload with the checks of the core media manager (blocked file extensions).
import { ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../../api/client';
import type { ArticleMedia } from '../articleImages';
import { formatDate } from '../../../format';
import { useSessionStore } from '../../../stores/session';

const props = defineProps<{ purpose: 'download' | 'label'; canUpload: boolean }>();
const open = defineModel<boolean>({ required: true });
const emit = defineEmits<{ chosen: [file: ArticleMedia] }>();
const { t, locale } = useI18n();
const session = useSessionStore();

const search = ref('');
const items = ref<ArticleMedia[]>([]);
const total = ref(0);
const loading = ref(false);
const upload = ref<File | null>(null);
const uploading = ref(false);
const message = ref<{ type: 'success' | 'error'; text: string } | null>(null);

async function load(): Promise<void> {
  loading.value = true;
  try {
    const query = new URLSearchParams({ type: props.purpose === 'label' ? 'image' : 'any', limit: '25' });
    if (search.value.trim() !== '') {
      query.set('q', search.value.trim());
    }
    const result = await session.api().get<{ data: ArticleMedia[]; meta: { total: number } }>(`/articles/media?${query}`);
    items.value = result.data;
    total.value = result.meta.total;
  } catch (error) {
    message.value = { type: 'error', text: error instanceof ApiError && error.problem.detail ? error.problem.detail : t('error.generic') };
  } finally {
    loading.value = false;
  }
}

async function send(): Promise<void> {
  const chosen = upload.value;
  if (!chosen) {
    return;
  }
  uploading.value = true;
  message.value = null;
  try {
    const form = new FormData();
    form.append('file', chosen, chosen.name);
    form.append('purpose', props.purpose === 'download' ? 'download' : 'image');
    const created = await session.api().post<ArticleMedia>('/articles/media', form);
    upload.value = null;
    message.value = { type: 'success', text: t('articleTabs.media.uploaded', { name: created.name }) };
    emit('chosen', created);
    open.value = false;
  } catch (error) {
    const code = error instanceof ApiError ? error.problem.errors?.[0]?.code : undefined;
    if (code === 'extension' || code === 'not_image' || code === 'content_type') {
      const key = { extension: 'extension', not_image: 'image', content_type: 'contentType' }[code];
      message.value = { type: 'error', text: t(`articleTabs.media.error.${key}`) };
    } else if (error instanceof ApiError && error.problem.status === 413) {
      message.value = { type: 'error', text: t('articleTabs.media.error.tooLarge') };
    } else {
      message.value = { type: 'error', text: error instanceof ApiError && error.problem.detail ? error.problem.detail : t('error.generic') };
    }
  } finally {
    uploading.value = false;
  }
}

function choose(file: ArticleMedia): void {
  emit('chosen', file);
  open.value = false;
}

watch(open, (value) => {
  if (value) {
    message.value = null;
    void load();
  }
});
</script>

<template>
  <v-dialog v-model="open" max-width="760" scrollable>
    <v-card>
      <v-card-title tag="h2">{{ purpose === 'label' ? t('articleTabs.media.titleImage') : t('articleTabs.media.title') }}</v-card-title>
      <v-card-text>
        <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="mb-3" role="status">{{ message.text }}</v-alert>
        <form class="d-flex ga-2 mb-3" role="search" @submit.prevent="load">
          <v-text-field v-model="search" :label="t('articleTabs.media.search')" maxlength="100" hide-details clearable @click:clear="search = ''; load()" />
          <v-btn type="submit" variant="tonal" :loading="loading">{{ t('articleTabs.media.search') }}</v-btn>
        </form>
        <v-table density="compact">
          <caption class="d-sr-only">{{ purpose === 'label' ? t('articleTabs.media.titleImage') : t('articleTabs.media.title') }}</caption>
          <thead>
            <tr>
              <th scope="col">{{ t('articleTabs.crossSelling.file') }}</th>
              <th scope="col">{{ t('articleTabs.media.album') }}</th>
              <th scope="col">{{ t('articleTabs.media.created') }}</th>
              <th scope="col"><span class="d-sr-only">{{ t('articleTabs.media.choose') }}</span></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="file in items" :key="file.mediaId">
              <td>
                <div class="d-flex align-center ga-2">
                  <img v-if="file.type === 'IMAGE' && file.url" :src="file.url" :alt="t('articleTabs.media.preview', { name: file.name })" class="preview" />
                  <span>{{ file.name }}.{{ file.extension }}</span>
                </div>
              </td>
              <td>{{ file.album ?? '' }}</td>
              <td>{{ file.created ? formatDate(file.created, locale) : '' }}</td>
              <td class="text-end">
                <v-btn size="small" variant="tonal" :disabled="file.file === null" :aria-label="`${t('articleTabs.media.choose')}: ${file.name}`" @click="choose(file)">{{ t('articleTabs.media.choose') }}</v-btn>
              </td>
            </tr>
            <tr v-if="!loading && items.length === 0">
              <td colspan="4">{{ t('articleTabs.common.noResults') }}</td>
            </tr>
          </tbody>
        </v-table>
        <p v-if="total > items.length" class="text-caption mt-1">{{ items.length }} / {{ total }}</p>

        <h3 class="mt-4">{{ t('articleTabs.media.upload') }}</h3>
        <template v-if="canUpload">
          <p class="text-body-2 mb-2">{{ t('articleTabs.media.uploadHint') }}</p>
          <div class="d-flex flex-wrap ga-2 align-center">
            <v-file-input v-model="upload" :accept="purpose === 'label' ? 'image/*' : undefined" :label="t('articleTabs.crossSelling.file')" prepend-icon="" hide-details class="file" />
            <v-btn color="primary" :loading="uploading" :disabled="!upload" @click="send">{{ uploading ? t('articleTabs.media.uploading') : t('articleTabs.media.upload') }}</v-btn>
          </div>
        </template>
        <p v-else class="text-body-2">{{ t('articleTabs.media.noUploadRight') }}</p>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn @click="open = false">{{ t('articleTabs.media.close') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.preview {
  width: 40px;
  height: 40px;
  object-fit: contain;
}
.file {
  min-width: 260px;
}
</style>

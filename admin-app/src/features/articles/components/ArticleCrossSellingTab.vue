<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Cross-selling, links and downloads of an article (C3c8), as the tabs "Cross-Selling" and "Links/Downloads" of the
// Ext JS article module: accessories and similar articles (optionally mutual), product streams, links (only http and
// https) and downloads from the media manager.
import { mdiDelete, mdiPlus } from '@mdi/js';
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import {
  crossSellingBody, crossSellingState, isWebLink, type ArticleCrossSelling, type ArticleReference, type ArticleStream, type CrossSellingEdit,
} from '../articleTabs';
import type { ArticleMedia } from '../articleImages';
import { reportDirtyPart } from '../../../composables/useDirtyParts';
import { useSessionStore } from '../../../stores/session';
import MediaPickerDialog from './MediaPickerDialog.vue';
import { useTabSave } from './useTabSave';

type ReferencePart = 'accessories' | 'similar';

const props = defineProps<{ articleId: number; changed: string | null }>();
const emit = defineEmits<{ saved: [changed: string | null]; reload: [] }>();
const { t } = useI18n();
const session = useSessionStore();

const data = ref<ArticleCrossSelling | null>(null);
const stored = ref<CrossSellingEdit | null>(null);
const edit = ref<CrossSellingEdit>({ accessories: [], similar: [], streams: [], links: [], downloads: [] });
const loadError = ref<string | null>(null);
const articleOptions = ref<Record<ReferencePart, ArticleReference[]>>({ accessories: [], similar: [] });
const articleSearch = ref<Record<ReferencePart, string>>({ accessories: '', similar: '' });
const streamOptions = ref<ArticleStream[]>([]);
const streamSearch = ref('');
const picker = ref(false);
const pickerRow = ref<number | null>(null);

const canSave = computed(() => data.value?.canSave ?? false);
const body = computed(() => (stored.value ? crossSellingBody(edit.value, stored.value) : {}));
const dirty = computed(() => Object.keys(body.value).length > 0);
reportDirtyPart(() => dirty.value);
const linkErrors = computed(() => edit.value.links.map((link) => (link.link.trim() === '' || isWebLink(link.link.trim()) ? null : 'web_link')));
const parts: ReferencePart[] = ['accessories', 'similar'];

const { saving, conflict, message, save, fieldError, problemText } = useTabSave<ArticleCrossSelling>(
  () => `/articles/${props.articleId}/cross-selling`,
  () => props.changed,
  apply,
  (changed) => emit('saved', changed),
);

function apply(result: ArticleCrossSelling): void {
  data.value = result;
  stored.value = crossSellingState(result);
  edit.value = crossSellingState(result);
}

async function load(): Promise<void> {
  loadError.value = null;
  try {
    apply(await session.api().get<ArticleCrossSelling>(`/articles/${props.articleId}/cross-selling`));
  } catch (error) {
    loadError.value = problemText(error);
  }
}

async function searchArticles(part: ReferencePart, query: string): Promise<void> {
  articleSearch.value[part] = query ?? '';
  if ((query ?? '').trim() === '') {
    articleOptions.value[part] = [];
    return;
  }
  try {
    const result = await session.api().get<{ data: ArticleReference[] }>(`/articles/${props.articleId}/cross-selling/article-options?${new URLSearchParams({ q: query.trim(), limit: '20' })}`);
    const taken = new Set(edit.value[part].map((item) => item.id));
    articleOptions.value[part] = result.data.filter((item) => !taken.has(item.id));
  } catch {
    articleOptions.value[part] = [];
  }
}

function addArticle(part: ReferencePart, item: ArticleReference | null): void {
  if (!item || edit.value[part].some((row) => row.id === item.id)) {
    return;
  }
  edit.value[part] = [...edit.value[part], { ...item, mutual: false }];
  articleSearch.value[part] = '';
  articleOptions.value[part] = [];
}

async function searchStreams(query: string): Promise<void> {
  streamSearch.value = query ?? '';
  try {
    const params = new URLSearchParams({ limit: '20' });
    if ((query ?? '').trim() !== '') params.set('q', query.trim());
    const result = await session.api().get<{ data: ArticleStream[] }>(`/articles/cross-selling/stream-options?${params}`);
    const taken = new Set(edit.value.streams.map((item) => item.id));
    streamOptions.value = result.data.filter((item) => !taken.has(item.id));
  } catch {
    streamOptions.value = [];
  }
}

function addStream(item: ArticleStream | null): void {
  if (item && !edit.value.streams.some((row) => row.id === item.id)) {
    edit.value.streams = [...edit.value.streams, item];
  }
  streamSearch.value = '';
}

function addLink(): void {
  edit.value.links = [...edit.value.links, { id: null, name: '', link: 'https://', newWindow: true }];
}

function chooseFile(row: number | null): void {
  pickerRow.value = row;
  picker.value = true;
}

function chosen(file: ArticleMedia): void {
  if (file.file === null) {
    return;
  }
  const row = pickerRow.value;
  if (row === null) {
    edit.value.downloads = [...edit.value.downloads, { id: null, name: '', file: file.file, url: file.url }];
  } else if (edit.value.downloads[row]) {
    edit.value.downloads[row] = { ...edit.value.downloads[row]!, file: file.file, url: file.url };
  }
}

function remove<K extends keyof CrossSellingEdit>(part: K, index: number): void {
  edit.value[part] = edit.value[part].filter((_, position) => position !== index) as CrossSellingEdit[K];
}

function submit(force = false): void {
  if (linkErrors.value.some((error) => error !== null)) {
    message.value = { type: 'error', text: t('articleTabs.common.invalid') };
    return;
  }
  void save(body.value, force);
}

function reset(): void {
  if (stored.value) {
    edit.value = JSON.parse(JSON.stringify(stored.value)) as CrossSellingEdit;
  }
  message.value = null;
}

function fileName(path: string): string {
  return path.split('/').pop() ?? path;
}

onMounted(load);
</script>

<template>
  <v-card class="mb-4">
    <v-card-title tag="h2">{{ t('articleTabs.crossSelling.title') }}</v-card-title>
    <v-card-text>
      <v-alert v-if="loadError" type="warning" variant="tonal" density="compact">{{ t('articleTabs.common.loadFailed') }} {{ loadError }}</v-alert>
      <template v-else-if="data">
        <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="mb-3" role="status">{{ message.text }}</v-alert>
        <v-alert v-if="conflict" type="warning" variant="tonal" density="compact" class="mb-3">
          {{ t('articleTabs.common.conflict') }}
          <div class="mt-2 d-flex ga-2">
            <v-btn size="small" variant="tonal" @click="emit('reload')">{{ t('articleTabs.common.reload') }}</v-btn>
            <v-btn size="small" variant="tonal" @click="submit(true)">{{ t('articleTabs.common.overwrite') }}</v-btn>
          </div>
        </v-alert>

        <v-form :readonly="!canSave" @submit.prevent>
          <section v-for="part in parts" :key="part" class="mb-5">
            <h3>{{ t(`articleTabs.crossSelling.${part}`) }}</h3>
            <p class="text-body-2 mb-2">{{ t(`articleTabs.crossSelling.${part}Intro`) }} {{ t('articleTabs.crossSelling.mutualHint') }}</p>
            <v-table v-if="edit[part].length > 0" density="compact">
              <caption class="d-sr-only">{{ t(`articleTabs.crossSelling.${part}`) }}</caption>
              <thead>
                <tr>
                  <th scope="col">{{ t('articleTabs.crossSelling.number') }}</th>
                  <th scope="col">{{ t('articleTabs.crossSelling.name') }}</th>
                  <th scope="col">{{ t('articleTabs.crossSelling.mutual') }}</th>
                  <th v-if="canSave" scope="col"><span class="d-sr-only">{{ t('articleTabs.common.remove') }}</span></th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(row, index) in edit[part]" :key="row.id">
                  <td>
                    <router-link :to="{ name: 'article', params: { id: String(row.id) } }">{{ row.number ?? row.id }}</router-link>
                  </td>
                  <td>
                    {{ row.name }}
                    <span v-if="!row.active" class="text-caption">({{ t('articleTabs.crossSelling.inactive') }})</span>
                    <div v-if="fieldError(`${part}.${index}.id`, 'crossSelling').length > 0" class="text-error text-caption" role="alert">{{ fieldError(`${part}.${index}.id`, 'crossSelling')[0] }}</div>
                  </td>
                  <td>
                    <v-checkbox-btn v-model="row.mutual" :disabled="!canSave" :aria-label="t('articleTabs.crossSelling.mutualLabel', { name: row.name })" />
                  </td>
                  <td v-if="canSave" class="text-end">
                    <v-btn :icon="mdiDelete" size="small" variant="text" :aria-label="t('articleTabs.crossSelling.removeEntry', { name: row.name })" @click="remove(part, index)" />
                  </td>
                </tr>
              </tbody>
            </v-table>
            <p v-else class="text-body-2">{{ t('articleTabs.common.empty') }}</p>
            <v-autocomplete
              v-if="canSave"
              :model-value="null"
              :items="articleOptions[part]"
              :item-title="(item: ArticleReference) => `${item.number ?? item.id} – ${item.name}`"
              item-value="id"
              return-object
              no-filter
              :search="articleSearch[part]"
              :label="t('articleTabs.crossSelling.articleSearch')"
              :no-data-text="articleSearch[part].trim() === '' ? t('articleTabs.common.searchMin') : t('articleTabs.common.noResults')"
              class="mt-2"
              hide-details
              @update:search="(query: string) => searchArticles(part, query)"
              @update:model-value="(item: ArticleReference | null) => addArticle(part, item)"
            />
          </section>

          <section class="mb-5">
            <h3>{{ t('articleTabs.crossSelling.streams') }}</h3>
            <p class="text-body-2 mb-2">{{ t('articleTabs.crossSelling.streamsIntro') }}</p>
            <div v-if="edit.streams.length > 0" class="d-flex flex-wrap ga-2 mb-2">
              <v-chip v-for="(stream, index) in edit.streams" :key="stream.id" :closable="canSave" :close-label="t('articleTabs.crossSelling.removeEntry', { name: stream.name })" @click:close="remove('streams', index)">
                {{ stream.name }}
              </v-chip>
            </div>
            <p v-else class="text-body-2">{{ t('articleTabs.common.empty') }}</p>
            <v-autocomplete
              v-if="canSave"
              :model-value="null"
              :items="streamOptions"
              item-title="name"
              item-value="id"
              return-object
              no-filter
              :search="streamSearch"
              :label="t('articleTabs.crossSelling.streamSearch')"
              :no-data-text="t('articleTabs.common.noResults')"
              hide-details
              @focus="searchStreams('')"
              @update:search="searchStreams"
              @update:model-value="addStream"
            />
            <div v-if="fieldError('streams', 'crossSelling').length > 0" class="text-error text-caption" role="alert">{{ fieldError('streams', 'crossSelling')[0] }}</div>
          </section>

          <section class="mb-5">
            <h3>{{ t('articleTabs.crossSelling.links') }}</h3>
            <p class="text-body-2 mb-2">{{ t('articleTabs.crossSelling.linksIntro') }}</p>
            <div v-for="(link, index) in edit.links" :key="link.id ?? `new-${index}`" class="d-flex flex-wrap ga-2 align-start mb-2">
              <v-text-field v-model="link.name" :label="t('articleTabs.crossSelling.linkName')" maxlength="255" class="field" :error-messages="fieldError(`links.${index}.name`, 'crossSelling')" />
              <v-text-field
                v-model="link.link"
                type="url"
                inputmode="url"
                :label="t('articleTabs.crossSelling.link')"
                maxlength="255"
                class="field-wide"
                :error-messages="linkErrors[index] ? [t('articleTabs.crossSelling.error.web_link')] : fieldError(`links.${index}.link`, 'crossSelling')"
                :hint="data.links.find((item) => item.id === link.id && !item.webLink) ? t('articleTabs.crossSelling.oldLink') : undefined"
                persistent-hint
              />
              <v-checkbox v-model="link.newWindow" :label="t('articleTabs.crossSelling.newWindow')" density="compact" hide-details />
              <v-btn v-if="canSave" :icon="mdiDelete" size="small" variant="text" class="mt-2" :aria-label="t('articleTabs.crossSelling.removeEntry', { name: link.name || link.link })" @click="remove('links', index)" />
            </div>
            <p v-if="edit.links.length === 0" class="text-body-2">{{ t('articleTabs.common.empty') }}</p>
            <v-btn v-if="canSave" variant="tonal" size="small" :prepend-icon="mdiPlus" @click="addLink">{{ t('articleTabs.crossSelling.addLink') }}</v-btn>
          </section>

          <section>
            <h3>{{ t('articleTabs.crossSelling.downloads') }}</h3>
            <p class="text-body-2 mb-2">{{ t('articleTabs.crossSelling.downloadsIntro') }}</p>
            <div v-for="(download, index) in edit.downloads" :key="download.id ?? `new-${index}`" class="d-flex flex-wrap ga-2 align-start mb-2">
              <v-text-field v-model="download.name" :label="t('articleTabs.crossSelling.downloadName')" :placeholder="t('articleTabs.crossSelling.downloadNameHint')" maxlength="255" class="field" :error-messages="fieldError(`downloads.${index}.name`, 'crossSelling')" />
              <div class="field-wide pt-2">
                <a v-if="download.url" :href="download.url" target="_blank" rel="noopener">{{ fileName(download.file) }}</a>
                <span v-else>{{ fileName(download.file) }}</span>
                <div v-if="fieldError(`downloads.${index}.file`, 'crossSelling').length > 0" class="text-error text-caption" role="alert">{{ fieldError(`downloads.${index}.file`, 'crossSelling')[0] }}</div>
              </div>
              <v-btn v-if="canSave && data.canSearchMedia" size="small" variant="tonal" class="mt-2" @click="chooseFile(index)">{{ t('articleTabs.crossSelling.chooseFile') }}</v-btn>
              <v-btn v-if="canSave" :icon="mdiDelete" size="small" variant="text" class="mt-1" :aria-label="t('articleTabs.crossSelling.removeEntry', { name: download.name || fileName(download.file) })" @click="remove('downloads', index)" />
            </div>
            <p v-if="edit.downloads.length === 0" class="text-body-2">{{ t('articleTabs.common.empty') }}</p>
            <template v-if="canSave">
              <v-btn v-if="data.canSearchMedia" variant="tonal" size="small" :prepend-icon="mdiPlus" @click="chooseFile(null)">{{ t('articleTabs.crossSelling.chooseFile') }}</v-btn>
              <p v-else class="text-caption">{{ t('articleTabs.crossSelling.noMediaRight') }}</p>
            </template>
          </section>
        </v-form>

        <div v-if="canSave" class="d-flex ga-2 mt-4 align-center">
          <v-btn color="primary" :loading="saving" :disabled="!dirty" @click="submit()">{{ t('articleTabs.common.save') }}</v-btn>
          <v-btn variant="text" :disabled="!dirty || saving" @click="reset">{{ t('articleTabs.common.reset') }}</v-btn>
          <span v-if="dirty" class="text-caption">{{ t('articleTabs.common.unsaved') }}</span>
        </div>
        <p v-else class="text-caption mt-2">{{ t('articleTabs.common.readOnly') }}</p>
        <MediaPickerDialog v-model="picker" purpose="download" :can-upload="data.canUploadMedia" @chosen="chosen" />
      </template>
      <v-progress-linear v-else indeterminate :aria-label="t('articleTabs.crossSelling.title')" />
    </v-card-text>
  </v-card>
</template>

<style scoped>
.field {
  flex: 1 1 200px;
}
.field-wide {
  flex: 2 1 280px;
}
</style>

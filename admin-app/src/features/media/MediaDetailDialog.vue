<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One medium: large preview, facts, name, description, free text fields, places in which it is used, thumbnails, and
// replacing, downloading, moving and removing the file.
import { mdiClose, mdiContentCopy, mdiDownload, mdiFileReplaceOutline, mdiFolderMoveOutline, mdiTrashCanOutline } from '@mdi/js';
import { computed, inject, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { FieldValue, Usage, UsagePreview } from '../../api/types/common';
import type { MediaDetail, MediaOptions } from '../../api/types/media';
import AttributeForm from '../../components/AttributeForm.vue';
import InfoHint from '../../components/InfoHint.vue';
import MediaPreview from '../../components/MediaPreview.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import { useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { apiUrl, type AdminConfig } from '../../config';
import { returnFocus } from '../../focus';
import { formatDate, formatFileSize } from '../../format';
import { mediaSrc } from '../../media';
import { useSessionStore } from '../../stores/session';
import { errorCode, TRASH_ALBUM } from './media';
import MediaUsageDialog from './MediaUsageDialog.vue';
import MediaUsageList from './MediaUsageList.vue';

const props = defineProps<{
  mediaId: number | null;
  options: MediaOptions | null;
}>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ changed: []; move: [mediaId: number]; trash: [mediaId: number] }>();
const { t, te, locale } = useI18n();
const session = useSessionStore();
const config = inject<AdminConfig>('config')!;
returnFocus(open);

const detail = ref<MediaDetail | null>(null);
const name = ref('');
const description = ref('');
const attributes = ref<Record<string, FieldValue>>({});
const failure = ref<string | null>(null);
/** null: not known, then the page asks before the address changes */
const usages = ref<Usage[] | null>(null);
const copied = ref(false);
const busy = ref(false);
/** What the dialog about the places asks for */
const asking = ref<'rename' | 'replace' | null>(null);
const replacement = ref<File | null>(null);
const picker = ref<HTMLInputElement | null>(null);

const canUpdate = computed(() => session.can('mediamanager', 'update'));
const canDelete = computed(() => session.can('mediamanager', 'delete'));
const medium = computed(() => detail.value?.media ?? null);
const inTrash = computed(() => medium.value?.albumId === TRASH_ALBUM);
const picture = computed(() => (medium.value !== null && ['IMAGE', 'VECTOR'].includes(medium.value.type) ? mediaSrc(config.baseUrl, medium.value.path) : null));
const hasAttributes = computed(() => props.options !== null && props.options.attributes.fields.length + props.options.attributes.unsupported.length > 0);
const renamed = computed(() => detail.value !== null && name.value.trim() !== detail.value.media.name);
const dirty = computed(() => detail.value !== null && canUpdate.value && (renamed.value
  || description.value !== detail.value.media.description || JSON.stringify(attributes.value) !== JSON.stringify(detail.value.attributes)));
const facts = computed(() => {
  const item = medium.value;
  return item === null ? [] : [
    [t('mediaManager.detail.kind'), `${te(`mediaManager.type.${item.type}`) ? t(`mediaManager.type.${item.type}`) : item.type} (${item.extension.toUpperCase()})`],
    [t('mediaManager.detail.size'), [item.width && item.height ? `${item.width} × ${item.height} px` : null, item.fileSize === null ? null : formatFileSize(item.fileSize, locale.value)].filter(Boolean).join(', ')],
    [t('media.album'), item.album ?? ''],
    [t('media.created'), formatDate(item.created, locale.value)],
  ].filter(([, value]) => value !== '');
});

const { saving, conflict, errors, message, save: send, fieldErrors, clear } = useSave<object, MediaDetail>({
  path: () => `/media/${props.mediaId}`,
  changed: () => detail.value?.changed ?? null,
  done: (answer) => {
    show(answer);
    emit('changed');
  },
  // the file is missing, or it is used by now
  refused: (problem) => (problem.code && te(`mediaManager.error.${problem.code}`) ? t(`mediaManager.error.${problem.code}`) : null),
});
const { confirmLeave } = useUnsavedChanges(() => open.value && dirty.value);
const attributeErrors = computed(() => Object.fromEntries(errors.value.filter(({ field }) => field.startsWith('attributes.')).map(({ field, code }) => [field.slice('attributes.'.length), code])));

function show(answer: MediaDetail): void {
  detail.value = answer;
  name.value = answer.media.name;
  description.value = answer.media.description;
  attributes.value = { ...answer.attributes };
}

function errorText(error: unknown): string {
  const code = errorCode(error);
  const key = [`mediaManager.error.${code}`, `media.uploadError.${code}`].find((item) => te(item));

  return t(key ?? 'mediaManager.error.failed');
}

let turn = 0;
async function load(): Promise<void> {
  const current = ++turn;
  const id = props.mediaId;
  detail.value = null;
  usages.value = null;
  failure.value = null;
  replacement.value = null;
  copied.value = false;
  clear();
  if (id === null) {
    return;
  }
  try {
    const answer = await session.api().get<MediaDetail>(`/media/${id}`);
    if (current !== turn) {
      return;
    }
    show(answer);
  } catch (error) {
    if (current === turn) {
      failure.value = errorText(error);
    }
    return;
  }
  try {
    const found = await session.api().get<UsagePreview>(`/usages/media?${new URLSearchParams({ 'ids[]': String(id) })}`);
    if (current === turn) {
      usages.value = found.data.find((item) => item.id === id)?.usages ?? [];
    }
  } catch {
    // shown as "not known"; the page then asks before the address changes
  }
}
watch([open, () => props.mediaId], ([isOpen]) => {
  if (isOpen) {
    void load();
  } else {
    turn += 1;
  }
}, { immediate: true });

function body(acceptUsages: boolean): object {
  return {
    ...(renamed.value ? { name: name.value } : {}),
    description: description.value,
    ...(hasAttributes.value ? { attributes: attributes.value } : {}),
    ...(acceptUsages ? { acceptUsages: true } : {}),
  };
}

const forced = ref(false);
async function save(force = false): Promise<void> {
  forced.value = force;
  if (renamed.value && usages.value?.length !== 0) {
    asking.value = 'rename';
    return;
  }
  await send(body(false), force);
}

/** With the same extension the address stays, so nobody has to be asked. */
function chooseReplacement(event: Event): void {
  const input = event.target as HTMLInputElement;
  const file = input.files?.[0] ?? null;
  input.value = '';
  if (file === null || medium.value === null) {
    return;
  }
  replacement.value = file;
  const extension = file.name.split('.').pop()?.toLowerCase() ?? '';
  if (extension !== medium.value.extension.toLowerCase() && usages.value?.length !== 0) {
    asking.value = 'replace';
    return;
  }
  void replace(false);
}

async function replace(acceptUsages: boolean): Promise<void> {
  if (replacement.value === null || detail.value === null) {
    return;
  }
  busy.value = true;
  clear();
  failure.value = null;
  try {
    const form = new FormData();
    form.append('file', replacement.value, replacement.value.name);
    form.append('changed', detail.value.changed);
    if (acceptUsages) {
      form.append('acceptUsages', '1');
    }
    // typed texts stay, only the file is new
    const typed = { name: name.value, description: description.value, attributes: attributes.value, renamed: renamed.value };
    const answer = await session.api().post<MediaDetail>(`/media/${props.mediaId}/file`, form);
    show(answer);
    description.value = typed.description;
    attributes.value = typed.attributes;
    if (typed.renamed) {
      name.value = typed.name;
    }
    message.value = { type: 'success', text: t('mediaManager.detail.replaced') };
    emit('changed');
  } catch (error) {
    failure.value = errorText(error);
  } finally {
    busy.value = false;
    replacement.value = null;
  }
}

const question = computed({ get: () => asking.value !== null, set: (value) => { if (!value) asking.value = null; } });
/** Kept while the dialog closes, so its texts do not change. */
const kind = ref<'rename' | 'replace'>('rename');
watch(asking, (value) => {
  kind.value = value ?? kind.value;
});
function answered(): void {
  if (kind.value === 'rename') {
    void send(body(true), forced.value);
  } else {
    void replace(true);
  }
}

async function close(): Promise<void> {
  if (!busy.value && !saving.value && await confirmLeave()) {
    open.value = false;
  }
}

async function leave(action: 'move' | 'trash'): Promise<void> {
  if (props.mediaId !== null && await confirmLeave()) {
    open.value = false;
    if (action === 'move') {
      emit('move', props.mediaId);
    } else {
      emit('trash', props.mediaId);
    }
  }
}

async function copy(): Promise<void> {
  try {
    await navigator.clipboard.writeText(medium.value?.url ?? '');
    copied.value = true;
  } catch {
    failure.value = t('mediaManager.detail.copyFailed');
  }
}
</script>

<template>
  <v-dialog :model-value="open" max-width="1040" scrollable :aria-label="medium ? `${medium.name}.${medium.extension}` : t('mediaManager.detail.title')" @update:model-value="close">
    <v-card>
      <v-card-title tag="h2" class="d-flex align-center">
        <span class="flex-grow-1 text-wrap">{{ medium ? `${medium.name}.${medium.extension}` : t('mediaManager.detail.title') }}</span>
        <v-btn :icon="mdiClose" variant="text" size="small" :aria-label="t('mediaManager.close')" @click="close" />
      </v-card-title>
      <v-divider />
      <v-card-text>
        <v-alert v-if="failure" type="error" variant="tonal" density="compact" role="alert" class="mb-3">{{ failure }}</v-alert>
        <SaveMessages :message="message" :conflict="conflict" @reload="load" @force="save(true)" />
        <v-progress-linear v-if="!detail && !failure" indeterminate :aria-label="t('media.loadingList')" />
        <div v-if="detail && medium" class="media-detail">
          <div class="media-detail__file">
            <div class="media-detail__preview">
              <img v-if="picture" :src="picture" :alt="medium.description || medium.name" />
              <video v-else-if="medium.type === 'VIDEO' && mediaSrc(config.baseUrl, medium.path)" controls preload="metadata" :src="mediaSrc(config.baseUrl, medium.path)!" />
              <MediaPreview v-else :medium="medium" :size="180" />
            </div>
            <dl class="media-detail__facts text-body-2">
              <template v-for="[label, value] in facts" :key="label"><dt>{{ label }}</dt><dd>{{ value }}</dd></template>
            </dl>
            <div class="d-flex flex-wrap ga-2 mt-3">
              <v-btn size="small" variant="tonal" :prepend-icon="mdiDownload" :href="apiUrl(config, `/media/${medium.mediaId}/download`)" download>{{ t('mediaManager.detail.download') }}</v-btn>
              <v-btn v-if="canUpdate" size="small" variant="tonal" :prepend-icon="mdiFileReplaceOutline" :loading="busy" @click="picker?.click()">{{ t('mediaManager.detail.replace') }}</v-btn>
              <v-btn v-if="canUpdate" size="small" variant="tonal" :prepend-icon="mdiFolderMoveOutline" @click="leave('move')">{{ t(inTrash ? 'mediaManager.restore' : 'mediaManager.move') }}</v-btn>
              <v-btn v-if="canDelete && !inTrash" size="small" variant="tonal" color="error" :prepend-icon="mdiTrashCanOutline" @click="leave('trash')">{{ t('mediaManager.toTrash') }}</v-btn>
              <input ref="picker" type="file" hidden @change="chooseReplacement" />
            </div>
            <p v-if="canUpdate" class="text-body-2 text-medium-emphasis mt-2">{{ t('mediaManager.detail.replaceHint') }}</p>
          </div>
          <div class="media-detail__form">
            <v-alert v-if="inTrash" type="info" variant="tonal" density="compact" class="mb-4">{{ t('mediaManager.trash.hint') }}</v-alert>
            <div class="d-flex align-start ga-1">
              <v-text-field v-model="name" :label="t('mediaManager.detail.name')" :readonly="!canUpdate" :maxlength="options?.maxNameLength ?? 200" :suffix="`.${medium.extension}`" :error-messages="fieldErrors('name')" aria-describedby="media-name-hint" density="comfortable" />
              <InfoHint id="media-name-hint" :label="t('mediaManager.detail.name')" :text="t('mediaManager.detail.nameHint')" />
            </div>
            <div class="d-flex align-start ga-1">
              <v-textarea v-model="description" :label="t('mediaManager.detail.description')" :readonly="!canUpdate" rows="2" auto-grow :error-messages="fieldErrors('description')" aria-describedby="media-description-hint" density="comfortable" />
              <InfoHint id="media-description-hint" :label="t('mediaManager.detail.description')" :text="t('mediaManager.detail.descriptionHint')" />
            </div>
            <template v-if="medium.url">
              <div class="d-flex align-center ga-2 mb-2">
                <v-text-field :model-value="medium.url" readonly :label="t('mediaManager.detail.address')" density="compact" hide-details />
                <v-btn size="small" variant="text" :prepend-icon="mdiContentCopy" @click="copy">{{ t(copied ? 'mediaManager.detail.copied' : 'mediaManager.detail.copy') }}</v-btn>
              </div>
              <span class="d-sr-only" aria-live="polite">{{ copied ? t('mediaManager.detail.copied') : '' }}</span>
            </template>
            <template v-if="hasAttributes">
              <h3 class="text-subtitle-1 mt-4 mb-2">{{ t('mediaManager.detail.attributes') }}</h3>
              <AttributeForm v-model="attributes" table="s_media_attributes" :errors="attributeErrors" :readonly="!canUpdate" />
            </template>
            <h3 class="text-subtitle-1 mt-4 mb-1">{{ t('mediaManager.detail.usages') }}</h3>
            <p v-if="usages === null" class="text-body-2">{{ t('mediaManager.detail.usagesUnknown') }}</p>
            <template v-else>
              <MediaUsageList v-if="usages.length > 0" :usages="usages" />
              <p v-else class="text-body-2">{{ t('mediaManager.detail.unused') }}</p>
              <p class="text-body-2 text-medium-emphasis mt-1">{{ t('mediaManager.detail.usagesLimit') }}</p>
            </template>
            <template v-if="detail.thumbnails.length > 0">
              <h3 class="text-subtitle-1 mt-4 mb-1">{{ t('mediaManager.detail.thumbnails') }}</h3>
              <ul class="ps-5 text-body-2">
                <li v-for="thumbnail in detail.thumbnails" :key="thumbnail.url"><a :href="thumbnail.url" target="_blank" rel="noopener">{{ thumbnail.width }} × {{ thumbnail.height }} px</a></li>
              </ul>
            </template>
          </div>
        </div>
      </v-card-text>
      <v-divider />
      <v-card-actions>
        <v-spacer />
        <v-btn @click="close">{{ t('mediaManager.close') }}</v-btn>
        <v-btn v-if="canUpdate" color="primary" variant="flat" :loading="saving" :disabled="!dirty || busy" @click="save()">{{ t('mediaManager.save') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
  <MediaUsageDialog
    v-model:open="question"
    :title="t(`mediaManager.${kind}.title`)"
    :text="t(usages === null ? `mediaManager.${kind}.unknown` : `mediaManager.${kind}.text`)"
    :items="medium && usages ? [{ mediaId: medium.mediaId, name: medium.name, usages }] : []"
    :choices="[{ value: 'yes', label: t(`mediaManager.${kind}.confirm`), danger: true }]"
    @choose="answered"
  />
</template>

<style scoped>
.media-detail {
  display: flex;
  flex-wrap: wrap;
  gap: 24px;
}
.media-detail__file {
  flex: 1 1 300px;
}
.media-detail__form {
  flex: 1.4 1 340px;
  min-width: 0;
}
.media-detail__preview {
  display: flex;
  align-items: center;
  justify-content: center;
  min-height: 200px;
  padding: 8px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 6px;
  background: repeating-conic-gradient(rgba(128, 128, 128, 0.12) 0 25%, transparent 0 50%) 0 0 / 20px 20px;
}
.media-detail__preview img,
.media-detail__preview video {
  max-width: 100%;
  max-height: 380px;
}
.media-detail__facts {
  display: grid;
  grid-template-columns: auto 1fr;
  gap: 2px 16px;
  margin-top: 12px;
}
.media-detail__facts dt {
  font-weight: 500;
}
.media-detail__facts dd {
  margin: 0;
  overflow-wrap: anywhere;
}
</style>

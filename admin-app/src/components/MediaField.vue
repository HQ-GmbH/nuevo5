<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Files of the media manager as value of a field: stored as ID or as path. Files that no longer exist and external
// addresses stay in the value. Texts: i18n/shared.ts.
import { mdiClose, mdiImagePlusOutline, mdiLinkVariant } from '@mdi/js';
import { computed, defineAsyncComponent, ref, shallowRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../api/client';
import type { MediaAccept, Medium } from '../api/types/common';
import { useConfirm } from '../composables/confirm';
import { focusAfterRemoval } from '../focus';
import { addValues, isExternalAddress, mediumValue, resolveMedia } from '../media';
import { useSessionStore } from '../stores/session';
import MediaPreview from './MediaPreview.vue';
import SortableList from './SortableList.vue';

const MediaPicker = defineAsyncComponent(() => import('./MediaPicker.vue'));

type Value = number | string;

const props = withDefaults(defineProps<{
  label?: string;
  hint?: string;
  errorMessages?: string[];
  disabled?: boolean;
  readonly?: boolean;
  accept?: MediaAccept;
  /** Album shown first */
  albumId?: number | null;
  store?: 'id' | 'path';
  multiple?: boolean;
  maxItems?: number;
  /** An address can be typed, only with store "path" */
  allowExternal?: boolean;
  /** Files the page knows already */
  initial?: Medium[];
}>(), { accept: 'image', albumId: null, store: 'id', maxItems: 100 });
const value = defineModel<Value | Value[] | null>({ required: true });
const emit = defineEmits<{ picked: [items: Medium[]] }>();
const { t } = useI18n();
const session = useSessionStore();
const ask = useConfirm();

const values = computed<Value[]>(() => (Array.isArray(value.value) ? value.value : value.value === null || value.value === '' ? [] : [value.value]));
/** null: asked for, not in the media manager */
const known = shallowRef(new Map<Value, Medium | null>());
const forbidden = ref(false);
const failed = ref(false);

function learn(items: readonly Medium[]): void {
  const next = new Map(known.value);
  for (const item of items) {
    const stored = mediumValue(item, props.store);
    if (stored !== null) {
      next.set(stored, item);
    }
  }
  known.value = next;
}

async function resolve(): Promise<void> {
  const unknown = values.value.filter((item) => !known.value.has(item));
  if (unknown.length === 0) {
    return;
  }
  failed.value = false;
  try {
    const found = await resolveMedia(session.api(), unknown.filter((item) => !isExternal(item)), props.store);
    const next = new Map(known.value);
    unknown.forEach((item) => next.set(item, found.get(item) ?? null));
    known.value = next;
    forbidden.value = false;
  } catch (error) {
    forbidden.value = error instanceof ApiError && error.status === 403;
    failed.value = !forbidden.value;
  }
}
watch(() => props.initial, (items) => learn(items ?? []), { immediate: true });
watch(values, () => void resolve(), { immediate: true });

function isExternal(item: Value): boolean {
  return typeof item === 'string' && isExternalAddress(item);
}

interface Entry {
  value: Value;
  title: string;
  detail: string | null;
  medium: Pick<Medium, 'type' | 'path' | 'previewPath'>;
}

const NOTHING = { type: 'UNKNOWN', path: null, previewPath: null };
const entries = computed<Entry[]>(() => values.value.map((item) => {
  const medium = known.value.get(item);
  if (medium) {
    return {
      value: item,
      title: `${medium.name}.${medium.extension}`,
      detail: [medium.album, medium.width && medium.height ? `${medium.width} × ${medium.height}` : null].filter(Boolean).join(' · ') || null,
      medium,
    };
  }
  if (isExternal(item)) {
    return { value: item, title: String(item), detail: t('media.external'), medium: NOTHING };
  }
  const missing = known.value.has(item);
  return { value: item, title: t(missing ? 'media.missing' : 'media.loading', { value: item }), detail: missing ? t('media.missingHint') : null, medium: NOTHING };
}));

const editable = computed(() => !props.disabled && !props.readonly && !forbidden.value);
const full = computed(() => props.multiple && values.value.length >= props.maxItems);
const errors = computed(() => [...(props.errorMessages ?? []), ...(failed.value ? [t('media.resolveFailed')] : [])]);

function set(next: Value[]): void {
  value.value = props.multiple ? next : next[0] ?? null;
  emit('picked', next.map((item) => known.value.get(item)).filter((item) => item !== undefined && item !== null));
}

const root = ref<HTMLElement | null>(null);
function remove(item: Value): void {
  const index = values.value.indexOf(item);
  set(values.value.filter((other) => other !== item));
  void focusAfterRemoval(() => root.value, index);
}

/** Without the right to see media, a removed file cannot be chosen again. */
async function removeUnavailable(item: Value): Promise<void> {
  if (await ask({ title: t('entity.removeTitle'), text: t('entity.removeText'), confirmLabel: t('entity.removeConfirm'), danger: true })) {
    remove(item);
  }
}

const picker = ref(false);
/** The dialog is only loaded when it is needed */
const pickerUsed = ref(false);
function openPicker(): void {
  // not "disabled": the focus returns to this button after the last possible file was chosen
  if (full.value) {
    return;
  }
  pickerUsed.value = true;
  picker.value = true;
}
function choose(items: Medium[]): void {
  learn(items);
  const added = items.map((item) => mediumValue(item, props.store)).filter((item) => item !== null);
  if (added.length > 0) {
    set(props.multiple ? addValues(values.value, added, props.maxItems) : [added[0]!]);
  }
}

const addressOpen = ref(false);
const address = ref('');
const addressErrors = computed(() => (address.value.trim() === '' || isExternalAddress(address.value.trim()) ? [] : [t('media.addressInvalid')]));
function addAddress(): void {
  const text = address.value.trim();
  if (!isExternalAddress(text)) {
    return;
  }
  set(props.multiple ? addValues(values.value, [text], props.maxItems) : [text]);
  address.value = '';
  addressOpen.value = false;
}
</script>

<template>
  <v-input :hint="hint" :error-messages="errors" :disabled="disabled" persistent-hint class="media-field">
    <div ref="root" class="w-100" role="group" :aria-label="label ?? t('media.file')">
      <div class="text-body-2 text-medium-emphasis mb-1">{{ label ?? t('media.file') }}</div>
      <template v-if="forbidden">
        <p class="mb-1">{{ t('media.forbidden', values.length) }}</p>
        <ul v-if="values.length > 0" class="media-field__list">
          <li v-for="item in values" :key="item">
            <span class="media-field__name">{{ t('entity.unavailable', { value: item }) }}</span>
            <v-btn v-if="!disabled && !readonly" data-action="remove" :icon="mdiClose" size="x-small" variant="text" :aria-label="t('media.remove', { name: t('entity.unavailable', { value: item }) })" @click="removeUnavailable(item)" />
          </li>
        </ul>
      </template>
      <SortableList
        v-else-if="entries.length > 0"
        :items="entries"
        item-key="value"
        :item-label="(item: Entry) => item.title"
        :label="t('media.chosen', { field: label ?? t('media.file') })"
        :disabled="!editable"
        @update:items="(items: Entry[]) => set(items.map((item) => item.value))"
      >
        <template #item="{ item }">
          <div class="d-flex align-center ga-3">
            <MediaPreview :medium="item.medium" />
            <span class="media-field__name">{{ item.title }}<span v-if="item.detail" class="d-block text-caption text-medium-emphasis">{{ item.detail }}</span></span>
          </div>
        </template>
        <template #actions="{ item }">
          <v-btn v-if="editable" data-action="remove" :icon="mdiClose" size="x-small" variant="text" :aria-label="t('media.remove', { name: item.title })" :title="t('media.remove', { name: item.title })" @click="remove(item.value)" />
        </template>
      </SortableList>
      <p v-else-if="!editable" class="mb-1">{{ t('media.none') }}</p>
      <div v-if="editable" class="d-flex flex-wrap ga-2 mt-2">
        <v-btn size="small" variant="tonal" :prepend-icon="mdiImagePlusOutline" :aria-disabled="full || undefined" :class="{ 'opacity-50': full }" @click="openPicker">
          {{ t(multiple ? 'media.add' : entries.length > 0 ? 'media.replace' : 'media.choose') }}
        </v-btn>
        <v-btn v-if="allowExternal && store === 'path'" size="small" variant="text" :prepend-icon="mdiLinkVariant" :aria-expanded="addressOpen" :disabled="full" @click="addressOpen = !addressOpen">
          {{ t('media.address') }}
        </v-btn>
        <span v-if="full" class="text-caption align-self-center">{{ t('media.full', { max: maxItems }) }}</span>
      </div>
      <div v-if="addressOpen && editable" class="d-flex flex-wrap align-start ga-2 mt-3">
        <v-text-field
          v-model="address"
          type="url"
          :label="t('media.addressLabel')"
          :hint="t('media.addressHint')"
          :error-messages="addressErrors"
          maxlength="500"
          persistent-hint
          density="compact"
          class="media-field__address"
          @keydown.enter.prevent="addAddress"
        />
        <v-btn variant="tonal" :disabled="!isExternalAddress(address.trim())" @click="addAddress">{{ t('media.apply') }}</v-btn>
      </div>
    </div>
  </v-input>
  <MediaPicker v-if="editable && pickerUsed" v-model:open="picker" :accept="accept" :album-id="albumId" :multiple="multiple" :max-items="multiple ? maxItems - values.length : 1" @chosen="choose" />
</template>

<style scoped>
.media-field__list {
  list-style: none;
  padding: 0;
}
.media-field__list li {
  display: flex;
  align-items: center;
  gap: 8px;
}
.media-field__name {
  min-width: 0;
  overflow-wrap: anywhere;
}
.media-field__address {
  min-width: 260px;
  flex: 1 1 260px;
}
</style>

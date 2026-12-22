<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Files of the media manager the shop attaches to every mail of a template, for all shops or for one. Changes apply at
// once: they are no part of the form.
import { mdiDeleteOutline, mdiPaperclip } from '@mdi/js';
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { Medium } from '../../api/types/common';
import type { MailTemplateAttachment } from '../../api/types/mail-templates';
import ShopSelect from '../../components/ShopSelect.vue';
import { useConfirm } from '../../composables/confirm';
import { problemKey } from '../../composables/useSave';
import { formatFileSize } from '../../format';
import { useSessionStore } from '../../stores/session';

const MediaPicker = defineAsyncComponent(() => import('../../components/MediaPicker.vue'));

/** Limit of the API for one request */
const MAX = 20;

const props = defineProps<{ templateId: number; readonly: boolean }>();
const { t } = useI18n();
const session = useSessionStore();
const ask = useConfirm();

const items = ref<MailTemplateAttachment[]>([]);
const busy = ref(false);
const error = ref<string | null>(null);
const selected = ref<number[]>([]);
const picking = ref(false);
const pickerUsed = ref(false);
const shopForNew = ref<number | null>(null);
/** Shows the stored shop again after a change that was refused */
const version = ref(0);

const path = computed(() => `/mail-templates/${props.templateId}/attachments`);
const canChoose = computed(() => !props.readonly && session.can('mediamanager', 'read'));

async function run(request: () => Promise<{ data: MailTemplateAttachment[] }>): Promise<void> {
  const current = props.templateId;
  busy.value = true;
  error.value = null;
  try {
    const answer = await request();
    if (current === props.templateId) {
      items.value = answer.data;
      selected.value = selected.value.filter((id) => answer.data.some((item) => item.id === id));
    }
  } catch (failure) {
    if (!(failure instanceof ApiError)) {
      throw failure;
    }
    error.value = failure.problem.errors?.some((item) => item.code === 'duplicate') ? t('mailTemplates.attachments.duplicate') : t(problemKey(failure.problem));
    version.value += 1;
  } finally {
    busy.value = false;
  }
}

watch(() => props.templateId, () => {
  items.value = [];
  void run(() => session.api().get(path.value));
}, { immediate: true });

function name(item: MailTemplateAttachment): string {
  return item.medium ? `${item.medium.name}.${item.medium.extension}` : t('mailTemplates.attachments.missing');
}

function pick(): void {
  pickerUsed.value = true;
  picking.value = true;
}

async function add(media: Medium[]): Promise<void> {
  if (media.length > 0) {
    await run(() => session.api().post(path.value, { mediaIds: media.map((medium) => medium.mediaId), shopId: shopForNew.value }));
  }
}

async function move(item: MailTemplateAttachment, shopId: number | number[] | null): Promise<void> {
  if (!Array.isArray(shopId) && shopId !== item.shopId) {
    await run(() => session.api().put(`${path.value}/${item.id}`, { shopId }));
  }
}

async function remove(list: MailTemplateAttachment[]): Promise<void> {
  if (await ask({ title: t('mailTemplates.attachments.removeTitle', list.length), text: t('mailTemplates.attachments.removeText', { names: list.map(name).join(', ') }), confirmLabel: t('mailTemplates.attachments.remove'), danger: true })) {
    await run(() => session.api().post(`${path.value}/delete`, { ids: list.map((item) => item.id) }));
  }
}
</script>

<template>
  <p class="mb-3">{{ t('mailTemplates.attachments.text') }}</p>
  <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ error }}</v-alert>
  <v-progress-linear v-if="busy" indeterminate :aria-label="t('mailTemplates.section.attachments')" />
  <p v-if="items.length === 0 && !busy">{{ t('mailTemplates.attachments.empty') }}</p>
  <v-btn v-if="!readonly && items.length > 1" size="small" variant="tonal" color="error" class="mb-2" :prepend-icon="mdiDeleteOutline" :disabled="busy || selected.length === 0" @click="remove(items.filter((item) => selected.includes(item.id)))">{{ t('mailTemplates.attachments.removeSelected') }}</v-btn>
  <v-table v-if="items.length > 0" density="comfortable">
    <thead>
      <tr>
        <th v-if="!readonly && items.length > 1" scope="col" class="select"><span class="d-sr-only">{{ t('mailTemplates.column.select') }}</span></th>
        <th scope="col">{{ t('mailTemplates.attachments.file') }}</th>
        <th scope="col">{{ t('mailTemplates.attachments.size') }}</th>
        <th scope="col">{{ t('mailTemplates.attachments.shop') }}</th>
        <th v-if="!readonly" scope="col"><span class="d-sr-only">{{ t('mailTemplates.attachments.actions') }}</span></th>
      </tr>
    </thead>
    <tbody>
      <tr v-for="item in items" :key="`${item.id}-${version}`">
        <td v-if="!readonly && items.length > 1" class="select">
          <v-checkbox-btn v-model="selected" :value="item.id" :aria-label="t('mailTemplates.selectItem', { name: name(item) })" />
        </td>
        <td class="file">
          <a v-if="item.medium?.url" :href="item.medium.url" target="_blank" rel="noopener noreferrer">{{ name(item) }}</a>
          <template v-else>{{ name(item) }}</template>
        </td>
        <td class="text-no-wrap">{{ item.medium?.fileSize ? formatFileSize(item.medium.fileSize) : '–' }}</td>
        <td class="shop">
          <ShopSelect :model-value="item.shopId" allow-all :label="t('mailTemplates.attachments.shopOf', { name: name(item) })" :readonly="readonly" :disabled="busy" class="my-2" @update:model-value="move(item, $event)" />
        </td>
        <td v-if="!readonly" class="text-end">
          <v-btn :icon="mdiDeleteOutline" variant="text" size="small" color="error" :disabled="busy" :title="t('mailTemplates.attachments.remove')" :aria-label="t('mailTemplates.attachments.removeItem', { name: name(item) })" @click="remove([item])" />
        </td>
      </tr>
    </tbody>
  </v-table>

  <template v-if="canChoose">
    <h3 class="text-subtitle-1 mt-4 mb-2">{{ t('mailTemplates.attachments.add') }}</h3>
    <div class="d-flex flex-wrap align-center ga-3">
      <ShopSelect v-model="shopForNew" allow-all :label="t('mailTemplates.attachments.addFor')" class="new-shop" />
      <v-btn variant="tonal" :prepend-icon="mdiPaperclip" :disabled="busy" @click="pick">{{ t('mailTemplates.attachments.choose') }}</v-btn>
    </div>
    <MediaPicker v-if="pickerUsed" v-model:open="picking" multiple :max-items="MAX" @chosen="add" />
  </template>
</template>

<style scoped>
.select {
  width: 56px;
}
.file {
  overflow-wrap: anywhere;
}
.shop {
  min-width: 240px;
}
.new-shop {
  flex: 0 1 320px;
  min-width: 220px;
}
</style>

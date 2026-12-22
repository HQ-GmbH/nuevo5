<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Addresses with their number of visits; redirecting one, deleting several or all.
import { mdiDeleteOutline } from '@mdi/js';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { NotFoundPage } from '../../api/types/not-found-pages';
import ResourceList from '../../components/ResourceList.vue';
import { useConfirm } from '../../composables/confirm';
import { problemKey } from '../../composables/useSave';
import { useSessionStore } from '../../stores/session';
import { chunks } from '../manufacturers/manufacturers';
import { readable } from './notFoundPages';
import RedirectDialog from './RedirectDialog.vue';

defineProps<{ entries: number }>();
const emit = defineEmits<{ changed: [] }>();
const { t } = useI18n();
const session = useSessionStore();
const ask = useConfirm();

const columns = computed(() => [
  { key: 'path', title: t('notFoundPages.column.path') },
  { key: 'hits', title: t('notFoundPages.column.hits'), format: 'number' as const },
  { key: 'firstSeenAt', title: t('notFoundPages.column.firstSeenAt'), format: 'datetime' as const },
  { key: 'lastSeenAt', title: t('notFoundPages.column.lastSeenAt'), format: 'datetime' as const },
  { key: 'referer', title: t('notFoundPages.column.referer') },
  { key: 'shop', title: t('notFoundPages.column.shop') },
  { key: 'redirected', title: t('notFoundPages.column.redirect') },
]);
const filters = computed(() => [
  { key: 'redirected', title: t('notFoundPages.column.redirected') },
  { key: 'lastSeenAt', title: t('notFoundPages.column.lastSeenAt') },
  { key: 'hits', title: t('notFoundPages.column.hits') },
  { key: 'shopId', title: t('notFoundPages.column.shop'), entity: 'shop' },
]);
const canChange = computed(() => session.can('systeminfo', 'update'));

const list = ref<{ reload: () => Promise<void> } | null>(null);
const selected = ref<unknown[]>([]);
const busy = ref(false);
const message = ref<{ type: 'success' | 'error'; text: string } | null>(null);
const dialog = ref(false);
const chosen = ref<NotFoundPage | null>(null);

function row(item: Record<string, unknown>): NotFoundPage {
  return item as unknown as NotFoundPage;
}

/** Runs a change, shows its result and loads the list again. */
async function change(work: () => Promise<string>): Promise<void> {
  busy.value = true;
  message.value = null;
  try {
    message.value = { type: 'success', text: await work() };
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    message.value = { type: 'error', text: t(problemKey(error.problem)) };
  } finally {
    busy.value = false;
    selected.value = [];
    emit('changed');
    await list.value?.reload();
  }
}

async function deleteSelected(): Promise<void> {
  const ids = selected.value.map(Number);
  if (await ask({ title: t('notFoundPages.delete.title', ids.length), text: t('notFoundPages.delete.text'), confirmLabel: t('notFoundPages.delete.action'), danger: true })) {
    await change(async () => {
      let deleted = 0;
      for (const part of chunks(ids, 500)) {
        deleted += (await session.api().post<{ deleted: number }>('/not-found-pages/delete', { ids: part })).deleted;
      }
      return t('notFoundPages.delete.done', deleted);
    });
  }
}

async function clear(): Promise<void> {
  if (await ask({ title: t('notFoundPages.clear.title'), text: t('notFoundPages.clear.text'), confirmLabel: t('notFoundPages.clear.action'), danger: true })) {
    await change(async () => {
      await session.api().delete('/not-found-pages');
      return t('notFoundPages.clear.done');
    });
  }
}

function openRedirect(page: NotFoundPage): void {
  chosen.value = page;
  dialog.value = true;
}

async function removeRedirect(page: NotFoundPage): Promise<void> {
  if (await ask({ title: t('notFoundPages.redirect.removeTitle'), text: t('notFoundPages.redirect.removeText', { path: readable(page.path) }), confirmLabel: t('notFoundPages.redirect.remove'), danger: true })) {
    await change(async () => {
      await session.api().delete(`/not-found-pages/${page.id}/redirect`);
      return t('notFoundPages.redirect.removed');
    });
  }
}

async function redirected(): Promise<void> {
  message.value = { type: 'success', text: t('notFoundPages.redirect.done') };
  await list.value?.reload();
}
</script>

<template>
  <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="mb-2" :role="message.type === 'success' ? 'status' : 'alert'">{{ message.text }}</v-alert>
  <ResourceList
    ref="list"
    v-model:selected="selected"
    resource="/not-found-pages"
    item-key="id"
    :columns="columns"
    :filters="filters"
    :search-label="t('notFoundPages.search')"
    :empty-text="t('notFoundPages.empty')"
    column-chooser
    exportable
    :selectable="canChange"
  >
    <template #bulk>
      <v-btn variant="tonal" color="error" size="small" :prepend-icon="mdiDeleteOutline" :loading="busy" @click="deleteSelected">{{ t('notFoundPages.delete.action') }}</v-btn>
    </template>
    <template #item.path="{ item }"><span class="address">{{ readable(row(item).path) }}</span></template>
    <!-- as text: visitors and programs can invent this address, so nobody should open it with one click -->
    <template #item.referer="{ item }"><span class="address">{{ row(item).referer === null ? t('notFoundPages.noReferer') : readable(row(item).referer ?? '') }}</span></template>
    <template #item.redirected="{ item }">
      <template v-if="row(item).redirect">
        <span class="address">{{ row(item).redirect?.label ?? t('notFoundPages.redirect.gone') }}</span>
        <span v-if="!row(item).redirect?.active" class="d-block text-body-2 text-medium-emphasis">{{ t('notFoundPages.redirect.inactive') }}</span>
        <v-btn v-if="canChange" size="small" variant="text" :disabled="busy" :aria-label="t('notFoundPages.redirect.removeOf', { path: readable(row(item).path) })" @click="removeRedirect(row(item))">{{ t('notFoundPages.redirect.remove') }}</v-btn>
      </template>
      <v-btn v-else-if="canChange && row(item).redirectable" size="small" variant="tonal" :disabled="busy" :aria-label="t('notFoundPages.redirect.createOf', { path: readable(row(item).path) })" @click="openRedirect(row(item))">{{ t('notFoundPages.redirect.create') }}</v-btn>
      <span v-else-if="!row(item).redirectable" class="text-body-2 text-medium-emphasis">{{ t('notFoundPages.redirect.notPossible') }}</span>
    </template>
  </ResourceList>
  <v-btn v-if="canChange && entries > 0" variant="text" color="error" class="mt-2" :disabled="busy" @click="clear">{{ t('notFoundPages.clear.action') }}</v-btn>
  <RedirectDialog v-model:open="dialog" :page="chosen" @saved="redirected" />
</template>

<style scoped>
.address {
  overflow-wrap: anywhere;
}
</style>

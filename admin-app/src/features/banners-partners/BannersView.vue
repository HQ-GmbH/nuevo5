<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Banners: list with picture, category, status and clicks; deleting several at once (docs/backend/banners-partners.md).
import { mdiDeleteOutline, mdiPlus } from '@mdi/js';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { BannerDeleteResult, BannerListItem } from '../../api/types/banners-partners';
import MediaPreview from '../../components/MediaPreview.vue';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { useConfirm } from '../../composables/confirm';
import { problemKey } from '../../composables/useSave';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { chunks, sendParts } from '../manufacturers/manufacturers';
import { STATUS_COLORS } from './banners';

const { t } = useI18n();
const session = useSessionStore();
const router = useRouter();
const ask = useConfirm();

const classicModule = computed(() => findMenuItemByController(session.menu, 'Banner'));
const columns = computed(() => [
  { key: 'image', title: t('banners.column.image'), exportColumns: [] },
  { key: 'description', title: t('banners.column.description') },
  { key: 'category', title: t('banners.column.category'), exportColumns: [{ key: 'category', title: t('banners.column.category') }, { key: 'categoryPath', title: t('banners.column.categoryPath') }] },
  { key: 'status', title: t('banners.column.status') },
  { key: 'validFrom', title: t('banners.column.validFrom'), format: 'datetime' as const },
  { key: 'validTo', title: t('banners.column.validTo'), format: 'datetime' as const },
  { key: 'link', title: t('banners.column.link') },
  { key: 'views', title: t('banners.column.views'), format: 'number' as const },
  { key: 'clicks', title: t('banners.column.clicks'), format: 'number' as const },
]);
const filters = computed(() => [
  { key: 'categoryId', title: t('banners.column.category'), entity: 'category' },
  { key: 'status', title: t('banners.column.status'), type: 'select' as const, options: (['active', 'planned', 'expired'] as const).map((value) => ({ value, label: t(`banners.status.${value}`) })) },
]);

const list = ref<{ reload: () => Promise<void> } | null>(null);
const selected = ref<unknown[]>([]);
const deleting = ref(false);
const messages = ref<Array<{ type: 'success' | 'error'; text: string }>>([]);

function row(item: Record<string, unknown>): BannerListItem {
  return item as unknown as BannerListItem;
}

async function deleteSelected(): Promise<void> {
  const ids = selected.value.map(Number);
  messages.value = [];
  if (!(await ask({ title: t('banners.confirm.title', ids.length), text: t('banners.deleteText'), confirmLabel: t('banners.delete'), danger: true }))) {
    return;
  }
  deleting.value = true;
  const answers: BannerDeleteResult[] = [];
  try {
    await sendParts(chunks(ids), (part) => session.api().post<BannerDeleteResult>('/banners/delete', { ids: part }), answers);
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    messages.value.push({ type: 'error', text: t(problemKey(error.problem)) });
  } finally {
    // An error ends it, but the banners of the parts before are gone
    const deleted = answers.flatMap((answer) => answer.deleted).length;
    if (deleted > 0 || messages.value.length === 0) {
      messages.value.unshift({ type: 'success', text: t('banners.deleted', deleted) });
    }
    deleting.value = false;
    selected.value = [];
    await list.value?.reload();
  }
}
</script>

<template>
  <PageHeader
    :title="t('banners.title')"
    :subtitle="t('banners.intro')"
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
  >
    <template #actions>
      <v-btn v-if="session.can('banner', 'create')" color="primary" variant="flat" :prepend-icon="mdiPlus" :to="{ name: 'banner-new' }">{{ t('banners.create') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-for="message in messages" :key="message.text" :type="message.type" variant="tonal" density="compact" class="mb-2" :role="message.type === 'success' ? 'status' : 'alert'">{{ message.text }}</v-alert>

  <ResourceList
    ref="list"
    v-model:selected="selected"
    resource="/banners"
    item-key="id"
    :columns="columns"
    :filters="filters"
    :search-label="t('banners.search')"
    :empty-text="t('banners.empty')"
    url-state=""
    column-chooser
    exportable
    :selectable="session.can('banner', 'delete')"
    clickable
    @select="(item) => router.push({ name: 'banner', params: { id: String(row(item).id) } })"
  >
    <template #bulk>
      <v-btn variant="tonal" color="error" size="small" :prepend-icon="mdiDeleteOutline" :loading="deleting" @click="deleteSelected">{{ t('banners.deleteSelected') }}</v-btn>
    </template>
    <template #item.image="{ item }">
      <MediaPreview v-if="row(item).image" :medium="row(item).image!" :size="56" />
      <span v-else>{{ t('banners.noImage') }}</span>
    </template>
    <template #item.description="{ item }">
      <router-link :to="{ name: 'banner', params: { id: String(row(item).id) } }" class="row-link" @click.stop>{{ row(item).description || t('banners.unnamed', { id: row(item).id }) }}</router-link>
    </template>
    <template #item.category="{ item }">
      <template v-if="row(item).category !== null">
        {{ row(item).category }}
        <span v-if="row(item).categoryPath" class="d-block text-caption text-medium-emphasis">{{ row(item).categoryPath }}</span>
      </template>
      <span v-else>{{ t('banners.noCategory') }}</span>
    </template>
    <template #item.status="{ item }">
      <v-chip size="small" variant="tonal" :color="STATUS_COLORS[row(item).status]">{{ t(`banners.status.${row(item).status}`) }}</v-chip>
    </template>
  </ResourceList>
</template>

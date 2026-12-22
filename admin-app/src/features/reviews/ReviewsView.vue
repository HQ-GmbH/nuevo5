<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Reviews: list with filters; approving, hiding and deleting several at once (docs/backend/reviews.md).
import { mdiCheckDecagramOutline, mdiDeleteOutline, mdiEyeOffOutline, mdiEyeOutline } from '@mdi/js';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { ReviewApproveResult, ReviewDeleteResult, ReviewListItem } from '../../api/types/reviews';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { useConfirm } from '../../composables/confirm';
import { problemKey } from '../../composables/useSave';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { chunks } from '../manufacturers/manufacturers';
import ReviewStars from './ReviewStars.vue';

const { t } = useI18n();
const session = useSessionStore();
const router = useRouter();
const ask = useConfirm();

const classicModule = computed(() => findMenuItemByController(session.menu, 'Vote'));
const columns = computed(() => [
  { key: 'date', title: t('reviews.column.date'), format: 'date' as const },
  { key: 'points', title: t('reviews.column.points') },
  { key: 'headline', title: t('reviews.column.review'), exportColumns: [{ key: 'headline', title: t('reviews.column.headline') }, { key: 'comment', title: t('reviews.column.comment') }] },
  { key: 'author', title: t('reviews.column.author') },
  { key: 'article', title: t('reviews.column.article') },
  { key: 'active', title: t('reviews.column.active'), exportColumns: [{ key: 'active', title: t('reviews.state.visible') }] },
  { key: 'answered', title: t('reviews.column.answered'), format: 'boolean' as const },
  { key: 'verified', title: t('reviews.verified') },
  { key: 'shop', title: t('reviews.column.shop') },
]);
const filters = computed(() => [
  { key: 'active', title: t('reviews.column.active'), type: 'select' as const, options: [{ value: false, label: t('reviews.state.hidden') }, { value: true, label: t('reviews.state.visible') }] },
  { key: 'answered', title: t('reviews.column.answered') },
  { key: 'verified', title: t('reviews.verified') },
  { key: 'articleId', title: t('reviews.column.article'), entity: 'article' },
  { key: 'shopId', title: t('reviews.column.shop'), entity: 'shop' },
  { key: 'date', title: t('reviews.column.date') },
]);

/** Also the link of the start page: the reviews it has counted */
const presets = computed(() => [{ id: 'waiting', name: t('reviews.waiting'), filters: { active: false } }]);

const list = ref<{ reload: () => Promise<void> } | null>(null);
const selected = ref<unknown[]>([]);
const busy = ref<'approve' | 'hide' | 'delete' | null>(null);
const message = ref<{ type: 'success' | 'error'; text: string } | null>(null);

function row(item: Record<string, unknown>): ReviewListItem {
  return item as unknown as ReviewListItem;
}

/** Approves, hides or deletes the chosen reviews, then loads the list anew. */
async function run(action: 'approve' | 'hide' | 'delete'): Promise<void> {
  const ids = selected.value.map(Number);
  message.value = null;
  if (action !== 'approve' && !(await ask({ title: t(`reviews.${action}.title`, ids.length), text: t(`reviews.${action}.text`), confirmLabel: t(`reviews.${action}.action`), danger: action === 'delete' }))) {
    return;
  }
  busy.value = action;
  try {
    let count = 0;
    for (const part of chunks(ids)) {
      count += action === 'delete'
        ? (await session.api().post<ReviewDeleteResult>('/reviews/delete', { ids: part })).deleted.length
        : (await session.api().post<ReviewApproveResult>('/reviews/approve', { ids: part, approved: action === 'approve' })).changed.length;
    }
    message.value = { type: 'success', text: t(`reviews.${action}.done`, count) };
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    message.value = { type: 'error', text: t(problemKey(error.problem)) };
  } finally {
    busy.value = null;
    selected.value = [];
    await list.value?.reload();
  }
}
</script>

<template>
  <PageHeader
    :title="t('reviews.title')"
    :subtitle="t('reviews.intro')"
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
  >
    <template #actions>
      <v-btn v-if="session.can('config', 'read')" variant="text" :to="{ name: 'settings-form', params: { name: 'Rating' } }">{{ t('reviews.settings') }}</v-btn>
    </template>
  </PageHeader>
  <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="mb-2" :role="message.type === 'success' ? 'status' : 'alert'">{{ message.text }}</v-alert>

  <!-- no url-state: the search finds names and mail addresses -->
  <ResourceList
    ref="list"
    v-model:selected="selected"
    resource="/reviews"
    item-key="id"
    :columns="columns"
    :filters="filters"
    :presets="presets"
    :search-label="t('reviews.search')"
    :empty-text="t('reviews.empty')"
    column-chooser
    exportable
    :selectable="session.can('vote', 'accept') || session.can('vote', 'delete')"
    clickable
    @select="(item) => router.push({ name: 'review', params: { id: String(row(item).id) } })"
  >
    <template #bulk>
      <template v-if="session.can('vote', 'accept')">
        <v-btn variant="tonal" size="small" :prepend-icon="mdiEyeOutline" :loading="busy === 'approve'" :disabled="busy !== null" @click="run('approve')">{{ t('reviews.approve.action') }}</v-btn>
        <v-btn variant="tonal" size="small" :prepend-icon="mdiEyeOffOutline" :loading="busy === 'hide'" :disabled="busy !== null" @click="run('hide')">{{ t('reviews.hide.action') }}</v-btn>
      </template>
      <v-btn v-if="session.can('vote', 'delete')" variant="tonal" color="error" size="small" :prepend-icon="mdiDeleteOutline" :loading="busy === 'delete'" :disabled="busy !== null" @click="run('delete')">{{ t('reviews.delete.action') }}</v-btn>
    </template>
    <template #item.points="{ item }"><ReviewStars :points="row(item).points" /></template>
    <template #item.headline="{ item }">
      <router-link :to="{ name: 'review', params: { id: String(row(item).id) } }" @click.stop>{{ row(item).headline || t('reviews.noHeadline') }}</router-link>
      <span class="review-text text-body-2 text-medium-emphasis">{{ row(item).comment }}</span>
    </template>
    <template #item.article="{ item }">
      <router-link v-if="row(item).article !== null && session.can('article', 'read')" :to="{ name: 'article', params: { id: String(row(item).articleId) } }" @click.stop>{{ row(item).article }}</router-link>
      <template v-else>{{ row(item).article ?? t('reviews.articleGone') }}</template>
    </template>
    <template #item.active="{ item }">
      <v-chip size="small" variant="tonal" :color="row(item).active ? 'success' : 'warning'">{{ t(row(item).active ? 'reviews.state.visible' : 'reviews.state.hidden') }}</v-chip>
    </template>
    <template #item.verified="{ item }">
      <span v-if="row(item).verified" class="text-no-wrap"><v-icon :icon="mdiCheckDecagramOutline" size="18" color="success" aria-hidden="true" /> {{ t('reviews.yes') }}</span>
      <template v-else>{{ t('reviews.unchecked') }}</template>
    </template>
  </ResourceList>
</template>

<style scoped>
.review-text {
  display: -webkit-box;
  overflow: hidden;
  max-width: 420px;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
}
</style>

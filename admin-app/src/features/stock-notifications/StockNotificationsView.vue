<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Articles customers wait for, their registrations and how long these are kept (docs/backend/stock-notifications.md).
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { StockNotificationArticle, StockNotificationOverview } from '../../api/types/stock-notifications';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { problemKey } from '../../composables/useSave';
import { formatNumber } from '../../format';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { useTabs } from '../system-info/tabs';
import NotificationSettings from './NotificationSettings.vue';
import RegistrationList from './RegistrationList.vue';
import { cronjobProblem, STATE_COLORS } from './stockNotifications';

type Tab = 'articles' | 'registrations' | 'settings';

const { t, locale } = useI18n();
const session = useSessionStore();
const route = useRoute();
const router = useRouter();
const classicModule = computed(() => findMenuItemByController(session.menu, 'Notification'));
const tabs: readonly Tab[] = ['articles', 'registrations', 'settings'];
const { tab, select } = useTabs(() => tabs);
/** Registrations of one article number */
const article = computed(() => (typeof route.query.article === 'string' && route.query.article !== '' ? route.query.article : null));

const overview = ref<StockNotificationOverview | null>(null);
const error = ref<string | null>(null);
async function load(): Promise<void> {
  error.value = null;
  try {
    overview.value = await session.api().get<StockNotificationOverview>('/stock-notifications/overview');
  } catch (e) {
    if (!(e instanceof ApiError)) {
      throw e;
    }
    error.value = t(problemKey(e.problem));
  }
}
onMounted(load);
const problem = computed(() => (overview.value !== null ? cronjobProblem(overview.value) : null));

const columns = computed(() => [
  { key: 'article', title: t('stockNotifications.column.article'), exportColumns: [{ key: 'article', title: t('stockNotifications.column.article') }, { key: 'variant', title: t('stockNotifications.column.variant') }] },
  { key: 'articleNumber', title: t('stockNotifications.column.articleNumber') },
  { key: 'waiting', title: t('stockNotifications.column.waiting'), format: 'number' as const },
  { key: 'stock', title: t('stockNotifications.column.stock'), format: 'number' as const },
  { key: 'state', title: t('stockNotifications.column.state') },
  { key: 'sent', title: t('stockNotifications.column.sentCount'), format: 'number' as const },
  { key: 'lastRegistered', title: t('stockNotifications.column.lastRegistered'), format: 'date' as const },
]);

function row(item: Record<string, unknown>): StockNotificationArticle {
  return item as unknown as StockNotificationArticle;
}
function registrations(number: string): { name: string; query: Record<string, string> } {
  return { name: 'stock-notifications', query: { tab: 'registrations', article: number } };
}
</script>

<template>
  <PageHeader
    :title="t('stockNotifications.title')"
    :subtitle="t('stockNotifications.intro')"
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
  />
  <v-alert v-if="error" type="warning" variant="tonal" class="mb-4" role="alert">{{ error }}</v-alert>
  <v-alert v-if="problem" type="warning" variant="tonal" class="mb-4">
    {{ t(`stockNotifications.cronjob.${problem}`) }}
    <router-link v-if="session.can('config', 'read')" :to="overview?.cronjob ? { name: 'cronjob', params: { id: String(overview.cronjob.id) } } : { name: 'cronjobs' }">{{ t('stockNotifications.cronjob.open') }}</router-link>
  </v-alert>
  <p v-if="overview" class="mb-3">{{ t('stockNotifications.summary', { waiting: formatNumber(overview.waiting, 0, locale), articles: formatNumber(overview.articles, 0, locale), sent: formatNumber(overview.sent, 0, locale) }) }}</p>

  <v-tabs :model-value="tab" class="mb-4" show-arrows :aria-label="t('stockNotifications.title')" @update:model-value="select">
    <v-tab v-for="name in tabs" :key="name" :value="name">{{ t(`stockNotifications.tab.${name}`) }}</v-tab>
  </v-tabs>

  <ResourceList
    v-if="tab === 'articles'"
    resource="/stock-notifications/articles"
    item-key="articleNumber"
    :columns="columns"
    :search-label="t('stockNotifications.searchArticles')"
    :empty-text="t('stockNotifications.emptyArticles')"
    column-chooser
    exportable
    clickable
    @select="(item) => router.push(registrations(row(item).articleNumber))"
  >
    <template #item.article="{ item }">
      <router-link v-if="row(item).articleId !== null && session.can('article', 'read')" :to="{ name: 'article', params: { id: String(row(item).articleId) } }" @click.stop>{{ row(item).article }}</router-link>
      <template v-else>{{ row(item).article ?? t('stockNotifications.articleGone') }}</template>
      <span v-if="row(item).variant" class="text-medium-emphasis"> {{ row(item).variant }}</span>
    </template>
    <template #item.waiting="{ item }">
      <router-link :to="registrations(row(item).articleNumber)" :aria-label="t('stockNotifications.showRegistrations', { number: row(item).articleNumber, count: row(item).waiting })" @click.stop>{{ formatNumber(row(item).waiting, 0, locale) }}</router-link>
    </template>
    <template #item.state="{ item }">
      <v-chip size="small" variant="tonal" :color="STATE_COLORS[row(item).state]">{{ t(`stockNotifications.state.${row(item).state}`) }}</v-chip>
      <span class="d-block text-body-2 text-medium-emphasis">{{ t(`stockNotifications.stateText.${row(item).state}`) }}</span>
    </template>
  </ResourceList>
  <RegistrationList v-else-if="tab === 'registrations'" :key="article ?? ''" :article="article" @all="select('registrations')" @changed="load" />
  <NotificationSettings v-else-if="overview" :data="overview" @saved="overview = $event" @reload="load" />
</template>

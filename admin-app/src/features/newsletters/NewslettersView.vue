<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Newsletters: list with status and evaluation (docs/backend/newsletters.md).
import { mdiAccountMultipleOutline, mdiCogOutline, mdiPlus } from '@mdi/js';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import type { NewsletterListItem, NewsletterStatus } from '../../api/types/newsletters';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { STATUS_COLORS } from './newsletters';

const STATUSES: readonly NewsletterStatus[] = ['draft', 'paused', 'scheduled', 'sending', 'sent'];

const { t } = useI18n();
const session = useSessionStore();
const router = useRouter();

const classicModule = computed(() => findMenuItemByController(session.menu, 'NewsletterManager'));
const columns = computed(() => [
  { key: 'subject', title: t('newsletters.column.subject') },
  { key: 'status', title: t('newsletters.column.status') },
  { key: 'scheduledAt', title: t('newsletters.column.scheduledAt'), format: 'datetime' as const },
  { key: 'createdOn', title: t('newsletters.column.createdOn'), format: 'date' as const },
  { key: 'shop', title: t('newsletters.column.shop') },
  { key: 'recipients', title: t('newsletters.column.recipients'), format: 'number' as const },
  { key: 'read', title: t('newsletters.column.read'), format: 'number' as const },
  { key: 'clicked', title: t('newsletters.column.clicked'), format: 'number' as const },
  { key: 'orders', title: t('newsletters.column.orders'), format: 'number' as const },
]);
const filters = computed(() => [
  { key: 'status', title: t('newsletters.column.status'), type: 'select' as const, options: STATUSES.map((value) => ({ value, label: t(`newsletters.status.${value}`) })) },
  { key: 'shopId', title: t('newsletters.column.shop'), entity: 'shop' },
]);

function row(item: Record<string, unknown>): NewsletterListItem {
  return item as unknown as NewsletterListItem;
}
</script>

<template>
  <PageHeader :title="t('newsletters.title')" :subtitle="t('newsletters.intro')" :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null">
    <template #actions>
      <v-btn variant="text" :prepend-icon="mdiAccountMultipleOutline" :to="{ name: 'newsletter-recipients' }">{{ t('newsletters.recipients.title') }}</v-btn>
      <v-btn variant="text" :prepend-icon="mdiCogOutline" :to="{ name: 'newsletter-groups' }">{{ t('newsletters.groups.title') }}</v-btn>
      <v-btn v-if="session.can('newslettermanager', 'write')" color="primary" variant="flat" :prepend-icon="mdiPlus" :to="{ name: 'newsletter-new' }">{{ t('newsletters.create') }}</v-btn>
    </template>
  </PageHeader>

  <ResourceList
    resource="/newsletters"
    item-key="id"
    :columns="columns"
    :filters="filters"
    :search-label="t('newsletters.search')"
    :empty-text="t('newsletters.empty')"
    url-state=""
    column-chooser
    exportable
    clickable
    @select="(item) => router.push({ name: 'newsletter', params: { id: String(row(item).id) } })"
  >
    <template #item.subject="{ item }">
      <router-link :to="{ name: 'newsletter', params: { id: String(row(item).id) } }" class="row-link" @click.stop>{{ row(item).subject || t('newsletters.noSubject') }}</router-link>
    </template>
    <template #item.status="{ item }">
      <v-chip size="small" variant="tonal" :color="STATUS_COLORS[row(item).status]">{{ t(`newsletters.status.${row(item).status}`) }}</v-chip>
    </template>
  </ResourceList>
</template>

<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Risk management: all payment methods with the number of their rules (docs/backend/payment-methods.md).
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import type { RiskRuleListItem } from '../../api/types/payment-methods';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';

const { t } = useI18n();
const router = useRouter();
const session = useSessionStore();
const classicModule = computed(() => findMenuItemByController(session.menu, 'RiskManagement'));

const columns = computed(() => [
  { key: 'description', title: t('payment.column.description') },
  { key: 'name', title: t('payment.column.name') },
  { key: 'active', title: t('payment.column.active') },
  { key: 'ruleCount', title: t('risk.ruleCount'), align: 'end' as const },
]);
const filters = computed(() => [{ key: 'active', title: t('payment.status.active') }]);

function row(item: Record<string, unknown>): RiskRuleListItem {
  return item as unknown as RiskRuleListItem;
}
</script>

<template>
  <PageHeader
    :title="t('risk.title')"
    :subtitle="t('risk.intro')"
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
  >
    <template v-if="session.can('payment', 'read')" #actions>
      <v-btn variant="text" :to="{ name: 'payment-methods' }">{{ t('payment.title') }}</v-btn>
    </template>
  </PageHeader>

  <ResourceList
    resource="/risk-rules"
    item-key="id"
    :columns="columns"
    :filters="filters"
    :search-label="t('payment.search')"
    :empty-text="t('risk.empty')"
    url-state=""
    exportable
    clickable
    @select="(item) => router.push({ name: 'risk-rule', params: { id: String(row(item).id) } })"
  >
    <template #item.description="{ item }">
      <router-link :to="{ name: 'risk-rule', params: { id: String(row(item).id) } }" class="row-link" @click.stop>{{ row(item).description || row(item).name }}</router-link>
    </template>
    <template #item.active="{ item }">
      <v-chip size="small" variant="tonal" :color="row(item).active ? 'success' : undefined">{{ t(row(item).active ? 'payment.status.active' : 'payment.status.inactive') }}</v-chip>
    </template>
  </ResourceList>
</template>

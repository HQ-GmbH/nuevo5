<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Taxes: list, how rate and rules work together, suggested rules for sales to other EU countries (panel of the DATEV
// module, shown only with its privileges).
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { TaxListItem } from '../../api/types/taxes-customer-groups';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import DatevOssRulesPanel from '../datev/DatevOssRulesPanel.vue';

const { t } = useI18n();
const session = useSessionStore();
const classicModule = computed(() => findMenuItemByController(session.menu, 'Config'));
const list = ref<{ reload: () => Promise<void> } | null>(null);

const columns = computed(() => [
  { key: 'name', title: t('taxes.name'), link: (item: TaxListItem) => ({ name: 'tax', params: { id: item.id } }) },
  { key: 'rate', title: t('taxes.rate'), format: 'percent' as const },
  { key: 'articleCount', title: t('taxes.articles'), format: 'number' as const },
  { key: 'activeRuleCount', title: t('taxes.rules'), align: 'end' as const },
]);
</script>

<template>
  <PageHeader
    :title="t('taxes.title')"
    :subtitle="t('taxes.intro')"
    preview
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
  >
    <template v-if="session.can('config', 'create')" #actions>
      <v-btn color="primary" variant="flat" :to="{ name: 'tax-new' }">{{ t('taxes.create') }}</v-btn>
    </template>
  </PageHeader>

  <ResourceList ref="list" resource="/taxes" item-key="id" :columns="columns" :search-label="t('taxes.name')" url-state="" exportable :empty-text="t('taxes.empty')">
    <template #item.activeRuleCount="{ item }">
      {{ item.ruleCount === 0 ? t('taxes.noRules') : t('taxes.ruleCount', { active: item.activeRuleCount, total: item.ruleCount }) }}
    </template>
  </ResourceList>

  <DatevOssRulesPanel @changed="list?.reload()" />
</template>

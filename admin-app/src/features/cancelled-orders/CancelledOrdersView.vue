<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Orders that were not completed in the checkout and carts that were left: list and figures. The tabs with figures are
// reports (features/reports), the report is part of the address (?report=baskets-daily).
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import PageHeader from '../../components/PageHeader.vue';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import ReportPanel from '../reports/ReportPanel.vue';
import { forOtherReport, readState, writeState } from '../reports/reports';
import CancelledOrderList from './CancelledOrderList.vue';
import { FIGURES, type Tab, tabOf, TABS } from './cancelledOrders';

const { t } = useI18n();
const route = useRoute();
const router = useRouter();
const session = useSessionStore();

const classicModule = computed(() => findMenuItemByController(session.menu, 'CanceledOrder'));
const tab = computed(() => tabOf(route.query.report));
const report = computed(() => (tab.value === 'orders' ? null : String(route.query.report)));
const steps = computed((): readonly string[] => (tab.value === 'orders' ? [] : FIGURES[tab.value]));

/** The period stays when another tab is opened. */
function open(name: string | null): void {
  const { from, to } = route.query;
  void router.replace({
    name: 'cancelled-orders',
    query: name === null ? { ...(from && to ? { from, to } : {}) } : { report: name, ...writeState(forOtherReport(readState(route.query))) },
  });
}
function select(value: unknown): void {
  const next = TABS.find((name) => name === value);
  if (next !== undefined && next !== tab.value) {
    open(next === 'orders' ? null : FIGURES[next as Exclude<Tab, 'orders'>][0]);
  }
}
</script>

<template>
  <PageHeader
    :title="t('cancelledOrders.heading')"
    :subtitle="t('cancelledOrders.intro')"
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
  />
  <v-tabs :model-value="tab" color="primary" class="mb-4" show-arrows :aria-label="t('cancelledOrders.heading')" @update:model-value="select">
    <v-tab v-for="name in TABS" :key="name" :value="name">{{ t(`cancelledOrders.tab.${name}`) }}</v-tab>
  </v-tabs>

  <p class="mb-4">{{ t(`cancelledOrders.tabIntro.${tab}`) }}</p>
  <CancelledOrderList v-if="report === null" />
  <ReportPanel v-else :key="report" :name="report" embedded>
    <template v-if="steps.length > 1" #before>
      <v-btn-toggle :model-value="report" mandatory density="compact" variant="outlined" class="mb-4" :aria-label="t('cancelledOrders.step.label')" @update:model-value="open">
        <v-btn v-for="name in steps" :key="name" :value="name">{{ t(name.endsWith('-daily') ? 'cancelledOrders.step.day' : 'cancelledOrders.step.month') }}</v-btn>
      </v-btn-toggle>
    </template>
  </ReportPanel>
</template>

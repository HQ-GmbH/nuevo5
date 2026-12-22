<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// "Übersicht": turnover, orders, visitors and new customers for each day; replaces the classic modules "overview" and
// the quick overview of "analytics".
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import ReportPanel from './ReportPanel.vue';
import { OVERVIEW } from './reports';

const { t } = useI18n();
const session = useSessionStore();
const classicModule = computed(() => findMenuItemByController(session.menu, 'Overview'));
</script>

<template>
  <ReportPanel
    :name="OVERVIEW"
    :title="t('reports.overviewTitle')"
    :subtitle="t('reports.overviewIntro')"
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
  />
</template>

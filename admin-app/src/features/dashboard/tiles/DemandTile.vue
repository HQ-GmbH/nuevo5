<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import type { DemandData } from '../../../api/types/dashboard';
import { formatNumber } from '../../../format';
import { useSessionStore } from '../../../stores/session';

defineProps<{ data: DemandData }>();
const { t, locale } = useI18n();
const session = useSessionStore();
</script>

<template>
  <p v-if="data.articles.length === 0" class="my-0">{{ t('dashboard.demand.empty') }}</p>
  <ol v-else class="demand my-0">
    <li v-for="item in data.articles" :key="item.articleNumber" class="mb-2">
      <router-link v-if="session.can('article', 'read')" :to="{ name: 'article', params: { id: String(item.articleId) } }">{{ item.article }}</router-link>
      <span v-else class="font-weight-medium">{{ item.article }}</span>
      <p class="text-body-2 text-medium-emphasis my-0">
        {{ [item.variant, item.articleNumber, t('dashboard.demand.waiting', { n: formatNumber(item.waiting, 0, locale) }, item.waiting)].filter(Boolean).join(', ') }}
      </p>
    </li>
  </ol>
</template>

<style scoped>
.demand {
  list-style: none;
  padding: 0;
}
</style>

<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { NewsData } from '../../../api/types/dashboard';
import { formatDate } from '../../../format';
import { webAddress } from '../dashboard';

const props = defineProps<{ data: NewsData }>();
const { t, locale } = useI18n();
const items = computed(() => props.data.items.map((item) => ({ ...item, href: webAddress(item.link) })));
</script>

<template>
  <p v-if="items.length === 0" class="my-0">{{ t('dashboard.news.empty') }}</p>
  <ul v-else class="news my-0">
    <li v-for="(item, index) in items" :key="index" class="mb-2">
      <a v-if="item.href" :href="item.href" target="_blank" rel="noopener noreferrer" class="text-primary">{{ item.title }}<span class="d-sr-only"> {{ t('dashboard.news.newTab') }}</span></a>
      <template v-else>{{ item.title }}</template>
      <p v-if="item.date" class="text-caption text-medium-emphasis my-0">{{ formatDate(item.date, locale) }}</p>
    </li>
  </ul>
</template>

<style scoped>
.news {
  list-style: none;
  padding: 0;
}
</style>

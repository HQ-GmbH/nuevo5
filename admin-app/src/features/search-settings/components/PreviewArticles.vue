<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Articles a preview has found, in the order of the shop.
import { useI18n } from 'vue-i18n';
import type { PreviewArticles } from '../../../api/types/search-settings';
import { formatMoney, formatNumber } from '../../../format';

defineProps<{ articles: PreviewArticles }>();
const { t, locale } = useI18n();
</script>

<template>
  <p class="font-weight-medium mt-0 mb-1">{{ t('searchSettings.previewCount', { count: formatNumber(articles.total, 0, locale) }, articles.total) }}</p>
  <v-table v-if="articles.items.length > 0" density="compact">
    <thead>
      <tr>
        <th scope="col">{{ t('searchSettings.article') }}</th>
        <th scope="col" class="text-end">{{ t('searchSettings.price') }}</th>
        <th scope="col" class="text-end">{{ t('searchSettings.stock') }}</th>
      </tr>
    </thead>
    <tbody>
      <tr v-for="item in articles.items" :key="item.id">
        <td>
          <router-link :to="{ name: 'article', params: { id: String(item.id) } }">{{ item.name }}</router-link>
          <div class="text-body-small text-medium-emphasis">{{ item.number }}</div>
        </td>
        <td class="text-end text-no-wrap">{{ formatMoney(item.price, articles.currency, locale) }}</td>
        <td class="text-end">{{ formatNumber(item.stock, 0, locale) }}</td>
      </tr>
    </tbody>
  </v-table>
</template>

<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Libraries of other projects with version and licence, and how long PHP and the database get updates. All of it comes
// from files of the release; nothing is asked on the internet.
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { SystemLibraries } from '../../api/types/system-info';
import { formatDate, formatNumber } from '../../format';
import LoadState from './LoadState.vue';
import { useLoad } from './useLoad';

const PRODUCTS = { php: 'PHP', mysql: 'MySQL', mariadb: 'MariaDB' } as const;
const COLORS = { ended: 'error', soon: 'warning', supported: 'success', unknown: undefined } as const;

const { t, locale } = useI18n();
const { data, error, busy, load } = useLoad<SystemLibraries>(() => '/system/libraries');
onMounted(load);
const search = ref<string | null>('');
const libraries = computed(() => {
  const word = (search.value ?? '').trim().toLocaleLowerCase();

  return (data.value?.data ?? []).filter((item) => `${item.name} ${item.license ?? ''}`.toLocaleLowerCase().includes(word));
});
</script>

<template>
  <LoadState :busy="busy" :error="error" @retry="load" />
  <template v-if="data">
    <v-card variant="outlined" class="mb-4">
      <v-card-title tag="h2" class="text-subtitle-1 text-wrap">{{ t('systemInfo.libraries.support') }}</v-card-title>
      <v-card-text>
        <ul class="support mb-2">
          <li v-for="product in data.support.products" :key="product.product">
            <strong>{{ PRODUCTS[product.product] }} {{ product.version }}</strong>
            <v-chip size="small" variant="tonal" :color="COLORS[product.state]" class="mx-2">{{ t(`systemInfo.libraries.supportState.${product.state}`) }}</v-chip>
            <template v-if="product.until">{{ t('systemInfo.libraries.until', { date: formatDate(product.until, locale) }) }}</template>
          </li>
        </ul>
        <p class="mb-0 text-body-2 text-medium-emphasis">{{ t('systemInfo.libraries.asOf', { date: formatDate(data.support.asOf, locale) }) }}</p>
      </v-card-text>
    </v-card>
    <v-card variant="outlined">
      <v-card-title tag="h2" class="text-subtitle-1 text-wrap">{{ t('systemInfo.libraries.title') }}</v-card-title>
      <v-card-text>
        <p class="mb-3">{{ t('systemInfo.libraries.text') }}</p>
        <v-alert v-if="data.missing.length > 0" type="info" variant="tonal" density="compact" class="mb-3">{{ t('systemInfo.libraries.incomplete', { groups: data.missing.map((group) => t(`systemInfo.libraries.group.${group}`)).join(', ') }) }}</v-alert>
        <v-text-field v-model="search" :label="t('systemInfo.libraries.search')" density="compact" clearable hide-details class="mb-2 search" />
        <p class="mb-3 text-body-2" role="status">{{ t('systemInfo.libraries.count', { count: formatNumber(libraries.length, 0, locale) }, libraries.length) }}</p>
        <v-table density="compact">
          <caption class="d-sr-only">{{ t('systemInfo.libraries.title') }}</caption>
          <thead>
            <tr>
              <th scope="col">{{ t('systemInfo.libraries.name') }}</th>
              <th scope="col">{{ t('systemInfo.libraries.version') }}</th>
              <th scope="col">{{ t('systemInfo.libraries.license') }}</th>
              <th scope="col">{{ t('systemInfo.libraries.used') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(item, index) in libraries" :key="`${item.group} ${item.name} ${index}`">
              <td class="py-1 text">{{ item.name }}</td>
              <td class="text">
                {{ item.installed ?? item.version ?? t('systemInfo.libraries.unknown') }}
                <div v-if="item.state !== 'ok'" class="text-body-2 text-medium-emphasis">{{ t(`systemInfo.libraries.state.${item.state}`, { version: item.version ?? '' }) }}</div>
              </td>
              <td class="text">{{ item.license ?? t('systemInfo.libraries.unknown') }}</td>
              <td>{{ t(`systemInfo.libraries.group.${item.group}`) }}</td>
            </tr>
            <tr v-if="libraries.length === 0"><td colspan="4">{{ t('systemInfo.libraries.none') }}</td></tr>
          </tbody>
        </v-table>
      </v-card-text>
    </v-card>
  </template>
</template>

<style scoped>
.search {
  max-width: 420px;
}
.support {
  padding-inline-start: 1.25rem;
}
.text {
  overflow-wrap: anywhere;
}
</style>

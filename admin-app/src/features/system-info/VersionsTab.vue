<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Versions of the shop, its environment and the plugins, for support requests.
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { SystemVersions } from '../../api/types/system-info';
import LoadState from './LoadState.vue';
import { useLoad } from './useLoad';

const { t } = useI18n();
const { data, error, busy, load } = useLoad<SystemVersions>(() => '/system/versions');
onMounted(load);
const search = ref('');
const plugins = computed(() => {
  const word = search.value.trim().toLocaleLowerCase();

  return (data.value?.plugins ?? []).filter((plugin) => `${plugin.label} ${plugin.name}`.toLocaleLowerCase().includes(word));
});
</script>

<template>
  <LoadState :busy="busy" :error="error" @retry="load" />
  <template v-if="data">
    <v-card variant="outlined" class="mb-4">
      <v-card-title tag="h2">{{ t('systemInfo.versions.shop') }}</v-card-title>
      <v-card-text>
        <dl class="values">
          <dt>nuevo5</dt>
          <dd>{{ data.version ?? t('systemInfo.versions.development') }}</dd>
          <dt>{{ t('systemInfo.versions.base') }}</dt>
          <dd>{{ data.base }}</dd>
          <template v-if="data.revision">
            <dt>{{ t('systemInfo.versions.revision') }}</dt>
            <dd>{{ data.revision }}</dd>
          </template>
          <dt>{{ t('systemInfo.versions.php') }}</dt>
          <dd>{{ data.php }}</dd>
          <dt>{{ data.database.name }}</dt>
          <dd>{{ data.database.version }}</dd>
        </dl>
      </v-card-text>
    </v-card>
    <v-card variant="outlined">
      <v-card-title tag="h2">{{ t('systemInfo.versions.plugins') }}</v-card-title>
      <v-card-text>
        <v-text-field v-model="search" :label="t('systemInfo.versions.search')" density="compact" clearable hide-details class="mb-3 search" @click:clear="search = ''" />
        <v-table density="compact">
          <caption class="d-sr-only">{{ t('systemInfo.versions.plugins') }}</caption>
          <thead>
            <tr>
              <th scope="col">{{ t('systemInfo.versions.name') }}</th>
              <th scope="col">{{ t('systemInfo.versions.version') }}</th>
              <th scope="col">{{ t('systemInfo.versions.state') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="plugin in plugins" :key="`${plugin.namespace}/${plugin.name}`">
              <td class="py-1">{{ plugin.label }}<div v-if="plugin.label !== plugin.name" class="text-body-2 text-medium-emphasis">{{ plugin.name }}</div></td>
              <td>{{ plugin.version }}</td>
              <td>{{ t(plugin.active ? 'systemInfo.versions.active' : plugin.installed ? 'systemInfo.versions.inactive' : 'systemInfo.versions.notInstalled') }}</td>
            </tr>
            <tr v-if="plugins.length === 0"><td colspan="3">{{ t('systemInfo.versions.none') }}</td></tr>
          </tbody>
        </v-table>
      </v-card-text>
    </v-card>
  </template>
</template>

<style scoped>
.values {
  display: grid;
  grid-template-columns: max-content 1fr;
  gap: 4px 24px;
}
.values dd {
  margin: 0;
  overflow-wrap: anywhere;
}
.search {
  max-width: 420px;
}
</style>

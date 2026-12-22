<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Safe selection of the settings of PHP, and the programs that make pictures smaller.
import { computed, onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import type { SystemOptimizer, SystemPhp } from '../../api/types/system-info';
import LoadState from './LoadState.vue';
import { useLoad } from './useLoad';

const { t, te } = useI18n();
const php = useLoad<SystemPhp>(() => '/system/php');
const pictures = useLoad<{ data: SystemOptimizer[] }>(() => '/system/optimizers');
const { data, error, busy } = php;
const { data: optimizers, error: optimizerError, busy: optimizerBusy } = pictures;
onMounted(() => {
  void php.load();
  void pictures.load();
});

const groups = computed(() => [...new Set((data.value?.settings ?? []).map((setting) => setting.group))]
  .map((name) => ({ name, settings: (data.value?.settings ?? []).filter((setting) => setting.group === name) })));
</script>

<template>
  <p class="mb-3">{{ t('systemInfo.php.text') }}</p>
  <LoadState :busy="busy" :error="error" @retry="php.load" />
  <template v-if="data">
    <v-card variant="outlined" class="mb-4">
      <v-card-title tag="h2" class="text-subtitle-1">PHP {{ data.version }}</v-card-title>
      <v-card-text>
        <p>{{ data.system }}, {{ data.architecture }}, {{ data.sapi }}</p>
        <section v-for="group in groups" :key="group.name" class="mt-4">
          <h3 class="text-subtitle-2">{{ te(`systemInfo.php.group.${group.name}`) ? t(`systemInfo.php.group.${group.name}`) : group.name }}</h3>
          <v-table density="compact">
            <caption class="d-sr-only">{{ group.name }}</caption>
            <thead class="d-sr-only">
              <tr>
                <th scope="col">{{ t('systemInfo.php.setting') }}</th>
                <th scope="col">{{ t('systemInfo.php.value') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="setting in group.settings" :key="setting.name">
                <td class="name">{{ setting.name }}</td>
                <td class="break">{{ setting.value === '' ? '–' : setting.value }}</td>
              </tr>
            </tbody>
          </v-table>
        </section>
      </v-card-text>
    </v-card>
    <v-card variant="outlined" class="mb-4">
      <v-card-title tag="h2" class="text-subtitle-1">{{ t('systemInfo.php.extensions') }}</v-card-title>
      <v-card-text>
        <ul class="extensions">
          <li v-for="extension in data.extensions" :key="extension.name">{{ extension.version ? `${extension.name} ${extension.version}` : extension.name }}</li>
        </ul>
      </v-card-text>
    </v-card>
  </template>

  <v-card variant="outlined">
    <v-card-title tag="h2" class="text-subtitle-1">{{ t('systemInfo.pictures.title') }}</v-card-title>
    <v-card-text>
      <p class="mb-3">{{ t('systemInfo.pictures.text') }}</p>
      <LoadState :busy="optimizerBusy" :error="optimizerError" @retry="pictures.load" />
      <v-table v-if="optimizers && optimizers.data.length > 0" density="compact">
        <caption class="d-sr-only">{{ t('systemInfo.pictures.title') }}</caption>
        <thead>
          <tr>
            <th scope="col">{{ t('systemInfo.pictures.program') }}</th>
            <th scope="col">{{ t('systemInfo.pictures.types') }}</th>
            <th scope="col">{{ t('systemInfo.column.result') }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="optimizer in optimizers.data" :key="optimizer.name">
            <td>{{ optimizer.name }}</td>
            <td>{{ optimizer.mimeTypes.join(', ') }}</td>
            <td>{{ t(optimizer.runnable ? 'systemInfo.pictures.runnable' : 'systemInfo.pictures.missing') }}</td>
          </tr>
        </tbody>
      </v-table>
    </v-card-text>
  </v-card>
</template>

<style scoped>
.name {
  width: 45%;
}
.break {
  overflow-wrap: anywhere;
}
.extensions {
  columns: 200px;
  padding-left: 20px;
}
</style>

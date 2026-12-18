<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
import { mdiOpenInNew } from '@mdi/js';
import { inject } from 'vue';
import { useI18n } from 'vue-i18n';
import type { MenuItem } from '../api/types';
import { legacyBackendUrl, type AdminConfig } from '../config';

defineProps<{ items: MenuItem[] }>();

const { t } = useI18n();
const config = inject<AdminConfig>('config')!;

/** Until the compatibility mode (C1c) every entry opens the classic backend in a new tab. */
function href(item: MenuItem): string | undefined {
  return item.controller !== null && item.action !== null ? legacyBackendUrl(config) : undefined;
}
</script>

<template>
  <template v-for="item in items" :key="item.id">
    <v-list-group v-if="item.children.length > 0" :value="item.id">
      <template #activator="{ props }">
        <v-list-item v-bind="props" :title="item.label" />
      </template>
      <MainMenu :items="item.children" />
    </v-list-group>
    <v-list-item
      v-else-if="href(item)"
      :title="item.label"
      :href="href(item)"
      target="_blank"
      rel="noopener"
      :append-icon="mdiOpenInNew"
      :aria-label="`${item.label} (${t('menu.opensClassic')})`"
    />
  </template>
</template>

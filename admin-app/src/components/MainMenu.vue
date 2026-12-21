<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Entries of the main menu (navigation.ts): pages of the new backend, otherwise the embedded Ext JS module (C1c).
import type { NavEntry } from '../navigation';

defineProps<{ items: NavEntry[] }>();
</script>

<template>
  <template v-for="item in items" :key="item.key">
    <v-list-group v-if="item.children.length > 0" :value="item.key">
      <template #activator="{ props }">
        <v-list-item v-bind="props" :title="item.label" :prepend-icon="item.icon ?? undefined" />
      </template>
      <MainMenu :items="item.children" />
    </v-list-group>
    <v-list-item
      v-else
      :title="item.label"
      :prepend-icon="item.icon ?? undefined"
      :to="item.route !== null ? { name: item.route } : { name: 'legacy', params: { id: String(item.legacyId) } }"
      :exact="item.route === 'articles' || item.route === 'customers' || item.route === 'orders'"
    />
  </template>
</template>

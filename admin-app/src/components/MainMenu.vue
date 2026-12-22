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
      <!-- Vuetify gives the header the role "option" with aria-selected, which only exists in a listbox -->
      <template #activator="{ props, isOpen }">
        <v-list-item v-bind="props" role="button" :aria-expanded="isOpen" :aria-selected="undefined" :title="item.label" :prepend-icon="item.icon ?? undefined" />
      </template>
      <MainMenu :items="item.children" />
    </v-list-group>
    <v-list-item
      v-else
      :title="item.label"
      :prepend-icon="item.icon ?? undefined"
      :to="item.route !== null ? { name: item.route, params: item.params } : { name: 'legacy', params: { id: String(item.legacyId) } }"
    />
  </template>
</template>

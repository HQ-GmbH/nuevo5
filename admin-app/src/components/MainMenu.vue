<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
import type { MenuItem } from '../api/types';
import { opensLegacyModule } from '../legacy';
import { pluginPageRoute } from '../modules';

defineProps<{ items: MenuItem[] }>();
</script>

<template>
  <template v-for="item in items" :key="item.id">
    <v-list-group v-if="item.children.length > 0" :value="item.id">
      <template #activator="{ props }">
        <v-list-item v-bind="props" :title="item.label" />
      </template>
      <MainMenu :items="item.children" />
    </v-list-group>
    <!-- Plugin with a Vue page (modules.ts): the entry exists only while the plugin is active -->
    <v-list-item v-else-if="pluginPageRoute(item) !== null" :title="item.label" :to="{ name: pluginPageRoute(item) ?? 'home' }" />
    <!-- Compatibility mode (C1c): until a Vue module exists, the Ext JS module opens embedded -->
    <v-list-item v-else-if="opensLegacyModule(item)" :title="item.label" :to="{ name: 'legacy', params: { id: String(item.id) } }" />
  </template>
</template>

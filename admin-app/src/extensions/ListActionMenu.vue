<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Menu with actions of plugins above a list, for the chosen rows or at the end of a row.
import { mdiChevronDown, mdiDotsVertical } from '@mdi/js';
import type { ActionRunner } from './actions';
import ExtensionActionItems from './ExtensionActionItems.vue';
import type { ActionTarget, ExtensionAction } from './types';

defineProps<{
  label: string;
  actions: readonly ExtensionAction[];
  runner: ActionRunner;
  target?: ActionTarget;
  place: 'toolbar' | 'selection' | 'row';
}>();
</script>

<template>
  <v-menu location="bottom end">
    <template #activator="{ props: activator }">
      <v-btn v-if="place === 'row'" v-bind="activator" :icon="mdiDotsVertical" size="small" variant="text" :aria-label="label" :title="label" @click.stop />
      <v-btn v-else v-bind="activator" :variant="place === 'toolbar' ? 'outlined' : 'tonal'" :size="place === 'toolbar' ? undefined : 'small'" :append-icon="mdiChevronDown">{{ label }}</v-btn>
    </template>
    <v-list density="compact" :aria-label="label">
      <ExtensionActionItems :actions="actions" :runner="runner" :target="target" />
    </v-list>
  </v-menu>
</template>

<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Actions of plugins as entries of a menu, inside <v-list>: in the head of a record, in a row or above a list.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { ActionRunner } from './actions';
import type { ActionTarget, ExtensionAction } from './types';

const props = defineProps<{ actions: readonly ExtensionAction[]; runner: ActionRunner; target?: ActionTarget }>();
const { t } = useI18n();
/** With several plugins the entries name theirs: labels may be the same */
const several = computed(() => new Set(props.actions.map((action) => action.owner.plugin)).size > 1);
</script>

<template>
  <v-list-item
    v-for="action in actions"
    :key="action.key"
    :title="t(action.label.key, action.label.values)"
    :subtitle="several ? action.owner.label : undefined"
    :prepend-icon="action.icon ?? undefined"
    :disabled="runner.running !== null"
    @click="runner.run(action, target ?? {})"
  />
</template>

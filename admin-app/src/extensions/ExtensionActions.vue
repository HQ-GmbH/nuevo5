<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Menu with the actions of plugins in the head of a record. Never a filled button: on phones the first of those stays at
// the bottom and belongs to the core (PageHeader.vue). The result is shown by ExtensionActionMessage.vue below the head.
import { mdiChevronDown } from '@mdi/js';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { RecordKind } from '../../../plugin-sdk/admin/index';
import { useSessionStore } from '../stores/session';
import type { ActionRunner } from './actions';
import ExtensionActionItems from './ExtensionActionItems.vue';
import { actionsFor } from './registry';

const props = defineProps<{ kind: RecordKind; recordId: number | null; runner: ActionRunner }>();
const { t } = useI18n();
const session = useSessionStore();
const actions = computed(() => (props.recordId === null ? [] : actionsFor('record', props.kind, session.canAny, props.recordId)));
</script>

<template>
  <v-menu v-if="recordId !== null && actions.length > 0">
    <template #activator="{ props: activator }">
      <v-btn v-bind="activator" variant="tonal" :append-icon="mdiChevronDown">{{ t('extensions.record.actions') }}</v-btn>
    </template>
    <v-list>
      <ExtensionActionItems :actions="actions" :runner="runner" :target="{ id: recordId }" />
    </v-list>
  </v-menu>
</template>

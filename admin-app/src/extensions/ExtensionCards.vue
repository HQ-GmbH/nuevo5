<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Cards of plugins at the end of a column on the page of a record. The frame with the title belongs to the core.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { CardKind } from '../../../plugin-sdk/admin/index';
import { useSessionStore } from '../stores/session';
import ExtensionPart from './ExtensionPart.vue';
import { type RecordOfPage, useDirtyExtensions } from './recordParts';
import { cardsFor } from './registry';

const props = defineProps<Omit<RecordOfPage, 'kind'> & { kind: CardKind; position: 'main' | 'side' }>();
const emit = defineEmits<{ refresh: [] }>();
const { t } = useI18n();
const session = useSessionStore();

const cards = computed(() => (props.recordId === null ? [] : cardsFor(props.kind, props.position, props.recordId, session.canAny)));
const { setDirty } = useDirtyExtensions(() => props.recordId);
</script>

<template>
  <template v-if="recordId !== null">
    <v-card v-for="card in cards" :key="`${recordId}-${card.key}`" class="mb-4">
      <v-card-title tag="h2">{{ t(card.title.key, card.title.values) }}</v-card-title>
      <v-card-text>
        <ExtensionPart :part="card" :record-id="recordId" :changed="changed" :readonly="readonly" @dirty="setDirty" @refresh="emit('refresh')" />
      </v-card-text>
    </v-card>
  </template>
</template>

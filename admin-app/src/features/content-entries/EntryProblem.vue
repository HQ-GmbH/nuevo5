<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Why the entries of a type cannot be shown; a table that does not fit is repaired on the page of the type.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute } from 'vue-router';
import type { ApiError } from '../../api/client';
import { useSessionStore } from '../../stores/session';
import { tableProblem } from './contentEntries';

const props = defineProps<{ error: ApiError }>();
const emit = defineEmits<{ retry: [] }>();
const { t } = useI18n();
const route = useRoute();
const session = useSessionStore();

const table = computed(() => tableProblem(props.error.problem));
const text = computed(() => t(table.value ?? `contentEntries.problem.${{ 403: 'forbidden', 404: 'notFound' }[props.error.status] ?? 'failed'}`));
</script>

<template>
  <v-alert type="warning" variant="tonal" role="alert">
    <p>{{ text }}</p>
    <v-btn v-if="table && session.can('contenttypemanager', 'read')" class="mt-2" size="small" variant="tonal" :to="{ name: 'content-type', params: { name: String(route.params.name) } }">{{ t('contentEntries.manage') }}</v-btn>
    <v-btn v-else-if="error.status !== 403 && error.status !== 404" class="mt-2" size="small" variant="tonal" @click="emit('retry')">{{ t('contentEntries.retry') }}</v-btn>
  </v-alert>
</template>

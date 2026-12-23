<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Message for plugins about an error of a request, in plain language (sdk.ui.ErrorMessage).
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps<{ error: unknown; onRetry?: () => void }>();
const { t } = useI18n();

const TEXTS: Readonly<Record<number, string>> = { 0: 'offline', 403: 'forbidden', 404: 'notFound', 409: 'conflict', 422: 'invalid' };
const status = computed(() => (props.error as { status?: unknown } | null | undefined)?.status);
const name = computed(() => (typeof status.value === 'number' ? TEXTS[status.value] : undefined) ?? 'failed');
</script>

<template>
  <v-alert type="error" variant="tonal" density="compact" role="alert" class="mb-4">
    <p>{{ t(`extensions.problem.${name}`) }}</p>
    <v-btn v-if="onRetry" size="small" variant="outlined" class="mt-2" @click="onRetry()">{{ t('extensions.retry') }}</v-btn>
  </v-alert>
</template>

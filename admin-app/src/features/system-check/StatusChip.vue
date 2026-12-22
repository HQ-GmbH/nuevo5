<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// State as symbol and text, never as a colour alone.
import { useI18n } from 'vue-i18n';
import { type ShownStatus, statusColor, statusIcon } from './checks';

defineProps<{ status: ShownStatus }>();
const { t } = useI18n();
</script>

<template>
  <v-chip size="small" variant="tonal" :color="statusColor(status)" :prepend-icon="statusIcon(status)">{{ t(`systemChecks.status.${status}`) }}</v-chip>
</template>
